<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('salary_fund_allocations')) {
            Schema::create('salary_fund_allocations', function (Blueprint $table) {
                $table->id();
                $table->string('title', 150);
                $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('hospital', 30)->nullable(); // alta, roxwood, atau null (semua RS)
                $table->bigInteger('amount')->default(0); // Nominal uang gaji yang diberikan (boleh 0 untuk marker tanggal mulai)
                $table->timestamp('started_at'); // Mulai tanggal & jam uang gaji diberikan/dipakai
                $table->timestamp('ended_at')->nullable(); // Akhir sesi (null = aktif sampai sesi berikutnya / sekarang)
                $table->string('status', 20)->default('active'); // active, closed
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['started_at', 'ended_at']);
                $table->index('recipient_id');
                $table->index('status');
            });
        }

        if (!Schema::hasTable('payroll_money_logs')) {
            Schema::create('payroll_money_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payroll_id')->nullable()->constrained('payrolls')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // Staf penerima gaji
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); // Admin/Manajer yang membayar/membatalkan
                $table->string('action', 20); // paid, undone
                $table->bigInteger('amount')->default(0);
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->string('hospital', 30)->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('occurred_at');
                $table->timestamps();

                $table->index('occurred_at');
                $table->index('action');
                $table->index('actor_id');
                $table->index(['period_start', 'period_end']);
                $table->index('payroll_id');
            });
        }

        // Backfill data historis dari payroll yang sudah berstatus paid agar log langsung terisi
        if (Schema::hasTable('payrolls') && Schema::hasTable('payroll_money_logs')) {
            $alreadyHasLogs = DB::table('payroll_money_logs')->exists();
            if (!$alreadyHasLogs) {
                $now = now();
                DB::table('payrolls')
                    ->leftJoin('users', 'payrolls.user_id', '=', 'users.id')
                    ->where('payrolls.status', 'paid')
                    ->whereNotNull('payrolls.paid_at')
                    ->select([
                        'payrolls.id as payroll_id',
                        'payrolls.user_id',
                        'payrolls.paid_by',
                        'payrolls.calculated_salary',
                        'payrolls.period_start',
                        'payrolls.period_end',
                        'payrolls.notes',
                        'payrolls.paid_at',
                        'users.hospital',
                    ])
                    ->orderBy('payrolls.id')
                    ->chunk(200, function ($rows) use ($now) {
                        $inserts = [];
                        foreach ($rows as $row) {
                            $hospital = strtolower(trim((string) ($row->hospital ?? 'alta')));
                            if (!in_array($hospital, ['alta', 'roxwood'], true)) {
                                $hospital = 'alta';
                            }

                            $inserts[] = [
                                'payroll_id' => $row->payroll_id,
                                'user_id' => $row->user_id,
                                'actor_id' => $row->paid_by,
                                'action' => 'paid',
                                'amount' => (int) ($row->calculated_salary ?? 0),
                                'period_start' => $row->period_start,
                                'period_end' => $row->period_end,
                                'hospital' => $hospital,
                                'notes' => $row->notes,
                                'occurred_at' => $row->paid_at,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }

                        if (!empty($inserts)) {
                            DB::table('payroll_money_logs')->insert($inserts);
                        }
                    });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payroll_money_logs');
        Schema::dropIfExists('salary_fund_allocations');
    }
};
