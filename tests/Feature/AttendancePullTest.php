<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AttendancePullTest extends TestCase
{
    use RefreshDatabase;

    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::factory()->create([
            'citizen_id' => 'U6ID7709',
            'staff_id'   => 'U6ID7709',
            'name'       => 'Zoel Lysander',
            'status'     => 'working',
        ]);
    }

    public function test_pull_from_fivem_api_imports_history_is_idempotent_and_preserves_live_session(): void
    {
        // Active live session today — MUST NOT be closed or touched by historical pull
        $liveSession = Attendance::create([
            'user_id'        => $this->staff->id,
            'work_date'      => '2026-12-06',
            'clock_in'       => '2026-12-06 08:00:00',
            'clock_out'      => null,
            'session_number' => 1,
            'session_type'   => 'work',
            'is_active'      => true,
            'source'         => 'fivem',
        ]);

        Http::fake([
            'https://fivem.example.test/duty-history*' => Http::sequence()
                ->push([
                    'success' => true,
                    'data' => [
                        [
                            'player_id'    => 'U6ID7709',
                            'player_name'  => 'Zoel Lysander',
                            'job'          => 'ambulance',
                            'clock_in'     => '2026-12-02 19:00:00',
                            'clock_out'    => '2026-12-02 21:30:00',
                            'time_on_duty' => '02:30:00',
                        ],
                        [
                            'player_id'    => 'UNKNOWN999',
                            'player_name'  => 'Dokter Baru',
                            'job'          => 'ambulance',
                            'clock_in'     => '2026-12-03 10:00:00',
                            'clock_out'    => '2026-12-03 11:00:00',
                        ],
                    ],
                    'pagination' => ['has_next' => true],
                ], 200)
                ->push([
                    'success' => true,
                    'data' => [
                        [
                            'player_id'   => 'U6ID7709',
                            'player_name' => 'Zoel Lysander',
                            'job'         => 'ambulance',
                            'clock_in'    => '2026-12-04 14:00:00',
                            'clock_out'   => '2026-12-04 16:00:00',
                        ],
                        // Non-ambulance job should be filtered out by --job=ambulance
                        [
                            'player_id'   => 'U6ID7709',
                            'player_name' => 'Zoel Lysander',
                            'job'         => 'police',
                            'clock_in'    => '2026-12-04 18:00:00',
                            'clock_out'   => '2026-12-04 19:00:00',
                        ],
                    ],
                    'pagination' => ['has_next' => false],
                ], 200)
                ->push([
                    'success' => true,
                    'data' => [
                        [
                            'player_id'   => 'U6ID7709',
                            'player_name' => 'Zoel Lysander',
                            'job'         => 'ambulance',
                            'clock_in'    => '2026-12-02 19:00:00',
                            'clock_out'   => '2026-12-02 21:30:00',
                        ],
                    ],
                ], 200),
        ]);

        // Run #1: Import
        $this->artisan('absensi:pull', [
            '--source'  => 'api',
            '--url'     => 'https://fivem.example.test/duty-history',
            '--api-key' => 'secret-key',
            '--from'    => '2026-12-01',
            '--to'      => '2026-12-06',
            '--job'     => 'ambulance',
        ])->assertSuccessful();

        // 2 historical sessions + 1 existing live session = 3 attendances total
        $this->assertEquals(3, Attendance::where('user_id', $this->staff->id)->count());

        // Live session & user status MUST remain untouched
        $liveSession->refresh();
        $this->assertTrue($liveSession->is_active);
        $this->assertNull($liveSession->clock_out);
        $this->assertEquals('working', $this->staff->fresh()->status);

        // Check imported durations
        $att1 = Attendance::where('user_id', $this->staff->id)->whereDate('work_date', '2026-12-02')->first();
        $this->assertNotNull($att1);
        $this->assertEquals(9000, $att1->session_duration); // 2h 30m

        $att2 = Attendance::where('user_id', $this->staff->id)->whereDate('work_date', '2026-12-04')->first();
        $this->assertNotNull($att2);
        $this->assertEquals(7200, $att2->session_duration); // 2h

        // Unmapped player saved in absensi table so no data is lost
        $this->assertDatabaseHas('absensi', [
            'player_id' => 'UNKNOWN999',
            'source'    => 'unmapped',
        ]);

        // Run #2 (idempotency check): re-running same payload must NOT create duplicates
        $this->artisan('absensi:pull', [
            '--source'  => 'api',
            '--url'     => 'https://fivem.example.test/duty-history',
            '--api-key' => 'secret-key',
            '--from'    => '2026-12-01',
            '--to'      => '2026-12-06',
        ])->assertSuccessful();

        $this->assertEquals(3, Attendance::where('user_id', $this->staff->id)->count());
    }

    public function test_pull_pairs_separate_clock_in_and_clock_out_events(): void
    {
        Http::fake([
            'https://fivem.example.test/events*' => Http::response([
                'logs' => [
                    [
                        'citizenid' => 'U6ID7709',
                        'name'      => 'Zoel Lysander',
                        'action'    => 'clock_in',
                        'timestamp' => '2026-12-03 09:00:00',
                    ],
                    [
                        'citizenid' => 'U6ID7709',
                        'name'      => 'Zoel Lysander',
                        'action'    => 'clock_out',
                        'timestamp' => '2026-12-03 10:45:00',
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('absensi:pull', [
            '--source' => 'api',
            '--url'    => 'https://fivem.example.test/events',
            '--from'   => '2026-12-01',
            '--to'     => '2026-12-06',
        ])->assertSuccessful();

        $att = Attendance::where('user_id', $this->staff->id)->first();
        $this->assertNotNull($att);
        $this->assertEquals(6300, $att->session_duration); // 1h 45m
        $this->assertFalse($att->is_active);
    }

    public function test_pull_dry_run_does_not_write_to_database(): void
    {
        Http::fake([
            'https://fivem.example.test/duty*' => Http::response([
                'data' => [
                    [
                        'player_id'   => 'U6ID7709',
                        'player_name' => 'Zoel Lysander',
                        'clock_in'    => '2026-12-05 10:00:00',
                        'clock_out'   => '2026-12-05 12:00:00',
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('absensi:pull', [
            '--source'  => 'api',
            '--url'     => 'https://fivem.example.test/duty',
            '--from'    => '2026-12-01',
            '--to'      => '2026-12-06',
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertEquals(0, Attendance::count());
        $this->assertEquals(0, Absensi::count());
    }

    public function test_pull_from_discord_channel_embeds(): void
    {
        Http::fake([
            'https://discord.com/api/v10/channels/123456789012345678/messages*' => Http::response([
                [
                    'id'        => '999999999999999999',
                    'timestamp' => '2026-12-04T15:00:00+07:00',
                    'embeds'    => [
                        [
                            'title'  => 'Log Off-Duty EMS',
                            'fields' => [
                                ['name' => 'Citizen ID', 'value' => '`U6ID7709`'],
                                ['name' => 'Nama Staff', 'value' => '**Zoel Lysander**'],
                                ['name' => 'Clock In', 'value' => '2026-12-04 13:00:00'],
                                ['name' => 'Clock Out', 'value' => '2026-12-04 15:00:00'],
                                ['name' => 'Durasi', 'value' => '02:00:00'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->artisan('absensi:pull', [
            '--source'  => 'discord',
            '--channel' => '123456789012345678',
            '--api-key' => 'fake-bot-token',
            '--from'    => '2026-12-01',
            '--to'      => '2026-12-06',
        ])->assertSuccessful();

        $att = Attendance::where('user_id', $this->staff->id)->first();
        $this->assertNotNull($att);
        $this->assertEquals(7200, $att->session_duration);
        $this->assertDatabaseHas('absensi', [
            'player_id' => 'U6ID7709',
            'source'    => 'discord_pull',
        ]);
    }

    public function test_pull_from_local_json_file(): void
    {
        $tmpPath = storage_path('app/test_duty_pull.json');
        file_put_contents($tmpPath, json_encode([
            'data' => [
                [
                    'player_id'   => 'U6ID7709',
                    'player_name' => 'Zoel Lysander',
                    'clock_in'    => '2026-12-05 20:00:00',
                    'clock_out'   => '2026-12-05 21:15:00',
                ],
            ],
        ]));

        try {
            $this->artisan('absensi:pull', [
                '--source' => 'file',
                '--file'   => $tmpPath,
                '--from'   => '2026-12-01',
                '--to'     => '2026-12-06',
            ])->assertSuccessful();

            $att = Attendance::where('user_id', $this->staff->id)->first();
            $this->assertNotNull($att);
            $this->assertEquals(4500, $att->session_duration); // 1h 15m
        } finally {
            @unlink($tmpPath);
        }
    }
}
