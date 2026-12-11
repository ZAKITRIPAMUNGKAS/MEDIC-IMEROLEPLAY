<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Attendance;
use App\Models\MedicalForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DutyTrackingController extends Controller
{
    /**
     * Display duty tracking dashboard with rankings.
     */
    public function index(Request $request)
    {
        // Check if user is admin
        if (!auth()->user()->isAdmin()) {
            abort(403, 'Akses ditolak. Hanya admin yang dapat mengakses halaman ini.');
        }

        $mode = $request->input('mode', 'live'); // Default to 'live' logic
        $isSqlite = DB::getDriverName() === 'sqlite';

        $monthExpr = fn (string $col) => $isSqlite
            ? "strftime('%Y-%m', {$col})"
            : "DATE_FORMAT({$col}, '%Y-%m')";

        $weekStartExpr = fn (string $col) => $isSqlite
            ? "date({$col}, 'weekday 1', '-7 days')"
            : "DATE(DATE_SUB({$col}, INTERVAL WEEKDAY({$col}) DAY))";

        $durationExpr = $isSqlite
            ? "COALESCE(session_duration, CAST((julianday(clock_out) - julianday(clock_in)) * 86400 AS INTEGER), 0)"
            : "COALESCE(session_duration, TIMESTAMPDIFF(SECOND, clock_in, clock_out), 0)";

        // Normalize selected months/weeks safely (handles both string and array query params)
        $selectedMonths = array_values(array_filter((array) $request->input('months', [])));
        if (empty($selectedMonths)) {
            $selectedMonths = [Carbon::now()->format('Y-m')];
        }

        // Get available months from attendance data
        $availableMonths = Attendance::selectRaw($monthExpr('clock_in') . ' as month')
            ->whereNotNull('clock_out')
            ->groupBy('month')
            ->orderByDesc('month')
            ->pluck('month')
            ->filter()
            ->values()
            ->toArray();

        // Get selected weeks from request (array)
        $selectedWeeks = array_values(array_filter((array) $request->input('weeks', [])));
        if (empty($selectedWeeks)) {
            $selectedWeeks = [Carbon::now()->startOfWeek()->format('Y-m-d')];
        }

        // Get available weeks (Mondays)
        $availableWeeks = Attendance::selectRaw($weekStartExpr('clock_in') . ' as week_start')
            ->whereNotNull('clock_out')
            ->groupBy('week_start')
            ->orderByDesc('week_start')
            ->pluck('week_start')
            ->filter()
            ->values()
            ->toArray();

        $hospital = strtolower(trim((string) $request->input('hospital', 'all')));

        $applyUserHospitalScope = function ($query) use ($hospital) {
            if ($hospital === 'roxwood') {
                $query->roxwood();
            } elseif ($hospital === 'alta') {
                $query->alta();
            }
        };

        // --- RANKING QUERY (Historical Data Only — Subquery avoids MySQL ONLY_FULL_GROUP_BY 500 errors) ---
        if ($mode !== 'live') {
            $aggSubquery = Attendance::query()
                ->select('user_id')
                ->selectRaw("SUM({$durationExpr}) as total_duty_seconds")
                ->selectRaw('COUNT(id) as session_count')
                ->selectRaw("AVG({$durationExpr}) as avg_duty_seconds")
                ->whereNotNull('clock_out');

            if ($mode === 'weekly') {
                $aggSubquery->whereIn(DB::raw($weekStartExpr('clock_in')), $selectedWeeks);
            } else {
                $aggSubquery->whereIn(DB::raw($monthExpr('clock_in')), $selectedMonths);
            }

            $aggSubquery->groupBy('user_id');

            $rankingsQuery = User::query()
                ->with('role:id,name,display_name')
                ->select('users.*', 'att_agg.total_duty_seconds', 'att_agg.session_count', 'att_agg.avg_duty_seconds')
                ->joinSub($aggSubquery, 'att_agg', function ($join) {
                    $join->on('users.id', '=', 'att_agg.user_id');
                });

            $applyUserHospitalScope($rankingsQuery);

            $rankings = $rankingsQuery
                ->orderByDesc('att_agg.total_duty_seconds')
                ->paginate(50)
                ->withQueryString();
        } else {
            // --- LIVE DATA QUERY ---
            $liveQuery = Attendance::with(['user' => function($q) {
                    $q->select('id', 'name', 'role_id', 'hospital', 'profile_image');
                }, 'user.role:id,name'])
                ->where('is_active', true)
                ->orderBy('clock_in', 'desc');

            if ($hospital !== 'all') {
                $liveQuery->whereHas('user', $applyUserHospitalScope);
            }

            $rankings = $liveQuery->paginate(50)->withQueryString(); // Using rankings variable to simplify view
        }

        // Calculate overall statistics
        $statsQuery = Attendance::whereNotNull('clock_out');
        if ($hospital !== 'all') {
            $statsQuery->whereHas('user', $applyUserHospitalScope);
        }

        if ($mode === 'weekly') {
            $statsQuery->whereIn(DB::raw($weekStartExpr('clock_in')), $selectedWeeks);
        } else {
            $statsQuery->whereIn(DB::raw($monthExpr('clock_in')), $selectedMonths);
        }

        $stats = [
            'total_staff' => $rankings->total(),
            'total_duty_seconds' => (clone $statsQuery)->sum('session_duration'),
            'total_sessions' => (clone $statsQuery)->count(),
            'avg_duty_seconds' => (clone $statsQuery)->avg('session_duration'),
        ];

        // Calculate Service Letter Statistics (Top Approvers — strictly follows selected period & hospital)
        $topApprovers = collect();
        try {
            $letterDateCol = 'COALESCE(processed_at, updated_at, created_at)';
            $topApproversQuery = MedicalForm::select('processed_by', DB::raw('count(*) as total'))
                ->with([
                    'processedBy' => function ($query) {
                        $query->select('id', 'name', 'profile_image', 'role_id', 'staff_id', 'hospital')
                            ->with('role:id,name');
                    }
                ])
                ->where('status', 'approved')
                ->whereNotNull('processed_by');

            if ($mode === 'weekly') {
                $topApproversQuery->whereIn(DB::raw($weekStartExpr($letterDateCol)), $selectedWeeks);
            } else {
                $topApproversQuery->whereIn(DB::raw($monthExpr($letterDateCol)), $selectedMonths);
            }

            if ($hospital !== 'all') {
                $topApproversQuery->whereHas('processedBy', $applyUserHospitalScope);
            }

            $topApprovers = $topApproversQuery->groupBy('processed_by')
                ->orderByDesc('total')
                ->take(4)
                ->get();
        } catch (\Exception $e) {
            // Table may not exist yet; skip gracefully
            $topApprovers = collect();
        }

        // Calculate Top Operation Points (strictly follows selected period & hospital)
        $topOperators = collect();
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('operation_records')) {
                $opDateCol = 'COALESCE(tanggal_waktu, created_at)';
                $opQuery = \App\Models\OperationRecord::with(['members', 'creator']);
                if ($mode === 'weekly') {
                    $opQuery->whereIn(DB::raw($weekStartExpr($opDateCol)), $selectedWeeks);
                } else {
                    $opQuery->whereIn(DB::raw($monthExpr($opDateCol)), $selectedMonths);
                }

                $operations = $opQuery->get();
                $userPoints = [];

                foreach ($operations as $op) {
                    switch ($op->jenis_operasi) {
                        case 'Operasi Mayor':
                            $base = 60; break;
                        case 'Operasi Minor':
                            $base = 30; break;
                        case 'Emergency':
                            $base = 25; break;
                        case 'Konsultasi Spesialisasi':
                            $base = 40; break;
                        default:
                            $base = 15; break;
                    }

                    foreach ($op->members as $idx => $member) {
                        // Filter member by selected hospital (alta / roxwood)
                        if ($hospital === 'roxwood' && !$member->isRoxwood()) {
                            continue;
                        }
                        if ($hospital === 'alta' && $member->isRoxwood()) {
                            continue;
                        }

                        $uId = $member->id;
                        if (!isset($userPoints[$uId])) {
                            $userPoints[$uId] = [
                                'user'         => $member,
                                'total_points' => 0,
                                'total_ops'    => 0,
                                'dpjp_count'   => 0,
                            ];
                        }
                        
                        // DPJP detection (dpjp_id or first member)
                        $isDpjp = ($op->dpjp_id && $op->dpjp_id == $uId) || (!$op->dpjp_id && ($op->created_by == $uId || $idx === 0));
                        $pts = $base + ($isDpjp ? 20 : 0);
                        
                        $userPoints[$uId]['total_points'] += $pts;
                        $userPoints[$uId]['total_ops']    += 1;
                        if ($isDpjp) {
                            $userPoints[$uId]['dpjp_count'] += 1;
                        }
                    }
                }

                $topOperators = collect($userPoints)->sortByDesc('total_points')->take(4)->values();

                // Always attach operation_points to each user in rankings
                foreach ($rankings as $userItem) {
                    $userItem->operation_points = $userPoints[$userItem->id]['total_points'] ?? 0;
                    $userItem->operation_count  = $userPoints[$userItem->id]['total_ops']    ?? 0;
                }
            }
        } catch (\Exception $e) {
            // Table may not exist yet; skip gracefully
            $topOperators = collect();
        }

        return view('admin.duty-tracking.index', compact(
            'rankings', 'stats', 'selectedMonths', 'availableMonths', 
            'selectedWeeks', 'availableWeeks', 'topApprovers', 'topOperators', 'mode', 'hospital'
        ));
    }

    /**
     * Show detailed duty history for a specific user.
     */
    public function show(User $user, Request $request)
    {
        // Check if user is admin
        if (!auth()->user()->isAdmin()) {
            abort(403, 'Akses ditolak. Hanya admin yang dapat mengakses halaman ini.');
        }

        // Get selected months
        $selectedMonths = array_values(array_filter((array) $request->input('months', [])));

        if (empty($selectedMonths)) {
            $selectedMonths = [Carbon::now()->format('Y-m')];
        }

        $isSqlite = DB::getDriverName() === 'sqlite';
        $monthExpr = $isSqlite
            ? "strftime('%Y-%m', clock_in)"
            : "DATE_FORMAT(clock_in, '%Y-%m')";

        // Get duty history
        $query = Attendance::where('user_id', $user->id)
            ->whereIn(DB::raw($monthExpr), $selectedMonths)
            ->whereNotNull('clock_out')
            ->orderBy('clock_in', 'desc');

        $attendances = $query->paginate(50)->withQueryString();

        // Calculate stats for this user
        $stats = [
            'total_duty_seconds' => Attendance::where('user_id', $user->id)
                ->whereIn(DB::raw($monthExpr), $selectedMonths)
                ->whereNotNull('clock_out')
                ->sum('session_duration'),
            'session_count' => $attendances->total(),
            'avg_duty_seconds' => Attendance::where('user_id', $user->id)
                ->whereIn(DB::raw($monthExpr), $selectedMonths)
                ->whereNotNull('clock_out')
                ->avg('session_duration'),
        ];

        // Get available months for this user
        $availableMonths = Attendance::where('user_id', $user->id)
            ->selectRaw($monthExpr . ' as month')
            ->whereNotNull('clock_out')
            ->groupBy('month')
            ->orderByDesc('month')
            ->pluck('month')
            ->filter()
            ->values()
            ->toArray();

        return view('admin.duty-tracking.show', compact('user', 'attendances', 'stats', 'selectedMonths', 'availableMonths'));
    }

    /**
     * Export Top Leader Mingguan to CSV.
     */
    public function exportWeekly(Request $request)
    {
        // Check if user is admin
        if (!auth()->user()->isAdmin()) {
            abort(403, 'Akses ditolak.');
        }

        $selectedWeeks = array_values(array_filter((array) $request->input('weeks', [])));
        if (empty($selectedWeeks)) {
            $selectedWeeks = [Carbon::now()->startOfWeek()->format('Y-m-d')];
        }

        $hospital = strtolower(trim((string) $request->input('hospital', 'all')));
        $isSqlite = DB::getDriverName() === 'sqlite';
        $weekStartExpr = $isSqlite
            ? "date(clock_in, 'weekday 1', '-7 days')"
            : "DATE(DATE_SUB(clock_in, INTERVAL WEEKDAY(clock_in) DAY))";

        $aggSubquery = Attendance::query()
            ->select('user_id')
            ->selectRaw('SUM(session_duration) as total_duty_seconds')
            ->selectRaw('COUNT(id) as session_count')
            ->whereNotNull('clock_out')
            ->whereIn(DB::raw($weekStartExpr), $selectedWeeks)
            ->groupBy('user_id');

        $rankingsQuery = User::query()
            ->with('role:id,name,display_name')
            ->select('users.*', 'att_agg.total_duty_seconds', 'att_agg.session_count')
            ->joinSub($aggSubquery, 'att_agg', function ($join) {
                $join->on('users.id', '=', 'att_agg.user_id');
            });

        if ($hospital === 'roxwood') {
            $rankingsQuery->roxwood();
        } elseif ($hospital === 'alta') {
            $rankingsQuery->alta();
        }

        $rankings = $rankingsQuery
            ->orderByDesc('att_agg.total_duty_seconds')
            ->get();

        $weekStr = implode('_', $selectedWeeks);
        $filename = 'top_leader_mingguan_' . $weekStr . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($rankings, $selectedWeeks) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM
            
            $weekLabel = collect($selectedWeeks)->map(function ($w) {
                return Carbon::parse($w)->format('d/m/Y') . ' - ' . Carbon::parse($w)->endOfWeek()->format('d/m/Y');
            })->implode(', ');

            fputcsv($file, ['TOP LEADER MINGGUAN']);
            fputcsv($file, ['Minggu: ' . $weekLabel]);
            fputcsv($file, []);
            fputcsv($file, ['Rank', 'Nama', 'Role', 'Total Sesi', 'Total Jam Duty']);

            $rank = 1;
            foreach ($rankings as $user) {
                fputcsv($file, [
                    $rank++,
                    $user->name,
                    $user->role->display_name ?? 'Staff',
                    $user->session_count,
                    \App\Helpers\TimeHelper::formatDuration($user->total_duty_seconds)
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
