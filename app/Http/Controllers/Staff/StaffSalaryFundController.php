<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\PayrollMoneyLog;
use App\Models\SalaryFundAllocation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class StaffSalaryFundController extends Controller
{
    /**
     * List all salary fund allocations assigned to the authenticated user.
     */
    public function index()
    {
        $user = auth()->user();
        SalaryFundAllocation::ensureExtendedColumns();

        $hasTables = Schema::hasTable('salary_fund_allocations');

        $allAllocations = $hasTables
            ? SalaryFundAllocation::orderBy('started_at', 'desc')->get()
            : collect([]);

        $myAllocations = $hasTables
            ? SalaryFundAllocation::with(['allocatedBy:id,name', 'recipient:id,name', 'reimbursement', 'parentFund:id,title', 'subAllocations'])
                ->where('recipient_id', $user->id)
                ->orderBy('started_at', 'desc')
                ->orderBy('id', 'desc')
                ->get()
            : collect([]);

        $fundCards = $myAllocations->map(function (SalaryFundAllocation $fund) use ($allAllocations) {
            return [
                'fund' => $fund,
                'metrics' => $fund->computeTrackingMetrics($allAllocations),
                'distributed_amount' => (int) $fund->subAllocations->sum('amount'),
                'sub_count' => $fund->subAllocations->count(),
            ];
        });

        return view('staff.salary-funds.index', compact('fundCards', 'hasTables'));
    }

    /**
     * Show detailed breakdown of a salary fund allocation assigned to the user
     * (or a sub-allocation distributed by this user).
     */
    public function show(SalaryFundAllocation $fund)
    {
        $user = auth()->user();
        SalaryFundAllocation::ensureExtendedColumns();

        $fund->load(['parentFund:id,title,recipient_id']);

        $isRecipient = (int) $fund->recipient_id === (int) $user->id;
        $isDistributor = (int) $fund->allocated_by === (int) $user->id
            || ($fund->parentFund && (int) $fund->parentFund->recipient_id === (int) $user->id);

        if (!$isRecipient && !$isDistributor && !$user->isAdmin()) {
            abort(403, 'Anda tidak memiliki akses ke rincian dana gaji ini.');
        }

        // Mark notification as seen when the recipient opens the detail page
        if ($isRecipient && $fund->recipient_seen_at === null) {
            try {
                if (Schema::hasColumn('salary_fund_allocations', 'recipient_seen_at')) {
                    $fund->update(['recipient_seen_at' => now()]);
                }
            } catch (\Throwable $e) {
                // Non-blocking
            }
        }

        $fund->load([
            'allocatedBy:id,name',
            'recipient:id,name,role_id',
            'recipient.role:id,name,display_name',
            'reimbursement',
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
        $remainingInHand = $metrics['allocated_amount'] > 0
            ? ($metrics['allocated_amount'] - $metrics['total_spent'] - $distributedAmount)
            : 0;

        $canDistribute = ($isRecipient || $user->isAdmin()) && $fund->isActive();

        $eligibleRecipients = $canDistribute
            ? User::where('is_active', true)
                ->where('id', '!=', $fund->recipient_id)
                ->orderBy('name')
                ->get(['id', 'name', 'hospital'])
            : collect([]);

        $undoneLogs = Schema::hasTable('payroll_money_logs')
            ? PayrollMoneyLog::with(['user:id,name,hospital', 'actor:id,name'])
                ->where('action', PayrollMoneyLog::ACTION_UNDONE)
                ->where('occurred_at', '>=', $fund->started_at)
                ->when($metrics['window']['end'] !== null, fn (Builder $q) => $q->where('occurred_at', '<=', $metrics['window']['end']))
                ->when($fund->recipient_id, fn (Builder $q) => $q->where('actor_id', $fund->recipient_id))
                ->when(!empty($fund->hospital), fn (Builder $q) => $q->where('hospital', strtolower($fund->hospital)))
                ->orderBy('occurred_at', 'desc')
                ->get()
            : collect([]);

        return view('staff.salary-funds.show', compact(
            'fund',
            'metrics',
            'undoneLogs',
            'subCards',
            'distributedAmount',
            'subTotalSpent',
            'remainingInHand',
            'canDistribute',
            'eligibleRecipients'
        ));
    }

    /**
     * Allow the fund recipient (or Admin) to split/distribute part of their fund to another player.
     */
    public function distribute(Request $request, SalaryFundAllocation $fund)
    {
        $user = auth()->user();
        SalaryFundAllocation::ensureExtendedColumns();

        if ((int) $fund->recipient_id !== (int) $user->id && !$user->isAdmin()) {
            abort(403, 'Hanya pemegang dana ini atau Administrator yang dapat membagikan dana.');
        }

        $rawAmount = preg_replace('/[^\d]/', '', (string) $request->input('amount', '0'));
        $request->merge(['amount' => $rawAmount === '' ? 0 : (int) $rawAmount]);

        $validated = $request->validate([
            'recipient_id' => 'required|exists:users,id|different:' . ($fund->recipient_id ?? 0),
            'amount' => 'required|integer|min:0|max:999999999999',
            'hospital' => 'nullable|in:alta,roxwood',
            'started_at' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ], [
            'recipient_id.required' => 'Pilih player penerima pembagian dana.',
            'amount.integer' => 'Nominal harus berupa angka yang valid.',
        ]);

        $targetUser = User::findOrFail((int) $validated['recipient_id']);
        if ((int) $targetUser->id === (int) $fund->recipient_id) {
            return redirect()->back()->with('error', 'Tidak dapat membagikan dana ke akun pemegang dana yang sama.');
        }

        $startedAt = !empty($validated['started_at'])
            ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $validated['started_at'])
                ? Carbon::parse($validated['started_at'])->startOfDay()
                : Carbon::parse($validated['started_at']))
            : now()->startOfDay();
        $hospital = !empty($validated['hospital']) ? $validated['hospital'] : $fund->hospital;

        $prefix = $fund->isHospitalFund() ? 'Bagi Dana Reimburse (Uang RS)' : 'Bagi Dana Gaji';
        $title = "{$prefix} - {$targetUser->name} (dari {$user->name})";

        $payload = [
            'title' => mb_substr($title, 0, 150),
            'allocated_by' => $user->id,
            'recipient_id' => $targetUser->id,
            'hospital' => $hospital,
            'amount' => (int) $validated['amount'],
            'started_at' => $startedAt,
            'ended_at' => $fund->ended_at,
            'status' => SalaryFundAllocation::STATUS_ACTIVE,
            'notes' => $validated['notes'] ?? "Dibagikan dari sesi: {$fund->title}",
        ];

        if (Schema::hasColumn('salary_fund_allocations', 'parent_fund_id')) {
            $payload['parent_fund_id'] = $fund->id;
        }
        if (Schema::hasColumn('salary_fund_allocations', 'fund_source')) {
            $payload['fund_source'] = $fund->fund_source ?? SalaryFundAllocation::SOURCE_DANA_GAJI;
        }
        if (Schema::hasColumn('salary_fund_allocations', 'reimbursement_id') && $fund->reimbursement_id) {
            $payload['reimbursement_id'] = $fund->reimbursement_id;
        }

        SalaryFundAllocation::create($payload);

        return redirect()
            ->route('staff.salary-funds.show', $fund)
            ->with('success', "Dana berhasil dibagikan ke {$targetUser->name}. Notifikasi & rincian langsung muncul di akun {$targetUser->name} serta tercatat di halaman Administrator.");
    }

    /**
     * Remove a sub-allocation distributed by this holder (or Admin).
     */
    public function destroySub(SalaryFundAllocation $fund, SalaryFundAllocation $subFund)
    {
        $user = auth()->user();
        SalaryFundAllocation::ensureExtendedColumns();

        if ((int) $subFund->parent_fund_id !== (int) $fund->id) {
            abort(404);
        }

        if ((int) $fund->recipient_id !== (int) $user->id && !$user->isAdmin()) {
            abort(403, 'Anda tidak memiliki izin menghapus pembagian dana ini.');
        }

        $targetName = $subFund->recipient?->name ?? 'player';
        $subFund->delete();

        return redirect()
            ->route('staff.salary-funds.show', $fund)
            ->with('success', "Pembagian dana ke {$targetName} berhasil dihapus.");
    }
}
