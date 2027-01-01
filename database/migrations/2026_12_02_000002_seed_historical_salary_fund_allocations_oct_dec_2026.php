<?php

use App\Models\SalaryFundAllocation;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('salary_fund_allocations')) {
            return;
        }

        SalaryFundAllocation::ensureExtendedColumns();

        $wyda = User::whereRaw('LOWER(TRIM(name)) = ?', ['wyda cantik'])->first()
            ?? User::whereRaw('LOWER(name) LIKE ?', ['%wyda cantik%'])->orderBy('id')->first()
            ?? User::whereRaw('LOWER(name) LIKE ?', ['%wyda%'])->orderBy('id')->first();

        $billy = User::whereRaw('LOWER(TRIM(name)) = ?', ['billy mccartney'])->first()
            ?? User::whereRaw('LOWER(name) LIKE ?', ['%billy mccartney%'])->orderBy('id')->first()
            ?? User::whereRaw('LOWER(name) LIKE ?', ['%billy%'])->orderBy('id')->first();

        $adminId = null;
        try {
            $adminId = User::whereHas('role', fn ($q) => $q->where('name', 'admin'))
                ->orderBy('id')
                ->value('id');
        } catch (\Throwable $e) {
            $adminId = null;
        }
        $adminId = $adminId ?? DB::table('users')->orderBy('id')->value('id');

        $rows = [
            [
                'title' => 'Dana Gaji Periode 5 Okt - 11 Okt 2026 (Wyda)',
                'recipient_id' => $wyda?->id,
                'amount' => 10331399,
                'started_at' => '2026-10-12 00:00:00',
                'ended_at' => '2026-10-18 23:59:59',
                'notes' => 'Rekap historis #18 — Periode gaji 5 Oktober - 11 Oktober 2026 (Pemegang: WYDA)',
            ],
            [
                'title' => 'Dana Gaji Periode 12 Okt - 18 Okt 2026 (Wyda)',
                'recipient_id' => $wyda?->id,
                'amount' => 11762464,
                'started_at' => '2026-10-19 00:00:00',
                'ended_at' => '2026-10-25 23:59:59',
                'notes' => 'Rekap historis #19 — Periode gaji 12 Oktober - 18 Oktober 2026 (Pemegang: WYDA)',
            ],
            [
                'title' => 'Dana Gaji Periode 19 Okt - 25 Okt 2026 (Wyda)',
                'recipient_id' => $wyda?->id,
                'amount' => 10286754,
                'started_at' => '2026-10-26 00:00:00',
                'ended_at' => '2026-11-01 23:59:59',
                'notes' => 'Rekap historis #20 — Periode gaji 19 Oktober - 25 Oktober 2026 (Pemegang: WYDA)',
            ],
            [
                'title' => 'Dana Gaji Periode 26 Okt - 1 Nov 2026 (Wyda)',
                'recipient_id' => $wyda?->id,
                'amount' => 9394118,
                'started_at' => '2026-11-02 00:00:00',
                'ended_at' => '2026-11-08 23:59:59',
                'notes' => 'Rekap historis #21 — Periode gaji 26 Oktober - 1 November 2026 (Pemegang: WYDA)',
            ],
            [
                'title' => 'Dana Gaji Periode 2 Nov - 8 Nov 2026 (Wyda)',
                'recipient_id' => $wyda?->id,
                'amount' => 7849331,
                'started_at' => '2026-11-09 00:00:00',
                'ended_at' => '2026-11-15 23:59:59',
                'notes' => 'Rekap historis #22 — Periode gaji 2 November - 8 November 2026 (Pemegang: WYDA)',
            ],
            [
                'title' => 'Dana Gaji Periode 9 Nov - 15 Nov 2026 (Billy)',
                'recipient_id' => $billy?->id,
                'amount' => 11152441,
                'started_at' => '2026-11-16 00:00:00',
                'ended_at' => '2026-11-22 23:59:59',
                'notes' => 'Rekap historis #23 — Periode gaji 9 November - 15 November 2026 (Pemegang: BILLY)',
            ],
            [
                'title' => 'Dana Gaji Periode 16 Nov - 22 Nov 2026 (Billy)',
                'recipient_id' => $billy?->id,
                'amount' => 9877134,
                'started_at' => '2026-11-23 00:00:00',
                'ended_at' => '2026-11-29 23:59:59',
                'notes' => 'Rekap historis #24 — Periode gaji 16 November - 22 November 2026 (Pemegang: BILLY)',
            ],
            [
                'title' => 'Dana Gaji Periode 23 Nov - 29 Nov 2026 (Billy)',
                'recipient_id' => $billy?->id,
                'amount' => 10084681,
                'started_at' => '2026-11-30 00:00:00',
                'ended_at' => '2026-12-06 23:59:59',
                'notes' => 'Rekap historis #25 — Periode gaji 23 November - 29 November 2026 (Pemegang: BILLY)',
            ],
            [
                'title' => 'Dana Gaji Periode 30 Nov - 6 Des 2026 (Billy)',
                'recipient_id' => $billy?->id,
                'amount' => 10370735,
                'started_at' => '2026-12-07 00:00:00',
                'ended_at' => '2026-12-13 23:59:59',
                'notes' => 'Rekap historis #26 — Periode gaji 30 Nov 2026 - 06 Dec 2026 (Pemegang: BILLY)',
            ],
            [
                'title' => 'Dana Gaji Periode 7 Des - 13 Des 2026 (Billy)',
                'recipient_id' => $billy?->id,
                'amount' => 7917248,
                'started_at' => '2026-12-14 00:00:00',
                'ended_at' => '2026-12-20 23:59:59',
                'notes' => 'Rekap historis #27 — Periode gaji 07 Dec 2026 - 13 Dec 2026 (Pemegang: BILLY)',
            ],
        ];

        $hasFundSource = Schema::hasColumn('salary_fund_allocations', 'fund_source');

        foreach ($rows as $row) {
            $existing = SalaryFundAllocation::where('title', $row['title'])
                ->where('started_at', $row['started_at'])
                ->first();

            if ($existing) {
                if ($row['recipient_id'] && (int) $existing->recipient_id !== (int) $row['recipient_id']) {
                    $existing->update([
                        'recipient_id' => $row['recipient_id'],
                        'recipient_seen_at' => null,
                    ]);
                }
                continue;
            }

            $payload = [
                'title' => $row['title'],
                'allocated_by' => $adminId,
                'recipient_id' => $row['recipient_id'],
                'hospital' => null,
                'amount' => $row['amount'],
                'started_at' => $row['started_at'],
                'ended_at' => $row['ended_at'],
                'status' => SalaryFundAllocation::STATUS_CLOSED,
                'notes' => $row['notes'],
            ];

            if ($hasFundSource) {
                $payload['fund_source'] = SalaryFundAllocation::SOURCE_DANA_GAJI;
            }

            SalaryFundAllocation::create($payload);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('salary_fund_allocations')) {
            return;
        }

        SalaryFundAllocation::where('notes', 'like', 'Rekap historis #%')->delete();
    }
};
