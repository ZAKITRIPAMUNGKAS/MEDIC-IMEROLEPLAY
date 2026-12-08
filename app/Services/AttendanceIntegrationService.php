<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AttendanceIntegrationService
{
    /**
     * Integrasikan data absensi otomatis dengan sistem manual
     * 
     * @param string $playerId
     * @param string $playerName
     * @param string $clockIn
     * @param string $clockOut
     * @param string $timeOnDuty
     * @return array
     */
    public function integrateAttendanceData($playerId, $playerName, $clockIn, $clockOut, $timeOnDuty)
    {
        try {
            // Cari user berdasarkan player_id atau player_name
            $user = $this->findUserByPlayerId($playerId, $playerName);

            if (!$user) {
                // Simpan data absensi otomatis sebagai 'unmapped' agar data TIDAK HILANG / TERBUANG
                $absensi = $this->saveAutomaticAttendance($playerId, $playerName, $clockIn, $clockOut, $timeOnDuty);
                $absensi->update([
                    'source' => 'unmapped',
                    'notes'  => 'Menunggu verifikasi profil / pengaturan Citizen ID di web'
                ]);

                Log::warning('[AttendanceIntegration] User not found for player, saved to absensi as unmapped', [
                    'player_id'   => $playerId,
                    'player_name' => $playerName
                ]);

                return [
                    'success'  => true,
                    'message'  => 'Data absensi tersimpan (Menunggu sinkronisasi profil web)',
                    'data'     => $absensi,
                    'unmapped' => true
                ];
            }

            // Blokir jika user sedang dalam periode cuti yang disetujui
            $dutyDate = $clockIn ? Carbon::parse($clockIn)->toDateString() : now()->toDateString();
            if (LeaveRequest::isOnLeave($user->id, $dutyDate)) {
                Log::info('[AttendanceIntegration] Clock-in ditolak karena user sedang cuti', [
                    'user_id'    => $user->id,
                    'player_id'  => $playerId,
                    'duty_date'  => $dutyDate,
                ]);

                return [
                    'success' => false,
                    'message' => 'Clock-in ditolak: ' . $user->name . ' sedang dalam periode cuti yang disetujui. Jam kerja tidak akan dicatat.',
                    'on_leave' => true,
                ];
            }

            // Cek apakah ada konflik dengan absensi manual
            $conflict = $this->checkManualAttendanceConflict($user->id, $clockIn, $clockOut);

            if ($conflict['has_conflict']) {
                return $this->handleAttendanceConflict($user, $conflict, $playerId, $playerName, $clockIn, $clockOut, $timeOnDuty);
            }

            // Simpan data absensi otomatis
            $absensi = $this->saveAutomaticAttendance($playerId, $playerName, $clockIn, $clockOut, $timeOnDuty);

            // Buat record di sistem manual untuk konsistensi
            $this->createManualAttendanceRecord($user, $absensi);

            return [
                'success' => true,
                'message' => 'Data absensi berhasil diintegrasikan',
                'data' => $absensi
            ];

        } catch (\Exception $e) {
            Log::error('Error integrating attendance data', [
                'player_id' => $playerId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengintegrasikan data: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Cari user berdasarkan player_id atau player_name
     * Mendukung pembersihan prefix FiveM (char1:, citizen:, license:, #), whitespace tolerance,
     * serta smart name matching.
     */
    private function findUserByPlayerId($playerId, $playerName)
    {
        if (empty($playerId) && empty($playerName)) {
            return null;
        }

        $rawPlayerId = trim((string) $playerId);
        $rawPlayerName = trim((string) $playerName);
        $normalizedPlayerId = strtolower($rawPlayerId);
        $isNameOnlyIdentifier = ($rawPlayerName !== '' && strtolower($rawPlayerName) === $normalizedPlayerId);

        // Bersihkan prefix umum FiveM (char1:, char2:, citizen:, cid:, id:, license:, steam:, discord:, qb:, esx:)
        $strippedPlayerId = preg_replace('/^(char\d+:|citizen:|cid:|id:|license:|license2:|steam:|discord:|qbus:|qb:|esx:|rh:|alta:|medic:|ems:)/i', '', $normalizedPlayerId);
        $strippedPlayerId = trim(str_replace(['#', ' ', '-', '.', ':'], '', $strippedPlayerId));

        $isSqlite = \Illuminate\Support\Facades\DB::getDriverName() === 'sqlite';
        $lenFn = $isSqlite ? 'LENGTH' : 'CHAR_LENGTH';

        // 1-3. Pencocokan berdasarkan citizen_id / staff_id (lewati jika sumber hanya mengirim nama karakter tanpa CID)
        if (!$isNameOnlyIdentifier && $normalizedPlayerId !== '' && $strippedPlayerId !== '') {
            // 1. Exact Match Case-Insensitive (pastikan nilai di DB tidak kosong)
            $user = User::where(function ($q) use ($normalizedPlayerId, $strippedPlayerId) {
                $q->where(function ($sq) use ($normalizedPlayerId, $strippedPlayerId) {
                    $sq->whereNotNull('citizen_id')
                       ->whereRaw("TRIM(citizen_id) != ''")
                       ->where(function ($ssq) use ($normalizedPlayerId, $strippedPlayerId) {
                           $ssq->whereRaw('LOWER(TRIM(citizen_id)) = ?', [$normalizedPlayerId])
                               ->orWhereRaw('LOWER(TRIM(citizen_id)) = ?', [$strippedPlayerId]);
                       });
                })
                ->orWhere(function ($sq) use ($normalizedPlayerId, $strippedPlayerId) {
                    $sq->whereNotNull('staff_id')
                       ->whereRaw("TRIM(staff_id) != ''")
                       ->where(function ($ssq) use ($normalizedPlayerId, $strippedPlayerId) {
                           $ssq->whereRaw('LOWER(TRIM(staff_id)) = ?', [$normalizedPlayerId])
                               ->orWhereRaw('LOWER(TRIM(staff_id)) = ?', [$strippedPlayerId]);
                       });
                });
            })->first();

            if ($user) {
                return $user;
            }

            // 2. Stripped DB citizen_id / staff_id exact match
            $user = User::where(function ($q) use ($strippedPlayerId) {
                $q->where(function ($sq) use ($strippedPlayerId) {
                    $sq->whereNotNull('citizen_id')
                       ->whereRaw("TRIM(citizen_id) != ''")
                       ->where(function ($ssq) use ($strippedPlayerId) {
                           $ssq->whereRaw("LOWER(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(citizen_id), ' ', ''), '#', ''), '-', ''), ':', '')) = ?", [$strippedPlayerId])
                               ->orWhereRaw("LOWER(REPLACE(TRIM(citizen_id), 'char1:', '')) = ?", [$strippedPlayerId])
                               ->orWhereRaw("LOWER(REPLACE(TRIM(citizen_id), 'char2:', '')) = ?", [$strippedPlayerId])
                               ->orWhereRaw("LOWER(REPLACE(TRIM(citizen_id), 'citizen:', '')) = ?", [$strippedPlayerId]);
                       });
                })
                ->orWhere(function ($sq) use ($strippedPlayerId) {
                    $sq->whereNotNull('staff_id')
                       ->whereRaw("TRIM(staff_id) != ''")
                       ->where(function ($ssq) use ($strippedPlayerId) {
                           $ssq->whereRaw("LOWER(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(staff_id), ' ', ''), '#', ''), '-', ''), ':', '')) = ?", [$strippedPlayerId])
                               ->orWhereRaw("LOWER(REPLACE(TRIM(staff_id), 'char1:', '')) = ?", [$strippedPlayerId])
                               ->orWhereRaw("LOWER(REPLACE(TRIM(staff_id), 'char2:', '')) = ?", [$strippedPlayerId])
                               ->orWhereRaw("LOWER(REPLACE(TRIM(staff_id), 'citizen:', '')) = ?", [$strippedPlayerId]);
                       });
                });
            })->first();

            if ($user) {
                return $user;
            }

            // 3. Substring match HANYA untuk ID >= 4 karakter di kedua sisi (mencegah '' / '-' / 'Gu' cocok dengan semua orang!)
            if (strlen($strippedPlayerId) >= 4) {
                $concatCit = $isSqlite ? "('%' || LOWER(TRIM(citizen_id)) || '%')" : "CONCAT('%', LOWER(TRIM(citizen_id)), '%')";
                $concatStaff = $isSqlite ? "('%' || LOWER(TRIM(staff_id)) || '%')" : "CONCAT('%', LOWER(TRIM(staff_id)), '%')";

                $user = User::where(function ($q) use ($strippedPlayerId, $concatCit, $concatStaff, $lenFn) {
                    $q->where(function ($sq) use ($strippedPlayerId, $concatCit, $lenFn) {
                        $sq->whereNotNull('citizen_id')
                           ->whereRaw("{$lenFn}(TRIM(citizen_id)) >= 4")
                           ->where(function ($ssq) use ($strippedPlayerId, $concatCit) {
                               $ssq->whereRaw('LOWER(TRIM(citizen_id)) LIKE ?', ['%' . $strippedPlayerId . '%'])
                                   ->orWhereRaw("? LIKE {$concatCit}", [$strippedPlayerId]);
                           });
                    })
                    ->orWhere(function ($sq) use ($strippedPlayerId, $concatStaff, $lenFn) {
                        $sq->whereNotNull('staff_id')
                           ->whereRaw("{$lenFn}(TRIM(staff_id)) >= 4")
                           ->where(function ($ssq) use ($strippedPlayerId, $concatStaff) {
                               $ssq->whereRaw('LOWER(TRIM(staff_id)) LIKE ?', ['%' . $strippedPlayerId . '%'])
                                   ->orWhereRaw("? LIKE {$concatStaff}", [$strippedPlayerId]);
                           });
                    });
                })->first();

                if ($user) {
                    return $user;
                }
            }
        }

        // 4. Smart Name Matching (Exact match dulu, lalu prefix-stripped exact, lalu word-boundary yang ketat)
        if ($rawPlayerName !== '') {
            $cleanPlayerName = $this->normalizeStaffNameForMatch($rawPlayerName);

            if (mb_strlen($cleanPlayerName) >= 3) {
                // 4a. Exact case-insensitive match
                $user = User::whereRaw('LOWER(TRIM(name)) = ?', [strtolower($rawPlayerName)])
                    ->orWhereRaw('LOWER(TRIM(name)) = ?', [strtolower($cleanPlayerName)])
                    ->first();

                // 4b. Safe word-boundary matching (mencegah nama pendek seperti "Gu" cocok dengan "Chevalier Shadow Yuuto" atau "Bagus")
                if (!$user) {
                    $playerTokens = $this->tokenizeName($cleanPlayerName);
                    if (!empty($playerTokens)) {
                        $candidates = User::whereNotNull('name')
                            ->whereRaw("{$lenFn}(TRIM(name)) >= 3")
                            ->get(['id', 'name', 'citizen_id', 'staff_id', 'email', 'status']);

                        $bestMatch = null;
                        $bestScore = 0;

                        foreach ($candidates as $cand) {
                            $candClean = $this->normalizeStaffNameForMatch((string) $cand->name);
                            if ($candClean === '') {
                                continue;
                            }

                            // Exact match after stripping prefixes (Dr., [EMS], RH -, dll)
                            if (strtolower($candClean) === strtolower($cleanPlayerName)) {
                                $bestMatch = $cand;
                                $bestScore = 100;
                                break;
                            }

                            $candTokens = $this->tokenizeName($candClean);
                            if (empty($candTokens)) {
                                continue;
                            }

                            // Token containment: semua kata dari nama yang lebih pendek harus muncul utuh di nama yang lebih panjang
                            $shorter = count($playerTokens) <= count($candTokens) ? $playerTokens : $candTokens;
                            $longer = count($playerTokens) <= count($candTokens) ? $candTokens : $playerTokens;

                            // Wajib minimal 2 kata utuh, ATAU 1 kata utuh dengan panjang >= 5 karakter (bukan 2 huruf seperti "Gu")
                            $isSufficientlySpecific = count($shorter) >= 2 || (count($shorter) === 1 && mb_strlen($shorter[0]) >= 5);
                            if (!$isSufficientlySpecific) {
                                continue;
                            }

                            $allMatched = true;
                            foreach ($shorter as $tok) {
                                if (!in_array($tok, $longer, true)) {
                                    $allMatched = false;
                                    break;
                                }
                            }

                            if ($allMatched) {
                                $score = count($shorter) * 10;
                                if ($score > $bestScore) {
                                    $bestScore = $score;
                                    $bestMatch = $cand;
                                }
                            }
                        }

                        if ($bestMatch) {
                            $user = User::find($bestMatch->id);
                        }
                    }
                }

                if ($user) {
                    Log::info('[AttendanceIntegration] User matched via playerName fallback', [
                        'player_id'    => $playerId,
                        'player_name'  => $playerName,
                        'matched_user' => $user->name,
                        'user_cit_id'  => $user->citizen_id,
                    ]);

                    // Auto-sync citizen_id & staff_id HANYA jika sumber mengirim real Citizen ID (bukan nama karakter)
                    if (!$isNameOnlyIdentifier && empty($user->citizen_id) && !empty($strippedPlayerId) && !str_starts_with($normalizedPlayerId, 'license:')) {
                        $user->citizen_id = strtoupper($strippedPlayerId);
                        $user->staff_id = $user->staff_id ?: strtoupper($strippedPlayerId);
                        $user->save();
                    }

                    return $user;
                }
            }

            // 5. Email username fallback — HANYA exact match & panjang >= 5 karakter (bukan wildcard %...%)
            $alphanumericName = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($cleanPlayerName));
            if (!$isSqlite && strlen($alphanumericName) >= 5) {
                $user = User::whereRaw("LOWER(REPLACE(SUBSTRING_INDEX(email, '@', 1), '.', '')) = ?", [$alphanumericName])
                    ->first();

                if ($user) {
                    Log::info('[AttendanceIntegration] User matched via email username exact fallback', [
                        'player_id'     => $playerId,
                        'player_name'   => $playerName,
                        'matched_user'  => $user->name,
                        'matched_email' => $user->email,
                    ]);

                    return $user;
                }
            }
        }

        Log::warning('[AttendanceIntegration] User NOT found for FiveM player', [
            'player_id'     => $playerId,
            'player_name'   => $playerName,
            'normalized_id' => $normalizedPlayerId,
            'stripped_id'   => $strippedPlayerId
        ]);

        return null;
    }

    private function normalizeStaffNameForMatch(string $name): string
    {
        $clean = trim(preg_replace('/^(rh\s*[-|–]?\s*|alta\s*[-|–]?\s*|roxwood\s*[-|–]?\s*|medic\s*[-|–]?\s*|ems\s*[-|–]?\s*|\[[^\]]+\]\s*|\bdr\.?\s*|\bdokter\b\s*)/iu', '', $name));
        $clean = str_replace('_', ' ', $clean);
        return trim(preg_replace('/\s+/', ' ', $clean));
    }

    /**
     * @return array<int, string>
     */
    private function tokenizeName(string $name): array
    {
        $lower = strtolower(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $name));
        $parts = preg_split('/\s+/', trim($lower)) ?: [];
        return array_values(array_filter($parts, fn ($p) => mb_strlen($p) >= 2));
    }

    /**
     * Cek apakah ada konflik dengan absensi manual
     */
    private function checkManualAttendanceConflict($userId, $clockIn, $clockOut)
    {
        $clockInDate = Carbon::parse($clockIn);
        $clockOutDate = $clockOut ? Carbon::parse($clockOut) : null;

        // Cek apakah ada sesi aktif untuk user ini (lintas hari / kapanpun)
        $activeSession = Attendance::getAnyActiveSession($userId);

        if ($activeSession) {
            return [
                'has_conflict' => true,
                'type' => 'active_session',
                'conflicting_record' => $activeSession,
                'message' => 'Ada sesi aktif untuk user ini'
            ];
        }

        // Cek apakah ada overlap dengan sesi manual yang sudah ada (abaikan sesi fivem sebelumnya)
        $overlappingSessions = Attendance::forUser($userId)
            ->where('source', '!=', 'fivem')
            ->where(function ($query) use ($clockInDate, $clockOutDate) {
                $query->whereBetween('clock_in', [$clockInDate, $clockOutDate ?? now()])
                    ->orWhereBetween('clock_out', [$clockInDate, $clockOutDate ?? now()])
                    ->orWhere(function ($q) use ($clockInDate, $clockOutDate) {
                        $q->where('clock_in', '<=', $clockInDate)
                            ->where('clock_out', '>=', $clockOutDate ?? now());
                    });
            })
            ->get();

        if ($overlappingSessions->count() > 0) {
            return [
                'has_conflict' => true,
                'type' => 'overlapping_session',
                'conflicting_records' => $overlappingSessions,
                'message' => 'Ada sesi manual yang overlap dengan waktu absensi otomatis'
            ];
        }

        return ['has_conflict' => false];
    }

    /**
     * Handle konflik absensi
     */
    private function handleAttendanceConflict($user, $conflict, $playerId, $playerName, $clockIn, $clockOut, $timeOnDuty)
    {
        switch ($conflict['type']) {
            case 'active_session':
                $activeSession = $conflict['conflicting_record'];

                // Validasi: Pastikan activeSession valid
                if (!$activeSession || !$activeSession->clock_in) {
                    Log::warning('Invalid active session in conflict handler', [
                        'player_id' => $playerId,
                        'active_session' => $activeSession
                    ]);

                    // Fallback: Simpan sebagai sesi baru
                    $absensi = $this->saveAutomaticAttendance($playerId, $playerName, $clockIn, $clockOut, $timeOnDuty);
                    $this->createManualAttendanceRecord($user, $absensi);

                    return [
                        'success' => true,
                        'message' => 'Sesi sebelumnya tidak valid, absensi FiveM dimulai baru.',
                        'priority' => 'automatic',
                        'data' => $absensi
                    ];
                }

                // KASUS 1: Request ini adalah Clock Out (off-duty FiveM)
                if ($clockOut) {
                    $clockOutTime = Carbon::parse($clockOut);
                    $clockInTime = Carbon::parse($activeSession->clock_in);

                    // Durasi dari clock_in sesi aktif hingga clock_out ini
                    $durationSeconds = max(0, $clockInTime->diffInSeconds($clockOutTime));
                    $activeSession->update([
                        'clock_out'        => $clockOutTime,
                        'is_active'        => false,
                        'session_duration' => $durationSeconds,
                        'total_hours'      => max(1, floor($durationSeconds / 60)),
                    ]);

                    // AUTO-SPLIT jika melewati tengah malam (cross-day)
                    if ($activeSession->isCrossDay()) {
                        try {
                            $activeSession->splitCrossDaySession();
                        } catch (\Exception $e) {
                            Log::error('Failed to split cross-day in handleAttendanceConflict clock_out', [
                                'attendance_id' => $activeSession->id,
                                'error' => $e->getMessage()
                            ]);
                        }
                    }

                    $absensi = $this->saveAutomaticAttendance($playerId, $playerName, $activeSession->clock_in, $clockOut, $timeOnDuty);
                    try {
                        $user->update(['status' => 'offline']);
                    } catch (\Exception $e) {}

                    return [
                        'success'  => true,
                        'message'  => 'Sesi aktif berhasil ditutup dengan FiveM clock_out.',
                        'priority' => 'automatic',
                        'data'     => $absensi
                    ];
                }

                // KASUS 2: Request ini adalah Clock In baru (duty FiveM baru)
                // Jika activeSession adalah sesi FiveM yang sama dan baru saja clock-in (dalam 5 menit)
                if ($activeSession->source === 'fivem' && Carbon::parse($activeSession->clock_in)->diffInMinutes(Carbon::parse($clockIn)) < 5) {
                    $absensi = $this->saveAutomaticAttendance($playerId, $playerName, $activeSession->clock_in, null, null);
                    return [
                        'success'  => true,
                        'message'  => 'Player sudah terdata clock in.',
                        'priority' => 'automatic',
                        'data'     => $absensi
                    ];
                }

                // Tutup sesi aktif sebelumnya (baik manual maupun sesi FiveM lama)
                $manualClockOutTime = Carbon::parse($clockIn);
                $manualClockInTime = Carbon::parse($activeSession->clock_in);

                if ($manualClockOutTime->gt($manualClockInTime)) {
                    $activeSession->clock_out = $manualClockOutTime;
                    $activeSession->session_duration = $this->calculateDurationSeconds($activeSession->clock_in, $activeSession->clock_out);
                    $activeSession->total_hours      = max(1, floor($activeSession->session_duration / 60));
                    $activeSession->is_active        = false;
                    $existingNotes = $activeSession->notes ?? '';
                    $activeSession->notes = trim($existingNotes . " (Auto-closed by new FiveM Duty)");
                    $activeSession->save();

                    if ($activeSession->isCrossDay()) {
                        try {
                            $activeSession->splitCrossDaySession();
                        } catch (\Exception $e) {
                            Log::error('Failed to split cross-day in handleAttendanceConflict new login', [
                                'attendance_id' => $activeSession->id,
                                'error' => $e->getMessage()
                            ]);
                        }
                    }
                } else {
                    $activeSession->update(['is_active' => false]);
                }

                // Update user status
                try {
                    $user->update(['status' => 'offline']);
                } catch (\Exception $e) {
                    Log::warning('Failed to update user status', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage()
                    ]);
                }

                // Simpan data FiveM sebagai sesi BARU
                $absensi = $this->saveAutomaticAttendance($playerId, $playerName, $clockIn, $clockOut, $timeOnDuty);
                $this->createManualAttendanceRecord($user, $absensi);

                return [
                    'success' => true,
                    'message' => 'Sesi sebelumnya ditutup. Absensi FiveM baru dimulai.',
                    'priority' => 'automatic',
                    'updated_record' => $absensi
                ];

            case 'overlapping_session':
                // Simpan data otomatis
                $absensi = $this->saveAutomaticAttendance($playerId, $playerName, $clockIn, $clockOut, $timeOnDuty);
                $absensi->update(['notes' => 'Tercatat otomatis via FiveM']);

                // Pastikan record attendance juga dibuat/diupdate dan displit jika cross-day
                $this->createManualAttendanceRecord($user, $absensi);

                return [
                    'success' => true,
                    'message' => 'Data absensi otomatis berhasil disimpan dan disinkronkan',
                    'priority' => 'automatic',
                    'data' => $absensi
                ];

            default:
                return [
                    'success' => false,
                    'message' => 'Konflik tidak dapat diselesaikan'
                ];
        }
    }

    /**
     * Simpan data absensi otomatis
     */
    private function saveAutomaticAttendance($playerId, $playerName, $clockIn, $clockOut, $timeOnDuty)
    {
        // 1. Jika ini adalah Clock Out, tutup SEMUA sesi aktif sebelumnya untuk player ini
        // Ini untuk membersihkan "zombie session" jika terjadi error sebelumnya
        if ($clockOut) {
            $activeSessions = Absensi::byPlayer($playerId)
                ->active()
                ->get();

            foreach ($activeSessions as $session) {
                $session->update([
                    'clock_out' => $clockOut,
                    'time_on_duty' => $timeOnDuty ?? $session->getFormattedDuration(),
                    'source' => 'automatic_cleanup'
                ]);
            }
        }

        // 2. Gunakan updateOrCreate untuk menyimpan data saat ini
        // Jika kriteria cocok (player_id & clock_in sama), update record tersebut
        return Absensi::updateOrCreate(
            [
                'player_id' => $playerId,
                'clock_in' => $clockIn
            ],
            [
                'player_name' => $playerName,
                'clock_out' => $clockOut,
                'time_on_duty' => $timeOnDuty,
                'source' => 'automatic'
            ]
        );
    }

    /**
     * Buat record di sistem manual untuk konsistensi
     */
    private function createManualAttendanceRecord($user, $absensi)
    {
        $workDate = Carbon::parse($absensi->clock_in)->toDateString();

        // Cek apakah sudah ada record untuk user ini di tanggal yang sama dengan clock_in yang sama
        $existingRecord = Attendance::where('user_id', $user->id)
            ->where('work_date', $workDate)
            ->where('clock_in', $absensi->clock_in)
            ->first();

        if ($existingRecord) {
            // Jika sudah ada, update saja
            $existingRecord->update([
                'clock_out'        => $absensi->clock_out,
                'is_active'        => !$absensi->clock_out,
                // session_duration = DETIK (untuk perhitungan akurat)
                'session_duration' => $absensi->clock_out ? $this->calculateDurationSeconds($absensi->clock_in, $absensi->clock_out) : null,
                // total_hours = MENIT (backward compatibility)
                'total_hours'      => $absensi->clock_out ? $this->calculateDuration($absensi->clock_in, $absensi->clock_out) : null
            ]);

            // Auto-split jika melewati tengah malam (cross-day)
            if ($existingRecord->clock_out && $existingRecord->isCrossDay()) {
                try {
                    $existingRecord->splitCrossDaySession();
                } catch (\Exception $e) {
                    Log::error('Failed to split cross-day in createManualAttendanceRecord (existing)', [
                        'attendance_id' => $existingRecord->id,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            if ($absensi->clock_out) {
                $user->update(['status' => 'offline']);
            } else {
                $user->update(['status' => 'working']);
            }

            return $existingRecord;
        }

        // Jika belum ada, buat baru
        $sessionNumber = Attendance::getNextSessionNumber($user->id, $workDate);

        $attendance = Attendance::create([
            'user_id'          => $user->id,
            'clock_in'         => $absensi->clock_in,
            'clock_out'        => $absensi->clock_out,
            'work_date'        => $workDate,
            'session_number'   => $sessionNumber,
            'session_type'     => 'work',
            'is_active'        => !$absensi->clock_out,
            // session_duration = DETIK (untuk perhitungan akurat)
            'session_duration' => $absensi->clock_out ? $this->calculateDurationSeconds($absensi->clock_in, $absensi->clock_out) : null,
            'notes'            => 'Generated from automatic attendance (FiveM)',
            // total_hours = MENIT (backward compatibility)
            'total_hours'      => $absensi->clock_out ? $this->calculateDuration($absensi->clock_in, $absensi->clock_out) : null,
            'source'           => 'fivem'
        ]);

        // Auto-split jika melewati tengah malam (cross-day)
        if ($attendance->clock_out && $attendance->isCrossDay()) {
            try {
                $attendance->splitCrossDaySession();
            } catch (\Exception $e) {
                Log::error('Failed to split cross-day in createManualAttendanceRecord (new)', [
                    'attendance_id' => $attendance->id,
                    'error' => $e->getMessage()
                ]);
            }
        }

        // Update user status to 'working' to match manual clock-in behavior
        // This ensures dashboard indicators (like status dots) update correctly
        // If clock_out is set, user is offline (session already ended)
        if ($absensi->clock_out) {
            $user->update(['status' => 'offline']);
        } else {
            $user->update(['status' => 'working']);
        }

        return $attendance;
    }

    /**
     * Hitung durasi dalam menit (untuk total_hours - backward compatibility)
     */
    private function calculateDuration($clockIn, $clockOut)
    {
        return Carbon::parse($clockIn)->diffInMinutes(Carbon::parse($clockOut));
    }

    /**
     * Hitung durasi dalam detik (untuk session_duration - nilai akurat)
     */
    private function calculateDurationSeconds($clockIn, $clockOut)
    {
        return Carbon::parse($clockIn)->diffInSeconds(Carbon::parse($clockOut));
    }

    /**
     * Get combined attendance data for user
     */
    public function getCombinedAttendanceData($userId, $dateFrom = null, $dateTo = null)
    {
        $dateFrom = $dateFrom ?? now()->startOfMonth();
        $dateTo = $dateTo ?? now()->endOfMonth();

        // Get manual attendance
        $manualAttendance = Attendance::forUser($userId)
            ->whereBetween('work_date', [$dateFrom, $dateTo])
            ->orderBy('work_date', 'desc')
            ->get();

        // Get automatic attendance (if user has player_id mapping)
        $user = User::find($userId);
        $automaticAttendance = collect();

        if ($user) {
            $identifiers = array_filter(array_unique([
                $user->staff_id,
                $user->citizen_id,
                $user->staff_id ? strtolower($user->staff_id) : null,
                $user->staff_id ? strtoupper($user->staff_id) : null,
                $user->citizen_id ? strtolower($user->citizen_id) : null,
                $user->citizen_id ? strtoupper($user->citizen_id) : null,
                $user->citizen_id ? 'char1:' . strtolower($user->citizen_id) : null,
                $user->citizen_id ? 'citizen:' . strtolower($user->citizen_id) : null,
            ]));

            if (!empty($identifiers)) {
                $automaticAttendance = Absensi::whereIn('player_id', $identifiers)
                    ->whereBetween('clock_in', [$dateFrom, $dateTo])
                    ->orderBy('clock_in', 'desc')
                    ->get();
            }
        }

        return [
            'manual' => $manualAttendance,
            'automatic' => $automaticAttendance,
            'combined' => $this->mergeAttendanceData($manualAttendance, $automaticAttendance)
        ];
    }

    /**
     * Merge manual and automatic attendance data
     */
    private function mergeAttendanceData($manual, $automatic)
    {
        $combined = collect();

        // Add manual attendance
        foreach ($manual as $record) {
            $duration = method_exists($record, 'calculateTotalHours')
                ? $record->calculateTotalHours()
                : ($record->session_duration ?? 0);
            $durationFormatted = method_exists($record, 'getFormattedDuration')
                ? $record->getFormattedDuration()
                : gmdate('H:i:s', (int)($record->session_duration ?? 0));

            $combined->push([
                'type' => 'manual',
                'id' => $record->id,
                'clock_in' => $record->clock_in,
                'clock_out' => $record->clock_out,
                'duration' => $duration,
                'duration_formatted' => $durationFormatted,
                'source' => 'Manual System',
                'notes' => $record->notes
            ]);
        }

        // Add automatic attendance
        foreach ($automatic as $record) {
            $durationSeconds = method_exists($record, 'getDurationInSeconds')
                ? $record->getDurationInSeconds()
                : (isset($record->time_on_duty) ? \App\Helpers\TimeHelper::timeToSeconds($record->time_on_duty) : 0);
            $combined->push([
                'type' => 'automatic',
                'id' => $record->id,
                'clock_in' => $record->clock_in,
                'clock_out' => $record->clock_out,
                'duration' => $durationSeconds,
                'duration_formatted' => $durationSeconds ? gmdate('H:i:s', $durationSeconds) : '00:00:00',
                'source' => 'FiveM System',
                'notes' => $record->notes ?? 'Automatic from FiveM'
            ]);
        }

        return $combined->sortByDesc('clock_in');
    }

    /**
     * Get total work hours for user (combined manual + automatic)
     */
    public function getTotalWorkHours($userId, $period = 'month')
    {
        $dateFrom = $this->getPeriodStart($period);
        $dateTo = $this->getPeriodEnd($period);

        $data = $this->getCombinedAttendanceData($userId, $dateFrom, $dateTo);

        $totalMinutes = 0;

        // Calculate from manual attendance
        foreach ($data['manual'] as $record) {
            if ($record->session_duration) {
                $totalMinutes += $record->session_duration;
            }
        }

        // Calculate from automatic attendance
        foreach ($data['automatic'] as $record) {
            if ($record->time_on_duty) {
                $timeParts = explode(':', $record->time_on_duty);
                $totalMinutes += ($timeParts[0] * 60) + $timeParts[1] + ($timeParts[2] / 60);
            }
        }

        return [
            'total_minutes' => $totalMinutes,
            'total_hours' => round($totalMinutes / 60, 2),
            'formatted_time' => $this->formatTime($totalMinutes)
        ];
    }

    /**
     * Get period start date
     */
    private function getPeriodStart($period)
    {
        switch ($period) {
            case 'week':
                return now()->startOfWeek();
            case 'month':
                return now()->startOfMonth();
            case 'year':
                return now()->startOfYear();
            default:
                return now()->startOfMonth();
        }
    }

    /**
     * Get period end date
     */
    private function getPeriodEnd($period)
    {
        switch ($period) {
            case 'week':
                return now()->endOfWeek();
            case 'month':
                return now()->endOfMonth();
            case 'year':
                return now()->endOfYear();
            default:
                return now()->endOfMonth();
        }
    }

    /**
     * Format time in HH:MM:SS
     */
    private function formatTime($minutes)
    {
        $hours = floor($minutes / 60);
        $remainingMinutes = fmod($minutes, 60);
        $seconds = round(($remainingMinutes - floor($remainingMinutes)) * 60);

        return sprintf('%02d:%02d:%02d', $hours, floor($remainingMinutes), (int)$seconds);
    }

    /**
     * Sinkronkan riwayat absensi FiveM terdahulu yang cocok dengan user (Retroactive Auto-Sync)
     * Dipanggil otomatis saat staf menyimpan profil / memperbarui Citizen ID.
     */
    public function syncUserPastAbsensi(User $user): int
    {
        $citId = trim((string)($user->citizen_id ?: $user->staff_id));
        if (empty($citId)) {
            return 0;
        }

        $stripped = preg_replace('/^(char\d+:|citizen:|cid:|id:|license:|license2:|steam:|discord:|qbus:|qb:|esx:|rh:|alta:|medic:|ems:)/i', '', strtolower($citId));
        $stripped = trim(str_replace(['#', ' ', '-', '.', ':'], '', $stripped));

        $variants = array_filter(array_unique([
            $citId,
            strtolower($citId),
            strtoupper($citId),
            $stripped,
            strtoupper($stripped),
            'char1:' . $stripped,
            'char2:' . $stripped,
            'citizen:' . $stripped,
        ]));

        $absensiQuery = Absensi::whereIn('player_id', $variants);
        if (!empty($user->name) && strlen(trim($user->name)) >= 3) {
            $absensiQuery->orWhere('player_name', 'LIKE', '%' . trim($user->name) . '%');
        }

        $records = $absensiQuery->orderBy('clock_in', 'asc')->get();
        $synced = 0;

        foreach ($records as $record) {
            // Cek apakah sudah ada di attendances
            $exists = Attendance::where('user_id', $user->id)
                ->where('clock_in', $record->clock_in)
                ->first();

            if (!$exists) {
                $this->createManualAttendanceRecord($user, $record);
                $synced++;
            } else {
                // Update session_duration & clock_out jika record di attendances belum lengkap
                if ($record->clock_out && (!$exists->clock_out || is_null($exists->session_duration))) {
                    $exists->update([
                        'clock_out'        => $record->clock_out,
                        'is_active'        => false,
                        'session_duration' => $this->calculateDurationSeconds($record->clock_in, $record->clock_out),
                        'total_hours'      => $this->calculateDuration($record->clock_in, $record->clock_out),
                    ]);
                    $synced++;
                }
            }

            if ($record->source === 'unmapped') {
                $record->update([
                    'source' => 'automatic',
                    'notes'  => 'Tersinkronisasi otomatis dengan akun ' . $user->name . ' (' . ($user->citizen_id ?: $user->staff_id) . ')'
                ]);
            }
        }

        return $synced;
    }

    /**
     * Integrasi aman untuk data absensi historis / backfill (dari artisan absensi:pull).
     *
     * Berbeda dari integrateAttendanceData() (real-time):
     * - TIDAK menutup atau mengganggu sesi aktif player hari ini
     * - TIDAK menimpa kolom users.status (working/offline)
     * - Idempoten (anti-duplikat berdasarkan toleransi +-60 detik di absensi & attendances)
     * - Mendukung mode dry_run tanpa menulis ke database
     * - Tetap menjalankan auto-split cross-day jika sesi melewati tengah malam
     */
    public function integrateHistoricalAttendance(
        string $playerId,
        string $playerName,
        string $clockIn,
        ?string $clockOut = null,
        ?string $timeOnDuty = null,
        array $options = []
    ): array {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $ignoreLeave = (bool) ($options['ignore_leave'] ?? false);
        $sourceLabel = (string) ($options['source_label'] ?? 'fivem_pull');

        try {
            $cin = Carbon::parse($clockIn);
            $cout = $clockOut ? Carbon::parse($clockOut) : null;

            if ($cout && $cout->lt($cin)) {
                if ($cin->diffInSeconds($cout) <= 15) {
                    $cout = $cin->copy();
                } else {
                    return [
                        'status' => 'error',
                        'message' => 'clock_out lebih awal daripada clock_in',
                    ];
                }
            }

            // Hitung time_on_duty bila kosong & ada clock_out
            if (!$timeOnDuty && $cout) {
                $secs = max(0, $cin->diffInSeconds($cout));
                $timeOnDuty = sprintf('%02d:%02d:%02d', intdiv($secs, 3600), intdiv($secs % 3600, 60), $secs % 60);
            }

            $user = $this->findUserByPlayerId($playerId, $playerName);

            // Cek duplikat di tabel absensi (toleransi +-60 detik)
            $existingAbsensi = Absensi::byPlayer($playerId)
                ->whereBetween('clock_in', [$cin->copy()->subSeconds(60), $cin->copy()->addSeconds(60)])
                ->first();

            if (!$user) {
                if ($existingAbsensi) {
                    if (!$existingAbsensi->clock_out && $cout) {
                        if (!$dryRun) {
                            $existingAbsensi->update([
                                'clock_out'    => $cout,
                                'time_on_duty' => $timeOnDuty,
                                'notes'        => trim(($existingAbsensi->notes ?? '') . ' [Updated via absensi:pull]'),
                            ]);
                        }
                        return [
                            'status'  => 'updated',
                            'mapped'  => false,
                            'message' => 'Unmapped absensi diperbarui clock_out',
                        ];
                    }

                    return [
                        'status'  => 'skipped',
                        'reason'  => 'duplicate',
                        'mapped'  => false,
                        'message' => 'Sudah tercatat (unmapped duplicate)',
                    ];
                }

                if (!$dryRun) {
                    Absensi::create([
                        'player_id'    => $playerId,
                        'player_name'  => $playerName,
                        'clock_in'     => $cin,
                        'clock_out'    => $cout,
                        'time_on_duty' => $timeOnDuty,
                        'source'       => 'unmapped',
                        'notes'        => 'Menunggu verifikasi profil / Citizen ID (via ' . $sourceLabel . ')',
                    ]);
                }

                return [
                    'status'  => 'unmapped',
                    'mapped'  => false,
                    'message' => 'Tersimpan sebagai unmapped (profil web belum cocok)',
                ];
            }

            // Cek cuti yang disetujui pada tanggal duty
            $dutyDate = $cin->toDateString();
            if (!$ignoreLeave && LeaveRequest::isOnLeave($user->id, $dutyDate)) {
                return [
                    'status'    => 'skipped',
                    'reason'    => 'on_leave',
                    'mapped'    => true,
                    'user_id'   => $user->id,
                    'user_name' => $user->name,
                    'message'   => $user->name . ' sedang cuti pada ' . $dutyDate,
                ];
            }

            // Cek duplikat di tabel attendances (toleransi +-60 detik pada clock_in)
            $existingAttendance = Attendance::forUser($user->id)
                ->whereBetween('clock_in', [$cin->copy()->subSeconds(60), $cin->copy()->addSeconds(60)])
                ->first();

            if ($existingAttendance) {
                $updatedSomething = false;

                if (!$existingAttendance->clock_out && $cout) {
                    if (!$dryRun) {
                        $durationSeconds = max(0, $existingAttendance->clock_in->diffInSeconds($cout));
                        $existingAttendance->update([
                            'clock_out'        => $cout,
                            'is_active'        => false,
                            'session_duration' => $durationSeconds,
                            'total_hours'      => max(1, (int) floor($durationSeconds / 60)),
                            'notes'            => trim(($existingAttendance->notes ?? '') . ' [Closed via ' . $sourceLabel . ']'),
                        ]);
                        if ($existingAttendance->isCrossDay()) {
                            $existingAttendance->splitCrossDaySession();
                        }
                    }
                    $updatedSomething = true;
                }

                if (!$existingAbsensi && !$dryRun) {
                    Absensi::create([
                        'player_id'    => $playerId,
                        'player_name'  => $playerName,
                        'clock_in'     => $cin,
                        'clock_out'    => $cout,
                        'time_on_duty' => $timeOnDuty,
                        'source'       => $sourceLabel,
                        'notes'        => 'Backfill sync (' . $sourceLabel . ')',
                    ]);
                } elseif ($existingAbsensi && !$existingAbsensi->clock_out && $cout) {
                    if (!$dryRun) {
                        $existingAbsensi->update([
                            'clock_out'    => $cout,
                            'time_on_duty' => $timeOnDuty,
                        ]);
                    }
                    $updatedSomething = true;
                }

                return [
                    'status'    => $updatedSomething ? 'updated' : 'skipped',
                    'reason'    => $updatedSomething ? 'closed_open_session' : 'duplicate',
                    'mapped'    => true,
                    'user_id'   => $user->id,
                    'user_name' => $user->name,
                    'message'   => $updatedSomething ? 'Sesi lama diperbarui dengan clock_out' : 'Sudah ada di attendances',
                ];
            }

            if ($dryRun) {
                return [
                    'status'    => 'imported',
                    'mapped'    => true,
                    'user_id'   => $user->id,
                    'user_name' => $user->name,
                    'message'   => '[DRY-RUN] Akan diimpor untuk ' . $user->name,
                ];
            }

            \DB::transaction(function () use ($user, $playerId, $playerName, $cin, $cout, $timeOnDuty, $sourceLabel, $existingAbsensi, $dutyDate) {
                if (!$existingAbsensi) {
                    Absensi::create([
                        'player_id'    => $playerId,
                        'player_name'  => $playerName,
                        'clock_in'     => $cin,
                        'clock_out'    => $cout,
                        'time_on_duty' => $timeOnDuty,
                        'source'       => $sourceLabel,
                        'notes'        => 'Pulled via ' . $sourceLabel,
                    ]);
                } elseif (!$existingAbsensi->clock_out && $cout) {
                    $existingAbsensi->update([
                        'clock_out'    => $cout,
                        'time_on_duty' => $timeOnDuty,
                    ]);
                }

                $durationSeconds = $cout ? max(0, $cin->diffInSeconds($cout)) : null;
                $sessionNumber = Attendance::getNextSessionNumber($user->id, $dutyDate);

                $attendance = Attendance::create([
                    'user_id'          => $user->id,
                    'clock_in'         => $cin,
                    'clock_out'        => $cout,
                    'work_date'        => $dutyDate,
                    'session_number'   => $sessionNumber,
                    'session_type'     => 'work',
                    'is_active'        => $cout === null,
                    'session_duration' => $durationSeconds,
                    'total_hours'      => $durationSeconds !== null ? max(1, (int) floor($durationSeconds / 60)) : null,
                    'notes'            => 'Pulled automatically via ' . $sourceLabel,
                    'source'           => 'fivem',
                ]);

                if ($attendance->clock_out && $attendance->isCrossDay()) {
                    try {
                        $attendance->splitCrossDaySession();
                    } catch (\Throwable $e) {
                        Log::error('[AttendancePull] Failed to split cross-day historical session', [
                            'attendance_id' => $attendance->id,
                            'error'         => $e->getMessage(),
                        ]);
                    }
                }
            });

            return [
                'status'    => 'imported',
                'mapped'    => true,
                'user_id'   => $user->id,
                'user_name' => $user->name,
                'message'   => 'Berhasil diimpor untuk ' . $user->name,
            ];
        } catch (\Throwable $e) {
            Log::error('[AttendancePull] Historical integration failed', [
                'player_id' => $playerId,
                'clock_in'  => $clockIn,
                'error'     => $e->getMessage(),
            ]);

            return [
                'status'  => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }
}
