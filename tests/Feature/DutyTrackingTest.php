<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DutyTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $role = StaffRole::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Admin', 'level' => 10, 'permissions' => ['*']]
        );

        return User::factory()->create([
            'name'       => 'Admin Duty',
            'role_id'    => $role->id,
            'hospital'   => 'alta',
            'is_active'  => true,
        ]);
    }

    public function test_duty_tracking_monthly_weekly_live_and_export_render_without_500(): void
    {
        $admin = $this->createAdmin();

        $staff = User::factory()->create([
            'name'      => 'Dr. Zoel Lysander',
            'hospital'  => 'alta',
            'is_active' => true,
        ]);

        Attendance::create([
            'user_id'          => $staff->id,
            'work_date'        => '2026-12-05',
            'clock_in'         => '2026-12-05 18:00:00',
            'clock_out'        => '2026-12-05 20:30:00',
            'session_number'   => 1,
            'session_type'     => 'work',
            'is_active'        => false,
            'session_duration' => 9000,
            'source'           => 'fivem',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.duty-tracking.index', ['mode' => 'monthly', 'months' => ['2026-12']]))
            ->assertOk()
            ->assertSee('Dr. Zoel Lysander');

        // Also test scalar months query string (e.g. ?mode=monthly&months=2026-12)
        $this->actingAs($admin)
            ->get(route('admin.duty-tracking.index', ['mode' => 'monthly', 'months' => '2026-12']))
            ->assertOk()
            ->assertSee('Dr. Zoel Lysander');

        $this->actingAs($admin)
            ->get(route('admin.duty-tracking.index', ['mode' => 'weekly', 'weeks' => ['2026-11-30']]))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.duty-tracking.index', ['mode' => 'live']))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.duty-tracking.show', ['user' => $staff->id, 'months' => ['2026-12']]))
            ->assertOk()
            ->assertSee('Dr. Zoel Lysander');

        $this->actingAs($admin)
            ->get(route('admin.duty-tracking.export-weekly', ['weeks' => ['2026-11-30']]))
            ->assertOk();
    }
}
