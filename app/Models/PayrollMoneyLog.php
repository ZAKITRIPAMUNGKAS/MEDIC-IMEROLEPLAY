<?php

namespace App\Models;

use App\Helpers\PayrollHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class PayrollMoneyLog extends Model
{
    use HasFactory;

    public const ACTION_PAID = 'paid';
    public const ACTION_UNDONE = 'undone';

    protected $fillable = [
        'payroll_id',
        'user_id',
        'actor_id',
        'action',
        'amount',
        'period_start',
        'period_end',
        'hospital',
        'notes',
        'occurred_at',
    ];

    protected $casts = [
        'amount' => 'integer',
        'period_start' => 'date',
        'period_end' => 'date',
        'occurred_at' => 'datetime',
    ];

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function scopePaid($query)
    {
        return $query->where('action', self::ACTION_PAID);
    }

    public function scopeUndone($query)
    {
        return $query->where('action', self::ACTION_UNDONE);
    }

    public function getFormattedAmountAttribute(): string
    {
        return PayrollHelper::formatCurrency((int) $this->amount);
    }

    public function getPeriodDescriptionAttribute(): string
    {
        if (!$this->period_start || !$this->period_end) {
            return '-';
        }

        return Carbon::parse($this->period_start)->format('d M Y') . ' - ' . Carbon::parse($this->period_end)->format('d M Y');
    }

    public function getActionLabelAttribute(): string
    {
        return match ($this->action) {
            self::ACTION_PAID => 'Dibayarkan',
            self::ACTION_UNDONE => 'Dibatalkan (Undo)',
            default => ucfirst((string) $this->action),
        };
    }

    /**
     * Record a salary money movement from a Payroll model safely.
     */
    public static function recordFromPayroll(
        Payroll $payroll,
        string $action,
        ?int $actorId = null,
        ?string $notes = null,
        ?Carbon $occurredAt = null
    ): ?self {
        if (!Schema::hasTable('payroll_money_logs')) {
            return null;
        }

        $payroll->loadMissing('user:id,hospital');
        $hospital = strtolower(trim((string) ($payroll->user->hospital ?? 'alta')));
        if (!in_array($hospital, ['alta', 'roxwood'], true)) {
            $hospital = 'alta';
        }

        return self::create([
            'payroll_id' => $payroll->id,
            'user_id' => $payroll->user_id,
            'actor_id' => $actorId ?? $payroll->paid_by ?? auth()->id(),
            'action' => $action,
            'amount' => (int) ($payroll->calculated_salary ?? 0),
            'period_start' => $payroll->period_start,
            'period_end' => $payroll->period_end,
            'hospital' => $hospital,
            'notes' => $notes,
            'occurred_at' => $occurredAt ?? ($action === self::ACTION_PAID && $payroll->paid_at ? Carbon::parse($payroll->paid_at) : now()),
        ]);
    }
}
