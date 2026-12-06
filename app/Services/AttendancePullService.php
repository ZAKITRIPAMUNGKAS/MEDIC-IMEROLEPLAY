<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class AttendancePullService
{
    public const MAX_PAGES = 50;
    public const TIMEZONE = 'Asia/Jakarta';

    public function __construct(
        protected AttendanceIntegrationService $integrationService
    ) {}

    /**
     * Pull attendance records from configured source and sync into DB.
     *
     * @param  array{
     *   source: string,
     *   from: Carbon,
     *   to: Carbon,
     *   url?: ?string,
     *   api_key?: ?string,
     *   auth?: ?string,
     *   channel_id?: ?string,
     *   bot_token?: ?string,
     *   file?: ?string,
     *   job?: ?string,
     *   dry_run?: bool,
     *   ignore_leave?: bool,
     * } $options
     */
    public function pull(array $options): array
    {
        $source = strtolower(trim((string) ($options['source'] ?? 'api')));
        $from = ($options['from'] instanceof Carbon ? $options['from']->copy() : Carbon::parse($options['from'], self::TIMEZONE))->startOfDay();
        $to = ($options['to'] instanceof Carbon ? $options['to']->copy() : Carbon::parse($options['to'], self::TIMEZONE))->endOfDay();

        if ($to->lt($from)) {
            throw new RuntimeException('Tanggal akhir (--to) tidak boleh lebih awal dari tanggal mulai (--from).');
        }

        $rawRecords = match ($source) {
            'api'     => $this->fetchFromApi($from, $to, $options),
            'discord' => $this->fetchFromDiscord($from, $to, $options),
            'file'    => $this->fetchFromFile($from, $to, $options),
            default   => throw new RuntimeException("Sumber tidak dikenal: {$source}. Gunakan: api, discord, atau file."),
        };

        $normalized = $this->normalizeAndPairRecords($rawRecords, $from, $to, $options['job'] ?? null);

        $stats = [
            'source'          => $source,
            'from'            => $from->toDateTimeString(),
            'to'              => $to->toDateTimeString(),
            'dry_run'         => (bool) ($options['dry_run'] ?? false),
            'fetched_raw'     => count($rawRecords),
            'parsed_sessions' => count($normalized),
            'imported'        => 0,
            'updated'         => 0,
            'skipped_dup'     => 0,
            'skipped_leave'   => 0,
            'unmapped'        => 0,
            'errors'          => 0,
            'samples'         => [],
            'error_details'   => [],
        ];

        $sourceLabel = match ($source) {
            'discord' => 'discord_pull',
            'file'    => 'file_pull',
            default   => 'fivem_pull',
        };

        foreach ($normalized as $rec) {
            $res = $this->integrationService->integrateHistoricalAttendance(
                $rec['player_id'],
                $rec['player_name'],
                $rec['clock_in'],
                $rec['clock_out'],
                $rec['time_on_duty'],
                [
                    'dry_run'      => (bool) ($options['dry_run'] ?? false),
                    'ignore_leave' => (bool) ($options['ignore_leave'] ?? false),
                    'source_label' => $sourceLabel,
                ]
            );

            $status = $res['status'] ?? 'error';
            $reason = $res['reason'] ?? null;

            if ($status === 'imported') {
                $stats['imported']++;
            } elseif ($status === 'updated') {
                $stats['updated']++;
            } elseif ($status === 'unmapped') {
                $stats['unmapped']++;
            } elseif ($status === 'skipped' && $reason === 'on_leave') {
                $stats['skipped_leave']++;
            } elseif ($status === 'skipped') {
                $stats['skipped_dup']++;
            } else {
                $stats['errors']++;
                if (count($stats['error_details']) < 20) {
                    $stats['error_details'][] = sprintf(
                        '%s (%s) @ %s: %s',
                        $rec['player_id'],
                        $rec['player_name'],
                        $rec['clock_in'],
                        $res['message'] ?? 'Unknown error'
                    );
                }
            }

            if (count($stats['samples']) < 15) {
                $stats['samples'][] = [
                    'player_id'   => $rec['player_id'],
                    'player_name' => $rec['player_name'],
                    'clock_in'    => $rec['clock_in'],
                    'clock_out'   => $rec['clock_out'] ?? '-',
                    'duration'    => $rec['time_on_duty'] ?? '-',
                    'result'      => strtoupper($status) . ($reason ? " ({$reason})" : ''),
                ];
            }
        }

        Log::info('[AttendancePull] Sync finished', [
            'source'          => $source,
            'from'            => $stats['from'],
            'to'              => $stats['to'],
            'dry_run'         => $stats['dry_run'],
            'parsed_sessions' => $stats['parsed_sessions'],
            'imported'        => $stats['imported'],
            'updated'         => $stats['updated'],
            'skipped_dup'     => $stats['skipped_dup'],
            'unmapped'        => $stats['unmapped'],
            'errors'          => $stats['errors'],
        ]);

        return $stats;
    }

    /**
     * Fetch attendance history from FiveM HTTP GET endpoint (supports pagination).
     */
    protected function fetchFromApi(Carbon $from, Carbon $to, array $options): array
    {
        $url = trim((string) ($options['url'] ?? config('services.fivem.duty_history_url')));
        if ($url === '') {
            throw new RuntimeException(
                'URL endpoint GET FiveM belum diisi. Set FIVEM_DUTY_HISTORY_URL di .env atau gunakan --url=https://...'
            );
        }

        $parsedUrl = parse_url($url);
        $scheme = strtolower((string) ($parsedUrl['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || empty($parsedUrl['host'])) {
            throw new RuntimeException('URL endpoint GET tidak valid. Wajib menggunakan http:// atau https://.');
        }

        $apiKey = trim((string) ($options['api_key'] ?? config('services.fivem.duty_history_key') ?? ''));
        $authMode = strtolower(trim((string) ($options['auth'] ?? config('services.fivem.duty_history_auth', 'api_key'))));
        $job = $options['job'] ?? config('services.fivem.duty_history_job');
        $timeout = max(5, (int) config('services.fivem.duty_history_timeout', 30));
        $days = max(1, (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1);

        $baseQuery = [
            'from'       => $from->toDateString(),
            'to'         => $to->toDateString(),
            'date_from'  => $from->toDateString(),
            'date_to'    => $to->toDateString(),
            'start_date' => $from->toDateString(),
            'end_date'   => $to->toDateString(),
            'days'       => $days,
            'limit'      => 500,
        ];

        if (!empty($job)) {
            $baseQuery['job'] = (string) $job;
        }
        if ($apiKey !== '' && $authMode === 'query') {
            $baseQuery['api_key'] = $apiKey;
        }

        $headers = ['Accept' => 'application/json'];
        if ($apiKey !== '') {
            if ($authMode === 'bearer') {
                $headers['Authorization'] = 'Bearer ' . $apiKey;
            } elseif ($authMode !== 'query') {
                $headers['X-API-Key'] = $apiKey;
            }
        }

        $allItems = [];
        $page = 1;
        $nextUrl = null;

        while ($page <= self::MAX_PAGES) {
            $req = Http::timeout($timeout)->withHeaders($headers);

            if ($nextUrl) {
                $response = $req->get($nextUrl);
            } else {
                $query = $baseQuery;
                if ($page > 1) {
                    $query['page'] = $page;
                }
                $response = $req->get($url, $query);
            }

            if (!$response->successful()) {
                $bodyPreview = mb_substr(trim((string) $response->body()), 0, 250);
                throw new RuntimeException("Gagal menarik data dari API FiveM (HTTP {$response->status()}): {$bodyPreview}");
            }

            $payload = $response->json();
            if (!is_array($payload)) {
                throw new RuntimeException('Response API FiveM bukan JSON array/object yang valid.');
            }

            $items = $this->extractItemsArray($payload);
            foreach ($items as $item) {
                if (is_array($item)) {
                    $allItems[] = $item;
                }
            }

            // Detect pagination
            $nextUrl = null;
            if (!empty($payload['next_page_url']) && is_string($payload['next_page_url'])) {
                $nextUrl = $payload['next_page_url'];
                $page++;
                continue;
            }
            if (!empty($payload['pagination']['has_next'])) {
                $page++;
                continue;
            }
            if (isset($payload['current_page'], $payload['last_page']) && (int) $payload['current_page'] < (int) $payload['last_page']) {
                $page++;
                continue;
            }

            break;
        }

        return $allItems;
    }

    /**
     * Fetch duty log messages from a Discord channel via Discord REST API v10.
     */
    protected function fetchFromDiscord(Carbon $from, Carbon $to, array $options): array
    {
        $botToken = trim((string) ($options['bot_token'] ?? config('services.discord.bot_token') ?? ''));
        $channelId = trim((string) ($options['channel_id'] ?? config('services.discord.duty_channel_id') ?? ''));

        if ($botToken === '') {
            throw new RuntimeException('DISCORD_BOT_TOKEN belum diatur di .env (atau lewat --api-key).');
        }
        if ($channelId === '' || !preg_match('/^\d{15,25}$/', $channelId)) {
            throw new RuntimeException('DISCORD_DUTY_CHANNEL_ID tidak valid atau belum diatur (gunakan --channel=123456789012345678).');
        }

        $timeout = max(5, (int) config('services.fivem.duty_history_timeout', 30));
        $records = [];
        $beforeId = null;
        $page = 0;

        while ($page < self::MAX_PAGES) {
            $page++;
            $query = ['limit' => 100];
            if ($beforeId) {
                $query['before'] = $beforeId;
            }

            $response = Http::timeout($timeout)
                ->withHeaders([
                    'Authorization' => 'Bot ' . $botToken,
                    'Accept'        => 'application/json',
                ])
                ->get("https://discord.com/api/v10/channels/{$channelId}/messages", $query);

            if (!$response->successful()) {
                $bodyPreview = mb_substr(trim((string) $response->body()), 0, 250);
                throw new RuntimeException("Gagal menarik pesan Discord (HTTP {$response->status()}): {$bodyPreview}");
            }

            $messages = $response->json();
            if (!is_array($messages) || empty($messages)) {
                break;
            }

            $reachedOlderThanFrom = false;
            foreach ($messages as $msg) {
                if (!is_array($msg) || empty($msg['id'])) {
                    continue;
                }
                $beforeId = (string) $msg['id'];

                $msgTime = !empty($msg['timestamp'])
                    ? Carbon::parse($msg['timestamp'])->setTimezone(self::TIMEZONE)
                    : null;

                if ($msgTime && $msgTime->lt($from)) {
                    $reachedOlderThanFrom = true;
                    continue;
                }
                if ($msgTime && $msgTime->gt($to->copy()->addHours(2))) {
                    continue;
                }

                $parsed = $this->parseDiscordMessage($msg, $msgTime);
                if ($parsed) {
                    $records[] = $parsed;
                }
            }

            if ($reachedOlderThanFrom || count($messages) < 100) {
                break;
            }
        }

        return $records;
    }

    /**
     * Read attendance history from a local JSON file export.
     */
    protected function fetchFromFile(Carbon $from, Carbon $to, array $options): array
    {
        $filePath = trim((string) ($options['file'] ?? ''));
        if ($filePath === '') {
            throw new RuntimeException('Path file JSON belum diisi. Gunakan --file=storage/app/duty_export.json');
        }

        if (!is_file($filePath)) {
            $relative = base_path($filePath);
            if (is_file($relative)) {
                $filePath = $relative;
            } else {
                throw new RuntimeException("File JSON tidak ditemukan: {$filePath}");
            }
        }

        $raw = file_get_contents($filePath);
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Isi file {$filePath} bukan JSON array/object yang valid.");
        }

        return $this->extractItemsArray($decoded);
    }

    /**
     * Extract items list from various common API response wrappers.
     */
    protected function extractItemsArray(array $payload): array
    {
        if (array_is_list($payload)) {
            return $payload;
        }

        foreach (['data', 'records', 'logs', 'sessions', 'items', 'duty_logs', 'absensi'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                if (array_is_list($payload[$key])) {
                    return $payload[$key];
                }
                if (isset($payload[$key]['data']) && is_array($payload[$key]['data'])) {
                    return $payload[$key]['data'];
                }
            }
        }

        return [];
    }

    /**
     * Parse a single Discord log message (embed fields or plain text) into a raw duty record.
     */
    protected function parseDiscordMessage(array $msg, ?Carbon $msgTime): ?array
    {
        $fields = [];
        $textBlocks = [];

        if (!empty($msg['content']) && is_string($msg['content'])) {
            $textBlocks[] = $msg['content'];
        }

        if (!empty($msg['embeds']) && is_array($msg['embeds'])) {
            foreach ($msg['embeds'] as $embed) {
                if (!is_array($embed)) {
                    continue;
                }
                if (!empty($embed['title'])) {
                    $textBlocks[] = (string) $embed['title'];
                }
                if (!empty($embed['description'])) {
                    $textBlocks[] = (string) $embed['description'];
                }
                if (!empty($embed['fields']) && is_array($embed['fields'])) {
                    foreach ($embed['fields'] as $field) {
                        if (!is_array($field)) {
                            continue;
                        }
                        $k = strtolower(trim(strip_tags((string) ($field['name'] ?? ''))));
                        $v = trim(str_replace(['`', '**', '*'], '', (string) ($field['value'] ?? '')));
                        if ($k !== '' && $v !== '') {
                            $fields[$k] = $v;
                        }
                    }
                }
            }
        }

        $combinedText = implode("\n", $textBlocks);
        $combinedClean = str_replace(['`', '**', '*'], '', $combinedText);

        // Extract key: value lines from description/content
        foreach (preg_split('/\r?\n/', $combinedClean) ?: [] as $line) {
            if (preg_match('/^\s*([^:]{2,40})\s*:\s*(.+)$/', $line, $m)) {
                $k = strtolower(trim($m[1]));
                $v = trim($m[2]);
                if (!isset($fields[$k]) && $v !== '') {
                    $fields[$k] = $v;
                }
            }
        }

        $findField = function (array $needles) use ($fields): ?string {
            foreach ($fields as $key => $val) {
                foreach ($needles as $needle) {
                    if (str_contains($key, $needle)) {
                        return $val;
                    }
                }
            }
            return null;
        };

        $playerId = $findField(['citizen id', 'citizen_id', 'citizenid', 'player id', 'player_id', 'staff id', 'cid', 'identifier', 'license']);
        $playerName = $findField(['player name', 'player_name', 'nama', 'staff', 'character', 'player', 'medic', 'petugas', 'name']);
        $clockIn = $findField(['clock in', 'clock_in', 'mulai', 'on duty', 'start', 'masuk']);
        $clockOut = $findField(['clock out', 'clock_out', 'selesai', 'off duty', 'end', 'keluar']);
        $duration = $findField(['time on duty', 'time_on_duty', 'durasi', 'duration', 'lama duty', 'total']);
        $job = $findField(['job', 'pekerjaan', 'divisi', 'department']);

        // Detect action type from title/text
        $lowerText = strtolower($combinedClean);
        $action = null;
        if (preg_match('/\b(clock[\s_-]?out|off[\s_-]?duty|selesai\s+duty|keluar\s+duty)\b/i', $lowerText)) {
            $action = 'clock_out';
        } elseif (preg_match('/\b(clock[\s_-]?in|on[\s_-]?duty|mulai\s+duty|masuk\s+duty)\b/i', $lowerText)) {
            $action = 'clock_in';
        }

        if (!$playerId && !$playerName) {
            return null;
        }

        // Fill fallback timestamp from Discord message timestamp when single event log
        if (!$clockIn && !$clockOut && $msgTime) {
            if ($action === 'clock_out') {
                $clockOut = $msgTime->toDateTimeString();
            } else {
                $clockIn = $msgTime->toDateTimeString();
            }
        } elseif ($action === 'clock_out' && !$clockOut && $msgTime) {
            $clockOut = $msgTime->toDateTimeString();
        } elseif ($action === 'clock_in' && !$clockIn && $msgTime) {
            $clockIn = $msgTime->toDateTimeString();
        }

        return [
            'player_id'    => $playerId ?: $playerName,
            'player_name'  => $playerName ?: $playerId,
            'action'       => $action,
            'clock_in'     => $clockIn,
            'clock_out'    => $clockOut,
            'time_on_duty' => $duration,
            'job'          => $job,
        ];
    }

    /**
     * Normalize varied API/Discord/file field names, filter by date range & job,
     * and pair separate clock_in/clock_out event logs if needed.
     */
    public function normalizeAndPairRecords(array $rawRecords, Carbon $from, Carbon $to, ?string $jobFilter = null): array
    {
        $jobFilterNorm = $jobFilter !== null && trim($jobFilter) !== '' ? strtolower(trim($jobFilter)) : null;

        $completedSessions = [];
        $openEvents = [];

        foreach ($rawRecords as $item) {
            if (!is_array($item)) {
                continue;
            }

            // Optional job filter
            $itemJob = $this->firstNonEmpty($item, ['job', 'job_name', 'department', 'faction']);
            if ($jobFilterNorm !== null && $itemJob !== null) {
                if (!str_contains(strtolower((string) $itemJob), $jobFilterNorm)) {
                    continue;
                }
            }

            $playerId = $this->firstNonEmpty($item, ['player_id', 'citizen_id', 'citizenid', 'staff_id', 'identifier', 'cid', 'license']);
            $playerName = $this->firstNonEmpty($item, ['player_name', 'name', 'char_name', 'character_name', 'staff_name', 'fullname', 'full_name']);

            if ($playerId === null && $playerName === null) {
                continue;
            }
            $playerId = trim(strip_tags((string) ($playerId ?? $playerName)));
            $playerName = trim(strip_tags((string) ($playerName ?? $playerId)));

            $action = strtolower(trim((string) ($this->firstNonEmpty($item, ['action', 'event', 'type', 'status']) ?? '')));
            $rawClockIn = $this->firstNonEmpty($item, ['clock_in', 'start_time', 'duty_start', 'in_time', 'started_at', 'on_duty_at']);
            $rawClockOut = $this->firstNonEmpty($item, ['clock_out', 'end_time', 'duty_end', 'out_time', 'ended_at', 'off_duty_at']);
            $rawDuration = $this->firstNonEmpty($item, ['time_on_duty', 'duration', 'duration_seconds', 'duration_sec', 'seconds', 'duty_seconds', 'minutes']);

            $clockIn = $this->parseTimestamp($rawClockIn);
            $clockOut = $this->parseTimestamp($rawClockOut);
            $durationSec = $this->parseDurationToSeconds($rawDuration, array_key_exists('minutes', $item) && $rawDuration === $item['minutes']);

            // If a single generic timestamp is provided with action
            if (!$clockIn && !$clockOut) {
                $genericTs = $this->parseTimestamp($this->firstNonEmpty($item, ['timestamp', 'created_at', 'time', 'logged_at']));
                if ($genericTs) {
                    if (in_array($action, ['clock_out', 'off_duty', 'offduty', 'end'], true)) {
                        $clockOut = $genericTs;
                    } else {
                        $clockIn = $genericTs;
                    }
                }
            }

            // Reconstruct missing clock_in or clock_out using duration
            if (!$clockIn && $clockOut && $durationSec !== null && $durationSec > 0) {
                $clockIn = $clockOut->copy()->subSeconds($durationSec);
            } elseif ($clockIn && !$clockOut && $durationSec !== null && $durationSec > 0) {
                $clockOut = $clockIn->copy()->addSeconds($durationSec);
            }

            // Case A: Paired/complete session (has both clock_in and clock_out)
            if ($clockIn && $clockOut) {
                if ($clockIn->lt($from) || $clockIn->gt($to)) {
                    continue;
                }
                $secs = max(0, $clockIn->diffInSeconds($clockOut));
                $completedSessions[] = [
                    'player_id'    => $playerId,
                    'player_name'  => $playerName,
                    'clock_in'     => $clockIn->toDateTimeString(),
                    'clock_out'    => $clockOut->toDateTimeString(),
                    'time_on_duty' => $this->formatSeconds($secs),
                ];
                continue;
            }

            // Case B: Separate event stream (only clock_in or only clock_out)
            if ($clockIn || $clockOut) {
                $openEvents[] = [
                    'player_id'   => $playerId,
                    'player_name' => $playerName,
                    'type'        => $clockOut ? 'clock_out' : 'clock_in',
                    'time'        => $clockOut ?? $clockIn,
                ];
            }
        }

        // Pair separate clock_in / clock_out events chronologically per player
        if (!empty($openEvents)) {
            usort($openEvents, fn ($a, $b) => $a['time']->timestamp <=> $b['time']->timestamp);
            $activeByPlayer = [];

            foreach ($openEvents as $ev) {
                $key = strtolower($ev['player_id']);
                if ($ev['type'] === 'clock_in') {
                    $activeByPlayer[$key] = $ev;
                } elseif ($ev['type'] === 'clock_out' && isset($activeByPlayer[$key])) {
                    $inEv = $activeByPlayer[$key];
                    unset($activeByPlayer[$key]);

                    $cin = $inEv['time'];
                    $cout = $ev['time'];
                    if ($cout->gte($cin) && $cin->gte($from) && $cin->lte($to)) {
                        $secs = max(0, $cin->diffInSeconds($cout));
                        $completedSessions[] = [
                            'player_id'    => $inEv['player_id'],
                            'player_name'  => $inEv['player_name'] ?: $ev['player_name'],
                            'clock_in'     => $cin->toDateTimeString(),
                            'clock_out'    => $cout->toDateTimeString(),
                            'time_on_duty' => $this->formatSeconds($secs),
                        ];
                    }
                }
            }

            // Remaining unmatched clock_in inside range (still active / open session)
            foreach ($activeByPlayer as $inEv) {
                $cin = $inEv['time'];
                if ($cin->gte($from) && $cin->lte($to)) {
                    $completedSessions[] = [
                        'player_id'    => $inEv['player_id'],
                        'player_name'  => $inEv['player_name'],
                        'clock_in'     => $cin->toDateTimeString(),
                        'clock_out'    => null,
                        'time_on_duty' => null,
                    ];
                }
            }
        }

        usort($completedSessions, fn ($a, $b) => strcmp($a['clock_in'], $b['clock_in']));

        return $completedSessions;
    }

    protected function firstNonEmpty(array $item, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $item) && $item[$key] !== null && $item[$key] !== '') {
                return $item[$key];
            }
        }
        return null;
    }

    protected function parseTimestamp(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                $num = (int) $value;
                // Handle millisecond Unix timestamps
                if ($num > 9999999999) {
                    $num = (int) floor($num / 1000);
                }
                if ($num <= 0) {
                    return null;
                }
                return Carbon::createFromTimestamp($num, self::TIMEZONE);
            }

            $str = trim((string) $value);
            // Support Discord timestamp tag <t:1733456789:F>
            if (preg_match('/<t:(\d{9,12})(?::[a-zA-Z])?>/', $str, $m)) {
                return Carbon::createFromTimestamp((int) $m[1], self::TIMEZONE);
            }

            return Carbon::parse($str, self::TIMEZONE)->setTimezone(self::TIMEZONE);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function parseDurationToSeconds(mixed $value, bool $isMinutesField = false): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $num = max(0, (int) round((float) $value));
            return $isMinutesField ? $num * 60 : $num;
        }

        $str = trim((string) $value);

        // HH:MM:SS
        if (preg_match('/^(\d+):(\d{1,2}):(\d{1,2})$/', $str, $m)) {
            return ((int) $m[1] * 3600) + ((int) $m[2] * 60) + (int) $m[3];
        }

        // HH:MM
        if (preg_match('/^(\d{1,2}):(\d{1,2})$/', $str, $m)) {
            return ((int) $m[1] * 3600) + ((int) $m[2] * 60);
        }

        // Human readable e.g. "2 jam 15 menit 10 detik" / "1h 30m"
        $total = 0;
        $matched = false;
        if (preg_match('/(\d+)\s*(?:jam|hours?|hrs?|h)\b/i', $str, $m)) {
            $total += (int) $m[1] * 3600;
            $matched = true;
        }
        if (preg_match('/(\d+)\s*(?:menit|mins?|minutes?|m)\b/i', $str, $m)) {
            $total += (int) $m[1] * 60;
            $matched = true;
        }
        if (preg_match('/(\d+)\s*(?:detik|secs?|seconds?|s)\b/i', $str, $m)) {
            $total += (int) $m[1];
            $matched = true;
        }

        return $matched ? $total : null;
    }

    protected function formatSeconds(int $secs): string
    {
        $secs = max(0, $secs);
        return sprintf('%02d:%02d:%02d', intdiv($secs, 3600), intdiv($secs % 3600, 60), $secs % 60);
    }
}
