<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use App\Helpers\TimeHelper;
use App\Services\AttendancePullService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class AttendanceReportController extends Controller
{
    /**
     * Display attendance reports page
     */
    public function index(Request $request)
    {
        // Get filter parameters
        $filters = [
            'date_from' => $request->get('date_from', now()->startOfMonth()->format('Y-m-d')),
            'date_to' => $request->get('date_to', now()->endOfMonth()->format('Y-m-d')),
            'clock_in_only' => $request->get('clock_in_only'),
            'export' => $request->get('export'),
            // support multiple export periods: daily, weekly, monthly
            'period' => $request->get('period', 'daily'),
            'hospital' => $request->get('hospital'),
        ];

        $dateFrom = Carbon::parse($filters['date_from'])->startOfDay();
        $dateTo = Carbon::parse($filters['date_to'])->endOfDay();

        // Build query + search by name only (email removed for privacy)
        $query = Attendance::with('user')
            ->where(function ($q) use ($dateFrom, $dateTo) {
                $q->whereBetween('work_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
                  ->orWhere(function ($sub) use ($dateFrom, $dateTo) {
                      $sub->where('clock_in', '<=', $dateTo)
                          ->where(function ($s) use ($dateFrom) {
                              $s->where('clock_out', '>=', $dateFrom)
                                ->orWhereNull('clock_out');
                          });
                  });
            });
        if ($request->filled('q')) {
            $q = trim($request->get('q'));
            $query->where(function ($query) use ($q) {
                $query->whereHas('user', function ($sub) use ($q) {
                    $sub->where('name', 'like', "%$q%");
                })->orWhere('user_id', 'like', "%$q%"); // Fallback untuk user yang sudah dihapus
            });
        }

        // Filter hanya yang masih clock in (untuk mempermudah force check out)
        if ($request->filled('clock_in_only') && $request->get('clock_in_only') == '1') {
            $query->where('is_active', true)
                ->whereNull('clock_out');
        }

        // Filter by Hospital (Alta/Roxwood)
        if ($request->filled('hospital')) {
            $hospital = $request->get('hospital');
            $query->whereHas('user', function ($q) use ($hospital) {
                if ($hospital === 'roxwood') {
                    $q->roxwood();
                } elseif ($hospital === 'alta') {
                    $q->alta();
                }
            });
        }

        // Handle export - get ALL records without pagination
        if ($filters['export']) {
            try {
                $allAttendances = $query->orderBy('work_date', 'desc')
                    ->orderBy('user_id')
                    ->get();
                $summary = $this->calculateSummary($allAttendances, $filters);
                return $this->exportToCsv($allAttendances, $summary, $filters);
            } catch (\Exception $e) {
                Log::error('Error exporting attendances', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                return back()->with('error', 'Gagal melakukan export: ' . $e->getMessage());
            }
        }

        // Get attendances with pagination for display
        try {
            $attendances = $query->orderBy('work_date', 'desc')
                ->orderBy('user_id')
                ->paginate(50)->withQueryString();
        } catch (\Exception $e) {
            Log::error('Error fetching attendances', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            $attendances = collect([]);
        }

        // Calculate summary statistics
        $summary = $this->calculateSummary($attendances, $filters);

        // Get all users for manual entry form
        $users = User::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        // Safe pull configuration defaults (never expose secrets to client)
        $nowJkt = Carbon::now('Asia/Jakarta');
        $discordPullConfig = [
            'has_bot_token' => !empty(config('services.discord.bot_token')),
            'channel_id'    => (string) (config('services.discord.duty_channel_id') ?? ''),
            'has_api_key'   => !empty(config('services.fivem.duty_history_key')),
            'api_url'       => (string) (config('services.fivem.duty_history_url') ?: 'https://imeroleplay.com/api/medic/all'),
            'default_from'  => $nowJkt->copy()->subWeek()->startOfWeek()->format('Y-m-d'),
            'default_to'    => $nowJkt->copy()->subWeek()->endOfWeek()->format('Y-m-d'),
        ];

        return view('admin.attendance-reports.index', compact(
            'attendances',
            'summary',
            'filters',
            'users',
            'discordPullConfig'
        ));
    }

    /**
     * Calculate summary statistics
     */
    private function calculateSummary($attendances, $filters)
    {
        // Filter hanya record yang valid untuk perhitungan
        $validAttendances = $attendances->filter(function ($attendance) {
            $duration = $attendance->session_duration ?? ($attendance->total_hours ?? 0) * 60;
            return $duration && $duration > 0;
        });

        $totalDays = $validAttendances->count();
        $totalHours = $validAttendances->sum(function ($attendance) {
            return $attendance->session_duration ?? ($attendance->total_hours ?? 0) * 60;
        });
        $averageHours = $totalDays > 0 ? $totalHours / $totalDays : 0;

        // Group by user
        $userStats = $validAttendances->groupBy('user_id')->map(function ($userAttendances) {
            $totalHours = $userAttendances->sum(function ($attendance) {
                return $attendance->session_duration ?? ($attendance->total_hours ?? 0) * 60;
            });
            $totalDays = $userAttendances->count();
            $averageHours = $totalDays > 0 ? $totalHours / $totalDays : 0;

            $firstAttendance = $userAttendances->first();
            $user = $firstAttendance->user ?? null;

            // Create a fallback user object if user is null
            if (!$user && $firstAttendance) {
                $user = (object) [
                    'id' => $firstAttendance->user_id,
                    'name' => 'User #' . $firstAttendance->user_id
                ];
            }

            return [
                'user' => $user,
                'total_days' => $totalDays,
                'total_hours' => $totalHours,
                'average_hours' => $averageHours,
                'first_attendance' => $userAttendances->min('work_date'),
                'last_attendance' => $userAttendances->max('work_date'),
            ];
        });

        // Daily statistics
        $dailyStats = $validAttendances->groupBy('work_date')->map(function ($dayAttendances) {
            $totalHours = $dayAttendances->sum(function ($attendance) {
                return $attendance->session_duration ?? ($attendance->total_hours ?? 0) * 60;
            });
            $userCount = $dayAttendances->count();
            $averageHours = $userCount > 0 ? $totalHours / $userCount : 0;

            $firstDay = $dayAttendances->first();
            return [
                'date' => $firstDay->work_date ?? null,
                'user_count' => $userCount,
                'total_hours' => $totalHours,
                'average_hours' => $averageHours,
            ];
        });

        return [
            'total_days' => $totalDays,
            'total_hours' => $totalHours,
            'average_hours' => $averageHours,
            'user_stats' => $userStats,
            'daily_stats' => $dailyStats,
            'date_range' => [
                'from' => $filters['date_from'],
                'to' => $filters['date_to']
            ]
        ];
    }

    /**
     * Export to CSV
     */
    private function exportToCsv($attendances, $summary, $filters)
    {
        $period = $filters['period'] ?? 'daily';
        // allow shorthand export=weekly to set period automatically
        if ($filters['export'] === 'weekly') {
            $period = 'weekly';
        }
        $filename = 'laporan_absensi_' . $period . '_' . $filters['date_from'] . '_to_' . $filters['date_to'] . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($attendances, $summary, $filters, $period) {
            $file = fopen('php://output', 'w');

            // Add BOM for UTF-8
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Header based on period
            if ($period === 'daily') {
                fputcsv($file, [
                    'Tanggal',
                    'Nama Staf',
                    'Clock In',
                    'Clock Out',
                    'Total Jam',
                    'Status'
                ]);

                // Data
                foreach ($attendances as $attendance) {
                    fputcsv($file, [
                        $attendance->work_date->format('d/m/Y'),
                        $attendance->user->name ?? ('User #' . $attendance->user_id),
                        $attendance->clock_in ? $attendance->clock_in->setTimezone('Asia/Jakarta')->format('H:i') . ' WIB' : '-',
                        $attendance->clock_out ? $attendance->clock_out->setTimezone('Asia/Jakarta')->format('H:i') . ' WIB' : '-',
                        TimeHelper::formatDuration($attendance->session_duration ?? ($attendance->total_hours ?? 0) * 60),
                        $attendance->clock_out ? 'Selesai' : 'Belum Selesai'
                    ]);
                }
            } elseif ($period === 'weekly') {
                fputcsv($file, [
                    'Minggu',
                    'Total Hari',
                    'Total Jam',
                    'Rata-rata/Hari',
                    'Staf Aktif',
                    'Nama Staf',
                    'Jam Staf',
                ]);

                // Group by week
                $weeklyData = $attendances->groupBy(function ($attendance) {
                    return $attendance->work_date->startOfWeek()->format('Y-m-d');
                });

                foreach ($weeklyData as $weekStart => $weekAttendances) {
                    $weekEnd = \Carbon\Carbon::parse($weekStart)->endOfWeek();
                    $totalHours = $weekAttendances->sum(function ($item) {
                        return $item->session_duration ?? ($item->total_hours ?? 0) * 60;
                    });
                    $totalDays = $weekAttendances->count();
                    $averageHours = $totalDays > 0 ? $totalHours / $totalDays : 0;
                    $activeStaff = $weekAttendances->pluck('user_id')->unique()->count();

                    // Write week summary row (with general metrics only)
                    fputcsv($file, [
                        \Carbon\Carbon::parse($weekStart)->format('d/m') . ' - ' . $weekEnd->format('d/m/Y'),
                        $totalDays,
                        TimeHelper::formatDuration($totalHours),
                        TimeHelper::formatDuration($averageHours),
                        $activeStaff,
                        '',
                        ''
                    ]);

                    // Then detail rows per staff
                    $byUser = $weekAttendances->groupBy('user_id');
                    foreach ($byUser as $userId => $items) {
                        $u = $items->first()->user;
                        $uTotal = $items->sum(function ($item) {
                            return $item->session_duration ?? ($item->total_hours ?? 0) * 60;
                        });
                        fputcsv($file, [
                            '',
                            '',
                            '',
                            '',
                            '',
                            $u?->name ?? ('User #' . $userId),
                            TimeHelper::formatDuration($uTotal)
                        ]);
                    }
                }
            } elseif ($period === 'monthly') {
                // Group by month
                $monthlyData = $attendances->groupBy(function ($attendance) {
                    return $attendance->work_date->format('Y-m');
                });

                foreach ($monthlyData as $month => $monthAttendances) {
                    $totalHours = $monthAttendances->sum('session_duration');
                    $totalDays = $monthAttendances->count();
                    $averageHours = $totalDays > 0 ? $totalHours / $totalDays : 0;
                    $activeStaff = $monthAttendances->pluck('user_id')->unique()->count();

                    // Group by user for detailed breakdown
                    $byUser = $monthAttendances->groupBy('user_id');

                    // Write monthly summary header
                    fputcsv($file, [
                        'BULAN: ' . \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y'),
                        'Total Hari: ' . $totalDays,
                        'Total Jam: ' . TimeHelper::formatDuration($totalHours),
                        'Rata-rata/Hari: ' . TimeHelper::formatDuration($averageHours),
                        'Staf Aktif: ' . $activeStaff
                    ]);

                    // Write staff details header
                    fputcsv($file, ['', 'DETAIL PER STAF:']);
                    fputcsv($file, ['Nama Staf', 'Total Hari', 'Total Jam', 'Rata-rata/Hari']);

                    // Write each staff member's data
                    foreach ($byUser as $userId => $userAttendances) {
                        $user = $userAttendances->first()->user;
                        $userTotalHours = $userAttendances->sum(function ($item) {
                            return $item->session_duration ?? ($item->total_hours ?? 0) * 60;
                        });
                        $userTotalDays = $userAttendances->count();
                        $userAverageHours = $userTotalDays > 0 ? $userTotalHours / $userTotalDays : 0;

                        fputcsv($file, [
                            $user?->name ?? 'User #' . $userId,
                            $userTotalDays,
                            TimeHelper::formatDuration($userTotalHours),
                            TimeHelper::formatDuration($userAverageHours)
                        ]);
                    }

                    // Add separator between months
                    fputcsv($file, []);
                }
            }

            // Summary
            fputcsv($file, []);
            fputcsv($file, ['RINGKASAN']);
            fputcsv($file, ['Total Hari Kerja', $summary['total_days']]);
            fputcsv($file, ['Total Jam Kerja', TimeHelper::formatDuration($summary['total_hours'])]);
            fputcsv($file, ['Rata-rata Jam/Hari', TimeHelper::formatDuration($summary['average_hours'])]);

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Get attendance statistics for dashboard
     */
    public function getStats(Request $request)
    {
        $period = $request->get('period', 'month'); // week, month, year

        $query = Attendance::with('user');

        switch ($period) {
            case 'week':
                $query->whereBetween('work_date', [now()->startOfWeek(), now()->endOfWeek()]);
                break;
            case 'month':
                $query->whereBetween('work_date', [now()->startOfMonth(), now()->endOfMonth()]);
                break;
            case 'year':
                $query->whereBetween('work_date', [now()->startOfYear(), now()->endOfYear()]);
                break;
        }

        $attendances = $query->get();

        $stats = [
            'total_days' => $attendances->count(),
            'total_hours' => $attendances->sum('session_duration'),
            'average_hours' => $attendances->count() > 0 ? $attendances->sum('session_duration') / $attendances->count() : 0,
            'active_users' => $attendances->pluck('user_id')->unique()->count(),
            'period' => $period
        ];

        return response()->json($stats);
    }

    /**
     * Force check out for attendance
     */
    public function forceCheckOut(Request $request)
    {
        Log::info('Force checkout attempt', [
            'admin_id' => Auth::id(),
            'attendance_id' => $request->attendance_id
        ]);
        
        try {
            $request->validate([
                'attendance_id' => 'required|exists:attendances,id',
            ]);

            $attendance = Attendance::findOrFail($request->attendance_id);
            
            // Re-verify permission just in case
            /** @var User|null $authUser */
            $authUser = Auth::user();
            if (!$authUser || !$authUser->hasPermission('force_checkout')) {
                Log::warning('Force checkout rejected: No permission', ['user_id' => Auth::id()]);
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak memiliki izin (force_checkout) untuk melakukan tindakan ini.'
                ], 403);
            }

            // Check if already has clock out
            if ($attendance->clock_out) {
                return response()->json([
                    'success' => false,
                    'message' => 'Absensi ini sudah memiliki clock out.'
                ], 400);
            }

            // Robust check: as long as clock_out is NULL, it should be eligible for force checkout
            // Even if is_active is somehow false (out of sync)
            if (!$attendance->is_active && !$attendance->clock_out) {
                Log::info('Force check out: repairing inactive session with NULL clock_out', ['attendance_id' => $attendance->id]);
                $attendance->is_active = true;
            }

            if (!$attendance->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Absensi ini tidak aktif.'
                ], 400);
            }

            // Force close session
            DB::beginTransaction();

            try {
                // Reload attendance to ensure we have latest data
                $attendance->refresh();

                $result = $attendance->closeSession();

                if (!$result) {
                    DB::rollBack();
                    Log::error('Force check out failed: closeSession returned false', [
                        'attendance_id' => $attendance->id,
                        'user_id' => $attendance->user_id
                    ]);
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal melakukan force check out. Session mungkin sudah ditutup atau terjadi kesalahan.'
                    ], 500);
                }

                // Add note about force check out
                $currentNotes = trim($attendance->notes ?? '');
                $forceNote = sprintf(
                    "\n[FORCE CHECK OUT oleh %s pada %s]",
                    Auth::user()->name,
                    now('Asia/Jakarta')->format('Y-m-d H:i:s')
                );
                $attendance->notes = $currentNotes ? $currentNotes . $forceNote : trim($forceNote);
                $attendance->save();

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Force check out failed with exception', [
                    'attendance_id' => $attendance->id,
                    'user_id' => $attendance->user_id,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat melakukan force check out: ' . $e->getMessage()
                ], 500);
            }

            // Reload attendance to get latest data after save
            $attendance->refresh();

            Log::info('Force check out successful', [
                'attendance_id' => $attendance->id,
                'user_id' => $attendance->user_id,
                'forced_by' => Auth::id(),
                'clock_in' => $attendance->clock_in ? $attendance->clock_in->toDateTimeString() : null,
                'clock_out' => $attendance->clock_out ? $attendance->clock_out->toDateTimeString() : null,
                'duration_seconds' => $attendance->session_duration,
                'scheduled_duty_minutes' => $attendance->scheduled_duty_minutes,
                'is_active' => $attendance->is_active
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Force check out berhasil dilakukan.',
                'data' => [
                    'attendance_id' => $attendance->id,
                    'clock_out' => $attendance->clock_out->format('Y-m-d H:i:s'),
                    'duration' => $attendance->getFormattedDuration()
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Force check out failed', [
                'attendance_id' => $request->attendance_id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat melakukan force check out: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store manual attendance entry by admin
     */
    public function storeManualAttendance(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'work_date' => 'required|date',
            'clock_in_time' => 'required|date_format:H:i',
            'clock_out_time' => 'required|date_format:H:i',
            'session_type' => 'nullable|in:work,study,overtime,meeting',
            'notes' => 'nullable|string|max:500'
        ], [
            'user_id.required' => 'Staff harus dipilih',
            'user_id.exists' => 'Staff tidak ditemukan',
            'work_date.required' => 'Tanggal harus diisi',
            'work_date.date' => 'Format tanggal tidak valid',
            'clock_in_time.required' => 'Waktu mulai harus diisi',
            'clock_in_time.date_format' => 'Format waktu mulai harus HH:MM (contoh: 08:00)',
            'clock_out_time.required' => 'Waktu berakhir harus diisi',
            'clock_out_time.date_format' => 'Format waktu berakhir harus HH:MM (contoh: 17:00)',
            'session_type.in' => 'Tipe sesi harus salah satu dari: work, study, overtime, meeting'
        ]);

        try {
            DB::beginTransaction();

            // Parse date and times
            $workDate = Carbon::parse($request->work_date);
            $clockIn = Carbon::parse($request->work_date . ' ' . $request->clock_in_time, 'Asia/Jakarta');
            $clockOut = Carbon::parse($request->work_date . ' ' . $request->clock_out_time, 'Asia/Jakarta');

            // Validate: clock_out must be after clock_in
            if ($clockOut->lte($clockIn)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Waktu berakhir harus setelah waktu mulai'
                ], 422);
            }

            // Handle cross-day scenario (e.g., 23:00 - 02:00)
            if ($clockOut->lt($clockIn)) {
                $clockOut->addDay();
            }

            // Calculate duration in seconds
            $durationSeconds = $clockIn->diffInSeconds($clockOut);
            $durationMinutes = floor($durationSeconds / 60);

            // Check for overlapping sessions
            $overlappingSession = Attendance::where('user_id', $request->user_id)
                ->where('work_date', $workDate->format('Y-m-d'))
                ->where(function ($query) use ($clockIn, $clockOut) {
                    // Check if new session overlaps with existing sessions
                    $query->where(function ($q) use ($clockIn, $clockOut) {
                        // New session starts during existing session
                        $q->where('clock_in', '<=', $clockIn)
                            ->where('clock_out', '>', $clockIn);
                    })->orWhere(function ($q) use ($clockIn, $clockOut) {
                        // New session ends during existing session
                        $q->where('clock_in', '<', $clockOut)
                            ->where('clock_out', '>=', $clockOut);
                    })->orWhere(function ($q) use ($clockIn, $clockOut) {
                        // New session contains existing session
                        $q->where('clock_in', '>=', $clockIn)
                            ->where('clock_out', '<=', $clockOut);
                    })->orWhere(function ($q) use ($clockIn, $clockOut) {
                        // Existing session contains new session
                        $q->where('clock_in', '<=', $clockIn)
                            ->where('clock_out', '>=', $clockOut);
                    });
                })
                ->first();

            if ($overlappingSession) {
                $existingIn = $overlappingSession->clock_in->setTimezone('Asia/Jakarta')->format('H:i');
                $existingOut = $overlappingSession->clock_out ? $overlappingSession->clock_out->setTimezone('Asia/Jakarta')->format('H:i') : 'belum clock out';

                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => "Waktu overlap dengan sesi yang sudah ada ({$existingIn} - {$existingOut}). Pilih waktu yang berbeda."
                ], 422);
            }

            // Get next session number for this date
            $sessionNumber = Attendance::getNextSessionNumber($request->user_id, $workDate);

            // Create note with admin information
            $adminNote = sprintf(
                "[Manual Entry by Admin: %s at %s]",
                Auth::user()->name,
                now('Asia/Jakarta')->format('Y-m-d H:i:s')
            );

            $finalNotes = trim($request->notes ?? '');
            if ($finalNotes) {
                $finalNotes = $adminNote . "\n" . $finalNotes;
            } else {
                $finalNotes = $adminNote;
            }

            // Create attendance record
            $attendance = Attendance::create([
                'user_id' => $request->user_id,
                'work_date' => $workDate,
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'session_duration' => $durationSeconds,
                'total_hours' => max(1, $durationMinutes), // Backward compatibility
                'session_number' => $sessionNumber,
                'session_type' => $request->session_type ?? 'work',
                'is_active' => false, // Already completed
                'notes' => $finalNotes
            ]);

            DB::commit();

            Log::info('Manual attendance created by admin', [
                'attendance_id' => $attendance->id,
                'user_id' => $request->user_id,
                'work_date' => $workDate->format('Y-m-d'),
                'duration_seconds' => $durationSeconds,
                'created_by' => Auth::id()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Jam kerja berhasil ditambahkan',
                'data' => [
                    'attendance_id' => $attendance->id,
                    'work_date' => $workDate->format('d/m/Y'),
                    'clock_in' => $clockIn->format('H:i'),
                    'clock_out' => $clockOut->format('H:i'),
                    'duration' => $attendance->getFormattedDuration()
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to create manual attendance', [
                'user_id' => $request->user_id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menambahkan jam kerja: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update an existing attendance record
     */
    public function updateAttendance(Request $request, $id)
    {
        $request->validate([
            'clock_in_time' => 'required|date_format:H:i',
            'clock_out_time' => 'required|date_format:H:i',
        ], [
            'clock_in_time.required' => 'Waktu mulai harus diisi',
            'clock_in_time.date_format' => 'Format waktu mulai harus HH:MM',
            'clock_out_time.required' => 'Waktu berakhir harus diisi',
            'clock_out_time.date_format' => 'Format waktu berakhir harus HH:MM',
        ]);

        try {
            $attendance = Attendance::findOrFail($id);

            DB::beginTransaction();

            // Parse times with the original work_date
            $workDate = $attendance->work_date;
            $clockIn = Carbon::parse($workDate->format('Y-m-d') . ' ' . $request->clock_in_time, 'Asia/Jakarta');
            $clockOut = Carbon::parse($workDate->format('Y-m-d') . ' ' . $request->clock_out_time, 'Asia/Jakarta');

            // Handle cross-day scenario
            if ($clockOut->lte($clockIn)) {
                $clockOut->addDay();
            }

            // Calculate new duration
            $durationSeconds = $clockIn->diffInSeconds($clockOut);
            $durationMinutes = floor($durationSeconds / 60);

            // Add edit note
            $editNote = sprintf(
                "\n[Diedit oleh Admin: %s pada %s - Durasi diubah]",
                Auth::user()->name,
                now('Asia/Jakarta')->format('Y-m-d H:i:s')
            );

            // Update attendance
            $attendance->update([
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'session_duration' => $durationSeconds,
                'total_hours' => $durationMinutes,
                'notes' => ($attendance->notes ?? '') . $editNote
            ]);

            DB::commit();

            Log::info('Attendance updated by admin', [
                'attendance_id' => $id,
                'old_duration' => $attendance->getOriginal('session_duration'),
                'new_duration' => $durationSeconds,
                'updated_by' => Auth::id()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Jam kerja berhasil diubah',
                'data' => [
                    'attendance_id' => $attendance->id,
                    'clock_in' => $clockIn->format('H:i'),
                    'clock_out' => $clockOut->format('H:i'),
                    'duration' => $attendance->fresh()->getFormattedDuration()
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to update attendance', [
                'attendance_id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete an attendance record
     */
    public function deleteAttendance($id)
    {
        try {
            $attendance = Attendance::findOrFail($id);

            Log::info('Attendance deleted by admin', [
                'attendance_id' => $id,
                'user_id' => $attendance->user_id,
                'work_date' => $attendance->work_date,
                'duration' => $attendance->session_duration,
                'deleted_by' => Auth::id()
            ]);

            $attendance->delete();

            return response()->json([
                'success' => true,
                'message' => 'Data absensi berhasil dihapus'
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to delete attendance', [
                'attendance_id' => $id,
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Pull / backfill historical attendance from Discord copied text, Discord Bot API, or JSON/CSV/TXT file.
     */
    public function pullHistoricalAttendance(Request $request, AttendancePullService $pullService)
    {
        $validated = $request->validate([
            'mode'         => 'required|string|in:ime_api,discord_paste,discord_bot,file_upload',
            'date_from'    => 'required|date',
            'date_to'      => 'required|date|after_or_equal:date_from',
            'dry_run'      => 'nullable|boolean',
            'ignore_leave' => 'nullable|boolean',
            'api_url'       => 'nullable|url|max:500',
            'api_key'       => 'nullable|string|max:300',
            'api_channel'   => 'nullable|string|in:all,medic,roxwood',
            'before_cursor' => 'nullable|string|max:40',
            'max_pages'     => 'nullable|integer|min:1|max:20',
            'raw_text'     => 'nullable|string|max:2097152',
            'channel_id'   => 'nullable|string|max:30',
            'bot_token'    => 'nullable|string|max:300',
            'import_file'  => 'nullable|file|max:5120',
        ], [
            'mode.required'          => 'Pilih metode pemulihan absensi.',
            'date_from.required'     => 'Tanggal mulai wajib diisi.',
            'date_to.required'       => 'Tanggal selesai wajib diisi.',
            'date_to.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
            'api_url.url'            => 'URL API tidak valid. Harus diawali https:// atau http://.',
            'import_file.max'        => 'Ukuran file maksimal 5 MB.',
        ]);

        $tz = AttendancePullService::TIMEZONE;
        $from = Carbon::parse($validated['date_from'], $tz)->startOfDay();
        $to = Carbon::parse($validated['date_to'], $tz)->endOfDay();

        if ($from->diffInDays($to) > 62) {
            return response()->json([
                'success' => false,
                'message' => 'Rentang tanggal maksimal 60 hari dalam sekali penarikan agar proses tetap cepat dan aman.',
            ], 422);
        }

        $mode = $validated['mode'];
        $dryRun = $request->boolean('dry_run', false);
        $ignoreLeave = $request->boolean('ignore_leave', false);

        $options = [
            'from'         => $from,
            'to'           => $to,
            'dry_run'      => $dryRun,
            'ignore_leave' => $ignoreLeave,
            'sample_limit' => 150,
        ];

        if ($mode === 'ime_api') {
            $options['source'] = 'api';
            $apiChannel = $validated['api_channel'] ?? 'all';
            $baseApiUrl = trim((string) ($validated['api_url'] ?? config('services.fivem.duty_history_url') ?: 'https://imeroleplay.com/api/medic/all'));

            // Adjust endpoint suffix cleanly if user switches Medic Alta / Roxwood / Semua Hospital
            if (preg_match('#^(https?://[^/]+/api/medic)(?:/(?:all|roxwood))?/?$#i', $baseApiUrl, $um)) {
                $rootMedicUrl = $um[1];
                $baseApiUrl = match ($apiChannel) {
                    'medic'   => $rootMedicUrl,
                    'roxwood' => $rootMedicUrl . '/roxwood',
                    default   => $rootMedicUrl . '/all',
                };
            }

            $options['url'] = $baseApiUrl;
            $apiKey = trim((string) ($validated['api_key'] ?? ''));
            if ($apiKey !== '') {
                $options['api_key'] = $apiKey;
            }
            $options['auth'] = 'api_key';

            if (!empty($validated['max_pages'])) {
                $options['chunked'] = true;
                $options['max_pages'] = (int) $validated['max_pages'];
            }
            if (!empty($validated['before_cursor'])) {
                $options['before_cursor'] = trim((string) $validated['before_cursor']);
            }
        } elseif ($mode === 'discord_paste') {
            $rawText = trim((string) ($validated['raw_text'] ?? ''));
            if ($rawText === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Kotak teks log Discord masih kosong. Silakan copy-paste pesan log duty dari channel Discord terlebih dahulu.',
                ], 422);
            }
            $options['source'] = 'discord_paste';
            $options['raw_text'] = $rawText;
        } elseif ($mode === 'discord_bot') {
            $options['source'] = 'discord';
            $channelId = trim((string) ($validated['channel_id'] ?? ''));
            $botToken = trim((string) ($validated['bot_token'] ?? ''));
            if ($channelId !== '') {
                $options['channel_id'] = $channelId;
            }
            if ($botToken !== '') {
                $options['bot_token'] = $botToken;
            }
        } elseif ($mode === 'file_upload') {
            if (!$request->hasFile('import_file') || !$request->file('import_file')->isValid()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Silakan pilih file log/export (.json, .csv, atau .txt) terlebih dahulu.',
                ], 422);
            }
            $file = $request->file('import_file');
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if (!in_array($ext, ['json', 'csv', 'txt', 'log'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Format file tidak didukung. Gunakan file .json, .csv, atau .txt.',
                ], 422);
            }
            $options['source'] = 'file';
            $options['file'] = $file->getRealPath();
            $options['file_ext'] = $ext;
        }

        try {
            @set_time_limit(180);
            $stats = $pullService->pull($options);

            Log::info('[AdminAttendancePull] Executed via web dashboard', [
                'admin_id'        => Auth::id(),
                'admin_name'      => Auth::user()?->name,
                'mode'            => $mode,
                'from'            => $stats['from'],
                'to'              => $stats['to'],
                'dry_run'         => $dryRun,
                'fetched_raw'     => $stats['fetched_raw'],
                'parsed_sessions' => $stats['parsed_sessions'],
                'imported'        => $stats['imported'],
                'updated'         => $stats['updated'],
                'skipped_dup'     => $stats['skipped_dup'],
                'unmapped'        => $stats['unmapped'],
                'errors'          => $stats['errors'],
            ]);

            $actionSummary = $dryRun
                ? sprintf(
                    'Simulasi selesai: %d sesi terbaca (%d siap diimpor, %d update clock-out, %d duplikat dilewati, %d unmapped).',
                    $stats['parsed_sessions'],
                    $stats['imported'],
                    $stats['updated'],
                    $stats['skipped_dup'],
                    $stats['unmapped']
                )
                : sprintf(
                    'Pemulihan selesai: %d sesi baru berhasil diimpor, %d sesi diperbarui, %d duplikat dilewati.',
                    $stats['imported'],
                    $stats['updated'],
                    $stats['skipped_dup']
                );

            return response()->json([
                'success' => true,
                'message' => $actionSummary,
                'stats'   => $stats,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('[AdminAttendancePull] Unexpected error', [
                'admin_id' => Auth::id(),
                'mode'     => $mode,
                'error'    => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses data absensi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Safely delete ONLY attendance records imported via historical pull within a date range
     * (never touches manual admin entries or live real-time FiveM sessions).
     */
    public function rollbackPulledAttendance(Request $request)
    {
        $validated = $request->validate([
            'date_from' => 'required|date',
            'date_to'   => 'required|date|after_or_equal:date_from',
        ]);

        $tz = AttendancePullService::TIMEZONE;
        $from = Carbon::parse($validated['date_from'], $tz)->startOfDay();
        $to = Carbon::parse($validated['date_to'], $tz)->endOfDay();

        try {
            $deletedAttendances = 0;
            $deletedAbsensi = 0;

            DB::transaction(function () use ($from, $to, &$deletedAttendances, &$deletedAbsensi) {
                $deletedAttendances = Attendance::whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
                    ->where('notes', 'like', 'Pulled automatically via %')
                    ->delete();

                $deletedAbsensi = \App\Models\Absensi::whereBetween('clock_in', [$from, $to])
                    ->where(function ($q) {
                        $q->whereIn('source', ['fivem_pull', 'discord_pull', 'discord_paste', 'file_pull'])
                          ->orWhere(function ($sub) {
                              $sub->where('source', 'unmapped')
                                  ->where(function ($n) {
                                      $n->where('notes', 'like', '%via fivem_pull%')
                                        ->orWhere('notes', 'like', '%via discord_pull%')
                                        ->orWhere('notes', 'like', '%via discord_paste%')
                                        ->orWhere('notes', 'like', '%via file_pull%');
                                  });
                          });
                    })
                    ->delete();
            });

            Log::warning('[AdminAttendancePull] Rolled back pulled attendance records', [
                'admin_id'            => Auth::id(),
                'admin_name'          => Auth::user()?->name,
                'from'                => $from->toDateString(),
                'to'                  => $to->toDateString(),
                'deleted_attendances' => $deletedAttendances,
                'deleted_absensi'     => $deletedAbsensi,
            ]);

            return response()->json([
                'success' => true,
                'message' => sprintf(
                    'Berhasil membersihkan %d data absensi & %d log hasil pull pada periode %s s/d %s. Silakan jalankan Simulasi & Simpan ulang.',
                    $deletedAttendances,
                    $deletedAbsensi,
                    $from->toDateString(),
                    $to->toDateString()
                ),
                'deleted_attendances' => $deletedAttendances,
                'deleted_absensi'     => $deletedAbsensi,
            ]);
        } catch (\Throwable $e) {
            Log::error('[AdminAttendancePull] Rollback failed', [
                'admin_id' => Auth::id(),
                'error'    => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membersihkan data hasil pull: ' . $e->getMessage(),
            ], 500);
        }
    }
}

