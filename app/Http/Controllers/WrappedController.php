<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\MedicalForm;
use App\Models\Payroll;
use App\Models\UserWrappedView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class WrappedController extends Controller
{
    /**
     * Show the wrapped statistics for the authenticated user
     */
    public function show(Request $request, $year = null)
    {
        $user = auth()->user();
        $year = (int) ($year ?? now()->year);

        [$startDate, $endDate, $isRollingYear] = $this->resolveDateRange($year);

        $cacheKey = "wrapped_v2_{$user->id}_{$year}_" . now()->toDateString();
        if ($request->boolean('refresh')) {
            Cache::forget($cacheKey);
        }

        // Cache wrapped statistics for 1 hour (auto-refreshes daily for rolling 1-year window)
        $stats = Cache::remember($cacheKey, 3600, function () use ($user, $startDate, $endDate, $isRollingYear, $year) {
            return $this->calculateStatistics($user, $startDate, $endDate, $isRollingYear, $year);
        });

        // Mark current Wrapped edition as viewed immediately on open so auto-redirect
        // from Dashboard/Login only happens once (users can still reopen via the Wrapped button)
        try {
            UserWrappedView::recordView($user->id, $year);
            session(["wrapped_{$year}_v2_viewed" => true]);
        } catch (\Throwable $e) {
            // Non-blocking if table isn't migrated in an isolated environment
        }

        // Get a random inspirational quote (not cached, changes each view)
        $quote = $this->getRandomQuote();

        return view('wrapped.index', [
            'stats' => $stats,
            'year' => $year,
            'user' => $user,
            'quote' => $quote,
        ]);
    }

    /**
     * Resolve the 1-year date range:
     * - For current/future year: full 12 months rolling back from today
     * - For explicit past year: full calendar year Jan 1 - Dec 31
     */
    private function resolveDateRange(int $year): array
    {
        $now = now();

        if ($year >= $now->year) {
            $endDate = $now->copy()->endOfDay();
            $startDate = $now->copy()->subYear()->startOfDay();
            return [$startDate, $endDate, true];
        }

        $startDate = Carbon::create($year, 1, 1, 0, 0, 0)->startOfDay();
        $endDate = Carbon::create($year, 12, 31, 23, 59, 59)->endOfDay();
        return [$startDate, $endDate, false];
    }

    /**
     * Calculate all statistics for the user across the full 1-year window
     */
    private function calculateStatistics($user, Carbon $startDate, Carbon $endDate, bool $isRollingYear, int $year)
    {
        $startDateStr = $startDate->toDateString();
        $endDateStr = $endDate->toDateString();

        // 1. Fetch all valid attendance rows in the 1-year window in a single DB-agnostic query
        $attendances = Attendance::where('user_id', $user->id)
            ->whereBetween('work_date', [$startDateStr, $endDateStr])
            ->valid()
            ->get(['work_date', 'clock_in', 'session_duration']);

        $totalSeconds = 0;
        $uniqueDates = [];
        $monthTotals = []; // 'Y-m' => seconds
        $dayCounts = [];   // 1 (Sunday) .. 7 (Saturday) => count
        $hourCounts = [];  // 0 .. 23 => count

        foreach ($attendances as $att) {
            $duration = max(0, (int) ($att->session_duration ?? 0));
            $totalSeconds += $duration;

            if ($att->work_date) {
                $workDate = $att->work_date instanceof Carbon
                    ? $att->work_date
                    : Carbon::parse($att->work_date);

                $dateKey = $workDate->toDateString();
                $uniqueDates[$dateKey] = true;

                $monthKey = $workDate->format('Y-m');
                $monthTotals[$monthKey] = ($monthTotals[$monthKey] ?? 0) + $duration;

                // Match MySQL DAYOFWEEK (1 = Sunday, 2 = Monday, ..., 7 = Saturday)
                $dayOfWeek = $workDate->dayOfWeek + 1;
                $dayCounts[$dayOfWeek] = ($dayCounts[$dayOfWeek] ?? 0) + 1;
            }

            if ($att->clock_in) {
                $clockIn = $att->clock_in instanceof Carbon
                    ? $att->clock_in
                    : Carbon::parse($att->clock_in);
                $hour = (int) $clockIn->hour;
                $hourCounts[$hour] = ($hourCounts[$hour] ?? 0) + 1;
            }
        }

        $totalHours = round($totalSeconds / 3600, 1);
        $totalSessions = $attendances->count();
        $totalDaysWorked = count($uniqueDates);
        $averageHoursPerDay = $totalDaysWorked > 0 ? round($totalHours / $totalDaysWorked, 1) : 0;

        // 2. Busiest Month & 12-Month Breakdown
        $busiestMonth = null;
        if (!empty($monthTotals)) {
            arsort($monthTotals);
            $topMonthKey = array_key_first($monthTotals);
            $topSeconds = $monthTotals[$topMonthKey];
            $topCarbon = Carbon::createFromFormat('Y-m', $topMonthKey)->startOfMonth();

            $busiestMonth = [
                'key' => $topMonthKey,
                'month' => (int) $topCarbon->month,
                'year' => (int) $topCarbon->year,
                'name' => $this->getMonthName((int) $topCarbon->month) . ' ' . $topCarbon->year,
                'short_name' => $this->getMonthName((int) $topCarbon->month),
                'hours' => round($topSeconds / 3600, 1),
            ];
        }

        // Build ordered 12-month timeline for chart
        $monthlyBreakdown = [];
        $cursor = $endDate->copy()->startOfMonth()->subMonths(11);
        $maxMonthHours = 0;
        for ($i = 0; $i < 12; $i++) {
            $mKey = $cursor->format('Y-m');
            $hrs = round(($monthTotals[$mKey] ?? 0) / 3600, 1);
            if ($hrs > $maxMonthHours) {
                $maxMonthHours = $hrs;
            }
            $monthlyBreakdown[] = [
                'key' => $mKey,
                'label' => $this->getMonthShortName((int) $cursor->month),
                'full_label' => $this->getMonthShortName((int) $cursor->month) . ' ' . $cursor->format('y'),
                'hours' => $hrs,
                'is_peak' => $busiestMonth && $busiestMonth['key'] === $mKey && $hrs > 0,
            ];
            $cursor->addMonth();
        }
        foreach ($monthlyBreakdown as &$mItem) {
            $mItem['percent'] = $maxMonthHours > 0
                ? max($mItem['hours'] > 0 ? 10 : 4, (int) round(($mItem['hours'] / $maxMonthHours) * 100))
                : 4;
        }
        unset($mItem);

        // 3. Most Active Day of Week
        $mostActiveDay = null;
        if (!empty($dayCounts)) {
            arsort($dayCounts);
            $topDay = (int) array_key_first($dayCounts);
            $mostActiveDay = [
                'day' => $topDay,
                'name' => $this->getDayName($topDay),
                'count' => $dayCounts[$topDay],
            ];
        }

        // 4. Most Active Hour of Day
        $mostActiveHour = null;
        if (!empty($hourCounts)) {
            arsort($hourCounts);
            $topHour = (int) array_key_first($hourCounts);
            $mostActiveHour = [
                'hour' => $topHour,
                'formatted' => sprintf('%02d:00', $topHour),
                'count' => $hourCounts[$topHour],
            ];
        }

        // 5. Total Patients Processed in the 1-year window
        $totalPatients = MedicalForm::where('processed_by', $user->id)
            ->whereNotNull('processed_at')
            ->whereBetween('processed_at', [$startDate, $endDate])
            ->count();

        // 6. Total Salary Earned in the 1-year window
        $totalSalary = Payroll::where('user_id', $user->id)
            ->where('status', 'paid')
            ->whereBetween('period_start', [$startDateStr, $endDateStr])
            ->sum('calculated_salary');

        // 7. Calculate Badge/Title
        $badge = $this->calculateBadge($totalHours, $totalPatients, $mostActiveDay, $mostActiveHour);

        // 8. Most Common Form Type in the 1-year window
        $mostCommonFormType = MedicalForm::where('processed_by', $user->id)
            ->whereNotNull('processed_at')
            ->whereBetween('processed_at', [$startDate, $endDate])
            ->selectRaw('form_type, COUNT(*) as count')
            ->groupBy('form_type')
            ->orderByDesc('count')
            ->first();

        $periodLabel = $this->getMonthShortName((int) $startDate->month) . ' ' . $startDate->year
            . ' – '
            . $this->getMonthShortName((int) $endDate->month) . ' ' . $endDate->year;

        return [
            'period_start' => $startDateStr,
            'period_end' => $endDateStr,
            'period_label' => $periodLabel,
            'period_badge' => $isRollingYear ? '12 Bulan Terakhir' : "Tahun {$year}",
            'is_rolling_year' => $isRollingYear,
            'total_hours' => $totalHours,
            'total_patients' => $totalPatients,
            'total_salary' => $totalSalary,
            'busiest_month' => $busiestMonth,
            'monthly_breakdown' => $monthlyBreakdown,
            'most_active_day' => $mostActiveDay,
            'most_active_hour' => $mostActiveHour,
            'total_sessions' => $totalSessions,
            'total_days_worked' => $totalDaysWorked,
            'average_hours_per_day' => $averageHoursPerDay,
            'badge' => $badge,
            'most_common_form_type' => $mostCommonFormType ? [
                'type' => $mostCommonFormType->form_type,
                'count' => $mostCommonFormType->count,
                'formatted' => ucwords(str_replace('_', ' ', $mostCommonFormType->form_type))
            ] : null,
        ];
    }

    /**
     * Indonesian full month name
     */
    private function getMonthName(int $month): string
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return $months[$month] ?? 'Unknown';
    }

    /**
     * Indonesian short month name
     */
    private function getMonthShortName(int $month): string
    {
        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        return $months[$month] ?? 'N/A';
    }

    /**
     * Calculate user badge/title based on achievements
     */
    private function calculateBadge($totalHours, $totalPatients, $mostActiveDay, $mostActiveHour)
    {
        $badges = [];

        // Badge based on working hours
        if ($totalHours >= 1000) {
            $badges[] = [
                'title' => 'The Iron Doctor',
                'description' => 'Lebih dari 1000 jam dedikasi!',
                'icon' => '🏆',
                'color' => 'from-yellow-500 to-orange-500'
            ];
        } elseif ($totalHours >= 500) {
            $badges[] = [
                'title' => 'The Night Owl',
                'description' => '500+ jam kerja keras!',
                'icon' => '🦉',
                'color' => 'from-indigo-500 to-purple-500'
            ];
        } elseif ($totalHours >= 100) {
            $badges[] = [
                'title' => 'The Dedicated',
                'description' => 'Komitmen yang luar biasa!',
                'icon' => '💪',
                'color' => 'from-blue-500 to-cyan-500'
            ];
        } else {
            $badges[] = [
                'title' => 'The Newcomer',
                'description' => 'Awal yang baik!',
                'icon' => '🌟',
                'color' => 'from-green-500 to-teal-500'
            ];
        }

        // Badge based on patients
        if ($totalPatients >= 500) {
            $badges[] = [
                'title' => 'Life Saver',
                'description' => '500+ pasien terbantu!',
                'icon' => '❤️',
                'color' => 'from-red-500 to-pink-500'
            ];
        } elseif ($totalPatients >= 200) {
            $badges[] = [
                'title' => 'Medical Hero',
                'description' => 'Pahlawan medis sejati!',
                'icon' => '🦸',
                'color' => 'from-purple-500 to-pink-500'
            ];
        } elseif ($totalPatients >= 50) {
            $badges[] = [
                'title' => 'The Healer',
                'description' => 'Tangan penyembuh!',
                'icon' => '✨',
                'color' => 'from-cyan-500 to-blue-500'
            ];
        }

        // Special badges based on behavior
        if ($mostActiveDay && $mostActiveDay['day'] == 2) { // Monday
            $badges[] = [
                'title' => 'Monday Warrior',
                'description' => 'Penakluk Senin!',
                'icon' => '⚔️',
                'color' => 'from-gray-700 to-gray-900'
            ];
        }

        if ($mostActiveDay && ($mostActiveDay['day'] == 1 || $mostActiveDay['day'] == 7)) { // Weekend
            $badges[] = [
                'title' => 'Weekend Warrior',
                'description' => 'Dedikasi tanpa henti!',
                'icon' => '🎯',
                'color' => 'from-orange-500 to-red-500'
            ];
        }

        if ($mostActiveHour && $mostActiveHour['hour'] >= 2 && $mostActiveHour['hour'] <= 6) {
            $badges[] = [
                'title' => 'The Night Shift',
                'description' => 'Penjaga malam!',
                'icon' => '🌙',
                'color' => 'from-slate-700 to-indigo-900'
            ];
        }

        if ($mostActiveHour && $mostActiveHour['hour'] >= 5 && $mostActiveHour['hour'] <= 7) {
            $badges[] = [
                'title' => 'Early Bird',
                'description' => 'Pagi adalah kekuatanmu!',
                'icon' => '🌅',
                'color' => 'from-amber-500 to-orange-500'
            ];
        }

        // Return primary badge (first/most prestigious) and all badges
        return [
            'primary' => $badges[0] ?? [
                'title' => 'The Medical Professional',
                'description' => 'Selalu siap melayani!',
                'icon' => '👨‍⚕️',
                'color' => 'from-blue-500 to-indigo-500'
            ],
            'all' => $badges
        ];
    }

    /**
     * Get a random inspirational quote for the outro slide
     */
    private function getRandomQuote()
    {
        $quotes = [
            [
                'text' => 'Datang shift dengan doa, pulang dengan cerita. 📖',
                'author' => null
            ],
            [
                'text' => 'Nggak semua hari happy, tapi kamu tetap hadir. That matters. 🤍',
                'author' => null
            ],
            [
                'text' => 'Kamu itu bukti kalau kebaikan masih jalan meski dunia ribet. 🌍',
                'author' => null
            ],
            [
                'text' => 'Tahun ini kamu bukan cuma kerja, tapi literally ngasih harapan. Big W! 🏆',
                'author' => null
            ],
            [
                'text' => 'Terima kasih sudah jadi manusia baik di dunia yang capek. 🌱',
                'author' => null
            ],
            [
                'text' => 'Tahun ini kamu literally ngebantu banyak orang. That\'s a flex, bestie! 💪',
                'author' => null
            ],
            [
                'text' => 'POV: Kamu adalah alasan kenapa orang masih percaya sama tenaga medis. No cap! 🔥',
                'author' => null
            ],
            [
                'text' => 'Siapa bilang pahlawan cuma ada di film Marvel? Kamu literally one of them! 🦸',
                'author' => null
            ],
            [
                'text' => 'Main character energy banget sih tahun ini. Keep slaying! ✨',
                'author' => null
            ],
            [
                'text' => 'Kalau burnout punya trophy, kamu juara bertahan. But you still showed up. Respect! 👑',
                'author' => null
            ],
            [
                'text' => 'They see you healing, they vibing. Kamu emang built different! 💯',
                'author' => null
            ],
            [
                'text' => 'Dedikasi kamu tahun ini? Chef\'s kiss! Pasien happy, kamu legend! 😘👌',
                'author' => null
            ],
            [
                'text' => 'Bukan sekedar kerja, tapi literally save lives. That hits different, fr fr! 💖',
                'author' => null
            ],
            [
                'text' => 'Slay the day, save the lives. Kamu emang go hard or go home! 🚀',
                'author' => null
            ],
        ];

        return $quotes[array_rand($quotes)];
    }

    /**
     * Get day name from MySQL DAYOFWEEK value (1=Sunday, 2=Monday, etc.)
     */
    private function getDayName($dayOfWeek)
    {
        $days = [
            1 => 'Minggu',
            2 => 'Senin',
            3 => 'Selasa',
            4 => 'Rabu',
            5 => 'Kamis',
            6 => 'Jumat',
            7 => 'Sabtu'
        ];

        return $days[$dayOfWeek] ?? 'Unknown';
    }

    /**
     * Dismiss the wrapped modal (mark as viewed via session)
     */
    public function dismiss(Request $request)
    {
        $year = $request->input('year', now()->year);

        // Mark in session
        session(['wrapped_dismissed' => true]);
        session(["wrapped_{$year}_viewed" => true]);

        // Also record to database for analytics
        UserWrappedView::recordView(auth()->id(), $year);

        return response()->json([
            'success' => true,
            'message' => 'Wrapped dismissed successfully'
        ]);
    }

    /**
     * Record wrapped view (for analytics)
     */
    public function recordView(Request $request)
    {
        $year = $request->input('year', now()->year);

        UserWrappedView::recordView(auth()->id(), $year);

        return response()->json([
            'success' => true,
            'message' => 'View recorded'
        ]);
    }
}
