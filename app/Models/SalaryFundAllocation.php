<?php

namespace App\Models;

use App\Helpers\PayrollHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class SalaryFundAllocation extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CLOSED = 'closed';

    public const SOURCE_DANA_GAJI = 'dana_gaji';
    public const SOURCE_UANG_RS = 'uang_rs';

    protected $fillable = [
        'parent_fund_id',
        'title',
        'allocated_by',
        'recipient_id',
        'hospital',
        'fund_source',
        'reimbursement_id',
        'amount',
        'started_at',
        'ended_at',
        'status',
        'notes',
        'recipient_seen_at',
    ];

    protected $casts = [
        'parent_fund_id' => 'integer',
        'amount' => 'integer',
        'reimbursement_id' => 'integer',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'recipient_seen_at' => 'datetime',
    ];

    /**
     * Ensure extended columns exist even if migration hasn't been executed on hosting yet.
     */
    public static function ensureExtendedColumns(): void
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;

        try {
            if (!Schema::hasTable('salary_fund_allocations')) {
                return;
            }

            $needsParent = !Schema::hasColumn('salary_fund_allocations', 'parent_fund_id');
            $needsSource = !Schema::hasColumn('salary_fund_allocations', 'fund_source');
            $needsReimb = !Schema::hasColumn('salary_fund_allocations', 'reimbursement_id');
            $needsSeen = !Schema::hasColumn('salary_fund_allocations', 'recipient_seen_at');

            if ($needsParent || $needsSource || $needsReimb || $needsSeen) {
                Schema::table('salary_fund_allocations', function (Blueprint $table) use ($needsParent, $needsSource, $needsReimb, $needsSeen) {
                    if ($needsParent) {
                        $table->unsignedBigInteger('parent_fund_id')->nullable()->after('id');
                        $table->index('parent_fund_id');
                    }
                    if ($needsSource) {
                        $table->string('fund_source', 30)->default(self::SOURCE_DANA_GAJI)->after('hospital');
                    }
                    if ($needsReimb) {
                        $table->unsignedBigInteger('reimbursement_id')->nullable()->after('fund_source');
                        $table->index('reimbursement_id');
                    }
                    if ($needsSeen) {
                        $table->timestamp('recipient_seen_at')->nullable()->after('notes');
                    }
                });
            }
        } catch (\Throwable $e) {
            // Silently ignore if DB user lacks ALTER privileges
        }
    }

    public function parentFund(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_fund_id');
    }

    public function subAllocations(): HasMany
    {
        return $this->hasMany(self::class, 'parent_fund_id')->orderBy('started_at', 'desc')->orderBy('id', 'desc');
    }

    public function isSubAllocation(): bool
    {
        return $this->parent_fund_id !== null;
    }

    public function allocatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function reimbursement(): BelongsTo
    {
        return $this->belongsTo(SalaryReimbursement::class, 'reimbursement_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isHospitalFund(): bool
    {
        return ($this->fund_source ?? self::SOURCE_DANA_GAJI) === self::SOURCE_UANG_RS;
    }

    public function isUnreadForRecipient(): bool
    {
        return $this->recipient_id !== null && $this->recipient_seen_at === null;
    }

    public function getFundSourceLabelAttribute(): string
    {
        return $this->isHospitalFund() ? 'Reimburse (Uang RS)' : 'Dana Gaji';
    }

    public function getFormattedAmountAttribute(): string
    {
        return PayrollHelper::formatCurrency((int) $this->amount);
    }

    public function getHospitalLabelAttribute(): string
    {
        return match (strtolower((string) $this->hospital)) {
            'alta' => 'Alta Hospital',
            'roxwood' => 'Roxwood Hospital',
            default => 'Semua Rumah Sakit',
        };
    }

    /**
     * Resolve effective tracking end boundary:
     * 1. Explicit ended_at if set.
     * 2. Otherwise, 1 second before the next allocation for the same recipient + hospital scope (if any).
     * 3. Otherwise, current time (ongoing).
     *
     * @return array{end: ?Carbon, is_ongoing: bool, bounded_by_next: bool, label: string}
     */
    public function resolveTrackingWindow(?Collection $allAllocations = null): array
    {
        if ($this->ended_at) {
            return [
                'end' => $this->ended_at->copy(),
                'is_ongoing' => false,
                'bounded_by_next' => false,
                'label' => $this->ended_at->format('d M Y H:i'),
            ];
        }

        $nextAllocation = null;

        if ($allAllocations !== null) {
            $nextAllocation = $allAllocations
                ->filter(function (self $candidate) {
                    return $candidate->id !== $this->id
                        && $candidate->recipient_id === $this->recipient_id
                        && ($candidate->hospital ?: null) === ($this->hospital ?: null)
                        && $candidate->started_at
                        && $this->started_at
                        && $candidate->started_at->gt($this->started_at);
                })
                ->sortBy('started_at')
                ->first();
        } else {
            $nextQuery = self::query()
                ->where('id', '!=', $this->id)
                ->where('started_at', '>', $this->started_at)
                ->orderBy('started_at', 'asc');

            if ($this->recipient_id === null) {
                $nextQuery->whereNull('recipient_id');
            } else {
                $nextQuery->where('recipient_id', $this->recipient_id);
            }

            if (empty($this->hospital)) {
                $nextQuery->whereNull('hospital');
            } else {
                $nextQuery->where('hospital', $this->hospital);
            }

            $nextAllocation = $nextQuery->first();
        }

        if ($nextAllocation && $nextAllocation->started_at) {
            $cutoff = $nextAllocation->started_at->copy()->subSecond();
            return [
                'end' => $cutoff,
                'is_ongoing' => false,
                'bounded_by_next' => true,
                'label' => 's/d ' . $cutoff->format('d M Y H:i') . ' (sebelum sesi berikutnya)',
            ];
        }

        return [
            'end' => null,
            'is_ongoing' => true,
            'bounded_by_next' => false,
            'label' => 'Berjalan s/d Sekarang',
        ];
    }

    /**
     * Build the base query for paid payrolls covered by this fund allocation.
     */
    public function paidPayrollsQuery(?Collection $allAllocations = null): Builder
    {
        $window = $this->resolveTrackingWindow($allAllocations);

        $query = Payroll::query()
            ->where('status', 'paid')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $this->started_at);

        if ($window['end'] !== null) {
            $query->where('paid_at', '<=', $window['end']);
        }

        if ($this->recipient_id) {
            $query->where('paid_by', $this->recipient_id);
        }

        if (!empty($this->hospital)) {
            $hospital = strtolower($this->hospital);
            $query->whereHas('user', function (Builder $sub) use ($hospital) {
                if ($hospital === 'roxwood') {
                    $sub->where('hospital', 'roxwood');
                } elseif ($hospital === 'alta') {
                    $sub->where(function (Builder $q) {
                        $q->where('hospital', 'alta')->orWhereNull('hospital');
                    });
                }
            });
        }

        return $query;
    }

    /**
     * Compute full spending metrics & period breakdown for this fund allocation.
     *
     * @return array<string, mixed>
     */
    public function computeTrackingMetrics(?Collection $allAllocations = null): array
    {
        $window = $this->resolveTrackingWindow($allAllocations);

        $payrolls = $this->paidPayrollsQuery($allAllocations)
            ->with(['user:id,name,hospital,role_id', 'user.role:id,name,display_name', 'paidBy:id,name'])
            ->orderBy('paid_at', 'desc')
            ->get();

        $totalSpent = (int) $payrolls->sum('calculated_salary');
        $paidCount = $payrolls->count();
        $allocatedAmount = (int) $this->amount;
        $remaining = $allocatedAmount > 0 ? ($allocatedAmount - $totalSpent) : 0;
        $usagePercent = $allocatedAmount > 0
            ? min(100, round(($totalSpent / $allocatedAmount) * 100, 1))
            : 0;

        // Group spending by salary period (period_start - period_end)
        // Ini menjawab langsung: "uang yang dikasih tanggal 28 terpakai buat gaji periode tanggal berapa aja?"
        $periodBreakdown = $payrolls
            ->groupBy(function (Payroll $p) {
                $start = $p->period_start ? $p->period_start->format('Y-m-d') : 'unknown';
                $end = $p->period_end ? $p->period_end->format('Y-m-d') : 'unknown';
                return $start . '|' . $end;
            })
            ->map(function (Collection $items, string $key) {
                [$start, $end] = explode('|', $key);
                $label = ($start !== 'unknown' && $end !== 'unknown')
                    ? Carbon::parse($start)->format('d M Y') . ' - ' . Carbon::parse($end)->format('d M Y')
                    : 'Periode Tidak Diketahui';

                return [
                    'period_key' => $key,
                    'period_start' => $start !== 'unknown' ? $start : null,
                    'period_end' => $end !== 'unknown' ? $end : null,
                    'label' => $label,
                    'count' => $items->count(),
                    'total' => (int) $items->sum('calculated_salary'),
                    'payers' => $items->pluck('paidBy.name')->filter()->unique()->values()->all(),
                ];
            })
            ->sortByDesc('period_start')
            ->values();

        // Breakdown by payment date (daily)
        $dailyBreakdown = $payrolls
            ->groupBy(fn (Payroll $p) => $p->paid_at ? $p->paid_at->format('Y-m-d') : 'unknown')
            ->map(function (Collection $items, string $date) {
                return [
                    'date' => $date,
                    'label' => $date !== 'unknown' ? Carbon::parse($date)->format('d M Y') : '-',
                    'count' => $items->count(),
                    'total' => (int) $items->sum('calculated_salary'),
                ];
            })
            ->sortByDesc('date')
            ->values();

        // Breakdown by payer (who distributed the salary)
        $payerBreakdown = $payrolls
            ->groupBy('paid_by')
            ->map(function (Collection $items) {
                $payer = $items->first()?->paidBy;
                return [
                    'payer_id' => $payer?->id,
                    'payer_name' => $payer?->name ?? 'Tidak Diketahui',
                    'count' => $items->count(),
                    'total' => (int) $items->sum('calculated_salary'),
                ];
            })
            ->sortByDesc('total')
            ->values();

        return [
            'window' => $window,
            'payrolls' => $payrolls,
            'allocated_amount' => $allocatedAmount,
            'total_spent' => $totalSpent,
            'paid_count' => $paidCount,
            'remaining' => $remaining,
            'is_over_budget' => $allocatedAmount > 0 && $totalSpent > $allocatedAmount,
            'usage_percent' => $usagePercent,
            'period_breakdown' => $periodBreakdown,
            'daily_breakdown' => $dailyBreakdown,
            'payer_breakdown' => $payerBreakdown,
        ];
    }
}
