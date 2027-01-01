<?php

namespace Tests\Feature;

use App\Models\Payroll;
use App\Models\PayrollMoneyLog;
use App\Models\SalaryFundAllocation;
use App\Models\StaffRole;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryMoneyLogTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $roleName, string $displayName, int $level, string $name, array $permissions = []): User
    {
        $role = StaffRole::firstOrCreate(
            ['name' => $roleName],
            ['display_name' => $displayName, 'level' => $level, 'permissions' => $permissions]
        );

        return User::factory()->create([
            'name' => $name,
            'role_id' => $role->id,
            'hospital' => 'alta',
            'is_active' => true,
        ]);
    }

    public function test_only_administrator_can_access_salary_money_logs(): void
    {
        $admin = $this->createUserWithRole('admin', 'Administrator', 10, 'Super Admin', ['*']);
        $manager = $this->createUserWithRole('manajer', 'Manajer', 6, 'Aurelya', ['manage_payroll']);

        $this->actingAs($manager)
            ->get(route('admin.salary-logs.index'))
            ->assertForbidden();

        $this->actingAs($manager)
            ->post(route('admin.salary-logs.funds.store'), [
                'title' => 'Unauthorized Fund',
                'amount' => 100000,
                'started_at' => '2026-12-28 00:00:00',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.salary-logs.index'))
            ->assertOk()
            ->assertSee('Log Uang Gaji');
    }

    public function test_administrator_tracks_fund_given_on_date_28_across_multiple_salary_periods(): void
    {
        $admin = $this->createUserWithRole('admin', 'Administrator', 10, 'Owner Admin', ['*']);
        $aurelya = $this->createUserWithRole('manajer', 'Manajer', 6, 'Aurelya', ['manage_payroll']);
        $otherManager = $this->createUserWithRole('executive', 'Executive', 7, 'Budi Manager', ['manage_payroll']);
        $staff1 = $this->createUserWithRole('dokter_umum', 'Dokter Umum', 3, 'Dr. Andi');
        $staff2 = $this->createUserWithRole('perawat', 'Perawat', 2, 'Ns. Citra');
        $staff3 = $this->createUserWithRole('perawat', 'Perawat', 2, 'Ns. Doni');

        // 1. Payroll paid BEFORE tanggal 28 (must NOT be included in tanggal 28 fund)
        Payroll::create([
            'user_id' => $staff1->id,
            'period_start' => '2026-12-07',
            'period_end' => '2026-12-13',
            'total_hours' => 10,
            'base_salary' => 50000,
            'calculated_salary' => 50000,
            'status' => 'paid',
            'paid_at' => Carbon::parse('2026-12-25 14:00:00'),
            'paid_by' => $aurelya->id,
        ]);

        // 2. Payroll paid BY AURELYA ON tanggal 28 for period 14-20 Dec (late payout)
        $pPeriodOld = Payroll::create([
            'user_id' => $staff1->id,
            'period_start' => '2026-12-14',
            'period_end' => '2026-12-20',
            'total_hours' => 12,
            'base_salary' => 60000,
            'calculated_salary' => 60000,
            'status' => 'paid',
            'paid_at' => Carbon::parse('2026-12-28 10:30:00'),
            'paid_by' => $aurelya->id,
        ]);

        // 3. Payroll paid BY AURELYA ON tanggal 29 for period 21-27 Dec
        $pPeriodNew = Payroll::create([
            'user_id' => $staff2->id,
            'period_start' => '2026-12-21',
            'period_end' => '2026-12-27',
            'total_hours' => 15,
            'base_salary' => 90000,
            'calculated_salary' => 90000,
            'status' => 'paid',
            'paid_at' => Carbon::parse('2026-12-29 19:15:00'),
            'paid_by' => $aurelya->id,
        ]);

        // 4. Payroll paid BY ANOTHER MANAGER on tanggal 28 (must NOT count in Aurelya's fund)
        Payroll::create([
            'user_id' => $staff3->id,
            'period_start' => '2026-12-21',
            'period_end' => '2026-12-27',
            'total_hours' => 10,
            'base_salary' => 75000,
            'calculated_salary' => 75000,
            'status' => 'paid',
            'paid_at' => Carbon::parse('2026-12-28 16:00:00'),
            'paid_by' => $otherManager->id,
        ]);

        // Sync historical paid payrolls into payroll_money_logs
        $this->actingAs($admin)
            ->post(route('admin.salary-logs.sync'))
            ->assertRedirect(route('admin.salary-logs.index'));

        $this->assertEquals(4, PayrollMoneyLog::count());

        // Administrator records fund given on tanggal 28 to Aurelya ($200,000)
        $response = $this->actingAs($admin)
            ->post(route('admin.salary-logs.funds.store'), [
                'title' => 'Dana Gaji 28 Des - Aurelya',
                'recipient_id' => $aurelya->id,
                'amount' => '200,000',
                'started_at' => '2026-12-28 00:00:00',
                'notes' => 'Uang gaji yang saya kasih pada tanggal 28',
            ]);

        $fund = SalaryFundAllocation::firstOrFail();
        $response->assertRedirect(route('admin.salary-logs.funds.show', $fund));

        $metrics = $fund->computeTrackingMetrics();

        $this->assertEquals(200000, $metrics['allocated_amount']);
        $this->assertEquals(150000, $metrics['total_spent']); // 60k + 90k
        $this->assertEquals(50000, $metrics['remaining']);
        $this->assertEquals(2, $metrics['paid_count']);
        $this->assertFalse($metrics['is_over_budget']);
        $this->assertCount(2, $metrics['period_breakdown']);

        // Verify exact salary periods tracked for tanggal 28 money
        $periods = $metrics['period_breakdown']->keyBy('period_key');
        $this->assertEquals(60000, $periods['2026-12-14|2026-12-20']['total']);
        $this->assertEquals(90000, $periods['2026-12-21|2026-12-27']['total']);

        // Verify detail view renders both periods & staff names
        $this->actingAs($admin)
            ->get(route('admin.salary-logs.funds.show', $fund))
            ->assertOk()
            ->assertSee('Dana Gaji 28 Des - Aurelya')
            ->assertSee('14 Dec 2026 - 20 Dec 2026')
            ->assertSee('21 Dec 2026 - 27 Dec 2026')
            ->assertSee('Dr. Andi')
            ->assertSee('Ns. Citra')
            ->assertDontSee('Ns. Doni');

        // Verify filtering index by date_from=2026-12-28 & actor=Aurelya works
        $this->actingAs($admin)
            ->get(route('admin.salary-logs.index', [
                'date_from' => '2026-12-28',
                'actor_id' => $aurelya->id,
            ]))
            ->assertOk()
            ->assertSee('14 Dec 2026 - 20 Dec 2026')
            ->assertSee('21 Dec 2026 - 27 Dec 2026')
            ->assertSee('$ 150,000');

        // Verify CSV export works
        $csvResponse = $this->actingAs($admin)
            ->get(route('admin.salary-logs.export', ['fund_id' => $fund->id]));
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Dana Gaji 28 Des - Aurelya', $csvContent);
        $this->assertStringContainsString('Dr. Andi', $csvContent);
        $this->assertStringContainsString('Ns. Citra', $csvContent);
        $this->assertStringNotContainsString('Ns. Doni', $csvContent);
    }

    public function test_payroll_mark_paid_bulk_paid_and_undo_automatically_write_money_logs(): void
    {
        $admin = $this->createUserWithRole('admin', 'Administrator', 10, 'Admin Tester', ['*']);
        $staffA = $this->createUserWithRole('perawat', 'Perawat', 2, 'Staf Alpha');
        $staffB = $this->createUserWithRole('perawat', 'Perawat', 2, 'Staf Beta');
        $staffC = $this->createUserWithRole('perawat', 'Perawat', 2, 'Staf Gamma');

        $pA = Payroll::create([
            'user_id' => $staffA->id,
            'period_start' => '2026-12-21',
            'period_end' => '2026-12-27',
            'total_hours' => 8,
            'base_salary' => 40000,
            'calculated_salary' => 40000,
            'status' => 'pending',
        ]);

        $pB = Payroll::create([
            'user_id' => $staffB->id,
            'period_start' => '2026-12-21',
            'period_end' => '2026-12-27',
            'total_hours' => 10,
            'base_salary' => 50000,
            'calculated_salary' => 50000,
            'status' => 'pending',
        ]);

        $pC = Payroll::create([
            'user_id' => $staffC->id,
            'period_start' => '2026-12-14',
            'period_end' => '2026-12-20',
            'total_hours' => 6,
            'base_salary' => 30000,
            'calculated_salary' => 30000,
            'status' => 'pending',
        ]);

        // Single markAsPaid
        $this->actingAs($admin)
            ->post(route('admin.payroll.mark-paid', $pA), ['notes' => 'Transfer cash'])
            ->assertRedirect();

        $this->assertDatabaseHas('payroll_money_logs', [
            'payroll_id' => $pA->id,
            'user_id' => $staffA->id,
            'actor_id' => $admin->id,
            'action' => PayrollMoneyLog::ACTION_PAID,
            'amount' => 40000,
        ]);

        // Bulk markAsPaid
        $this->actingAs($admin)
            ->post(route('admin.payroll.bulk-mark-paid'), [
                'payroll_ids' => [$pB->id, $pC->id],
                'notes' => 'Batch payout',
            ])
            ->assertRedirect();

        $this->assertEquals(3, PayrollMoneyLog::where('action', PayrollMoneyLog::ACTION_PAID)->count());

        // Undo payment on pA
        $this->actingAs($admin)
            ->post(route('admin.payroll.undo', $pA))
            ->assertRedirect();

        $this->assertDatabaseHas('payroll_money_logs', [
            'payroll_id' => $pA->id,
            'actor_id' => $admin->id,
            'action' => PayrollMoneyLog::ACTION_UNDONE,
            'amount' => 40000,
        ]);

        // Fund created before payout should only count active paid payrolls (pB + pC = 80,000), NOT undone pA
        $fund = SalaryFundAllocation::create([
            'title' => 'Dana Hari Ini',
            'allocated_by' => $admin->id,
            'recipient_id' => $admin->id,
            'amount' => 100000,
            'started_at' => now()->subHour(),
            'status' => SalaryFundAllocation::STATUS_ACTIVE,
        ]);

        $metrics = $fund->computeTrackingMetrics();
        $this->assertEquals(80000, $metrics['total_spent']);
        $this->assertEquals(20000, $metrics['remaining']);
        $this->assertEquals(2, $metrics['paid_count']);

        // Show fund page also surfaces the undone record transparently
        $this->actingAs($admin)
            ->get(route('admin.salary-logs.funds.show', $fund))
            ->assertOk()
            ->assertSee('Riwayat Pembatalan Pembayaran (Undo)')
            ->assertSee('Staf Alpha');
    }

    public function test_second_fund_allocation_automatically_bounds_first_allocation_window(): void
    {
        $admin = $this->createUserWithRole('admin', 'Administrator', 10, 'Owner', ['*']);
        $aurelya = $this->createUserWithRole('manajer', 'Manajer', 6, 'Aurelya', ['manage_payroll']);
        $staff = $this->createUserWithRole('perawat', 'Perawat', 2, 'Ns. Rina');

        $fund1 = SalaryFundAllocation::create([
            'title' => 'Dana 28 Des',
            'allocated_by' => $admin->id,
            'recipient_id' => $aurelya->id,
            'amount' => 100000,
            'started_at' => Carbon::parse('2026-12-28 00:00:00'),
            'status' => SalaryFundAllocation::STATUS_ACTIVE,
        ]);

        $fund2 = SalaryFundAllocation::create([
            'title' => 'Dana 04 Jan',
            'allocated_by' => $admin->id,
            'recipient_id' => $aurelya->id,
            'amount' => 100000,
            'started_at' => Carbon::parse('2027-01-04 00:00:00'),
            'status' => SalaryFundAllocation::STATUS_ACTIVE,
        ]);

        Payroll::create([
            'user_id' => $staff->id,
            'period_start' => '2026-12-21',
            'period_end' => '2026-12-27',
            'total_hours' => 8,
            'base_salary' => 45000,
            'calculated_salary' => 45000,
            'status' => 'paid',
            'paid_at' => Carbon::parse('2026-12-29 12:00:00'),
            'paid_by' => $aurelya->id,
        ]);

        Payroll::create([
            'user_id' => $staff->id,
            'period_start' => '2026-12-28',
            'period_end' => '2027-01-03',
            'total_hours' => 10,
            'base_salary' => 55000,
            'calculated_salary' => 55000,
            'status' => 'paid',
            'paid_at' => Carbon::parse('2027-01-05 12:00:00'),
            'paid_by' => $aurelya->id,
        ]);

        $all = SalaryFundAllocation::all();
        $m1 = $fund1->computeTrackingMetrics($all);
        $m2 = $fund2->computeTrackingMetrics($all);

        $this->assertTrue($m1['window']['bounded_by_next']);
        $this->assertEquals(45000, $m1['total_spent']);
        $this->assertEquals(55000, $m2['total_spent']);
    }
}
