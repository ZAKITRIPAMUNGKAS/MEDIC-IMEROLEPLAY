<?php

namespace App\Console\Commands;

use App\Services\AttendancePullService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class PullAttendanceCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'absensi:pull
        {--source=api : Sumber data: api (FiveM GET endpoint), discord (log channel Discord), atau file (JSON lokal)}
        {--days=7 : Jumlah hari ke belakang yang ditarik (default: 7 hari)}
        {--from= : Tanggal awal kustom (YYYY-MM-DD), menimpa --days}
        {--to= : Tanggal akhir kustom (YYYY-MM-DD), default hari ini}
        {--url= : Override URL endpoint GET FiveM}
        {--api-key= : Override API key FiveM atau Discord Bot Token}
        {--auth= : Mode autentikasi API: api_key (default), bearer, atau query}
        {--channel= : Override Discord Channel ID (untuk --source=discord)}
        {--file= : Path file JSON lokal (untuk --source=file)}
        {--job= : Filter nama job (contoh: ambulance, ems)}
        {--dry-run : Simulasi tanpa menyimpan perubahan ke database}
        {--ignore-leave : Tetap impor walau staff tercatat sedang cuti}';

    /**
     * The console command description.
     */
    protected $description = 'Tarik (pull) riwayat absensi dari API GET FiveM, log channel Discord, atau file JSON lokal ke database.';

    public function handle(AttendancePullService $pullService): int
    {
        $tz = AttendancePullService::TIMEZONE;
        $source = strtolower(trim((string) $this->option('source')));
        $days = max(1, (int) $this->option('days'));

        try {
            $to = $this->option('to')
                ? Carbon::parse((string) $this->option('to'), $tz)->endOfDay()
                : Carbon::now($tz)->endOfDay();

            $from = $this->option('from')
                ? Carbon::parse((string) $this->option('from'), $tz)->startOfDay()
                : $to->copy()->subDays($days - 1)->startOfDay();
        } catch (\Throwable $e) {
            $this->error('Format tanggal tidak valid. Gunakan format YYYY-MM-DD (contoh: --from=2026-12-01 --to=2026-12-06).');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->info('====================================================');
        $this->info('  PULL HISTORI ABSENSI — MEDIC IME ROLEPLAY');
        $this->info('====================================================');
        $this->line("Sumber   : <comment>{$source}</comment>");
        $this->line("Periode  : <comment>{$from->toDateString()}</comment> s/d <comment>{$to->toDateString()}</comment> ({$tz})");
        if ($dryRun) {
            $this->warn('Mode     : DRY-RUN (simulasi, tidak ada data yang ditulis ke database)');
        }
        $this->newLine();

        $options = [
            'source'       => $source,
            'from'         => $from,
            'to'           => $to,
            'url'          => $this->option('url') ?: null,
            'api_key'      => $this->option('api-key') ?: null,
            'auth'         => $this->option('auth') ?: null,
            'channel_id'   => $this->option('channel') ?: null,
            'bot_token'    => ($source === 'discord' && $this->option('api-key')) ? $this->option('api-key') : null,
            'file'         => $this->option('file') ?: null,
            'job'          => $this->option('job') ?: null,
            'dry_run'      => $dryRun,
            'ignore_leave' => (bool) $this->option('ignore-leave'),
        ];

        try {
            $stats = $pullService->pull($options);
        } catch (\Throwable $e) {
            $this->error('Pull gagal: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Data Mentah Ditarik', (string) $stats['fetched_raw']],
                ['Sesi Valid Terparsing', (string) $stats['parsed_sessions']],
                [$dryRun ? 'Akan Diimpor (Simulasi)' : 'Berhasil Diimpor Baru', (string) $stats['imported']],
                ['Sesi Terbuka Diperbarui (Clock-Out)', (string) $stats['updated']],
                ['Dilewati (Sudah Ada / Duplikat)', (string) $stats['skipped_dup']],
                ['Dilewati (Sedang Cuti)', (string) $stats['skipped_leave']],
                ['Unmapped (Profil Web Belum Cocok)', (string) $stats['unmapped']],
                ['Gagal / Error', (string) $stats['errors']],
            ]
        );

        if (!empty($stats['samples'])) {
            $this->newLine();
            $this->info('Pratinjau Data (maks 15 sesi pertama):');
            $this->table(
                ['Player ID', 'Nama', 'Clock In', 'Clock Out', 'Durasi', 'Status'],
                array_map(fn ($row) => [
                    $row['player_id'],
                    $row['player_name'],
                    $row['clock_in'],
                    $row['clock_out'],
                    $row['duration'],
                    $row['result'],
                ], $stats['samples'])
            );
        }

        if (!empty($stats['error_details'])) {
            $this->newLine();
            $this->warn('Detail Error:');
            foreach ($stats['error_details'] as $err) {
                $this->line(' - ' . $err);
            }
        }

        if ($dryRun) {
            $this->newLine();
            $this->comment('Simulasi selesai. Jalankan ulang tanpa --dry-run untuk menyimpan ke database.');
        } else {
            $this->newLine();
            $this->info('Sinkronisasi selesai! Data siap digunakan untuk monitoring jam duty & payroll.');
        }

        return $stats['errors'] > 0 && $stats['imported'] === 0 && $stats['updated'] === 0 && $stats['skipped_dup'] === 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}
