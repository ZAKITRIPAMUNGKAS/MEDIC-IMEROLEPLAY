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

    /** @var array{has_more: bool, next_before: ?string, oldest_timestamp: ?string, pages_fetched: int} */
    protected array $lastCursorMeta = [
        'has_more'         => false,
        'next_before'      => null,
        'oldest_timestamp' => null,
        'pages_fetched'    => 0,
    ];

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

        $sampleLimit = max(15, min(200, (int) ($options['sample_limit'] ?? 15)));
        $this->lastCursorMeta = [
            'has_more'         => false,
            'next_before'      => null,
            'oldest_timestamp' => null,
            'pages_fetched'    => 0,
        ];

        $rawRecords = match ($source) {
            'api'                   => $this->fetchFromApi($from, $to, $options),
            'discord'               => $this->fetchFromDiscord($from, $to, $options),
            'discord_paste', 'text' => $this->fetchFromText((string) ($options['raw_text'] ?? ''), $from, $to),
            'file'                  => $this->fetchFromFile($from, $to, $options),
            default                 => throw new RuntimeException("Sumber tidak dikenal: {$source}. Gunakan: api, discord, discord_paste, atau file."),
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
            'unmapped_summary'=> [],
            'error_details'   => [],
            'cursor'          => $this->lastCursorMeta,
        ];

        $unmappedMap = [];

        $sourceLabel = match ($source) {
            'discord'               => 'discord_pull',
            'discord_paste', 'text' => 'discord_paste',
            'file'                  => 'file_pull',
            default                 => 'fivem_pull',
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
                $uKey = strtolower(trim((string) ($rec['player_name'] ?: $rec['player_id'])));
                $durSec = $this->parseDurationToSeconds($rec['time_on_duty'] ?? null) ?? 0;
                $dateStr = substr((string) $rec['clock_in'], 0, 10);
                if (!isset($unmappedMap[$uKey])) {
                    $unmappedMap[$uKey] = [
                        'player_name'   => $rec['player_name'] ?: $rec['player_id'],
                        'player_id'     => $rec['player_id'],
                        'sessions'      => 0,
                        'total_seconds' => 0,
                        'first_date'    => $dateStr,
                        'last_date'     => $dateStr,
                    ];
                }
                $unmappedMap[$uKey]['sessions']++;
                $unmappedMap[$uKey]['total_seconds'] += $durSec;
                if ($dateStr !== '' && $dateStr < $unmappedMap[$uKey]['first_date']) {
                    $unmappedMap[$uKey]['first_date'] = $dateStr;
                }
                if ($dateStr !== '' && $dateStr > $unmappedMap[$uKey]['last_date']) {
                    $unmappedMap[$uKey]['last_date'] = $dateStr;
                }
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

            if (count($stats['samples']) < $sampleLimit) {
                $stats['samples'][] = [
                    'player_id'    => $rec['player_id'],
                    'player_name'  => $rec['player_name'],
                    'matched_user' => $res['user_name'] ?? null,
                    'clock_in'     => $rec['clock_in'],
                    'clock_out'    => $rec['clock_out'] ?? '-',
                    'duration'     => $rec['time_on_duty'] ?? '-',
                    'status'       => $status,
                    'reason'       => $reason,
                    'result'       => strtoupper($status) . ($reason ? " ({$reason})" : ''),
                ];
            }
        }

        if (!empty($unmappedMap)) {
            usort($unmappedMap, fn ($a, $b) => $b['sessions'] <=> $a['sessions'] ?: strcmp($a['player_name'], $b['player_name']));
            $stats['unmapped_summary'] = array_map(fn ($u) => [
                'player_name'    => $u['player_name'],
                'player_id'      => $u['player_id'],
                'sessions'       => $u['sessions'],
                'total_seconds'  => $u['total_seconds'],
                'total_duration' => $this->formatSeconds($u['total_seconds']),
                'first_date'     => $u['first_date'],
                'last_date'      => $u['last_date'],
            ], array_values($unmappedMap));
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
     * Fetch attendance history from FiveM / IME HTTP GET endpoint (supports page & cursor `next_before` pagination).
     */
    protected function fetchFromApi(Carbon $from, Carbon $to, array $options): array
    {
        $url = trim((string) ($options['url'] ?? config('services.fivem.duty_history_url')));
        if ($url === '') {
            throw new RuntimeException(
                'URL endpoint GET API belum diisi. Masukkan URL API di form atau set FIVEM_DUTY_HISTORY_URL di .env.'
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
        $maxPages = max(1, min(self::MAX_PAGES, (int) ($options['max_pages'] ?? self::MAX_PAGES)));
        $startCursor = isset($options['before_cursor']) && trim((string) $options['before_cursor']) !== ''
            ? trim((string) $options['before_cursor'])
            : null;
        $chunked = (bool) ($options['chunked'] ?? false);

        // When targeting IME combined endpoint (/api/medic/all) in non-chunked mode, paginate Medic (Alta) and Roxwood
        // independently so differing message volumes between channels never skip messages on `before` cursor.
        if (!$chunked && preg_match('#/api/medic/all/?$#i', $parsedUrl['path'] ?? '')) {
            $baseNoAll = preg_replace('#/all/?$#i', '', $url);
            $altaItems = $this->fetchSingleApiEndpoint($baseNoAll, $from, $to, $apiKey, $authMode, $job, $timeout, true, $maxPages, null);
            $roxItems = $this->fetchSingleApiEndpoint($baseNoAll . '/roxwood', $from, $to, $apiKey, $authMode, $job, $timeout, true, $maxPages, null);
            return array_merge($altaItems, $roxItems);
        }

        $isCursorMedicApi = (bool) preg_match('#/api/medic(?:/(?:roxwood|all))?/?$#i', $parsedUrl['path'] ?? '');

        return $this->fetchSingleApiEndpoint($url, $from, $to, $apiKey, $authMode, $job, $timeout, $isCursorMedicApi, $maxPages, $startCursor);
    }

    /**
     * Fetch paginated records from a single GET API endpoint (supports both cursor `before` and numbered `page`).
     */
    protected function fetchSingleApiEndpoint(
        string $url,
        Carbon $from,
        Carbon $to,
        string $apiKey,
        string $authMode,
        mixed $job,
        int $timeout,
        bool $isCursorMedicApi,
        int $maxPages = self::MAX_PAGES,
        ?string $startBeforeCursor = null
    ): array {
        $days = max(1, (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1);

        $baseQuery = $isCursorMedicApi
            ? ['limit' => 100, 'format' => 'parsed']
            : [
                'from'       => $from->toDateString(),
                'to'         => $to->toDateString(),
                'date_from'  => $from->toDateString(),
                'date_to'    => $to->toDateString(),
                'start_date' => $from->toDateString(),
                'end_date'   => $to->toDateString(),
                'days'       => $days,
                'limit'      => 500,
            ];

        if (!$isCursorMedicApi && !empty($job)) {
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
        $beforeCursor = $startBeforeCursor;
        $seenCursors = $startBeforeCursor !== null ? [$startBeforeCursor => true] : [];
        $cutoff = $from->copy()->subHours(12);
        $hasMore = false;
        $finalNextBefore = null;
        $oldestOverall = null;
        $pagesFetched = 0;

        while ($page <= $maxPages) {
            // Polite pacing between consecutive cursor pages to respect Discord's upstream rate-limit bucket
            if ($isCursorMedicApi && $page > 1 && !app()->runningUnitTests()) {
                usleep(250000);
            }

            $response = null;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $req = Http::timeout($timeout)->withHeaders($headers);

                if ($nextUrl) {
                    $response = $req->get($nextUrl);
                } else {
                    $query = $baseQuery;
                    if ($beforeCursor !== null) {
                        $query['before'] = $beforeCursor;
                    } elseif ($page > 1) {
                        $query['page'] = $page;
                    }
                    $response = $req->get($url, $query);
                }

                if ($response->status() === 429 && $attempt < 4) {
                    $retryAfter = (float) ($response->json('retry_after') ?? $response->header('Retry-After') ?? 1.0);
                    $waitSec = min(4.0, max(0.35, $retryAfter + 0.15));
                    if (!app()->runningUnitTests()) {
                        usleep((int) round($waitSec * 1000000));
                    }
                    continue;
                }
                break;
            }

            if (!$response || !$response->successful()) {
                $status = $response ? $response->status() : 0;
                if ($status === 401 || $status === 403) {
                    throw new RuntimeException("API Key tidak valid atau ditolak server (HTTP {$status}). Pastikan API Key sudah benar.");
                }
                $bodyPreview = $response ? mb_substr(trim((string) $response->body()), 0, 250) : 'No response';
                throw new RuntimeException("Gagal menarik data dari API (HTTP {$status}): {$bodyPreview}");
            }

            $payload = $response->json();
            if (!is_array($payload)) {
                throw new RuntimeException('Response API bukan JSON array/object yang valid.');
            }

            $items = $this->extractItemsArray($payload);
            $pagesFetched++;
            $oldestOnPage = null;

            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $allItems[] = $item;

                $rawTs = $item['timestamp_wib'] ?? $item['clock_in'] ?? $item['timestamp_utc'] ?? $item['timestamp'] ?? null;
                $ts = $this->parseTimestamp($rawTs, $from, $to);
                if ($ts && ($oldestOnPage === null || $ts->lt($oldestOnPage))) {
                    $oldestOnPage = $ts;
                }
                if ($ts && ($oldestOverall === null || $ts->lt($oldestOverall))) {
                    $oldestOverall = $ts;
                }
            }

            // 1. Cursor pagination via `pagination.next_before` (IME / Discord log proxy API)
            $nextBefore = isset($payload['pagination']['next_before']) ? trim((string) $payload['pagination']['next_before']) : '';
            if ($nextBefore !== '') {
                // Stop once we have walked earlier than the requested start date or no items returned
                if (empty($items) || ($oldestOnPage !== null && $oldestOnPage->lt($cutoff))) {
                    $hasMore = false;
                    $finalNextBefore = null;
                    break;
                }
                if (isset($seenCursors[$nextBefore])) {
                    $hasMore = false;
                    $finalNextBefore = null;
                    break;
                }
                $seenCursors[$nextBefore] = true;
                $beforeCursor = $nextBefore;
                $finalNextBefore = $nextBefore;
                if ($page >= $maxPages) {
                    $hasMore = true;
                    break;
                }
                $page++;
                continue;
            }

            // 2. Classic numbered / URL pagination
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

        $this->lastCursorMeta = [
            'has_more'         => $hasMore,
            'next_before'      => $finalNextBefore,
            'oldest_timestamp' => $oldestOverall ? $oldestOverall->toDateTimeString() : null,
            'pages_fetched'    => $pagesFetched,
        ];

        return $allItems;
    }

    /**
     * Fetch duty log messages from a Discord channel via Discord REST API v10.
     */
    protected function fetchFromDiscord(Carbon $from, Carbon $to, array $options): array
    {
        $botToken = trim((string) ($options['bot_token'] ?? config('services.discord.bot_token') ?? ''));
        $channelId = trim((string) ($options['channel_id'] ?? config('services.discord.duty_channel_id') ?? ''));

        // Strip accidental "Bot " prefix if pasted with prefix
        if (stripos($botToken, 'Bot ') === 0) {
            $botToken = trim(substr($botToken, 4));
        }

        if ($botToken === '') {
            throw new RuntimeException('Token Bot Discord belum diisi. Masukkan Bot Token di form atau atur DISCORD_BOT_TOKEN di .env.');
        }
        if ($channelId === '' || !preg_match('/^\d{15,25}$/', $channelId)) {
            throw new RuntimeException('Discord Channel ID tidak valid (harus 15-25 digit angka). Klik kanan channel log duty di Discord -> Copy Channel ID.');
        }

        $timeout = max(5, (int) config('services.fivem.duty_history_timeout', 30));
        $maxPages = max(1, min(100, (int) ($options['max_pages'] ?? self::MAX_PAGES)));
        $records = [];
        $beforeId = null;
        $page = 0;

        while ($page < $maxPages) {
            $page++;
            $query = ['limit' => 100];
            if ($beforeId) {
                $query['before'] = $beforeId;
            }

            $response = null;
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $response = Http::timeout($timeout)
                    ->withHeaders([
                        'Authorization' => 'Bot ' . $botToken,
                        'Accept'        => 'application/json',
                    ])
                    ->get("https://discord.com/api/v10/channels/{$channelId}/messages", $query);

                if ($response->status() === 429 && $attempt < 2) {
                    $retryAfter = (float) ($response->json('retry_after') ?? 1.0);
                    usleep((int) min(3000000, max(250000, round($retryAfter * 1000000))));
                    continue;
                }
                break;
            }

            if (!$response || !$response->successful()) {
                $status = $response ? $response->status() : 0;
                if ($status === 401) {
                    throw new RuntimeException('Token Bot Discord tidak valid (HTTP 401). Pastikan memakai Bot Token dari Discord Developer Portal (bukan Webhook URL / Client Secret).');
                }
                if ($status === 403) {
                    throw new RuntimeException('Bot Discord ditolak mengakses channel ini (HTTP 403). Pastikan Bot sudah di-invite ke server dan diberi izin "View Channel" serta "Read Message History" pada channel log duty.');
                }
                if ($status === 404) {
                    throw new RuntimeException('Channel Discord tidak ditemukan (HTTP 404). Pastikan Channel ID benar dan Bot berada di server Discord yang sama.');
                }
                $bodyPreview = $response ? mb_substr(trim((string) $response->body()), 0, 250) : 'No response';
                throw new RuntimeException("Gagal menarik pesan Discord (HTTP {$status}): {$bodyPreview}");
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
                if ($msgTime && $msgTime->gt($to->copy()->addHours(6))) {
                    continue;
                }

                $parsed = $this->parseDiscordMessage($msg, $msgTime, $from, $to);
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
     * Read attendance history from a local JSON, CSV, or TXT file export.
     */
    protected function fetchFromFile(Carbon $from, Carbon $to, array $options): array
    {
        $filePath = trim((string) ($options['file'] ?? ''));
        if ($filePath === '') {
            throw new RuntimeException('Path file belum diisi.');
        }

        if (!is_file($filePath)) {
            $relative = base_path($filePath);
            if (is_file($relative)) {
                $filePath = $relative;
            } else {
                throw new RuntimeException("File tidak ditemukan: {$filePath}");
            }
        }

        $raw = (string) file_get_contents($filePath);
        $ext = strtolower(trim((string) ($options['file_ext'] ?? pathinfo($filePath, PATHINFO_EXTENSION))));

        if ($ext === 'csv') {
            return $this->parseCsvText($raw, $from, $to);
        }

        $trimmed = ltrim($raw, "\xEF\xBB\xBF \t\r\n");
        if ($ext === 'json' || str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return $this->extractFromDecodedJson($decoded, $from, $to);
            }
            if ($ext === 'json') {
                throw new RuntimeException("Isi file {$filePath} bukan JSON array/object yang valid.");
            }
        }

        // Fallback: treat as copied Discord text or CSV
        return $this->fetchFromText($raw, $from, $to);
    }

    /**
     * Parse pasted raw text (Discord copied chat logs, JSON, or CSV).
     */
    protected function fetchFromText(string $rawText, Carbon $from, Carbon $to): array
    {
        $trimmed = trim(ltrim($rawText, "\xEF\xBB\xBF"));
        if ($trimmed === '') {
            throw new RuntimeException('Teks log kosong. Silakan paste log duty dari channel Discord terlebih dahulu.');
        }

        // 1. Check if user pasted JSON directly (e.g. DiscordChatExporter JSON or FiveM JSON)
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return $this->extractFromDecodedJson($decoded, $from, $to);
            }
        }

        // 2. Check if user pasted CSV table with header row
        $firstLine = strtok($trimmed, "\r\n") ?: '';
        if (
            (str_contains($firstLine, ',') || str_contains($firstLine, ';') || str_contains($firstLine, "\t"))
            && preg_match('/\b(player_id|citizen_id|citizenid|clock_in|clock_out|nama|masuk|keluar)\b/i', $firstLine)
        ) {
            $csvRows = $this->parseCsvText($trimmed, $from, $to);
            if (!empty($csvRows)) {
                return $csvRows;
            }
        }

        // 3. Parse copied Discord chat / webhook embeds / single-line logs
        return $this->parseDiscordCopiedText($trimmed, $from, $to);
    }

    /**
     * Extract duty records from decoded JSON (supports both FiveM JSON and DiscordChatExporter JSON).
     */
    protected function extractFromDecodedJson(array $decoded, Carbon $from, Carbon $to): array
    {
        // DiscordChatExporter format: { "messages": [ { "timestamp": "...", "content": "...", "embeds": [...] } ] }
        if (isset($decoded['messages']) && is_array($decoded['messages'])) {
            $records = [];
            foreach ($decoded['messages'] as $msg) {
                if (!is_array($msg)) {
                    continue;
                }
                $msgTime = !empty($msg['timestamp'])
                    ? $this->parseTimestamp($msg['timestamp'], $from, $to)
                    : null;
                $parsed = $this->parseDiscordMessage($msg, $msgTime, $from, $to);
                if ($parsed) {
                    $records[] = $parsed;
                }
            }
            return $records;
        }

        return $this->extractItemsArray($decoded);
    }

    /**
     * Parse CSV content (comma, semicolon, or tab separated) into raw duty records.
     */
    protected function parseCsvText(string $csvText, Carbon $from, Carbon $to): array
    {
        $clean = ltrim($csvText, "\xEF\xBB\xBF");
        $lines = preg_split('/\r\n|\r|\n/', trim($clean)) ?: [];
        if (count($lines) < 2) {
            return [];
        }

        // Detect delimiter from header line
        $headerLine = $lines[0];
        $delimiters = [',' => substr_count($headerLine, ','), ';' => substr_count($headerLine, ';'), "\t" => substr_count($headerLine, "\t")];
        arsort($delimiters);
        $delimiter = array_key_first($delimiters) ?: ',';

        $headers = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\"'")), str_getcsv($headerLine, $delimiter));
        $records = [];

        for ($i = 1, $n = count($lines); $i < $n; $i++) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }
            $cols = str_getcsv($line, $delimiter);
            $row = [];
            foreach ($headers as $idx => $key) {
                if ($key !== '' && array_key_exists($idx, $cols)) {
                    $row[$key] = trim((string) $cols[$idx]);
                }
            }
            if (empty($row)) {
                continue;
            }

            // Map common Indonesian / Excel CSV columns if standard keys aren't present
            $dateCol = $this->firstNonEmpty($row, ['work_date', 'date', 'tanggal', 'tgl']);
            $cinCol = $this->firstNonEmpty($row, ['clock_in', 'start_time', 'duty_start', 'masuk', 'jam_masuk', 'waktu_masuk', 'on_duty']);
            $coutCol = $this->firstNonEmpty($row, ['clock_out', 'end_time', 'duty_end', 'keluar', 'jam_keluar', 'waktu_keluar', 'off_duty']);

            if ($dateCol && $cinCol && preg_match('/^\d{1,2}:\d{2}(?::\d{2})?$/', (string) $cinCol)) {
                $baseDate = $this->parseTimestamp($dateCol, $from, $to)?->toDateString() ?? $dateCol;
                $cinFull = $baseDate . ' ' . $cinCol;
                $coutFull = null;
                if ($coutCol && preg_match('/^\d{1,2}:\d{2}(?::\d{2})?$/', (string) $coutCol)) {
                    $cinCarbon = $this->parseTimestamp($cinFull, $from, $to);
                    $coutCarbon = $this->parseTimestamp($baseDate . ' ' . $coutCol, $from, $to);
                    if ($cinCarbon && $coutCarbon && $coutCarbon->lt($cinCarbon)) {
                        $coutCarbon->addDay();
                    }
                    $coutFull = $coutCarbon ? $coutCarbon->toDateTimeString() : ($baseDate . ' ' . $coutCol);
                }
                $row['clock_in'] = $cinFull;
                if ($coutFull) {
                    $row['clock_out'] = $coutFull;
                }
            }

            if (!isset($row['player_id'])) {
                $pid = $this->firstNonEmpty($row, ['citizen_id', 'citizenid', 'staff_id', 'cid', 'identifier', 'id_medis', 'ssn']);
                if ($pid !== null) {
                    $row['player_id'] = $pid;
                }
            }
            if (!isset($row['player_name'])) {
                $pname = $this->firstNonEmpty($row, ['nama', 'nama_staf', 'nama_medis', 'petugas', 'staff_name', 'name', 'character_name']);
                if ($pname !== null) {
                    $row['player_name'] = $pname;
                }
            }
            if (!isset($row['time_on_duty'])) {
                $dur = $this->firstNonEmpty($row, ['durasi', 'duration', 'lama_duty', 'total_jam', 'total_waktu']);
                if ($dur !== null) {
                    $row['time_on_duty'] = $dur;
                }
            }

            $records[] = $row;
        }

        return $records;
    }

    /**
     * Parse raw text copied directly from a Discord channel (Desktop / Web client Ctrl+C).
     */
    public function parseDiscordCopiedText(string $rawText, Carbon $from, Carbon $to): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $rawText) ?: [];

        // Known standalone Discord embed field titles (when Discord copies label on line N and value on line N+1)
        $knownLabels = [
            'player'        => 'player_name',
            'player name'   => 'player_name',
            'nama'          => 'player_name',
            'nama player'   => 'player_name',
            'nama staf'     => 'player_name',
            'nama medis'    => 'player_name',
            'nama petugas'  => 'player_name',
            'petugas'       => 'player_name',
            'medis'         => 'player_name',
            'medic'         => 'player_name',
            'staff'         => 'player_name',
            'character'     => 'player_name',
            'character name'=> 'player_name',
            'citizen id'    => 'player_id',
            'citizen_id'    => 'player_id',
            'citizenid'     => 'player_id',
            'cid'           => 'player_id',
            'player id'     => 'player_id',
            'player_id'     => 'player_id',
            'staff id'      => 'player_id',
            'identifier'    => 'player_id',
            'identitas'     => 'player_id',
            'ssn'           => 'player_id',
            'ktp'           => 'player_id',
            'license'       => 'player_id',
            'clock in'      => 'clock_in',
            'clock_in'      => 'clock_in',
            'on duty'       => 'clock_in',
            'mulai'         => 'clock_in',
            'mulai duty'    => 'clock_in',
            'waktu masuk'   => 'clock_in',
            'jam masuk'     => 'clock_in',
            'masuk'         => 'clock_in',
            'start'         => 'clock_in',
            'start time'    => 'clock_in',
            'clock out'     => 'clock_out',
            'clock_out'     => 'clock_out',
            'off duty'      => 'clock_out',
            'selesai'       => 'clock_out',
            'selesai duty'  => 'clock_out',
            'waktu keluar'  => 'clock_out',
            'jam keluar'    => 'clock_out',
            'keluar'        => 'clock_out',
            'end'           => 'clock_out',
            'end time'      => 'clock_out',
            'time on duty'  => 'time_on_duty',
            'time_on_duty'  => 'time_on_duty',
            'durasi'        => 'time_on_duty',
            'durasi duty'   => 'time_on_duty',
            'duration'      => 'time_on_duty',
            'lama duty'     => 'time_on_duty',
            'lama bertugas' => 'time_on_duty',
            'waktu duty'    => 'time_on_duty',
            'total waktu'   => 'time_on_duty',
            'total jam'     => 'time_on_duty',
            'total duty'    => 'time_on_duty',
            'job'           => 'job',
            'pekerjaan'     => 'job',
            'divisi'        => 'job',
            'department'    => 'job',
            'status'        => 'status',
            'action'        => 'status',
            'tipe'          => 'status',
            'aktivitas'     => 'status',
        ];

        $records = [];
        $currentBlockLines = [];
        $currentHeaderTime = null;
        $currentHasPlayerName = false;
        $currentHasPlayerId = false;

        $flushBlock = function () use (&$currentBlockLines, &$currentHeaderTime, &$currentHasPlayerName, &$currentHasPlayerId, &$records, $knownLabels, $from, $to) {
            if (empty($currentBlockLines)) {
                return;
            }
            $parsed = $this->parseCopiedDiscordBlock($currentBlockLines, $currentHeaderTime, $knownLabels, $from, $to);
            foreach ($parsed as $rec) {
                $records[] = $rec;
            }
            $currentBlockLines = [];
            $currentHasPlayerName = false;
            $currentHasPlayerId = false;
        };

        $lineCount = count($lines);
        for ($i = 0; $i < $lineCount; $i++) {
            $rawLine = trim(str_replace(["\u{200B}", "\u{FEFF}"], '', $lines[$i]));
            if (
                $rawLine === ''
                || in_array(strtolower($rawLine), ['app', 'bot', 'webhook', '(edited)', 'diedit', 'mi-bossmenu duty'], true)
            ) {
                continue;
            }

            // Detect footer line "Auto-generated by mi-bossmenu" -> flush completed embed block cleanly
            if (preg_match('/^auto-generated\s+by\s+/iu', $rawLine)) {
                $flushBlock();
                continue;
            }

            // Detect standalone Discord header timestamp line with or without dash:
            // e.g. "EMS Duty APP — 02/12/2026 19:00", " — 02/12/2026 19:00", "Yesterday at 17:47", "mi-bossmenu duty APP Yesterday at 17:47"
            if (
                preg_match('/^(?:.{1,60}?\s+)?[—–-]\s*(\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}.*|(?:\d{4}-\d{2}-\d{2}).*|(?:hari ini|kemarin|today|yesterday)\s+(?:pukul|at)\s+.+)$/iu', $rawLine, $hm)
                || preg_match('/^(?:.{1,60}?\s+(?:APP|BOT)\s+)?((?:hari ini|kemarin|today|yesterday)\s+(?:pukul|at)\s+\d{1,2}[:\.]\d{2}(?:\s*[AP]M)?)$/iu', $rawLine, $hm)
            ) {
                $headerTs = $this->parseDiscordHeaderTimestamp(trim($hm[1]), $from, $to);
                if ($headerTs) {
                    $flushBlock();
                    $currentHeaderTime = $headerTs;
                    continue;
                }
            }

            // Detect DiscordChatExporter TXT header: "[02/12/2026 19:00] BotName#0000"
            if (preg_match('/^\[(\d{1,4}[\/\-\.]\d{1,2}[\/\-\.]\d{1,4}\s+\d{1,2}[:\.]\d{2}(?:[:\.]\d{2})?(?:\s*[AP]M)?)\]\s+(.+)$/iu', $rawLine, $xm)) {
                $headerTs = $this->parseDiscordHeaderTimestamp(trim($xm[1]), $from, $to);
                $rest = trim($xm[2]);
                // Check if the rest of the line is already a single-line duty event!
                $inline = $this->tryParseInlineDutySentence($rest, $headerTs, $from, $to);
                if ($inline) {
                    $flushBlock();
                    $records[] = $inline;
                    $currentHeaderTime = $headerTs;
                    continue;
                }
                if ($headerTs) {
                    $flushBlock();
                    $currentHeaderTime = $headerTs;
                    continue;
                }
            }

            // Check if a new embed starts without a Discord message header (only when the SAME identity slot repeats)
            $cleanLabelCandidate = strtolower(trim(preg_replace('/^[\W_]+|[\W_]+$/u', '', str_replace(['*', '`', ':'], '', $rawLine))));
            $candidateSlot = $knownLabels[$cleanLabelCandidate] ?? null;
            if (!$candidateSlot && preg_match('/^\s*([^:]{2,30})\s*:/u', str_replace(['*', '`'], '', $rawLine), $klm)) {
                $kNorm = strtolower(trim($klm[1]));
                $candidateSlot = $knownLabels[$kNorm] ?? null;
            }

            if (
                ($candidateSlot === 'player_name' && $currentHasPlayerName)
                || ($candidateSlot === 'player_id' && $currentHasPlayerId)
            ) {
                $blockText = strtolower(implode("\n", $currentBlockLines));
                if (preg_match('/\b(clock|on\s+duty|off\s+duty|mulai|selesai|masuk|keluar|\d{1,2}:\d{2})\b/i', $blockText)) {
                    $flushBlock();
                }
            }

            if ($candidateSlot === 'player_name') {
                $currentHasPlayerName = true;
            } elseif ($candidateSlot === 'player_id') {
                $currentHasPlayerId = true;
            }

            $currentBlockLines[] = $rawLine;
        }

        $flushBlock();

        return $records;
    }

    /**
     * Parse a single logical Discord message block from copied text.
     */
    protected function parseCopiedDiscordBlock(array $blockLines, ?Carbon $headerTime, array $knownLabels, Carbon $from, Carbon $to): array
    {
        $fields = [
            'player_id'    => null,
            'player_name'  => null,
            'clock_in'     => null,
            'clock_out'    => null,
            'time_on_duty' => null,
            'job'          => null,
            'status'       => null,
        ];

        $inlineRecords = [];
        $n = count($blockLines);

        for ($i = 0; $i < $n; $i++) {
            $line = trim(str_replace(['`', '**'], '', $blockLines[$i]));
            $line = trim(preg_replace('/^\*+|\*+$/', '', $line));
            if ($line === '') {
                continue;
            }

            // 1. Check standalone 2-line embed label (Line i = Label, Line i+1 = Value)
            $labelNorm = strtolower(trim(preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $line)));
            if (isset($knownLabels[$labelNorm]) && ($i + 1) < $n) {
                $nextRaw = trim(str_replace(['`', '**'], '', $blockLines[$i + 1]));
                $nextNorm = strtolower(trim(preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $nextRaw)));
                // Ensure next line is a value and not another label (exception: status value "On Duty" / "Off Duty" is also in knownLabels!)
                $targetSlot = $knownLabels[$labelNorm];
                $nextIsStatusValue = $targetSlot === 'status' && in_array($nextNorm, ['on duty', 'off duty', 'clock in', 'clock out', 'mulai duty', 'selesai duty'], true);
                if ($nextRaw !== '' && (!isset($knownLabels[$nextNorm]) || $nextIsStatusValue)) {
                    if (empty($fields[$targetSlot])) {
                        $fields[$targetSlot] = $nextRaw;
                    }
                    $i++;
                    continue;
                }
            }

            // 2. Check "Key : Value" on single line (supports multiple pipe-separated pairs: "Nama: X | CID: Y | Clock In: ...")
            $segments = str_contains($line, ' | ') ? explode(' | ', $line) : [$line];
            $matchedKeyVal = false;
            foreach ($segments as $seg) {
                if (preg_match('/^\s*([^:]{2,35}?)\s*:\s*(.+)$/u', $seg, $km)) {
                    $k = strtolower(trim(preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $km[1])));
                    $v = trim($km[2]);
                    if ($v === '') {
                        continue;
                    }
                    $slot = $knownLabels[$k] ?? $this->matchFieldSlotBySubstring($k);
                    if ($slot !== null) {
                        if (empty($fields[$slot])) {
                            $fields[$slot] = $v;
                        }
                        $matchedKeyVal = true;
                    }
                }
            }
            if ($matchedKeyVal) {
                continue;
            }

            // 3. Footer / inline Citizen ID detection e.g. "Footer • Citizen ID: U6ID7709 • 02/12/2026 21:30"
            if (preg_match('/(?:citizen[\s_]?id|cid|identifier)\s*[:#]?\s*([A-Za-z0-9:_-]{5,30})/iu', $line, $cm)) {
                if (empty($fields['player_id'])) {
                    $fields['player_id'] = $cm[1];
                }
            }

            // 4. Try single-line duty sentence (in case multiple 1-line logs were pasted under one timestamp)
            $inline = $this->tryParseInlineDutySentence($line, $headerTime, $from, $to);
            if ($inline) {
                $inlineRecords[] = $inline;
            }
        }

        // Determine action from block text & status field
        $fullText = strtolower(str_replace(['`', '*'], '', implode("\n", $blockLines)));
        $action = $this->detectDutyAction(($fields['status'] ?? '') . "\n" . $fullText);

        // Support mi-bossmenu duty embed style where embed title line is the player name directly (no "Nama:" label)
        if (empty($fields['player_id']) && empty($fields['player_name']) && (!empty($fields['clock_in']) || !empty($fields['clock_out']) || !empty($fields['time_on_duty']))) {
            foreach ($blockLines as $rawCandidate) {
                $cand = trim(str_replace(['`', '**'], '', $rawCandidate));
                if (!str_contains($cand, ':') && $this->isLikelyPlayerNameTitle($cand)) {
                    $fields['player_name'] = $cand;
                    break;
                }
            }
        }

        // If structured fields found an identity, build the record!
        if (!empty($fields['player_id']) || !empty($fields['player_name'])) {
            $playerId = $fields['player_id'] ?: $fields['player_name'];
            $playerName = $fields['player_name'] ?: $fields['player_id'];

            // Extract embedded "(CID)" from player_name like "Zoel Lysander (U6ID7709)" if player_id wasn't separate
            if ($fields['player_id'] === null && preg_match('/^(.+?)\s*[\(\[]((?:char\d+:|citizen:|license:)?[A-Za-z0-9_-]{5,24})[\)\]]$/u', (string) $playerName, $pm)) {
                $playerName = trim($pm[1]);
                $playerId = trim($pm[2]);
            }

            $cin = $this->normalizeFieldDateString($fields['clock_in'], $headerTime, $from, $to);
            $cout = $this->normalizeFieldDateString($fields['clock_out'], $headerTime, $from, $to);

            if (!$cin && !$cout && $headerTime) {
                if ($action === 'clock_out') {
                    $cout = $headerTime->toDateTimeString();
                } else {
                    $cin = $headerTime->toDateTimeString();
                }
            } elseif ($action === 'clock_out' && !$cout && $headerTime && !$cin) {
                $cout = $headerTime->toDateTimeString();
            }

            if ($cin || $cout) {
                return [[
                    'player_id'    => $playerId,
                    'player_name'  => $playerName,
                    'action'       => $action,
                    'clock_in'     => $cin,
                    'clock_out'    => $cout,
                    'time_on_duty' => $fields['time_on_duty'],
                    'job'          => $fields['job'],
                ]];
            }
        }

        return $inlineRecords;
    }

    /**
     * Match a key name to one of our canonical slots via substring matching.
     */
    protected function matchFieldSlotBySubstring(string $key): ?string
    {
        $map = [
            'player_id'    => ['citizen id', 'citizen_id', 'citizenid', 'player id', 'player_id', 'staff id', 'cid', 'identifier', 'identitas', 'ssn', 'license'],
            'player_name'  => ['player name', 'player_name', 'nama', 'petugas', 'staff', 'character', 'medic', 'medis', 'player', 'name'],
            'clock_in'     => ['clock in', 'clock_in', 'waktu masuk', 'jam masuk', 'mulai', 'on duty', 'start', 'masuk'],
            'clock_out'    => ['clock out', 'clock_out', 'waktu keluar', 'jam keluar', 'selesai', 'off duty', 'end', 'keluar'],
            'time_on_duty' => ['time on duty', 'time_on_duty', 'durasi', 'duration', 'lama duty', 'lama bertugas', 'total waktu', 'waktu duty', 'total jam'],
            'job'          => ['job', 'pekerjaan', 'divisi', 'department'],
            'status'       => ['status', 'action', 'aktivitas', 'tipe'],
        ];

        foreach ($map as $slot => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($key, $needle)) {
                    return $slot;
                }
            }
        }
        return null;
    }

    /**
     * Parse single-line webhook sentences such as:
     * - "Zoel Lysander (U6ID7709) telah OFF DUTY setelah bertugas selama 02:30:00"
     * - "[U6ID7709] Zoel Lysander - ON DUTY (2026-12-02 19:00:00)"
     */
    protected function tryParseInlineDutySentence(string $text, ?Carbon $fallbackTime, Carbon $from, Carbon $to): ?array
    {
        $clean = trim(str_replace(['`', '**'], '', $text));
        $action = $this->detectDutyAction($clean);
        if (!$action) {
            return null;
        }

        $playerName = null;
        $playerId = null;

        // Pattern A: "Name (CID) ... on/off duty"
        if (preg_match('/^([^\(\[\n:]{3,45}?)\s*[\(\[]((?:char\d+:|citizen:|license:)?[A-Za-z0-9_-]{5,25})[\)\]]\s*(?:[-–—:]|\btelah\b|\bsudah\b|\bis\b|\bmelakukan\b|\bmulai\b|\bselesai\b|\bon[\s_-]?duty\b|\boff[\s_-]?duty\b|\bclock)/iu', $clean, $m)) {
            $playerName = trim($m[1], " \t-*•🟢🔴");
            $playerId = trim($m[2]);
        }
        // Pattern B: "[CID] Name - ON/OFF DUTY"
        elseif (preg_match('/^[\(\[]((?:char\d+:|citizen:|license:)?[A-Za-z0-9_-]{5,25})[\)\]]\s*([^\-\(\[\n:]{3,45}?)\s*(?:[-–—:]|\btelah\b|\bon[\s_-]?duty\b|\boff[\s_-]?duty\b|\bclock)/iu', $clean, $m)) {
            $playerId = trim($m[1]);
            $playerName = trim($m[2], " \t-*•🟢🔴");
        }

        if (!$playerId && !$playerName) {
            return null;
        }

        $ts = null;
        if (preg_match('/(\d{4}-\d{2}-\d{2}\s+\d{1,2}:\d{2}(?::\d{2})?|\d{1,2}\/\d{1,2}\/\d{4}\s+\d{1,2}:\d{2}(?::\d{2})?(?:\s*[AP]M)?|<t:\d{9,12}(?::[a-zA-Z])?>)/iu', $clean, $tm)) {
            $ts = $this->parseTimestamp($tm[1], $from, $to);
        }
        $ts = $ts ?? $fallbackTime;
        if (!$ts) {
            return null;
        }

        $duration = null;
        if (preg_match('/(?:durasi|duration|selama|total(?:\s+waktu)?)\s*[:=-]?\s*(\d{1,2}:\d{2}:\d{2}|\d+\s*jam(?:\s*\d+\s*menit)?(?:\s*\d+\s*detik)?|\d+h\s*\d+m)/iu', $clean, $dm)) {
            $duration = trim($dm[1]);
        }

        return [
            'player_id'    => $playerId ?: $playerName,
            'player_name'  => $playerName ?: $playerId,
            'action'       => $action,
            'clock_in'     => $action === 'clock_in' ? $ts->toDateTimeString() : null,
            'clock_out'    => $action === 'clock_out' ? $ts->toDateTimeString() : null,
            'time_on_duty' => $duration,
            'job'          => null,
        ];
    }

    protected function detectDutyAction(string $text): ?string
    {
        if (preg_match('/\b(clock[\s_-]?out|off[\s_-]?duty|selesai\s+duty|keluar\s+duty|akhir\s+duty|turun\s+duty)\b/iu', $text)) {
            return 'clock_out';
        }
        if (preg_match('/\b(clock[\s_-]?in|on[\s_-]?duty|mulai\s+duty|masuk\s+duty|naik\s+duty)\b/iu', $text)) {
            return 'clock_in';
        }
        return null;
    }

    /**
     * Determine whether an embed title / standalone header line is a player's character name
     * (e.g. mi-bossmenu embeds put "Wills Atmadja" directly as embed title) rather than a generic log title.
     */
    protected function isLikelyPlayerNameTitle(string $candidate): bool
    {
        $clean = trim(preg_replace('/^[^\p{L}\p{N}\[]+|[^\p{L}\p{N}\]]+$/u', '', $candidate));
        if (mb_strlen($clean) < 3 || mb_strlen($clean) > 60) {
            return false;
        }
        if (preg_match('/\b(duty\s+log|log\s+(?:duty|absensi|ems|medis|on|off)|clock[\s_-]?(?:in|out)|on[\s_-]?duty|off[\s_-]?duty|mi-bossmenu|auto-generated|absensi\s+(?:medis|ems|staf)|ambulance\s+log|yesterday|today|hari\s+ini|kemarin)\b/iu', $clean)) {
            return false;
        }
        // Reject pure dates/timestamps
        if (preg_match('/^\d{1,4}[\/\-\.]\d{1,2}[\/\-\.]\d{1,4}/', $clean)) {
            return false;
        }
        return (bool) preg_match('/\p{L}{2,}/u', $clean);
    }

    /**
     * Normalize a clock_in / clock_out field string (handles time-only "19:00:00" using message header date).
     */
    protected function normalizeFieldDateString(?string $raw, ?Carbon $headerTime, Carbon $from, Carbon $to): ?string
    {
        if ($raw === null || trim($raw) === '' || trim($raw) === '-') {
            return null;
        }
        $str = trim($raw);

        // Time-only value like "19:05" or "19:05:30" or "19.05" when headerTime provides the date
        if ($headerTime && preg_match('/^(\d{1,2})[:\.](\d{2})(?:[:\.](\d{2}))?(?:\s*WIB)?$/iu', $str, $tm)) {
            $sec = $tm[3] ?? '00';
            $dt = $headerTime->copy()->setTime((int) $tm[1], (int) $tm[2], (int) $sec);
            return $dt->toDateTimeString();
        }

        $parsed = $this->parseTimestamp($str, $from, $to);
        return $parsed ? $parsed->toDateTimeString() : null;
    }

    /**
     * Parse Discord message header timestamps like "02/12/2026 19:00", "12/02/2026, 7:00 PM", "Kemarin pukul 21.30".
     */
    protected function parseDiscordHeaderTimestamp(string $raw, Carbon $from, Carbon $to): ?Carbon
    {
        $str = trim(str_replace([',', 'WIB', 'WITA', 'WIT'], ' ', $raw));
        $str = trim(preg_replace('/\s+/', ' ', $str));

        if (preg_match('/^(hari ini|today|kemarin|yesterday)\s+(?:pukul|at)\s+(\d{1,2})[:\.](\d{2})(?:\s*([AP]M))?$/iu', $str, $rm)) {
            $word = strtolower($rm[1]);
            $base = in_array($word, ['kemarin', 'yesterday'], true)
                ? Carbon::now(self::TIMEZONE)->subDay()
                : Carbon::now(self::TIMEZONE);
            $hour = (int) $rm[2];
            $min = (int) $rm[3];
            $ampm = strtoupper($rm[4] ?? '');
            if ($ampm === 'PM' && $hour < 12) {
                $hour += 12;
            } elseif ($ampm === 'AM' && $hour === 12) {
                $hour = 0;
            }
            return $base->setTime($hour, $min, 0);
        }

        return $this->parseTimestamp($str, $from, $to);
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
    protected function parseDiscordMessage(array $msg, ?Carbon $msgTime, ?Carbon $refFrom = null, ?Carbon $refTo = null): ?array
    {
        $from = $refFrom ?? Carbon::now(self::TIMEZONE)->subDays(30)->startOfDay();
        $to = $refTo ?? Carbon::now(self::TIMEZONE)->endOfDay();

        $fields = [];
        $textBlocks = [];
        $embedTitles = [];

        if (!empty($msg['content']) && is_string($msg['content'])) {
            $textBlocks[] = $msg['content'];
        }

        if (!empty($msg['embeds']) && is_array($msg['embeds'])) {
            foreach ($msg['embeds'] as $embed) {
                if (!is_array($embed)) {
                    continue;
                }
                if (!empty($embed['author']['name'])) {
                    $textBlocks[] = (string) $embed['author']['name'];
                }
                if (!empty($embed['title'])) {
                    $titleStr = trim(str_replace(['`', '**', '*'], '', (string) $embed['title']));
                    if ($titleStr !== '') {
                        $embedTitles[] = $titleStr;
                    }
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
                        $k = trim(preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', str_replace(['`', '**', '*'], '', $k)));
                        $v = trim(str_replace(['`', '**', '*'], '', (string) ($field['value'] ?? '')));
                        if ($k !== '' && $v !== '') {
                            $fields[$k] = $v;
                        }
                    }
                }
                if (!empty($embed['footer']['text'])) {
                    $textBlocks[] = (string) $embed['footer']['text'];
                }
            }
        }

        $combinedText = implode("\n", $textBlocks);
        $combinedClean = str_replace(['`', '**', '*'], '', $combinedText);

        // Extract key: value lines from description/content/footer
        foreach (preg_split('/\r?\n/', $combinedClean) ?: [] as $line) {
            $segments = str_contains($line, ' | ') ? explode(' | ', $line) : [$line];
            foreach ($segments as $seg) {
                if (preg_match('/^\s*([^:]{2,40})\s*:\s*(.+)$/u', $seg, $m)) {
                    $k = strtolower(trim(preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $m[1])));
                    $v = trim($m[2]);
                    if ($k !== '' && !isset($fields[$k]) && $v !== '') {
                        $fields[$k] = $v;
                    }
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

        $playerId = $findField(['citizen id', 'citizen_id', 'citizenid', 'player id', 'player_id', 'staff id', 'cid', 'identifier', 'identitas', 'ssn', 'license']);
        $playerName = $findField(['player name', 'player_name', 'nama', 'staff', 'character', 'player', 'medic', 'medis', 'petugas', 'name']);
        $rawClockIn = $findField(['clock in', 'clock_in', 'waktu masuk', 'jam masuk', 'mulai', 'on duty', 'start', 'masuk']);
        $rawClockOut = $findField(['clock out', 'clock_out', 'waktu keluar', 'jam keluar', 'selesai', 'off duty', 'end', 'keluar']);
        $duration = $findField(['time on duty', 'time_on_duty', 'durasi', 'duration', 'lama duty', 'lama bertugas', 'total waktu', 'waktu duty', 'total']);
        $job = $findField(['job', 'pekerjaan', 'divisi', 'department']);
        $statusField = $findField(['status', 'action', 'aktivitas', 'tipe']);

        $action = $this->detectDutyAction(($statusField ?? '') . "\n" . $combinedClean);

        // Support mi-bossmenu duty embeds where embed['title'] IS the player name directly (e.g. "Wills Atmadja")
        if (!$playerId && !$playerName && ($rawClockIn || $rawClockOut || $duration)) {
            foreach ($embedTitles as $titleCandidate) {
                if ($this->isLikelyPlayerNameTitle($titleCandidate)) {
                    $playerName = $titleCandidate;
                    break;
                }
            }
        }

        // Extract "(CID)" from playerName if playerId wasn't in a separate field
        if (!$playerId && $playerName && preg_match('/^(.+?)\s*[\(\[]((?:char\d+:|citizen:|license:)?[A-Za-z0-9_-]{5,24})[\)\]]$/u', $playerName, $pm)) {
            $playerName = trim($pm[1]);
            $playerId = trim($pm[2]);
        }

        // Fallback to inline sentence parser if embed/content didn't use key:value fields
        if (!$playerId && !$playerName) {
            foreach (preg_split('/\r?\n/', $combinedClean) ?: [] as $line) {
                $inline = $this->tryParseInlineDutySentence($line, $msgTime, $from, $to);
                if ($inline) {
                    return $inline;
                }
            }
            return null;
        }

        $clockIn = $this->normalizeFieldDateString($rawClockIn, $msgTime, $from, $to);
        $clockOut = $this->normalizeFieldDateString($rawClockOut, $msgTime, $from, $to);

        // Fill fallback timestamp from Discord message timestamp when single event log
        if (!$clockIn && !$clockOut && $msgTime) {
            if ($action === 'clock_out') {
                $clockOut = $msgTime->toDateTimeString();
            } else {
                $clockIn = $msgTime->toDateTimeString();
            }
        } elseif ($action === 'clock_out' && !$clockOut && $msgTime && !$clockIn) {
            $clockOut = $msgTime->toDateTimeString();
        } elseif ($action === 'clock_in' && !$clockIn && $msgTime && !$clockOut) {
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

            $clockIn = $this->parseTimestamp($rawClockIn, $from, $to);
            $clockOut = $this->parseTimestamp($rawClockOut, $from, $to);
            $durationSec = $this->parseDurationToSeconds($rawDuration, array_key_exists('minutes', $item) && $rawDuration === $item['minutes']);

            // If a single generic timestamp is provided with action
            if (!$clockIn && !$clockOut) {
                $genericTs = $this->parseTimestamp($this->firstNonEmpty($item, ['timestamp', 'created_at', 'time', 'logged_at']), $from, $to);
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
            foreach ($activeByPlayer as $pKey => $inEv) {
                $cin = $inEv['time'];
                if ($cin->gte($from) && $cin->lte($to)) {
                    $alreadyCovered = false;
                    foreach ($completedSessions as $cs) {
                        if (strtolower($cs['player_id']) === $pKey && !empty($cs['clock_out'])) {
                            $csIn = Carbon::parse($cs['clock_in'], self::TIMEZONE);
                            if (abs($csIn->diffInSeconds($cin, false)) <= 180) {
                                $alreadyCovered = true;
                                break;
                            }
                        }
                    }
                    if (!$alreadyCovered) {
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

    protected function parseTimestamp(mixed $value, ?Carbon $refFrom = null, ?Carbon $refTo = null): ?Carbon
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

            // Clean timezone labels & Indonesian "pukul" separator
            $str = trim(preg_replace('/\b(WIB|WITA|WIT)\b/iu', '', $str));
            $str = preg_replace('/\bpukul\s+/iu', ' ', $str);
            // Normalize time dots "19.30" or "19.30.15" after space into colons
            $str = preg_replace('/(\s\d{1,2})\.(\d{2})(?:\.(\d{2}))?(?=\s*(?:[AP]M)?$)/iu', '$1:$2:$3', $str);
            $str = rtrim($str, ': ');

            // Smart DD/MM/YYYY vs MM/DD/YYYY disambiguation (including 2-digit year)
            if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4}|\d{2})(?:(?:\s+|,\s*)(.+))?$/u', $str, $dm)) {
                $p1 = (int) $dm[1];
                $p2 = (int) $dm[2];
                $yr = (int) $dm[3];
                if ($yr < 100) {
                    $yr += 2000;
                }
                $timePart = trim($dm[4] ?? '00:00:00');
                if ($timePart === '') {
                    $timePart = '00:00:00';
                }

                $dmyValid = $p1 >= 1 && $p1 <= 31 && $p2 >= 1 && $p2 <= 12 && checkdate($p2, $p1, $yr);
                $mdyValid = $p2 >= 1 && $p2 <= 31 && $p1 >= 1 && $p1 <= 12 && checkdate($p1, $p2, $yr);

                if ($dmyValid && !$mdyValid) {
                    $iso = sprintf('%04d-%02d-%02d %s', $yr, $p2, $p1, $timePart);
                    return Carbon::parse($iso, self::TIMEZONE)->setTimezone(self::TIMEZONE);
                }
                if ($mdyValid && !$dmyValid) {
                    $iso = sprintf('%04d-%02d-%02d %s', $yr, $p1, $p2, $timePart);
                    return Carbon::parse($iso, self::TIMEZONE)->setTimezone(self::TIMEZONE);
                }
                if ($dmyValid && $mdyValid) {
                    $dmy = Carbon::parse(sprintf('%04d-%02d-%02d %s', $yr, $p2, $p1, $timePart), self::TIMEZONE);
                    $mdy = Carbon::parse(sprintf('%04d-%02d-%02d %s', $yr, $p1, $p2, $timePart), self::TIMEZONE);

                    if ($refFrom && $refTo) {
                        $winStart = $refFrom->copy()->subDay();
                        $winEnd = $refTo->copy()->addDay();
                        $dmyIn = $dmy->gte($winStart) && $dmy->lte($winEnd);
                        $mdyIn = $mdy->gte($winStart) && $mdy->lte($winEnd);
                        if ($mdyIn && !$dmyIn) {
                            return $mdy;
                        }
                    }
                    // Default to Indonesian DD/MM/YYYY format
                    return $dmy;
                }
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
