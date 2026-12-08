<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\Attendance;
use App\Models\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    private function createAdminUser(bool $withAdvancedPermission = true): User
    {
        $perms = $withAdvancedPermission
            ? ['view_reports', 'view_attendance_reports', 'manage_attendance_advanced']
            : ['view_attendance_reports'];

        $role = StaffRole::firstOrCreate(
            ['name' => $withAdvancedPermission ? 'test_admin_att' : 'test_viewer_att'],
            [
                'display_name' => $withAdvancedPermission ? 'Admin Absensi' : 'Viewer Absensi',
                'level'        => $withAdvancedPermission ? 8 : 2,
                'permissions'  => $perms,
            ]
        );

        return User::factory()->create([
            'citizen_id' => (string) random_int(100000, 999999),
            'staff_id'   => (string) random_int(100000, 999999),
            'name'       => $withAdvancedPermission ? 'Admin EMS' : 'Perawat Biasa',
            'role_id'    => $role->id,
            'is_active'  => true,
        ]);
    }

    public function test_web_admin_discord_paste_handles_two_line_copied_embeds_and_indonesian_dmy_dates(): void
    {
        $admin = $this->createAdminUser(true);

        // Realistic Ctrl+C output from modern Discord Desktop/Web client (2-line header + 2-line embed fields without colons + DD/MM/YYYY December dates)
        $copiedDiscordLog = <<<'TEXT'
MI-Bossmenu
APP
 — 02/12/2026 19:00
EMS Duty Log
Player
Zoel Lysander
Citizen ID
U6ID7709
Status
On Duty

MI-Bossmenu
APP
 — 02/12/2026 21:30
EMS Duty Log
Player
Zoel Lysander
Citizen ID
U6ID7709
Status
Off Duty
Durasi
2 jam 30 menit
TEXT;

        // 1. Dry-run preview via Web Admin endpoint
        $dryRes = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'      => 'discord_paste',
            'date_from' => '2026-12-01',
            'date_to'   => '2026-12-07',
            'dry_run'   => true,
            'raw_text'  => $copiedDiscordLog,
        ]);

        $dryRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.parsed_sessions', 1)
            ->assertJsonPath('stats.imported', 1)
            ->assertJsonPath('stats.samples.0.matched_user', 'Zoel Lysander');

        $this->assertEquals(0, Attendance::count());

        // 2. Real import via Web Admin endpoint
        $execRes = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'      => 'discord_paste',
            'date_from' => '2026-12-01',
            'date_to'   => '2026-12-07',
            'dry_run'   => false,
            'raw_text'  => $copiedDiscordLog,
        ]);

        $execRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.imported', 1);

        $att = Attendance::where('user_id', $this->staff->id)->first();
        $this->assertNotNull($att);
        $this->assertEquals('2026-12-02', $att->work_date->format('Y-m-d'));
        $this->assertEquals(9000, $att->session_duration); // 2h 30m

        // 3. Re-submitting the exact same paste must skip duplicates cleanly
        $dupRes = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'      => 'discord_paste',
            'date_from' => '2026-12-01',
            'date_to'   => '2026-12-07',
            'dry_run'   => false,
            'raw_text'  => $copiedDiscordLog,
        ]);

        $dupRes->assertOk()
            ->assertJsonPath('stats.imported', 0)
            ->assertJsonPath('stats.skipped_dup', 1);
        $this->assertEquals(1, Attendance::where('user_id', $this->staff->id)->count());
    }

    public function test_web_admin_discord_bot_mode_parses_inline_messages_and_handles_403_safely(): void
    {
        $admin = $this->createAdminUser(true);

        Http::fake([
            'https://discord.com/api/v10/channels/111222333444555666/messages*' => Http::response([
                [
                    'id'        => '1002',
                    'timestamp' => '2026-12-03T20:00:00+07:00',
                    'content'   => '**Zoel Lysander** (`U6ID7709`) telah **OFF DUTY** setelah bertugas selama **01:30:00**',
                ],
                [
                    'id'        => '1001',
                    'timestamp' => '2026-12-03T18:30:00+07:00',
                    'content'   => '**Zoel Lysander** (`U6ID7709`) telah **ON DUTY**',
                ],
            ], 200),
            'https://discord.com/api/v10/channels/999888777666555444/messages*' => Http::response([
                'message' => 'Missing Access',
            ], 403),
        ]);

        $okRes = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'       => 'discord_bot',
            'channel_id' => '111222333444555666',
            'bot_token'  => 'super-secret-bot-token',
            'date_from'  => '2026-12-01',
            'date_to'    => '2026-12-07',
            'dry_run'    => false,
        ]);

        $okRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.imported', 1);

        // Ensure bot token is never echoed back in JSON response
        $this->assertStringNotContainsString('super-secret-bot-token', $okRes->getContent());

        // Verify 403 error returns actionable Bahasa Indonesia guidance
        $errRes = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'       => 'discord_bot',
            'channel_id' => '999888777666555444',
            'bot_token'  => 'super-secret-bot-token',
            'date_from'  => '2026-12-01',
            'date_to'    => '2026-12-07',
        ]);

        $errRes->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('Read Message History', (string) $errRes->json('message'));
    }

    public function test_web_admin_file_upload_supports_csv_and_blocks_unauthorized_staff(): void
    {
        $viewer = $this->createAdminUser(false);
        $admin = $this->createAdminUser(true);

        $csvContent = "citizen_id;nama;tanggal;jam_masuk;jam_keluar\nU6ID7709;Zoel Lysander;04/12/2026;19:00;22:00\n";
        $csvFile = UploadedFile::fake()->createWithContent('rekap_duty_minggu_lalu.csv', $csvContent);

        // Unauthorized staff without manage_attendance_advanced must be blocked (403)
        $this->actingAs($viewer)->post(route('admin.attendance-reports.pull'), [
            'mode'        => 'file_upload',
            'date_from'   => '2026-12-01',
            'date_to'     => '2026-12-07',
            'import_file' => $csvFile,
        ], ['Accept' => 'application/json'])->assertStatus(403);

        // Authorized admin succeeds
        $csvFile2 = UploadedFile::fake()->createWithContent('rekap_duty_minggu_lalu.csv', $csvContent);
        $res = $this->actingAs($admin)->post(route('admin.attendance-reports.pull'), [
            'mode'        => 'file_upload',
            'date_from'   => '2026-12-01',
            'date_to'     => '2026-12-07',
            'dry_run'     => '0',
            'import_file' => $csvFile2,
        ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.imported', 1);

        $att = Attendance::where('user_id', $this->staff->id)->whereDate('work_date', '2026-12-04')->first();
        $this->assertNotNull($att);
        $this->assertEquals(10800, $att->session_duration); // 3h
    }

    public function test_mi_bossmenu_duty_embeds_with_player_name_in_title_work_via_bot_and_paste(): void
    {
        $admin = $this->createAdminUser(true);

        $wills = User::factory()->create([
            'citizen_id' => 'WIL001',
            'staff_id'   => 'WIL001',
            'name'       => 'Wills Atmadja',
        ]);
        $nino = User::factory()->create([
            'citizen_id' => 'NIN002',
            'staff_id'   => 'NIN002',
            'name'       => 'Nino Vitelli',
        ]);

        // Exact mi-bossmenu duty webhook embeds (player name directly in embed title, no Citizen ID field)
        Http::fake([
            'https://discord.com/api/v10/channels/777888999000111222/messages*' => Http::response([
                [
                    'id'        => '2003',
                    'timestamp' => '2026-12-07T19:13:22+07:00',
                    'embeds'    => [[
                        'title'       => 'Nino Vitelli',
                        'description' => "**Clock In:** 2026-12-07 19:13:22",
                        'footer'      => ['text' => 'Auto-generated by mi-bossmenu'],
                    ]],
                ],
                [
                    'id'        => '2002',
                    'timestamp' => '2026-12-07T17:47:25+07:00',
                    'embeds'    => [[
                        'title'       => 'Wills Atmadja',
                        'description' => "**Clock In:** 2026-12-07 17:46:24\n**Clock Out:** 2026-12-07 17:47:25\n**Duration:** 00:01:01",
                        'footer'      => ['text' => 'Auto-generated by mi-bossmenu'],
                    ]],
                ],
                [
                    // Earlier Clock-In-only embed for Wills Atmadja (must be deduplicated against #2002!)
                    'id'        => '2001',
                    'timestamp' => '2026-12-07T17:46:24+07:00',
                    'embeds'    => [[
                        'title'       => 'Wills Atmadja',
                        'description' => "**Clock In:** 2026-12-07 17:46:24",
                        'footer'      => ['text' => 'Auto-generated by mi-bossmenu'],
                    ]],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'       => 'discord_bot',
            'channel_id' => '777888999000111222',
            'bot_token'  => 'fake-bot-token',
            'date_from'  => '2026-12-01',
            'date_to'    => '2026-12-07',
            'dry_run'    => false,
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.parsed_sessions', 2)
            ->assertJsonPath('stats.imported', 2);

        $willsAtt = Attendance::where('user_id', $wills->id)->first();
        $this->assertNotNull($willsAtt);
        $this->assertEquals(61, $willsAtt->session_duration); // 00:01:01
        $this->assertFalse($willsAtt->is_active);

        $ninoAtt = Attendance::where('user_id', $nino->id)->first();
        $this->assertNotNull($ninoAtt);
        $this->assertEquals('2026-12-07 19:13:22', $ninoAtt->clock_in->format('Y-m-d H:i:s'));

        // Also verify copy-paste of the exact mi-bossmenu format skips duplicates cleanly
        $pastedMiBossmenu = <<<'TEXT'
mi-bossmenu duty
APP
Yesterday at 17:47
Wills Atmadja
Clock In: 2026-12-07 17:46:24
Clock Out: 2026-12-07 17:47:25
Duration: 00:01:01
Auto-generated by mi-bossmenu
TEXT;

        $pasteRes = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'      => 'discord_paste',
            'date_from' => '2026-12-01',
            'date_to'   => '2026-12-07',
            'dry_run'   => false,
            'raw_text'  => $pastedMiBossmenu,
        ]);

        $pasteRes->assertOk()
            ->assertJsonPath('stats.parsed_sessions', 1)
            ->assertJsonPath('stats.skipped_dup', 1);
    }

    public function test_web_admin_ime_api_paginates_alta_and_roxwood_with_next_before_cursor(): void
    {
        $admin = $this->createAdminUser(true);

        $wills = User::factory()->create([
            'citizen_id' => 'WIL901',
            'staff_id'   => 'WIL901',
            'name'       => 'Wills Atmadja',
        ]);
        $dajon = User::factory()->create([
            'citizen_id' => 'DAJ902',
            'staff_id'   => 'DAJ902',
            'name'       => 'Dajon da Costa',
        ]);
        $gara = User::factory()->create([
            'citizen_id' => 'GAR903',
            'staff_id'   => 'GAR903',
            'name'       => 'Gara Sea',
        ]);

        Http::fake([
            // Alta page 2 (cursor before=15790001) — hits HTTP 429 first, then succeeds on auto-retry!
            'https://imeroleplay.com/api/medic?*before=15790001*' => Http::sequence()
                ->push([
                    'ok'          => false,
                    'error'       => 'Rate limit Discord sedang aktif, silakan ulangi beberapa detik lagi.',
                    'channel'     => 'medic',
                    'retry_after' => 0.3,
                ], 429)
                ->push([
                    'ok'         => true,
                    'channel'    => 'medic',
                    'count'      => 2,
                    'pagination' => ['limit' => 100, 'next_before' => '15780000'],
                    'data'       => [
                        [
                            'message_id'       => '15789999',
                            'channel'          => 'medic',
                            'timestamp_wib'    => '2026-12-01 17:46:07',
                            'name'             => 'gara sea', // lowercase check
                            'clock_in'         => '2026-12-01 14:17:44',
                            'clock_out'        => '2026-12-01 17:46:06',
                            'duration'         => '03:28:22',
                            'duration_seconds' => 12502,
                        ],
                        [
                            // Older than range (2026-11-28) -> triggers cursor stop and filtered out
                            'message_id'       => '15780000',
                            'channel'          => 'medic',
                            'timestamp_wib'    => '2026-11-28 10:00:00',
                            'name'             => 'Wills Atmadja',
                            'clock_in'         => '2026-11-28 08:00:00',
                            'clock_out'        => '2026-11-28 10:00:00',
                            'duration'         => '02:00:00',
                            'duration_seconds' => 7200,
                        ],
                    ],
                ], 200),
            // Alta page 1
            'https://imeroleplay.com/api/medic?*' => Http::response([
                'ok'         => true,
                'channel'    => 'medic',
                'count'      => 2,
                'pagination' => ['limit' => 100, 'next_before' => '15790001'],
                'data'       => [
                    [
                        'message_id'       => '15790002',
                        'channel'          => 'medic',
                        'timestamp_wib'    => '2026-12-05 17:46:38',
                        'name'             => 'Wills Atmadja',
                        'clock_in'         => '2026-12-05 15:31:16',
                        'clock_out'        => '2026-12-05 17:46:38',
                        'duration'         => '02:15:22',
                        'duration_seconds' => 8122,
                    ],
                    [
                        // Duplicate clock-in-only entry for Wills Atmadja (must be ignored!)
                        'message_id'       => '15790001',
                        'channel'          => 'medic',
                        'timestamp_wib'    => '2026-12-05 15:31:16',
                        'name'             => 'Wills Atmadja',
                        'clock_in'         => '2026-12-05 15:31:16',
                        'clock_out'        => null,
                        'duration'         => null,
                        'duration_seconds' => null,
                    ],
                ],
            ], 200),
            // Roxwood page 1 (independent cursor!)
            'https://imeroleplay.com/api/medic/roxwood?*' => Http::response([
                'ok'         => true,
                'channel'    => 'roxwood',
                'count'      => 1,
                'pagination' => ['limit' => 100, 'next_before' => null],
                'data'       => [
                    [
                        'message_id'       => '15791000',
                        'channel'          => 'roxwood',
                        'timestamp_wib'    => '2026-12-04 17:51:04',
                        'name'             => 'Dajon da Costa',
                        'clock_in'         => '2026-12-04 16:28:59',
                        'clock_out'        => '2026-12-04 17:51:04',
                        'duration'         => '01:22:05',
                        'duration_seconds' => 4925,
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'        => 'ime_api',
            'api_channel' => 'all',
            'api_url'     => 'https://imeroleplay.com/api/medic/all',
            'api_key'     => 'test-ime-api-key',
            'date_from'   => '2026-11-30',
            'date_to'     => '2026-12-06',
            'dry_run'     => false,
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('stats.parsed_sessions', 3)
            ->assertJsonPath('stats.imported', 3);

        // Verify Alta (Wills & Gara) + Roxwood (Dajon) all imported accurately
        $this->assertEquals(8122, Attendance::where('user_id', $wills->id)->first()?->session_duration);
        $this->assertEquals(12502, Attendance::where('user_id', $gara->id)->first()?->session_duration);
        $this->assertEquals(4925, Attendance::where('user_id', $dajon->id)->first()?->session_duration);

        // Ensure API key never leaks in response
        $this->assertStringNotContainsString('test-ime-api-key', $res->getContent());

        // Verify chunked cursor mode (max_pages=1) returns cursor metadata cleanly for frontend batching
        $chunk1 = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'        => 'ime_api',
            'api_channel' => 'medic',
            'api_url'     => 'https://imeroleplay.com/api/medic',
            'api_key'     => 'test-ime-api-key',
            'date_from'   => '2026-11-30',
            'date_to'     => '2026-12-06',
            'dry_run'     => true,
            'max_pages'   => 1,
        ]);

        $chunk1->assertOk()
            ->assertJsonPath('stats.cursor.has_more', true)
            ->assertJsonPath('stats.cursor.next_before', '15790001')
            ->assertJsonPath('stats.cursor.pages_fetched', 1);
    }

    public function test_short_name_or_empty_citizen_id_never_steals_other_players_and_rollback_preserves_manual_records(): void
    {
        $admin = $this->createAdminUser(true);

        // Reproduce exact anomaly: user "Gu" with empty citizen_id/staff_id and 2-letter name
        $gu = User::factory()->create([
            'citizen_id' => '',
            'staff_id'   => '',
            'name'       => 'Gu',
            'email'      => 'gusdakevin@gmail.com',
        ]);

        // Pre-existing legitimate manual attendance for Gu — MUST NOT be deleted by rollback-pull
        $manualForGu = Attendance::create([
            'user_id'          => $gu->id,
            'work_date'        => '2026-12-03',
            'clock_in'         => '2026-12-03 10:00:00',
            'clock_out'        => '2026-12-03 11:00:00',
            'session_number'   => 1,
            'session_type'     => 'work',
            'is_active'        => false,
            'session_duration' => 3600,
            'notes'            => 'Manual entry by admin',
            'source'           => 'manual',
        ]);

        Http::fake([
            'https://imeroleplay.com/api/medic?*' => Http::response([
                'ok'         => true,
                'channel'    => 'medic',
                'count'      => 3,
                'pagination' => ['limit' => 100, 'next_before' => null],
                'data'       => [
                    [
                        'message_id'    => '9001',
                        'timestamp_wib' => '2026-12-05 15:50:26',
                        'name'          => 'Chevalier Shadow Yuuto',
                        'clock_in'      => '2026-12-05 15:50:11',
                        'clock_out'     => '2026-12-05 15:50:26',
                        'duration'      => '00:00:15',
                    ],
                    [
                        'message_id'    => '9002',
                        'timestamp_wib' => '2026-12-05 17:00:00',
                        'name'          => 'Bagus Pratama', // contains substring "gu", must NOT match "Gu"!
                        'clock_in'      => '2026-12-05 16:00:00',
                        'clock_out'     => '2026-12-05 17:00:00',
                        'duration'      => '01:00:00',
                    ],
                    [
                        'message_id'    => '9003',
                        'timestamp_wib' => '2026-12-05 19:00:00',
                        'name'          => 'Zoel Lysander', // legitimate registered staff
                        'clock_in'      => '2026-12-05 18:00:00',
                        'clock_out'     => '2026-12-05 19:00:00',
                        'duration'      => '01:00:00',
                    ],
                ],
            ], 200),
        ]);

        $pullRes = $this->actingAs($admin)->postJson(route('admin.attendance-reports.pull'), [
            'mode'        => 'ime_api',
            'api_channel' => 'medic',
            'api_url'     => 'https://imeroleplay.com/api/medic',
            'api_key'     => 'test-key',
            'date_from'   => '2026-11-30',
            'date_to'     => '2026-12-06',
            'dry_run'     => false,
        ]);

        $pullRes->assertOk()
            ->assertJsonPath('stats.imported', 1)
            ->assertJsonPath('stats.unmapped', 2)
            ->assertJsonCount(2, 'stats.unmapped_summary')
            ->assertJsonPath('stats.unmapped_summary.0.sessions', 1);

        // Gu MUST still have ONLY his 1 original manual attendance (neither Chevalier nor Bagus matched Gu!)
        $this->assertEquals(1, Attendance::where('user_id', $gu->id)->count());
        // Zoel Lysander matched & imported
        $this->assertEquals(1, Attendance::where('user_id', $this->staff->id)->count());

        // Now test 1-click rollback-pull: deletes Zoel's pulled record & unmapped absensi, preserves Gu's manual record!
        $rbRes = $this->actingAs($admin)->postJson(route('admin.attendance-reports.rollback-pull'), [
            'date_from' => '2026-11-30',
            'date_to'   => '2026-12-06',
        ]);

        $rbRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('deleted_attendances', 1);

        $this->assertDatabaseHas('attendances', ['id' => $manualForGu->id]);
        $this->assertEquals(0, Attendance::where('user_id', $this->staff->id)->count());
    }
}
