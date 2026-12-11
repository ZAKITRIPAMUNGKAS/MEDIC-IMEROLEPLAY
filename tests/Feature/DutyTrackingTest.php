<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\MedicalForm;
use App\Models\OperationRecord;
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

    public function test_top_approvers_and_top_operators_follow_selected_period_and_hospital(): void
    {
        $admin = $this->createAdmin();

        $altaUser = User::factory()->create([
            'name'      => 'Dr. Alta Dec',
            'hospital'  => 'alta',
            'is_active' => true,
        ]);

        $altaOldUser = User::factory()->create([
            'name'      => 'Dr. Alta Nov',
            'hospital'  => 'alta',
            'is_active' => true,
        ]);

        $roxwoodUser = User::factory()->create([
            'name'      => 'RH - Chevalier Shadow',
            'hospital'  => 'roxwood',
            'is_active' => true,
        ]);

        // Medical forms (Top Approval Pelayanan Surat)
        MedicalForm::create([
            'character_name' => 'Pasien Alta Dec',
            'citizen_id'     => 'CID001',
            'form_type'      => 'surat_sehat',
            'hospital'       => 'alta',
            'description'    => 'Pemeriksaan surat sehat',
            'form_data'      => [],
            'status'         => 'approved',
            'processed_by'   => $altaUser->id,
            'processed_at'   => '2026-12-03 10:00:00',
        ]);

        MedicalForm::create([
            'character_name' => 'Pasien Alta Nov',
            'citizen_id'     => 'CID002',
            'form_type'      => 'surat_sehat',
            'hospital'       => 'alta',
            'description'    => 'Pemeriksaan surat sehat',
            'form_data'      => [],
            'status'         => 'approved',
            'processed_by'   => $altaOldUser->id,
            'processed_at'   => '2026-11-15 10:00:00',
        ]);

        MedicalForm::create([
            'character_name' => 'Pasien Roxwood Dec',
            'citizen_id'     => 'CID003',
            'form_type'      => 'surat_sehat',
            'hospital'       => 'roxwood',
            'description'    => 'Pemeriksaan surat sehat',
            'form_data'      => [],
            'status'         => 'approved',
            'processed_by'   => $roxwoodUser->id,
            'processed_at'   => '2026-12-03 11:00:00',
        ]);

        // Operation records (Top Poin Rekam Operasi)
        $opAltaDec = OperationRecord::create([
            'tanggal_waktu'    => '2026-12-03 14:00:00',
            'lokasi'           => 'Alta Hospital',
            'jenis_operasi'    => 'Operasi Mayor',
            'hospital'         => 'alta',
            'nama_pasien'      => 'Pasien Op Alta Dec',
            'diagnosa'         => 'Fraktur',
            'tindakan_operasi' => 'ORIF',
            'hasil_operasi'    => 'Berhasil',
            'created_by'       => $altaUser->id,
            'dpjp_id'          => $altaUser->id,
        ]);
        $opAltaDec->members()->attach([$altaUser->id]);

        $opAltaNov = OperationRecord::create([
            'tanggal_waktu'    => '2026-11-15 14:00:00',
            'lokasi'           => 'Alta Hospital',
            'jenis_operasi'    => 'Operasi Mayor',
            'hospital'         => 'alta',
            'nama_pasien'      => 'Pasien Op Alta Nov',
            'diagnosa'         => 'Fraktur',
            'tindakan_operasi' => 'ORIF',
            'hasil_operasi'    => 'Berhasil',
            'created_by'       => $altaOldUser->id,
            'dpjp_id'          => $altaOldUser->id,
        ]);
        $opAltaNov->members()->attach([$altaOldUser->id]);

        $opRoxwoodDec = OperationRecord::create([
            'tanggal_waktu'    => '2026-12-03 15:00:00',
            'lokasi'           => 'Roxwood Hospital',
            'jenis_operasi'    => 'Operasi Mayor',
            'hospital'         => 'roxwood',
            'nama_pasien'      => 'Pasien Op Roxwood Dec',
            'diagnosa'         => 'Luka Tembak',
            'tindakan_operasi' => 'Ekstraksi Peluru',
            'hasil_operasi'    => 'Berhasil',
            'created_by'       => $roxwoodUser->id,
            'dpjp_id'          => $roxwoodUser->id,
        ]);
        $opRoxwoodDec->members()->attach([$roxwoodUser->id]);

        // 1. Monthly 2026-12 + Alta => only Dr. Alta Dec appears
        $altaMonthly = $this->actingAs($admin)
            ->get(route('admin.duty-tracking.index', [
                'mode'     => 'monthly',
                'months'   => ['2026-12'],
                'hospital' => 'alta',
            ]))
            ->assertOk();

        $topApprovers = $altaMonthly->viewData('topApprovers');
        $topOperators = $altaMonthly->viewData('topOperators');

        $this->assertCount(1, $topApprovers);
        $this->assertSame($altaUser->id, $topApprovers->first()->processed_by);
        $this->assertCount(1, $topOperators);
        $this->assertSame($altaUser->id, $topOperators->first()['user']->id);
        $altaMonthly->assertDontSee('RH - Chevalier Shadow');
        $altaMonthly->assertDontSee('Dr. Alta Nov');

        // 2. Monthly 2026-12 + Roxwood => only RH - Chevalier Shadow appears
        $roxwoodMonthly = $this->actingAs($admin)
            ->get(route('admin.duty-tracking.index', [
                'mode'     => 'monthly',
                'months'   => ['2026-12'],
                'hospital' => 'roxwood',
            ]))
            ->assertOk();

        $this->assertCount(1, $roxwoodMonthly->viewData('topApprovers'));
        $this->assertSame($roxwoodUser->id, $roxwoodMonthly->viewData('topApprovers')->first()->processed_by);
        $this->assertCount(1, $roxwoodMonthly->viewData('topOperators'));
        $this->assertSame($roxwoodUser->id, $roxwoodMonthly->viewData('topOperators')->first()['user']->id);
        $roxwoodMonthly->assertDontSee('Dr. Alta Dec');

        // 3. Weekly 2026-11-30 (30 Nov - 6 Des) + Alta => only Dr. Alta Dec appears
        $altaWeekly = $this->actingAs($admin)
            ->get(route('admin.duty-tracking.index', [
                'mode'     => 'weekly',
                'weeks'    => ['2026-11-30'],
                'hospital' => 'alta',
            ]))
            ->assertOk();

        $this->assertCount(1, $altaWeekly->viewData('topApprovers'));
        $this->assertSame($altaUser->id, $altaWeekly->viewData('topApprovers')->first()->processed_by);
        $this->assertCount(1, $altaWeekly->viewData('topOperators'));
        $this->assertSame($altaUser->id, $altaWeekly->viewData('topOperators')->first()['user']->id);
        $altaWeekly->assertDontSee('RH - Chevalier Shadow');
        $altaWeekly->assertDontSee('Dr. Alta Nov');
    }
}
