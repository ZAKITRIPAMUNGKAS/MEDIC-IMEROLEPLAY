<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalForm extends Model
{
    protected $fillable = [
        'character_name',
        'citizen_id',
        'form_type',
        'linked_form_id', // For linking test psikologi with surat psikolog
        'hospital',
        'description',
        'form_data',
        'status',
        'processed_by',
        'processed_at',
        'notes',
        'ip_address',
        'testimoni',
        'rating',
        'testimoni_approved'
    ];

    protected $casts = [
        'form_data' => 'array',
        'processed_at' => 'datetime',
    ];

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeApprovedTestimonials($query)
    {
        return $query->where('testimoni_approved', true)
            ->whereNotNull('testimoni')
            ->whereNotNull('rating');
    }

    /**
     * Format a date into Indonesian long format (e.g. "01 Januari 2027").
     */
    private static function formatIndoDate($date): string
    {
        if (empty($date)) {
            return '-';
        }

        try {
            $carbon = $date instanceof \Carbon\Carbon ? $date->copy() : \Carbon\Carbon::parse($date);
        } catch (\Throwable $e) {
            return (string) $date;
        }

        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $monthName = $months[(int) $carbon->month] ?? $carbon->format('F');
        return $carbon->format('d') . ' ' . $monthName . ' ' . $carbon->format('Y');
    }

    /**
     * Build copy-pasteable Surat Pernyataan Operasi Plastik text for FiveM.
     */
    public function buildOplasStatementText(?string $fallbackDoctorName = null): string
    {
        $data = is_array($this->form_data) ? $this->form_data : [];

        $nama = trim((string) ($this->character_name ?? '')) ?: '-';
        $birthDateRaw = $data['birth_date'] ?? $data['tanggal_lahir'] ?? null;
        $tanggalLahir = self::formatIndoDate($birthDateRaw);
        $tujuan = trim((string) ($data['purpose'] ?? $data['tujuan_operasi_plastik'] ?? $data['tujuan'] ?? $this->description ?? '')) ?: '-';

        $confirmDate = $this->processed_at
            ? $this->processed_at->copy()->setTimezone('Asia/Jakarta')
            : now()->setTimezone('Asia/Jakarta');

        $tanggalOplas = self::formatIndoDate($confirmDate);
        $tanggalBolehLagi = self::formatIndoDate($confirmDate->copy()->addDays(7));

        $dpjp = trim((string) ($this->processedBy?->name ?? $fallbackDoctorName ?? '')) ?: '-';

        return implode("\n", [
            'Syarat dan Ketentuan:',
            '1. Tidak menyalahgunakan Operasi Plastik',
            '2. Memberikan KTP asli',
            '3. Membawa Legal Declaration',
            '',
            'Dengan nama yang tertera di bawah ini, Bersedia mengikuti semua peraturan dan persyaratan yang ada. Saya bersedia mengikuti sanksi yang ada dari pihak Rumah Sakit, Kepolisian, dan Pemerintah.',
            '',
            'Nama                    : ' . $nama,
            'Tanggal Lahir           : ' . $tanggalLahir,
            'Tujuan Operasi Plastik  : ' . $tujuan,
            '',
            'Dengan surat ini pasien yang telah melakukan operasi plastik wajib memperbarui KTP dalam jangka waktu maksimal 7 (tujuh) hari Internasional, terhitung sejak surat pernyataan ini diterbitkan. Demikian surat pernyataan ini dibuat untuk dipergunakan sebagaimana mestinya.',
            '',
            'Dengan ini saya menyatakan pasien yang terkait operasi plastik akan menjalani masa penyembuhan pasca operasi selama 7 hari Internasional dan dapat melakukan operasi plastik kembali setelah tanggal ' . $tanggalBolehLagi . '.',
            '',
            'SURAT PERNYATAAN OPERASI PLASTIK : —',
            'DPJP                             : ' . $dpjp,
            'TANGGAL OPERASI PLASTIK          : ' . $tanggalOplas,
        ]);
    }
}
