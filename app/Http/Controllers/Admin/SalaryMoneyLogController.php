<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payroll;
use App\Models\PayrollMoneyLog;
use App\Models\SalaryFundAllocation;
use App\Models\SalaryReimbursement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalaryMoneyLogController extends Controller
{
    /**
     * Main administrator page: Salary Fund Allocations + Salary Money Audit Log.
     */
    public function index(Request $request)
    {
        SalaryFundAllocation::ensureExtendedColumns();
        $hasTables = Schema::hasTable('salary_fund_allocations') && Schema::hasTable('payroll_money_logs');

        // Active fund filter (optional shortcut when admin clicks "Lihat Log Dana Ini")
        $selectedFund = null;
        $selectedFundWindow = null;

        $allAllocations = $hasTables
            ? SalaryFundAllocation::with([
                'allocatedBy:id,name',
                'recipient:id,name,role_id',
                'recipient.role:id,name,display_name',
                'parentFund:id,title',
                'subAllocations.recipient:id,name',
            ])
                ->orderBy('started_at', 'desc')
                ->orderBy('id', 'desc')
                ->get()
            : collect([]);

        if ($request->filled('fund_id') && $hasTables) {
            $selectedFund = $allAllocations->firstWhere('id', (int) $request->input('fund_id'));
            if ($selectedFund) {
                $selectedFundWindow = $selectedFund->resolveTrackingWindow($allAllocations);
            }
        }

        // Compute tracking metrics for every fund allocation card
        $fundCards = $allAllocations->map(function (SalaryFundAllocation $fund) use ($allAllocations) {
            return [
                'fund' => $fund,
                'metrics' => $fund->computeTrackingMetrics($allAllocations),
            ];
        });

        // Resolve filter parameters
        $filters = [
            'fund_id' => $selectedFund?->id,
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'actor_id' => $request->input('actor_id'),
            'hospital' => $request->input('hospital'),
            'period' => $request->input('period'),
            'action' => $request->input('action'),
            'search' => trim((string) $request->input('search', '')),
        ];

        // Resolve effective datetime bounds
        [$startBound, $endBound] = $this->resolveDateBounds($filters, $selectedFund, $selectedFundWindow);

        // Effective actor / hospital when a fund is selected (can still be refined if manually passed)
        $effectiveActorId = $filters['actor_id'] ?: ($selectedFund?->recipient_id ? (string) $selectedFund->recipient_id : null);
        $effectiveHospital = $filters['hospital'] ?: ($selectedFund?->hospital ?: null);

        // 1. Query actual currently-paid payrolls in the filtered window for accurate financial totals & period breakdown
        $paidPayrollsQuery = $this->buildPaidPayrollsQuery(
            $startBound,
            $endBound,
            $effectiveActorId,
            $effectiveHospital,
            $filters['period'],
            $filters['search']
        );

        $paidPayrolls = (clone $paidPayrollsQuery)
            ->with(['user:id,name,hospital,role_id', 'user.role:id,name,display_name', 'paidBy:id,name'])
            ->orderBy('paid_at', 'desc')
            ->get();

        // Period breakdown: answers "Uang yang dikasih mulai tanggal X dipakai buat gaji periode tanggal berapa aja?"
        $periodBreakdown = $this->buildPeriodBreakdown($paidPayrolls);
        $dailyBreakdown = $this->buildDailyBreakdown($paidPayrolls);
        $payerBreakdown = $this->buildPayerBreakdown($paidPayrolls);

        // 2. Query full audit log table (includes both paid & undone events)
        $logs = collect([]);
        $undoneCount = 0;
        $undoneAmount = 0;

        if ($hasTables) {
            $logBaseQuery = $this->buildMoneyLogQuery(
                $startBound,
                $endBound,
                $effectiveActorId,
                $effectiveHospital,
                $filters['period'],
                $filters['action'],
                $filters['search']
            );

            $undoneStats = (clone $logBaseQuery)
                ->where('action', PayrollMoneyLog::ACTION_UNDONE)
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total')
                ->first();

            $undoneCount = (int) ($undoneStats->cnt ?? 0);
            $undoneAmount = (int) ($undoneStats->total ?? 0);

            $logs = (clone $logBaseQuery)
                ->with([
                    'user:id,name,hospital,role_id',
                    'user.role:id,name,display_name',
                    'actor:id,name',
                    'payroll:id,status,period_start,period_end,calculated_salary,paid_at,paid_by',
                ])
                ->orderBy('occurred_at', 'desc')
                ->orderBy('id', 'desc')
                ->paginate(30)
                ->withQueryString();
        }

        $summary = [
            'total_disbursed' => (int) $paidPayrolls->sum('calculated_salary'),
            'paid_count' => $paidPayrolls->count(),
            'unique_staff_count' => $paidPayrolls->pluck('user_id')->unique()->count(),
            'period_count' => $periodBreakdown->count(),
            'undone_count' => $undoneCount,
            'undone_amount' => $undoneAmount,
            'active_funds_count' => $allAllocations->where('status', SalaryFundAllocation::STATUS_ACTIVE)->count(),
            'total_allocated_active' => (int) $allAllocations->where('status', SalaryFundAllocation::STATUS_ACTIVE)->sum('amount'),
        ];

        // Dropdown options: eligible payers (users who have paid payrolls OR managers/admins)
        $payers = $this->getEligiblePayers();
        $availablePeriods = $this->getAvailablePaidPeriods();

        // Check if there are paid payrolls not yet synced into payroll_money_logs
        $unsyncedCount = 0;
        if ($hasTables) {
            $unsyncedCount = Payroll::where('status', 'paid')
                ->whereNotNull('paid_at')
                ->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('payroll_money_logs')
                        ->whereColumn('payroll_money_logs.payroll_id', 'payrolls.id')
                        ->where('payroll_money_logs.action', PayrollMoneyLog::ACTION_PAID);
                })
                ->count();
        }

        return view('admin.salary-logs.index', compact(
            'hasTables',
            'fundCards',
            'selectedFund',
            'selectedFundWindow',
            'filters',
            'summary',
            'periodBreakdown',
            'dailyBreakdown',
            'payerBreakdown',
            'logs',
            'payers',
            'availablePeriods',
            'unsyncedCount'
        ));
    }

    /**
     * Detailed tracking view for a single Salary Fund Allocation.
     */
    public function showFund(SalaryFundAllocation $fund)
    {
        SalaryFundAllocation::ensureExtendedColumns();
        $fund->load([
            'allocatedBy:id,name',
            'recipient:id,name,role_id',
            'recipient.role:id,name,display_name',
            'reimbursement',
            'parentFund:id,title',
            'subAllocations.recipient:id,name,role_id',
            'subAllocations.recipient.role:id,name,display_name',
            'subAllocations.allocatedBy:id,name',
        ]);

        $allAllocations = SalaryFundAllocation::orderBy('started_at', 'desc')->get();
        $metrics = $fund->computeTrackingMetrics($allAllocations);

        $subCards = $fund->subAllocations->map(function (SalaryFundAllocation $sub) use ($allAllocations) {
            return [
                'fund' => $sub,
                'metrics' => $sub->computeTrackingMetrics($allAllocations),
            ];
        });
        $distributedAmount = (int) $fund->subAllocations->sum('amount');
        $subTotalSpent = (int) $subCards->sum(fn ($c) => $c['metrics']['total_spent']);

        // Fetch any undone events in the same window so admin sees reverted payments too
        $undoneLogs = PayrollMoneyLog::with(['user:id,name,hospital', 'actor:id,name'])
            ->where('action', PayrollMoneyLog::ACTION_UNDONE)
            ->where('occurred_at', '>=', $fund->started_at)
            ->when($metrics['window']['end'] !== null, fn (Builder $q) => $q->where('occurred_at', '<=', $metrics['window']['end']))
            ->when($fund->recipient_id, fn (Builder $q) => $q->where('actor_id', $fund->recipient_id))
            ->when(!empty($fund->hospital), fn (Builder $q) => $q->where('hospital', strtolower($fund->hospital)))
            ->orderBy('occurred_at', 'desc')
            ->get();

        $payers = $this->getEligiblePayers();

        return view('admin.salary-logs.show-fund', compact(
            'fund',
            'metrics',
            'undoneLogs',
            'payers',
            'subCards',
            'distributedAmount',
            'subTotalSpent'
        ));
    }

    /**
     * Store a new Salary Fund Allocation (e.g., "Uang gaji dikasih tanggal 28 ke Aurelya").
     */
    public function storeFund(Request $request)
    {
        SalaryFundAllocation::ensureExtendedColumns();

        $request->merge([
            'amount' => $this->parseMoneyInput($request->input('amount')),
        ]);

        $validated = $request->validate([
            'title' => 'nullable|string|max:150',
            'recipient_id' => 'nullable|exists:users,id',
            'hospital' => 'nullable|in:alta,roxwood',
            'fund_source' => 'nullable|in:dana_gaji,uang_rs',
            'amount' => 'required|integer|min:0|max:999999999999',
            'started_at' => 'required|date',
            'ended_at' => 'nullable|date|after_or_equal:started_at',
            'notes' => 'nullable|string|max:2000',
        ], [
            'started_at.required' => 'Tanggal & jam mulai pemberian uang gaji wajib diisi.',
            'ended_at.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
            'amount.integer' => 'Nominal dana harus berupa angka yang valid.',
        ]);

        $startedAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $validated['started_at'])
            ? Carbon::parse($validated['started_at'])->startOfDay()
            : Carbon::parse($validated['started_at']);
        $endedAt = !empty($validated['ended_at'])
            ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $validated['ended_at'])
                ? Carbon::parse($validated['ended_at'])->endOfDay()
                : Carbon::parse($validated['ended_at']))
            : null;
        $fundSource = $validated['fund_source'] ?? SalaryFundAllocation::SOURCE_DANA_GAJI;

        $title = trim((string) ($validated['title'] ?? ''));
        if ($title === '') {
            $recipientName = !empty($validated['recipient_id'])
                ? (User::where('id', $validated['recipient_id'])->value('name') ?? 'Admin')
                : 'Semua Pembayar';
            $prefix = $fundSource === SalaryFundAllocation::SOURCE_UANG_RS ? 'Reimburse Uang RS' : 'Dana Gaji';
            $title = $prefix . ' ' . $startedAt->format('d M Y') . ' - ' . $recipientName;
        }

        $payload = [
            'title' => $title,
            'allocated_by' => auth()->id(),
            'recipient_id' => !empty($validated['recipient_id']) ? (int) $validated['recipient_id'] : null,
            'hospital' => !empty($validated['hospital']) ? $validated['hospital'] : null,
            'amount' => (int) $validated['amount'],
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'status' => $endedAt && $endedAt->isPast() ? SalaryFundAllocation::STATUS_CLOSED : SalaryFundAllocation::STATUS_ACTIVE,
            'notes' => $validated['notes'] ?? null,
        ];

        if (Schema::hasColumn('salary_fund_allocations', 'fund_source')) {
            $payload['fund_source'] = $fundSource;
        }

        $fund = SalaryFundAllocation::create($payload);

        // If funded by Uang RS, automatically record into Salary Reimbursement tracking
        if ($fundSource === SalaryFundAllocation::SOURCE_UANG_RS) {
            $this->syncReimbursementRecord($fund);
        }

        $extras = [];
        if ($fund->recipient_id) {
            $extras[] = 'notifikasi & rincian muncul di akun penerima';
        }
        if ($fundSource === SalaryFundAllocation::SOURCE_UANG_RS) {
            $extras[] = 'otomatis masuk ke daftar Reimburse';
        }
        $extraText = !empty($extras) ? ' (' . implode(', ', $extras) . ').' : '.';

        return redirect()
            ->route('admin.salary-logs.funds.show', $fund)
            ->with('success', "Sesi \"{$fund->title}\" berhasil dicatat{$extraText}");
    }

    /**
     * Update an existing Salary Fund Allocation.
     */
    public function updateFund(Request $request, SalaryFundAllocation $fund)
    {
        SalaryFundAllocation::ensureExtendedColumns();

        $request->merge([
            'amount' => $this->parseMoneyInput($request->input('amount')),
        ]);

        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'recipient_id' => 'nullable|exists:users,id',
            'hospital' => 'nullable|in:alta,roxwood',
            'fund_source' => 'nullable|in:dana_gaji,uang_rs',
            'amount' => 'required|integer|min:0|max:999999999999',
            'started_at' => 'required|date',
            'ended_at' => 'nullable|date|after_or_equal:started_at',
            'notes' => 'nullable|string|max:2000',
        ]);

        $newRecipientId = !empty($validated['recipient_id']) ? (int) $validated['recipient_id'] : null;
        $recipientChanged = $newRecipientId !== $fund->recipient_id;
        $fundSource = $validated['fund_source'] ?? ($fund->fund_source ?? SalaryFundAllocation::SOURCE_DANA_GAJI);

        $startedAt = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $validated['started_at'])
            ? Carbon::parse($validated['started_at'])->startOfDay()
            : Carbon::parse($validated['started_at']);
        $endedAt = !empty($validated['ended_at'])
            ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $validated['ended_at'])
                ? Carbon::parse($validated['ended_at'])->endOfDay()
                : Carbon::parse($validated['ended_at']))
            : null;

        $updatePayload = [
            'title' => trim($validated['title']),
            'recipient_id' => $newRecipientId,
            'hospital' => !empty($validated['hospital']) ? $validated['hospital'] : null,
            'amount' => (int) $validated['amount'],
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'notes' => $validated['notes'] ?? null,
        ];

        if (Schema::hasColumn('salary_fund_allocations', 'fund_source')) {
            $updatePayload['fund_source'] = $fundSource;
        }
        if ($recipientChanged && Schema::hasColumn('salary_fund_allocations', 'recipient_seen_at')) {
            $updatePayload['recipient_seen_at'] = null;
        }

        $fund->update($updatePayload);

        if ($fundSource === SalaryFundAllocation::SOURCE_UANG_RS) {
            $this->syncReimbursementRecord($fund);
        }

        return redirect()
            ->back()
            ->with('success', 'Data sesi dana gaji berhasil diperbarui.');
    }

    /**
     * Sync a Uang RS SalaryFundAllocation into the SalaryReimbursement table.
     */
    private function syncReimbursementRecord(SalaryFundAllocation $fund): void
    {
        try {
            if (!Schema::hasTable('salary_reimbursements')) {
                return;
            }

            $managerId = $fund->recipient_id ?? $fund->allocated_by ?? auth()->id();
            if (!$managerId) {
                return;
            }

            $periodStart = $fund->started_at ? $fund->started_at->toDateString() : now()->toDateString();
            $periodEnd = $fund->ended_at ? $fund->ended_at->toDateString() : $periodStart;
            $notePrefix = '[Reimburse - Uang RS] ' . $fund->title;
            $fullNotes = $fund->notes ? ($notePrefix . ' | ' . $fund->notes) : $notePrefix;

            $reimbursement = $fund->reimbursement_id
                ? SalaryReimbursement::find($fund->reimbursement_id)
                : null;

            if ($reimbursement) {
                $reimbursement->update([
                    'manager_id' => $managerId,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'total_amount' => (int) $fund->amount,
                    'notes' => $fullNotes,
                ]);
            } else {
                $reimbursement = SalaryReimbursement::create([
                    'manager_id' => $managerId,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'total_amount' => (int) $fund->amount,
                    'payroll_count' => 0,
                    'is_reimbursed' => false,
                    'notes' => $fullNotes,
                ]);

                if (Schema::hasColumn('salary_fund_allocations', 'reimbursement_id')) {
                    $fund->update(['reimbursement_id' => $reimbursement->id]);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Failed to sync Uang RS reimbursement record', [
                'fund_id' => $fund->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Close or reopen a Salary Fund Allocation session.
     */
    public function toggleFundStatus(SalaryFundAllocation $fund)
    {
        if ($fund->isActive()) {
            $fund->update([
                'status' => SalaryFundAllocation::STATUS_CLOSED,
                'ended_at' => $fund->ended_at ?? now(),
            ]);
            $msg = "Sesi dana gaji \"{$fund->title}\" ditandai Selesai / Ditutup.";
        } else {
            $fund->update([
                'status' => SalaryFundAllocation::STATUS_ACTIVE,
                'ended_at' => null,
            ]);
            $msg = "Sesi dana gaji \"{$fund->title}\" dibuka kembali untuk pelacakan aktif.";
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Delete a Salary Fund Allocation record (does NOT delete payrolls or audit logs).
     */
    public function destroyFund(SalaryFundAllocation $fund)
    {
        $title = $fund->title;
        $fund->delete();

        return redirect()
            ->route('admin.salary-logs.index')
            ->with('success', "Catatan sesi dana gaji \"{$title}\" berhasil dihapus. Data pembayaran gaji dan log audit tetap aman.");
    }

    /**
     * Sync any paid payrolls missing from payroll_money_logs (idempotent backfill).
     */
    public function syncLogs()
    {
        $missingPayrolls = Payroll::with('user:id,hospital')
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('payroll_money_logs')
                    ->whereColumn('payroll_money_logs.payroll_id', 'payrolls.id')
                    ->where('payroll_money_logs.action', PayrollMoneyLog::ACTION_PAID);
            })
            ->orderBy('paid_at', 'asc')
            ->get();

        $synced = 0;
        foreach ($missingPayrolls as $payroll) {
            PayrollMoneyLog::recordFromPayroll(
                $payroll,
                PayrollMoneyLog::ACTION_PAID,
                $payroll->paid_by,
                $payroll->notes,
                $payroll->paid_at ? Carbon::parse($payroll->paid_at) : now()
            );
            $synced++;
        }

        return redirect()
            ->route('admin.salary-logs.index')
            ->with('success', $synced > 0
                ? "Berhasil menyinkronkan {$synced} riwayat pembayaran gaji ke Log Uang Gaji."
                : 'Semua riwayat pembayaran gaji sudah tersinkronisasi.');
    }

    /**
     * Export filtered salary money logs or a specific fund allocation breakdown to CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $allAllocations = SalaryFundAllocation::orderBy('started_at', 'desc')->get();
        $selectedFund = $request->filled('fund_id')
            ? $allAllocations->firstWhere('id', (int) $request->input('fund_id'))
            : null;
        $selectedFundWindow = $selectedFund ? $selectedFund->resolveTrackingWindow($allAllocations) : null;

        $filters = [
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'actor_id' => $request->input('actor_id'),
            'hospital' => $request->input('hospital'),
            'period' => $request->input('period'),
            'action' => $request->input('action'),
            'search' => trim((string) $request->input('search', '')),
        ];

        [$startBound, $endBound] = $this->resolveDateBounds($filters, $selectedFund, $selectedFundWindow);
        $effectiveActorId = $filters['actor_id'] ?: ($selectedFund?->recipient_id ? (string) $selectedFund->recipient_id : null);
        $effectiveHospital = $filters['hospital'] ?: ($selectedFund?->hospital ?: null);

        $rows = $this->buildMoneyLogQuery(
            $startBound,
            $endBound,
            $effectiveActorId,
            $effectiveHospital,
            $filters['period'],
            $filters['action'],
            $filters['search']
        )
            ->with(['user:id,name,hospital,role_id', 'user.role:id,display_name', 'actor:id,name'])
            ->orderBy('occurred_at', 'desc')
            ->get();

        $filename = 'log-uang-gaji-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($rows, $selectedFund) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for clean Excel opening
            fwrite($out, "\xEF\xBB\xBF");

            if ($selectedFund) {
                fputcsv($out, ['Sesi Dana Gaji', $selectedFund->title]);
                fputcsv($out, ['Nominal Dana Diberikan', $selectedFund->amount]);
                fputcsv($out, ['Mulai Tanggal', $selectedFund->started_at?->format('Y-m-d H:i')]);
                fputcsv($out, []);
            }

            fputcsv($out, [
                'Tanggal & Jam Transaksi',
                'Aksi',
                'Pembayar / Admin',
                'Nama Staf Penerima',
                'Jabatan',
                'Rumah Sakit',
                'Periode Gaji Mulai',
                'Periode Gaji Akhir',
                'Nominal ($)',
                'Catatan',
            ]);

            foreach ($rows as $log) {
                fputcsv($out, [
                    $log->occurred_at ? $log->occurred_at->format('Y-m-d H:i:s') : '-',
                    $log->action_label,
                    $log->actor?->name ?? '-',
                    $log->user?->name ?? 'Staf Terhapus',
                    $log->user?->role?->display_name ?? '-',
                    strtoupper((string) ($log->hospital ?? 'ALTA')),
                    $log->period_start ? $log->period_start->format('Y-m-d') : '-',
                    $log->period_end ? $log->period_end->format('Y-m-d') : '-',
                    $log->action === PayrollMoneyLog::ACTION_UNDONE ? -((int) $log->amount) : (int) $log->amount,
                    $log->notes ?? '',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Resolve effective start and end Carbon boundaries from filter or selected fund.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function resolveDateBounds(array $filters, ?SalaryFundAllocation $selectedFund, ?array $selectedFundWindow): array
    {
        $startBound = null;
        $endBound = null;

        if ($selectedFund) {
            $startBound = $selectedFund->started_at?->copy();
            $endBound = $selectedFundWindow['end'] ?? null;
        }

        if (!empty($filters['date_from'])) {
            try {
                $startBound = Carbon::parse($filters['date_from'])->startOfDay();
            } catch (\Throwable $e) {
                // ignore invalid date input
            }
        }

        if (!empty($filters['date_to'])) {
            try {
                $endBound = Carbon::parse($filters['date_to'])->endOfDay();
            } catch (\Throwable $e) {
                // ignore invalid date input
            }
        }

        return [$startBound, $endBound];
    }

    private function buildPaidPayrollsQuery(
        ?Carbon $startBound,
        ?Carbon $endBound,
        ?string $actorId,
        ?string $hospital,
        ?string $period,
        string $search
    ): Builder {
        $query = Payroll::query()
            ->where('status', 'paid')
            ->whereNotNull('paid_at');

        if ($startBound) {
            $query->where('paid_at', '>=', $startBound);
        }

        if ($endBound) {
            $query->where('paid_at', '<=', $endBound);
        }

        if (!empty($actorId) && is_numeric($actorId)) {
            $query->where('paid_by', (int) $actorId);
        }

        if (!empty($hospital)) {
            $h = strtolower($hospital);
            $query->whereHas('user', function (Builder $sub) use ($h) {
                if ($h === 'roxwood') {
                    $sub->where('hospital', 'roxwood');
                } elseif ($h === 'alta') {
                    $sub->where(function (Builder $q) {
                        $q->where('hospital', 'alta')->orWhereNull('hospital');
                    });
                }
            });
        }

        if (!empty($period) && str_contains($period, '|')) {
            [$pStart, $pEnd] = explode('|', $period, 2);
            $query->whereDate('period_start', $pStart)
                ->whereDate('period_end', $pEnd);
        }

        if ($search !== '') {
            $query->whereHas('user', function (Builder $sub) use ($search) {
                $sub->where('name', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function buildMoneyLogQuery(
        ?Carbon $startBound,
        ?Carbon $endBound,
        ?string $actorId,
        ?string $hospital,
        ?string $period,
        ?string $action,
        string $search
    ): Builder {
        $query = PayrollMoneyLog::query();

        if ($startBound) {
            $query->where('occurred_at', '>=', $startBound);
        }

        if ($endBound) {
            $query->where('occurred_at', '<=', $endBound);
        }

        if (!empty($actorId) && is_numeric($actorId)) {
            $query->where('actor_id', (int) $actorId);
        }

        if (!empty($hospital)) {
            $query->where('hospital', strtolower($hospital));
        }

        if (!empty($period) && str_contains($period, '|')) {
            [$pStart, $pEnd] = explode('|', $period, 2);
            $query->whereDate('period_start', $pStart)
                ->whereDate('period_end', $pEnd);
        }

        if (!empty($action) && in_array($action, [PayrollMoneyLog::ACTION_PAID, PayrollMoneyLog::ACTION_UNDONE], true)) {
            $query->where('action', $action);
        }

        if ($search !== '') {
            $query->whereHas('user', function (Builder $sub) use ($search) {
                $sub->where('name', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function buildPeriodBreakdown(Collection $paidPayrolls): Collection
    {
        $grandTotal = max(1, (int) $paidPayrolls->sum('calculated_salary'));

        return $paidPayrolls
            ->groupBy(function (Payroll $p) {
                $start = $p->period_start ? $p->period_start->format('Y-m-d') : 'unknown';
                $end = $p->period_end ? $p->period_end->format('Y-m-d') : 'unknown';
                return $start . '|' . $end;
            })
            ->map(function (Collection $items, string $key) use ($grandTotal) {
                [$start, $end] = explode('|', $key);
                $label = ($start !== 'unknown' && $end !== 'unknown')
                    ? Carbon::parse($start)->format('d M Y') . ' - ' . Carbon::parse($end)->format('d M Y')
                    : 'Periode Tidak Diketahui';
                $total = (int) $items->sum('calculated_salary');

                return [
                    'period_key' => $key,
                    'period_start' => $start !== 'unknown' ? $start : null,
                    'period_end' => $end !== 'unknown' ? $end : null,
                    'label' => $label,
                    'count' => $items->count(),
                    'total' => $total,
                    'share_percent' => round(($total / $grandTotal) * 100, 1),
                    'payers' => $items->pluck('paidBy.name')->filter()->unique()->values()->all(),
                ];
            })
            ->sortByDesc('period_start')
            ->values();
    }

    private function buildDailyBreakdown(Collection $paidPayrolls): Collection
    {
        return $paidPayrolls
            ->groupBy(fn (Payroll $p) => $p->paid_at ? $p->paid_at->format('Y-m-d') : 'unknown')
            ->map(function (Collection $items, string $date) {
                return [
                    'date' => $date,
                    'label' => $date !== 'unknown' ? Carbon::parse($date)->format('d M Y') : '-',
                    'count' => $items->count(),
                    'total' => (int) $items->sum('calculated_salary'),
                    'periods_count' => $items->map(fn (Payroll $p) => ($p->period_start?->format('Y-m-d') ?? '') . '|' . ($p->period_end?->format('Y-m-d') ?? ''))->unique()->count(),
                ];
            })
            ->sortByDesc('date')
            ->values();
    }

    private function buildPayerBreakdown(Collection $paidPayrolls): Collection
    {
        return $paidPayrolls
            ->groupBy('paid_by')
            ->map(function (Collection $items) {
                $payer = $items->first()?->paidBy;
                return [
                    'payer_id' => $payer?->id,
                    'payer_name' => $payer?->name ?? 'Tidak Diketahui',
                    'count' => $items->count(),
                    'total' => (int) $items->sum('calculated_salary'),
                    'periods' => $items->map(function (Payroll $p) {
                        if (!$p->period_start || !$p->period_end) {
                            return '-';
                        }
                        return $p->period_start->format('d M') . ' - ' . $p->period_end->format('d M');
                    })->unique()->values()->all(),
                ];
            })
            ->sortByDesc('total')
            ->values();
    }

    private function getEligiblePayers(): Collection
    {
        $paidByIds = Payroll::whereNotNull('paid_by')
            ->distinct()
            ->pluck('paid_by')
            ->filter()
            ->toArray();

        $recipientIds = Schema::hasTable('salary_fund_allocations')
            ? SalaryFundAllocation::whereNotNull('recipient_id')->distinct()->pluck('recipient_id')->toArray()
            : [];

        $knownIds = array_unique(array_merge($paidByIds, $recipientIds));

        return User::with('role:id,name,display_name,level')
            ->where(function (Builder $q) use ($knownIds) {
                if (!empty($knownIds)) {
                    $q->whereIn('id', $knownIds);
                }
                $q->orWhereHas('role', function (Builder $r) {
                    $r->where('level', '>=', 5)
                        ->orWhereIn('name', ['admin', 'executive', 'manajer', 'manager', 'staff_manager']);
                });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'role_id', 'hospital']);
    }

    private function getAvailablePaidPeriods(): Collection
    {
        return Payroll::where('status', 'paid')
            ->whereNotNull('period_start')
            ->whereNotNull('period_end')
            ->select('period_start', 'period_end')
            ->distinct()
            ->orderBy('period_start', 'desc')
            ->limit(24)
            ->get()
            ->map(function ($row) {
                $start = Carbon::parse($row->period_start);
                $end = Carbon::parse($row->period_end);
                return [
                    'key' => $start->format('Y-m-d') . '|' . $end->format('Y-m-d'),
                    'label' => $start->format('d M Y') . ' - ' . $end->format('d M Y'),
                ];
            })
            ->unique('key')
            ->values();
    }

    private function parseMoneyInput($raw): int
    {
        if ($raw === null || $raw === '') {
            return 0;
        }
        $digits = preg_replace('/[^0-9]/', '', (string) $raw);
        return $digits === '' ? 0 : (int) $digits;
    }
}
