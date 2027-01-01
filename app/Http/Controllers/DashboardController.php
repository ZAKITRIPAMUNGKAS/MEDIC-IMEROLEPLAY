<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\MedicalForm;
use App\Models\Absensi;
use App\Models\Attendance;
use App\Models\User;
use App\Helpers\AttendanceHeatmapHelper;
use App\Helpers\AttendanceHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Models\LeaveRequest;
use App\Models\UserWrappedView;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        // Auto-show Wrapped once for every user opening Dashboard (reopenable anytime via Wrapped button)
        if ($user) {
            $currentYear = now()->year;
            if (!session("wrapped_{$currentYear}_v2_viewed")) {
                try {
                    if (!UserWrappedView::hasViewed($user->id, $currentYear)) {
                        return redirect()->route('wrapped.show', ['year' => $currentYear]);
                    }
                    session(["wrapped_{$currentYear}_v2_viewed" => true]);
                } catch (\Throwable $e) {
                    // Fail open to dashboard if wrapped table is unavailable
                }
            }
        }

        // Admin bisa melihat semua, staff biasa hanya melihat rumah sakit mereka
        $isAdmin = $user->isAdmin();
        $userHospital = $isAdmin ? null : $user->getHospital();

        // ---------------------------------------------------------------
        // Leaderboard date filter: supports ?lb_month=YYYY-MM  OR
        //   ?lb_start=YYYY-MM-DD&lb_end=YYYY-MM-DD
        // Default: current month
        // ---------------------------------------------------------------
        $lbMonth = request('lb_month');           // e.g. "2026-07"
        $lbStart = request('lb_start');           // e.g. "2026-07-01"
        $lbEnd   = request('lb_end');             // e.g. "2026-07-31"

        if ($lbStart && $lbEnd) {
            // Custom date range takes priority
            try {
                $lbStartDate = Carbon::parse($lbStart)->startOfDay();
                $lbEndDate   = Carbon::parse($lbEnd)->endOfDay();
            } catch (\Exception $e) {
                $lbStartDate = now()->startOfMonth();
                $lbEndDate   = now()->endOfMonth();
            }
        } elseif ($lbMonth) {
            // Month picker (YYYY-MM or fallback string)
            try {
                $lbStartDate = Carbon::createFromFormat('Y-m', $lbMonth)->startOfMonth();
                $lbEndDate   = Carbon::createFromFormat('Y-m', $lbMonth)->endOfMonth();
            } catch (\Exception $e) {
                try {
                    $parsed = Carbon::parse($lbMonth);
                    $lbStartDate = $parsed->copy()->startOfMonth();
                    $lbEndDate   = $parsed->copy()->endOfMonth();
                } catch (\Exception $e2) {
                    $lbStartDate = now()->startOfMonth();
                    $lbEndDate   = now()->endOfMonth();
                }
            }
        } else {
            // Default: current month
            $lbStartDate = now()->startOfMonth();
            $lbEndDate   = now()->endOfMonth();
        }

        // Build the label shown in the UI
        $lbFilterLabel = $lbStartDate->format('d M Y') . ' – ' . $lbEndDate->format('d M Y');

        // Pass the active filter values back to the view for the filter UI
        $lbFilter = [
            'month'  => $lbStartDate->format('Y-m'),   // for month input
            'start'  => $lbStartDate->format('Y-m-d'),  // for date inputs
            'end'    => $lbEndDate->format('Y-m-d'),
            'label'  => $lbFilterLabel,
            'mode'   => ($lbStart && $lbEnd) ? 'range' : 'month',
        ];

        // Get monthly leaderboard data - filter berdasarkan rumah sakit
        $leaderboard = $this->getMonthlyLeaderboard($isAdmin, $userHospital, $lbStartDate, $lbEndDate);

        // Get monthly form-handling leaderboard
        $formLeaderboard = $this->getFormLeaderboard($isAdmin, $userHospital, $lbStartDate, $lbEndDate);

        // Appointment types definition
        $appointmentTypes = [
            'janji_temu',
            'poli_umum',
            'penyakit_dalam',
            'spesialis_anak',
            'spesialis_bedah',
            'spesialis_mata',
            'spesialis_saraf',
            'spesialis_urologi',
            'spesialis_tht',
            'spesialis_ortopedi',
        ];

        // Get recent forms query
        $recentFormsQuery = MedicalForm::with('processedBy');

        // Get recent appointments query
        $recentAppointmentsQuery = MedicalForm::with('processedBy');

        // Get stats query
        $statsQuery = MedicalForm::query();


        // user role filtering
        $userRole = $user->role->name ?? '';
        $userLevel = $user->role->level ?? 0;

        // Role-based filtering logic
        if ($isAdmin) {
            // Admin: Standard View (All Forms split from Appointments)
            $recentFormsQuery->whereNotIn('form_type', $appointmentTypes);
            $recentAppointmentsQuery->whereIn('form_type', $appointmentTypes);
            // Stats: All included

        } elseif ($userRole === 'trainee') {
            // Trainee: Sees NOTHING (Only Clock In/Out & Leaderboard)
            $recentFormsQuery->whereRaw('1 = 0');
            $recentAppointmentsQuery->whereRaw('1 = 0');
            $statsQuery->whereRaw('1 = 0');

        } elseif ($userRole === 'co_ass') {
            // Co-Ass: 4 form types (including oplas), NO appointments
            $allowedForms = ['surat_kesehatan', 'tes_psikologi', 'surat_psikolog', 'operasi_plastik'];

            $recentFormsQuery->whereIn('form_type', $allowedForms);

            // Co-Ass sees no appointments
            $recentAppointmentsQuery->whereRaw('1 = 0'); // Force empty

            $statsQuery->whereIn('form_type', $allowedForms);

        } elseif (in_array($userRole, ['dokter_umum', 'dokter_spesialis'])) {
            // Doctor: Can see ALL forms that Co-ass can see, PLUS Operasi Plastik AND Appointments
            // Dokter >= Level 3, so they inherit Level 2 (Co-ass) access

            // 1. Recent Forms: surat_kesehatan, tes_psikologi, surat_psikolog, AND operasi_plastik
            $allowedForms = ['surat_kesehatan', 'tes_psikologi', 'surat_psikolog', 'operasi_plastik'];
            $recentFormsQuery->whereIn('form_type', $allowedForms);

            // 2. Appointments: show all appointment types
            $recentAppointmentsQuery->whereIn('form_type', $appointmentTypes);

            // 3. Stats: Include all allowed forms AND Appointments
            $statsAllowed = array_merge($allowedForms, $appointmentTypes);
            $statsQuery->whereIn('form_type', $statsAllowed);

        } elseif ($userLevel >= 5) {
            // Staff Manager and above (level 5+): Can view appointments
            // Forms: Standard (Non-appointments)
            // Appointments: SHOW all appointment types

            $recentFormsQuery->whereNotIn('form_type', $appointmentTypes);
            $recentAppointmentsQuery->whereIn('form_type', $appointmentTypes);
            // Stats: Include all form types (no filter needed for managers)

        } elseif ($userRole === 'perawat') {
            // Perawat: Sees NOTHING (Same as Trainee - Only Clock In/Out & Leaderboard)
            $recentFormsQuery->whereRaw('1 = 0');
            $recentAppointmentsQuery->whereRaw('1 = 0');
            $statsQuery->whereRaw('1 = 0');

        } else {
            // Others: Standard forms, NO Appointments
            $recentFormsQuery->whereNotIn('form_type', $appointmentTypes);
            $recentAppointmentsQuery->whereRaw('1 = 0'); // Force empty
            $statsQuery->whereNotIn('form_type', $appointmentTypes);
        }

        // Apply Hospital Filter (if not admin)
        if (!$isAdmin) {
            $recentFormsQuery->where('hospital', $userHospital);
            $recentAppointmentsQuery->where('hospital', $userHospital);
            $statsQuery->where('hospital', $userHospital);
        }

        // Execute Queries for recent forms (real-time top 5)
        $recentForms = $recentFormsQuery->orderBy('created_at', 'desc')->limit(5)->get();
        $recentAppointments = $recentAppointmentsQuery->orderBy('created_at', 'desc')->limit(5)->get();

        // Cached form stats (3 minutes) to avoid 4 heavy full-table count queries on every staff page load
        $statsHospitalKey = $isAdmin ? 'all' : ($userHospital ?? 'all');
        $statsRoleKey = $userRole ?: 'none';
        $statsCacheKey = "dashboard_form_stats_{$statsHospitalKey}_{$statsRoleKey}_" . today()->toDateString();

        $stats = Cache::remember($statsCacheKey, 180, function () use ($statsQuery) {
            return [
                'pending_forms' => (clone $statsQuery)->pending()->count(),
                'approved_forms' => (clone $statsQuery)->approved()->count(),
                'rejected_forms' => (clone $statsQuery)->rejected()->count(),
                'total_forms_today' => (clone $statsQuery)->whereDate('created_at', today())->count(),
            ];
        });

        // Cached operation stats (5 minutes)
        $opStats = Cache::remember('dashboard_op_stats_' . today()->toDateString(), 300, function () {
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('operation_records')) {
                    return [
                        'total' => \App\Models\OperationRecord::count(),
                        'monthly' => \App\Models\OperationRecord::whereMonth('tanggal_waktu', now()->month)
                                                                ->whereYear('tanggal_waktu', now()->year)->count(),
                        'daily' => \App\Models\OperationRecord::whereDate('tanggal_waktu', today())->count(),
                    ];
                }
            } catch (\Throwable $e) {
                // Table might not exist or error
            }
            return ['total' => 0, 'monthly' => 0, 'daily' => 0];
        });

        // Get user's attendance sessions for today
        // Only include sessions that actually started today (work_date = today)
        $todaySessions = Attendance::getTodaySessions($user->id);

        $activeSession = Attendance::getActiveSession($user->id, today());
        $anyActiveSession = Attendance::getAnyActiveSession($user->id);
        $todayTotalHours = Attendance::getDailyTotalHours($user->id, today());

        // Get attendance heatmap data
        $year = request('year', now()->year);
        $heatmapData = AttendanceHeatmapHelper::generateHeatmapData($user->id, $year);
        $heatmapStats = AttendanceHeatmapHelper::getStatistics($heatmapData);

        // Get weekly and accumulated hours with caching (3 minutes per user)
        $weeklyStatsKey = "user_weekly_stats_{$user->id}_" . now()->format('Y_W');
        $weeklyStats = Cache::remember($weeklyStatsKey, 180, function () use ($user) {
            return AttendanceHelper::getUserWeeklyStats($user->id);
        });

        $totalHoursKey = "user_total_ems_hours_{$user->id}";
        $totalEmsHours = Cache::remember($totalHoursKey, 300, function () use ($user) {
            return AttendanceHelper::getUserTotalHours($user->id);
        });

        // If current user has no attendance data, show demo data or find a user with data
        if ($heatmapData['work_days'] == 0) {
            $userWithData = User::whereHas('attendances')->first();
            if ($userWithData) {
                $heatmapData = AttendanceHeatmapHelper::generateHeatmapData($userWithData->id, $year);
                $heatmapStats = AttendanceHeatmapHelper::getStatistics($heatmapData);
            }
        }

        // Get user operation requirement progress & notes matching staff profile (cached 3 minutes)
        $userOpProfile = Cache::remember("user_op_profile_{$user->id}", 180, function () use ($user) {
            return $this->getUserOperationProfile($user);
        });

        // Get active votings for staff dashboard notification (cached 2 minutes)
        $votingCacheKey = "dashboard_active_votings_" . ($isAdmin ? 'admin' : ($userHospital ?? 'all')) . "_{$user->id}";
        $activeVotings = Cache::remember($votingCacheKey, 120, function () use ($isAdmin, $userHospital, $user) {
            try {
                $votingsQuery = \App\Models\Voting::with(['candidates.user'])
                    ->where('status', 'active');

                if (!$isAdmin && $userHospital) {
                    $votingsQuery->where(function ($q) use ($userHospital) {
                        $q->where('hospital', 'all')
                          ->orWhere('hospital', $userHospital);
                    });
                }

                return $votingsQuery->orderBy('created_at', 'desc')->get()->map(function ($voting) use ($user) {
                    $voting->has_voted = $voting->hasUserVoted($user->id);
                    $voting->voted_candidate_id = $voting->getUserVoteCandidateId($user->id);
                    return $voting;
                });
            } catch (\Throwable $e) {
                return collect();
            }
        });

        return view('staff.dashboard', compact(
            'leaderboard',
            'formLeaderboard',
            'lbFilter',
            'recentForms',
            'recentAppointments',
            'stats',
            'todaySessions',
            'activeSession',
            'anyActiveSession',
            'todayTotalHours',
            'heatmapData',
            'heatmapStats',
            'weeklyStats',
            'totalEmsHours',
            'opStats',
            'userOpProfile',
            'activeVotings'
        ));
    }

    public function forms(Request $request)
    {
        $user = Auth::user();

        // Admin bisa melihat semua, staff biasa hanya melihat rumah sakit mereka
        $isAdmin = $user->isAdmin();
        $userHospital = $isAdmin ? null : $user->getHospital();

        // Ambil parameter filter
        $search = $request->get('search');
        $status = $request->get('status');
        $type = $request->get('type');
        $category = $request->get('category');

        // Appointment types definition
        $appointmentTypes = [
            'janji_temu',
            'poli_umum',
            'penyakit_dalam',
            'spesialis_anak',
            'spesialis_bedah',
            'spesialis_mata',
            'spesialis_saraf',
            'spesialis_urologi',
            'spesialis_tht',
            'spesialis_ortopedi',
        ];

        // Query dasar - admin melihat semua, staff hanya rumah sakit mereka
        $query = MedicalForm::with('processedBy');

        if (!$isAdmin) {
            $query->where('hospital', $userHospital);
        }

        // ROLE-BASED FILTERING (Mirrors DashboardController::index)
        $userRole = $user->role->name ?? '';
        $userLevel = $user->role->level ?? 0;

        if ($isAdmin) {
            // Admin sees all, no filter needed here
        } elseif ($userRole === 'trainee') {
            // Trainee: Sees NOTHING
            $query->whereRaw('1 = 0');
        } elseif ($userRole === 'co_ass') {
            // Co-Ass: Only 3 form types, NO appointments
            $allowedForms = ['surat_kesehatan', 'tes_psikologi', 'surat_psikolog'];
            $query->whereIn('form_type', $allowedForms);

        } elseif (in_array($userRole, ['dokter_umum', 'dokter_spesialis'])) {
            // Doctor: Can see ALL forms that Co-ass can see, PLUS "Operasi Plastik" AND Appointments
            $allowedForms = array_merge(['surat_kesehatan', 'tes_psikologi', 'surat_psikolog', 'operasi_plastik'], $appointmentTypes);
            $query->whereIn('form_type', $allowedForms);

        } elseif ($userLevel >= 5) {
            // Staff Manager and above (level 5+): All forms INCLUDING Appointments
            // No filtering needed - they can see everything

        } elseif ($userRole === 'perawat') {
            // Perawat: Sees NOTHING (Same as Trainee)
            $query->whereRaw('1 = 0');

        } else {
            // Others (Perawat, etc.): Standard forms, NO Appointments
            $query->whereNotIn('form_type', $appointmentTypes);
        }

        // Filter pencarian
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('character_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Filter status
        if ($status && $status !== '') {
            $query->where('status', $status);
        }

        // Filter jenis form
        if ($type && $type !== '') {
            if ($type === 'janji_temu') {
                // Filter untuk semua jenis janji temu
                $query->whereIn('form_type', ['janji_temu', 'poli_umum', 'penyakit_dalam', 'spesialis_anak', 'spesialis_bedah', 'spesialis_mata', 'spesialis_saraf', 'spesialis_urologi', 'spesialis_tht', 'spesialis_ortopedi']);
            } else {
                $query->where('form_type', $type);
            }
        }

        // Filter kategori
        if ($category && $category !== '') {
            if ($category === 'janji_temu') {
                $query->whereIn('form_type', ['janji_temu', 'poli_umum', 'penyakit_dalam', 'spesialis_anak', 'spesialis_bedah', 'spesialis_mata', 'spesialis_saraf', 'spesialis_urologi', 'spesialis_tht', 'spesialis_ortopedi']);
            } elseif ($category === 'konsultasi') {
                $query->whereIn('form_type', ['konsultasi_medis', 'laporan_kecelakaan', 'permintaan_ambulans']);
            } elseif ($category === 'pemeriksaan') {
                $query->whereIn('form_type', ['surat_kesehatan', 'operasi_plastik', 'tes_psikologi', 'surat_psikolog']);
            } elseif ($category === 'karakter_kill') {
                $query->where('form_type', 'pendaftaran_karakter');
            }
        }

        // Ambil data dengan paginasi
        $forms = $query->orderBy('created_at', 'desc')->paginate(20);

        // Hitung statistik secara terpisah untuk efisiensi
        $statsQuery = MedicalForm::query();
        if (!$isAdmin) {
            $statsQuery->where('hospital', $userHospital);
        }

        $stats = [
            'total' => (clone $statsQuery)->count(),
            'pending' => (clone $statsQuery)->where('status', 'pending')->count(),
            'approved' => (clone $statsQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $statsQuery)->where('status', 'rejected')->count(),
            'today' => (clone $statsQuery)->whereDate('created_at', today())->count(),
        ];

        $user = Auth::user()->load('role');

        return view('staff.forms', compact('forms', 'stats', 'user'));
    }

    public function formDetail($id)
    {
        $user = Auth::user()->load('role');

        // Admin bisa melihat semua, staff biasa hanya melihat rumah sakit mereka
        $isAdmin = $user->isAdmin();

        $form = MedicalForm::with('processedBy');

        if (!$isAdmin) {
            $userHospital = $user->getHospital();
            $form->where('hospital', $userHospital);
        }

        $form = $form->findOrFail($id);

        return view('staff.form-detail', compact('form', 'user'));
    }

    public function approveForm(Request $request, $id)
    {
        $user = Auth::user()->load('role');

        // Admin bisa approve semua, staff biasa hanya approve rumah sakit mereka
        $isAdmin = $user->isAdmin();

        $form = MedicalForm::query();

        if (!$isAdmin) {
            $userHospital = $user->getHospital();
            $form->where('hospital', $userHospital);
        }

        $form = $form->findOrFail($id);

        // Validasi level role berdasarkan jenis form
        $userLevel = $user->role->level ?? 0;
        $formType = $form->form_type;

        // Surat kesehatan dan surat psikolog: minimal Co-ass (level 2) ke atas
        if (in_array($formType, ['surat_kesehatan', 'tes_psikologi', 'surat_psikolog'])) {
            if ($userLevel < 2) {
                return back()->with('error', 'Anda tidak memiliki izin untuk menyetujui formulir ini. Minimal level Co-ass (level 2) diperlukan untuk surat kesehatan dan surat psikolog.');
            }
        }

        // Surat keterangan oplas (operasi plastik): minimal Co-ass (level 2) ke atas
        if ($formType === 'operasi_plastik') {
            if ($userLevel < 2) {
                return back()->with('error', 'Anda tidak memiliki izin untuk menyetujui formulir ini. Minimal level Co-ass (level 2) diperlukan untuk surat keterangan operasi plastik.');
            }
        }

        $form->update([
            'status' => 'approved',
            'processed_by' => Auth::id(),
            'processed_at' => now(),
            'notes' => $request->notes
        ]);

        return back()->with('success', 'Formulir berhasil disetujui.');
    }

    public function rejectForm(Request $request, $id)
    {
        $user = Auth::user();

        // Admin bisa reject semua, staff biasa hanya reject rumah sakit mereka
        $isAdmin = $user->isAdmin();

        $form = MedicalForm::query();

        if (!$isAdmin) {
            $userHospital = $user->getHospital();
            $form->where('hospital', $userHospital);
        }

        $form = $form->findOrFail($id);

        $form->update([
            'status' => 'rejected',
            'processed_by' => Auth::id(),
            'processed_at' => now(),
            'notes' => $request->notes
        ]);

        return back()->with('success', 'Formulir berhasil ditolak.');
    }

    public function cancelForm($id)
    {
        $form = tap(MedicalForm::findOrFail($id), function ($form) {
            abort_if($form->status !== 'pending', 403, 'Hanya formulir berstatus pending yang dapat dibatalkan.');
        });

        $form->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);

        return back()->with('success', 'Formulir berhasil dibatalkan.');
    }

    public function undoProcessForm($id)
    {
        $form = MedicalForm::findOrFail($id);

        // Hanya bisa undo jika status bukan pending dan diproses dalam 1 jam terakhir
        if ($form->status === 'pending') {
            return back()->with('error', 'Formulir masih dalam status pending.');
        }

        if (!$form->processed_at || $form->processed_at->diffInMinutes(now()) > 60) {
            return back()->with('error', 'Batas waktu pembatalan (1 jam) telah berakhir.');
        }

        $form->update([
            'status' => 'pending',
            'processed_by' => null,
            'processed_at' => null,
            'notes' => null,
        ]);

        $message = 'Aksi berhasil dibatalkan. Status formulir kembali ke Pending.';

        if (request()->ajax() || request()->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message
            ]);
        }

        return back()->with('success', $message);
    }

    public function approveTestimoni(Request $request, $id)
    {
        $form = MedicalForm::findOrFail($id);

        if (!$form->testimoni) {
            return back()->with('error', 'Formulir ini tidak memiliki testimoni.');
        }

        $form->update([
            'testimoni_approved' => true,
        ]);

        return back()->with('success', 'Testimoni berhasil disetujui dan akan ditampilkan di halaman beranda.');
    }

    public function attendance()
    {
        $user = Auth::user();

        // Get user's attendance history (grouped by date)
        $attendanceHistory = Attendance::where('user_id', $user->id)
            ->orderBy('work_date', 'desc')
            ->orderBy('session_number')
            ->paginate(20);

        // Get today's sessions (only sessions that started today)
        $todaySessions = Attendance::getTodaySessions($user->id);

        $activeSession = Attendance::getActiveSession($user->id, today());
        $anyActiveSession = Attendance::getAnyActiveSession($user->id);
        $todayTotalHours = Attendance::getDailyTotalHours($user->id, today());

        // Get weekly stats
        $weeklyStats = $this->getUserWeeklyStats($user->id);

        return view('staff.attendance', compact('attendanceHistory', 'todaySessions', 'activeSession', 'anyActiveSession', 'todayTotalHours', 'weeklyStats'));
    }

    public function clockIn(Request $request)
    {
        // Manual clock-in has been replaced by the Meeting Request system.
        // Staff must submit a meeting request that gets approved by admin.
        // FiveM automatic duty still works via AttendanceIntegrationService.
        return redirect()->route('staff.meeting-requests.create')
            ->with('info', 'Fitur clock-in manual telah diganti dengan sistem Pengajuan Meeting. Silakan ajukan meeting request untuk dicatat jam kerja Anda. Duty FiveM tetap berjalan otomatis.');
        $request->validate([
            'session_type' => 'nullable|string|in:work,break,meeting,overtime',
            'notes' => 'nullable|string|max:1000',
            'scheduled_duty_minutes' => 'required|integer|min:1|max:300' // Required: 1 min to 300 minutes (5 hours)
        ], [
            'scheduled_duty_minutes.max' => 'Waktu clock in tidak boleh lebih dari 300 menit (5 jam).',
            'scheduled_duty_minutes.min' => 'Waktu clock in minimal 1 menit.',
            'scheduled_duty_minutes.required' => 'Waktu clock in wajib diisi.',
            'scheduled_duty_minutes.integer' => 'Waktu clock in harus berupa angka.',
        ]);

        // Additional validation: Ensure it's not more than 300 minutes
        $scheduledMinutes = (int) $request->scheduled_duty_minutes;
        if ($scheduledMinutes > 300) {
            return back()->with('error', 'Waktu clock in tidak boleh lebih dari 300 menit (5 jam).')->withInput();
        }

        $user = Auth::user();

        // Blokir clock-in jika user sedang dalam periode cuti yang disetujui
        if (LeaveRequest::isOnLeave($user->id)) {
            return back()->with('error', 'Clock in ditolak: Anda sedang dalam periode cuti yang disetujui. Jam kerja tidak akan dicatat selama cuti berlangsung.');
        }

        // Use database transaction for data consistency
        DB::beginTransaction();

        try {
            // Cek apakah ada sesi aktif dari hari ini atau hari-hari sebelumnya.
            // Sesuai keinginan Anda, sesi harus berjalan terus sampai di-clock out secara manual.
            // Oleh karena itu, pengguna tidak boleh bisa clock in lagi jika masih ada sesi yang aktif.
            $anyActiveSession = Attendance::getAnyActiveSession($user->id);
            if ($anyActiveSession) {
                DB::rollBack();

                // Build informative error message
                $clockInDate = $anyActiveSession->clock_in->format('d/m/Y H:i');
                $workDate = $anyActiveSession->work_date->format('d/m/Y');
                $currentDuration = $anyActiveSession->getFormattedDuration();
                $isCrossDayActive = $anyActiveSession->clock_in->toDateString() !== Carbon::today('Asia/Jakarta')->toDateString();

                $errorMessage = sprintf(
                    'Anda masih memiliki sesi aktif yang belum di-clock out.%s Clock In: %s (Work Date: %s). Durasi saat ini: %s. Silakan clock out terlebih dahulu.',
                    $isCrossDayActive ? ' [CROSS-DAY SESSION!]' : '',
                    $clockInDate,
                    $workDate,
                    $currentDuration
                );

                return back()->with('error', $errorMessage);
            }

            // Get current time once to ensure consistency
            $currentTime = Carbon::now('Asia/Jakarta');
            $currentDate = Carbon::today('Asia/Jakarta');

            // Get next session number for today
            $sessionNumber = Attendance::getNextSessionNumber($user->id, $currentDate);
            $sessionType = $request->session_type ?? 'work';

            // Prepare attendance data
            $attendanceData = [
                'user_id' => $user->id,
                'clock_in' => $currentTime,
                'work_date' => $currentDate,
                'notes' => $request->notes,
                'session_number' => $sessionNumber,
                'session_type' => $sessionType,
                'is_active' => true
            ];

            // Handle scheduled duty minutes (required timer feature)
            $scheduledMinutes = (int) $request->scheduled_duty_minutes;
            $scheduledEndTime = $currentTime->copy()->addMinutes($scheduledMinutes);

            $attendanceData['scheduled_duty_minutes'] = $scheduledMinutes;
            $attendanceData['scheduled_end_time'] = $scheduledEndTime;

            $attendance = Attendance::create($attendanceData);

            // Update user status based on session type
            // If meeting, set status to 'meeting', otherwise set to 'working'
            $userStatus = ($sessionType === 'meeting') ? 'meeting' : 'working';
            $user->update(['status' => $userStatus]);

            DB::commit();

            // Log successful clock in
            \Log::info('Clock in successful', [
                'attendance_id' => $attendance->id,
                'user_id' => $user->id,
                'clock_in' => $attendance->clock_in->toDateTimeString(),
                'work_date' => $attendance->work_date->toDateString(),
                'session_type' => $sessionType,
                'session_number' => $sessionNumber
            ]);

            // Clear user attendance caches so dashboard reflects fresh stats immediately
            Cache::forget("user_weekly_stats_{$user->id}_" . now()->format('Y_W'));
            Cache::forget("user_total_ems_hours_{$user->id}");

            // Build success message with session info
            $message = sprintf(
                'Clock in berhasil pada %s. Sesi #%d (%s) - Work Date: %s',
                $currentTime->format('d/m/Y H:i'),
                $sessionNumber,
                ucfirst($sessionType),
                $currentDate->format('d/m/Y')
            );

            return back()->with('success', $message);

        } catch (\Exception $e) {
            DB::rollBack();

            \Log::error('Clock in failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return back()->with('error', 'Terjadi kesalahan saat clock in. Silakan coba lagi.');
        }
    }

    public function clockOut(Request $request)
    {
        // Validate input
        $request->validate([
            'notes' => 'nullable|string|max:1000'
        ]);

        $user = Auth::user();
        $currentDate = Carbon::today('Asia/Jakarta');

        // First check for active session today
        $attendance = Attendance::getActiveSession($user->id, $currentDate);

        // If no active session today, check for any active session (from previous days)
        if (!$attendance) {
            $attendance = Attendance::getAnyActiveSession($user->id);
        }

        if (!$attendance) {
            return back()->with('error', 'Anda belum melakukan clock in.');
        }

        // Use database transaction for data consistency
        DB::beginTransaction();

        try {
            // Update notes if provided (before closing session)
            if ($request->filled('notes')) {
                $currentNotes = trim($attendance->notes ?? '');
                $newNotes = trim($request->notes);
                $attendance->notes = $currentNotes ? $currentNotes . "\n" . $newNotes : $newNotes;
                $attendance->save();
            }

            // Close the session (this will set clock_out and calculate duration)
            $closeResult = $attendance->closeSession();

            if (!$closeResult) {
                throw new \Exception('Failed to close session');
            }

            // Reset user status to 'offline' when clocking out
            $user->update(['status' => 'offline']);

            DB::commit();

            // Get session info for success message
            $isCrossDay = $attendance->isCrossDay();
            $duration = $attendance->getFormattedDuration();
            $durationHours = $attendance->getDurationInHours();

            // Log successful clock out
            \Log::info('Clock out successful', [
                'attendance_id' => $attendance->id,
                'user_id' => $user->id,
                'clock_in' => $attendance->clock_in->toDateTimeString(),
                'clock_out' => $attendance->clock_out->toDateTimeString(),
                'duration_seconds' => $attendance->session_duration,
                'duration_formatted' => $duration,
                'is_cross_day' => $isCrossDay
            ]);

            // Clear user attendance caches so dashboard reflects fresh stats immediately
            Cache::forget("user_weekly_stats_{$user->id}_" . now()->format('Y_W'));
            Cache::forget("user_total_ems_hours_{$user->id}");

            // Build success message
            $message = sprintf(
                'Clock out berhasil. Durasi kerja: %s (%.2f jam)%s',
                $duration,
                $durationHours,
                $isCrossDay ? ' - Cross-Day Session ✓' : ''
            );

            return back()->with('success', $message);

        } catch (\Exception $e) {
            DB::rollBack();

            \Log::error('Clock out failed', [
                'attendance_id' => $attendance->id ?? null,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return back()->with('error', 'Terjadi kesalahan saat clock out: ' . $e->getMessage());
        }
    }

    public function reports()
    {
        $user = Auth::user();

        // Admin bisa melihat semua, staff biasa hanya melihat rumah sakit mereka
        $isAdmin = $user->isAdmin();
        $userHospital = $isAdmin ? null : $user->getHospital();

        // Get weekly leaderboard data for charts - filter berdasarkan rumah sakit
        $leaderboardData = $this->getWeeklyLeaderboard($isAdmin, $userHospital);

        // Get form statistics
        $formStats = [
            'daily' => MedicalForm::selectRaw('DATE(created_at) as date, COUNT(*) as count')
                ->where('created_at', '>=', now()->subDays(7))
                ->groupBy('date')
                ->orderBy('date')
                ->get(),
            'by_type' => MedicalForm::selectRaw('form_type, COUNT(*) as count')
                ->groupBy('form_type')
                ->get(),
            'by_status' => MedicalForm::selectRaw('status, COUNT(*) as count')
                ->groupBy('status')
                ->get()
        ];

        return view('staff.reports', compact('leaderboardData', 'formStats'));
    }

    private function getMonthlyLeaderboard($isAdmin = false, $userHospital = null, $startOfMonth = null, $endOfMonth = null)
    {
        $startOfMonth = $startOfMonth ?? now()->startOfMonth();
        $endOfMonth   = $endOfMonth   ?? now()->endOfMonth();

        $cacheKey = "dashboard_monthly_lb_" . ($isAdmin ? 'admin' : 'staff') . "_" . ($userHospital ?? 'all') . "_{$startOfMonth->format('Y-m-d')}_{$endOfMonth->format('Y-m-d')}";

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 60 * 5, function () use ($isAdmin, $userHospital, $startOfMonth, $endOfMonth) {
            // Query dasar untuk user yang punya attendance bulan ini
            $usersQuery = User::with(['role'])->whereHas('attendances', function ($query) use ($startOfMonth, $endOfMonth) {
                $query->whereBetween('work_date', [$startOfMonth, $endOfMonth])
                    ->whereIn('session_type', ['work', 'meeting'])
                    ->whereNotNull('session_duration')
                    ->where('session_duration', '>', 0);
            });

        // Filter berdasarkan rumah sakit jika bukan admin
        if (!$isAdmin && $userHospital) {
            if ($userHospital === 'alta') {
                $usersQuery->where(function ($q) {
                    $q->whereRaw('LOWER(name) NOT LIKE ?', ['%rh%'])
                        ->whereRaw('LOWER(name) NOT LIKE ?', ['%roxwood%'])
                        ->whereRaw('LOWER(name) NOT LIKE ?', ['%rh -%'])
                        ->whereRaw('LOWER(name) NOT LIKE ?', ['%rh-%'])
                        ->where(function ($sq) {
                            $sq->whereNull('staff_id')
                                ->orWhere(function ($ssq) {
                                    $ssq->whereRaw('LOWER(staff_id) NOT LIKE ?', ['%rh%'])
                                        ->whereRaw('LOWER(staff_id) NOT LIKE ?', ['%rh -%'])
                                        ->whereRaw('LOWER(staff_id) NOT LIKE ?', ['%rh-%']);
                                });
                        });
                });
            } else {
                $usersQuery->where(function ($q) {
                    $q->whereRaw('LOWER(name) LIKE ?', ['%rh%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%roxwood%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%rh -%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%rh-%'])
                        ->orWhere(function ($sq) {
                            $sq->whereNotNull('staff_id')
                                ->where(function ($ssq) {
                                    $ssq->whereRaw('LOWER(staff_id) LIKE ?', ['%rh%'])
                                        ->orWhereRaw('LOWER(staff_id) LIKE ?', ['%rh -%'])
                                        ->orWhereRaw('LOWER(staff_id) LIKE ?', ['%rh-%']);
                                });
                        });
                });
            }
        }

        $users = $usersQuery
            ->withCount([
                'attendances' => function ($query) use ($startOfMonth, $endOfMonth) {
                    $query->whereBetween('work_date', [$startOfMonth, $endOfMonth])
                        ->whereIn('session_type', ['work', 'meeting'])
                        ->whereNotNull('session_duration')
                        ->where('session_duration', '>', 0);
                }
            ])
            ->withSum([
                'attendances' => function ($query) use ($startOfMonth, $endOfMonth) {
                    $query->whereBetween('work_date', [$startOfMonth, $endOfMonth])
                        ->whereIn('session_type', ['work', 'meeting'])
                        ->whereNotNull('session_duration')
                        ->where('session_duration', '>', 0);
                }
            ], 'session_duration')
            ->orderBy('attendances_sum_session_duration', 'desc')
            ->limit(10)
            ->get();

        // Add unique work days count and total juara 1 count for each user
        foreach ($users as $user) {
            $uniqueWorkDays = Attendance::where('user_id', $user->id)
                ->whereBetween('work_date', [$startOfMonth, $endOfMonth])
                ->whereIn('session_type', ['work', 'meeting'])
                ->whereNotNull('session_duration')
                ->where('session_duration', '>', 0)
                ->distinct('work_date')
                ->count('work_date');

            $user->unique_work_days = $uniqueWorkDays;

            // Get total juara 1 count (with hospital filter if applicable)
            $user->total_juara_1_count = \App\Helpers\AttendanceHelper::getTotalJuara1Count($user->id, $userHospital);
        }

        return $users;
        });
    }

    /**
     * Get monthly form-handling leaderboard.
     * Ranks staff by number of forms processed (approved OR rejected) this month.
     */
    private function getFormLeaderboard($isAdmin = false, $userHospital = null, $startOfMonth = null, $endOfMonth = null)
    {
        $startOfMonth = $startOfMonth ?? now()->startOfMonth();
        $endOfMonth   = $endOfMonth   ?? now()->endOfMonth();

        $cacheKey = "dashboard_form_lb_" . ($isAdmin ? 'admin' : 'staff') . "_" . ($userHospital ?? 'all') . "_{$startOfMonth->format('Y-m-d')}_{$endOfMonth->format('Y-m-d')}";

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 60 * 5, function () use ($isAdmin, $userHospital, $startOfMonth, $endOfMonth) {
            $query = User::with(['role'])
                ->whereHas('processedForms', function ($q) use ($startOfMonth, $endOfMonth) {
                    $q->whereIn('status', ['approved', 'rejected'])
                        ->whereBetween('processed_at', [$startOfMonth, $endOfMonth]);
                })
            ->withCount([
                'processedForms as forms_count' => function ($q) use ($startOfMonth, $endOfMonth) {
                    $q->whereIn('status', ['approved', 'rejected'])
                        ->whereBetween('processed_at', [$startOfMonth, $endOfMonth]);
                },
                'processedForms as approved_count' => function ($q) use ($startOfMonth, $endOfMonth) {
                    $q->where('status', 'approved')
                        ->whereBetween('processed_at', [$startOfMonth, $endOfMonth]);
                },
            ]);

        // Filter berdasarkan rumah sakit jika bukan admin
        if (!$isAdmin && $userHospital) {
            if ($userHospital === 'alta') {
                $query->where(function ($q) {
                    $q->whereRaw('LOWER(name) NOT LIKE ?', ['%rh%'])
                        ->whereRaw('LOWER(name) NOT LIKE ?', ['%roxwood%'])
                        ->whereRaw('LOWER(name) NOT LIKE ?', ['%rh -%'])
                        ->whereRaw('LOWER(name) NOT LIKE ?', ['%rh-%']);
                });
            } else {
                $query->where(function ($q) {
                    $q->whereRaw('LOWER(name) LIKE ?', ['%rh%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%roxwood%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%rh -%'])
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%rh-%']);
                });
            }
        }

        return $query
                ->orderBy('forms_count', 'desc')
                ->limit(10)
                ->get();
        });
    }

    private function getUserWeeklyStats($userId)
    {
        return Attendance::where('user_id', $userId)
            ->whereBetween('work_date', [now()->startOfWeek(), now()->endOfWeek()])
            ->whereIn('session_type', ['work', 'meeting'])
            ->whereNotNull('session_duration')
            ->where('session_duration', '>', 0)
            ->selectRaw('
                COUNT(DISTINCT work_date) as total_days,
                SUM(session_duration) as total_hours,
                AVG(session_duration) as avg_hours_per_day
            ')
            ->first();
    }

    /**
     * Build user operation requirement progress and notes matching staff member profile.
     */
    private function getUserOperationProfile(User $user): array
    {
        try {
            $user->loadMissing(['role', 'subRole', 'medicRole']);

            $userTotalOperations = 0;
            if (\Illuminate\Support\Facades\Schema::hasTable('operation_records')) {
                $userTotalOperations = \App\Models\OperationRecord::where(function ($query) use ($user) {
                    $query->where('created_by', $user->id)
                          ->orWhere('dpjp_id', $user->id)
                          ->orWhereHas('members', fn($q) => $q->where('users.id', $user->id));
                })->count();
            }

            $dpjpMinor = method_exists($user, 'getDpjpMinorOperationCount') ? $user->getDpjpMinorOperationCount() : 0;
            $assistantMinor = method_exists($user, 'getAssistantMinorOperationCount') ? $user->getAssistantMinorOperationCount() : 0;
            $assistantMayor = method_exists($user, 'getAssistantMayorOperationCount') ? $user->getAssistantMayorOperationCount() : 0;
            $dpjpMayor = method_exists($user, 'getDpjpMayorOperationCount') ? $user->getDpjpMayorOperationCount() : 0;
            $hasOpCert = method_exists($user, 'hasCertification') ? $user->hasCertification('operation_cert') : false;

            $currentMedicRole = $user->effective_medic_role;
            if (!$currentMedicRole || !in_array(strtolower($currentMedicRole->name), ['trainee', 'perawat', 'co_ass', 'dokter_umum', 'dokter_spesialis'])) {
                if ($user->role && in_array(strtolower($user->role->name), ['trainee', 'perawat', 'co_ass', 'dokter_umum', 'dokter_spesialis'])) {
                    $currentMedicRole = $user->role;
                } else {
                    $currentMedicRole = \App\Models\StaffRole::where('name', 'trainee')->first();
                }
            }

            $currentMedicLevel = $currentMedicRole?->level ?? 0;
            $currentMedicName = strtolower($currentMedicRole?->name ?? 'trainee');
            $isHighestLevel = ($currentMedicLevel >= 4 || $currentMedicName === 'dokter_spesialis');

            $promotionTargetRole = null;
            $promotionChecklist = [];
            $promotionProgressPercent = 0;
            $promotionAllMet = false;

            if (!$isHighestLevel) {
                $promotionTargetRole = \App\Models\StaffRole::whereIn('name', ['perawat', 'co_ass', 'dokter_umum', 'dokter_spesialis'])
                    ->where('level', '>', $currentMedicLevel)
                    ->orderBy('level', 'asc')
                    ->first();

                if ($promotionTargetRole && method_exists($user, 'buildPromotionChecklist')) {
                    try {
                        $promotionChecklist = $user->buildPromotionChecklist($promotionTargetRole);
                        if (!empty($promotionChecklist)) {
                            $metCount = collect($promotionChecklist)->where('met', true)->count();
                            $totalCount = count($promotionChecklist);
                            $promotionProgressPercent = round(($metCount / $totalCount) * 100);
                            $promotionAllMet = ($metCount === $totalCount);
                        }
                    } catch (\Throwable $e) {
                        $promotionChecklist = [];
                    }
                }
            }

            $opRequirements = [];
            $opTargetTotal = 0;
            $opTargetDone = 0;
            $opMet = false;
            $opSummaryLabel = 'Belum Memenuhi';

            if ($isHighestLevel) {
                $opMet = true;
                $opTargetTotal = max(1, $userTotalOperations);
                $opTargetDone = $userTotalOperations;
                $opPercent = 100;
                $opSummaryLabel = 'Standar Spesialis Terpenuhi';
                $opRequirements = [
                    ['label' => 'Total Rekam Operasi', 'current' => $userTotalOperations, 'target' => max(1, $userTotalOperations), 'met' => true],
                ];
            } elseif ($currentMedicName === 'co_ass' || ($promotionTargetRole && in_array($promotionTargetRole->name, ['dokter_umum', 'dokter']))) {
                // Co-Ass ke Dokter Umum: 5 DPJP Minor & 3 Asisten Mayor
                $opTargetTotal = 8;
                $opTargetDone = min(5, $dpjpMinor) + min(3, $assistantMayor);
                $opPercent = round(($opTargetDone / $opTargetTotal) * 100);
                $opMet = ($dpjpMinor >= 5 && $assistantMayor >= 3);
                $opSummaryLabel = $opMet ? 'Memenuhi Syarat Operasi' : 'Belum Memenuhi Kuota';
                $opRequirements = [
                    ['label' => 'DPJP Minor', 'current' => $dpjpMinor, 'target' => 5, 'met' => $dpjpMinor >= 5],
                    ['label' => 'Asisten Mayor', 'current' => $assistantMayor, 'target' => 3, 'met' => $assistantMayor >= 3],
                    ['label' => 'Sertifikat PND', 'current' => $hasOpCert ? 'Ada' : 'Belum', 'target' => 'Ada', 'met' => $hasOpCert],
                ];
            } elseif ($currentMedicName === 'perawat' || ($promotionTargetRole && in_array($promotionTargetRole->name, ['co_ass', 'coass']))) {
                // Perawat ke Co-Ass: 5 Asisten Minor & 1 Asisten Mayor
                $opTargetTotal = 6;
                $opTargetDone = min(5, $assistantMinor) + min(1, $assistantMayor);
                $opPercent = round(($opTargetDone / $opTargetTotal) * 100);
                $opMet = ($assistantMinor >= 5 && $assistantMayor >= 1);
                $opSummaryLabel = $opMet ? 'Memenuhi Syarat Operasi' : 'Belum Memenuhi Kuota';
                $opRequirements = [
                    ['label' => 'Asisten Minor', 'current' => $assistantMinor, 'target' => 5, 'met' => $assistantMinor >= 5],
                    ['label' => 'Asisten Mayor', 'current' => $assistantMayor, 'target' => 1, 'met' => $assistantMayor >= 1],
                    ['label' => 'Sertifikat PND', 'current' => $hasOpCert ? 'Ada' : 'Belum', 'target' => 'Ada', 'met' => $hasOpCert],
                ];
            } elseif ($currentMedicName === 'dokter_umum') {
                $opTargetTotal = 5;
                $opTargetDone = min(5, $userTotalOperations);
                $opPercent = round(($opTargetDone / $opTargetTotal) * 100);
                $opMet = ($userTotalOperations >= 5);
                $opSummaryLabel = $opMet ? 'Aktif Menangani Operasi' : 'Belum Memenuhi Target';
                $opRequirements = [
                    ['label' => 'Total Tindakan Operasi', 'current' => $userTotalOperations, 'target' => 5, 'met' => $userTotalOperations >= 5],
                ];
            } else {
                // Trainee or Management
                $opTargetTotal = 5;
                $opTargetDone = min(5, $userTotalOperations);
                $opPercent = round(($opTargetDone / $opTargetTotal) * 100);
                $opMet = ($userTotalOperations >= 5);
                $opSummaryLabel = $opMet ? 'Memenuhi Kuota Operasi' : 'Belum Memenuhi Operasi';
                $opRequirements = [
                    ['label' => 'Total Operasi Ditangani', 'current' => $userTotalOperations, 'target' => 5, 'met' => $userTotalOperations >= 5],
                    ['label' => 'Sertifikat PND', 'current' => $hasOpCert ? 'Ada' : 'Belum', 'target' => 'Ada', 'met' => $hasOpCert],
                ];
            }

            $userEvaluations = collect([]);
            if (\Illuminate\Support\Facades\Schema::hasTable('manager_evaluations')) {
                $userEvaluations = \App\Models\ManagerEvaluation::where('manager_id', $user->id)->latest()->get();
            }
            $userEvalAvg = round($userEvaluations->avg('rating') ?? 0, 1);
            $userEvalCount = $userEvaluations->count();
            $latestEvaluation = $userEvaluations->first();

            $latestPromotion = null;
            if (\Illuminate\Support\Facades\Schema::hasTable('promotion_applications')) {
                $latestPromotion = \App\Models\PromotionApplication::where('user_id', $user->id)->latest()->first();
            }

            return [
                'user_name' => $user->name,
                'current_role' => $currentMedicRole?->display_name ?? ($user->role?->display_name ?? 'Staf Medis'),
                'target_role' => $promotionTargetRole?->display_name ?? ($isHighestLevel ? 'Dokter Spesialis' : 'Perawat'),
                'total_ops' => $userTotalOperations,
                'op_target_done' => $opTargetDone,
                'op_target_total' => $opTargetTotal,
                'op_percent' => $opPercent,
                'op_met' => $opMet,
                'op_summary_label' => $opSummaryLabel,
                'op_requirements' => $opRequirements,
                'eval_avg' => $userEvalAvg,
                'eval_count' => $userEvalCount,
                'latest_eval_comment' => $latestEvaluation?->komentar,
                'latest_pnd_notes' => $latestPromotion?->pnd_notes,
                'is_highest_level' => $isHighestLevel,
            ];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('getUserOperationProfile error: ' . $e->getMessage());
            return [
                'user_name' => $user->name,
                'current_role' => $user->role?->display_name ?? 'Staf Medis',
                'target_role' => '-',
                'total_ops' => 0,
                'op_target_done' => 0,
                'op_target_total' => 5,
                'op_percent' => 0,
                'op_met' => false,
                'op_summary_label' => 'Belum Memenuhi Operasi',
                'op_requirements' => [],
                'eval_avg' => 0,
                'eval_count' => 0,
                'latest_eval_comment' => null,
                'latest_pnd_notes' => null,
                'is_highest_level' => false,
            ];
        }
    }

    public function anatomy()
    {
        return view('staff.anatomy', [
            'anatomyUrl' => config('services.anatomy.url') ?: 'https://apotikmedicalcenter.my.id/anatomy/',
        ]);
    }
}
