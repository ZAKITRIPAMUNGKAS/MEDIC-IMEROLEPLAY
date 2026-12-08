# Panduan Tarik (Pull) Histori Absensi — Web Admin & `php artisan absensi:pull`

Fitur ini digunakan untuk **memulihkan / menarik ulang riwayat absensi** (misalnya 7 hari ke belakang saat domain sedang renew / maintenance) dari channel log Discord, file export, atau server FiveM langsung ke database website **Medical Center IME**.

Keamanan bawaan:
- **Anti-duplikat (idempoten):** Aman dijalankan berkali-kali; sesi yang sudah ada di `absensi` / `attendances` (±60 detik) otomatis dilewati.
- **Tidak mengganggu sesi aktif:** Tidak akan menutup sesi staff yang sedang on-duty hari ini dan tidak menimpa status online/offline live.
- **Auto-split lintas hari:** Sesi yang melewati jam 00:00 otomatis dipecah per tanggal agar perhitungan jam kerja & payroll akurat.
- **Mode simulasi (`Dry-Run`):** Bisa cek pratinjau dulu sebelum menulis 1 baris pun ke database.

---

## 0. Cara Paling Mudah: Langsung dari Halaman Admin Website (Tanpa SSH / Terminal)

1. Login ke website sebagai Admin / Staff dengan izin `manage_attendance_advanced`.
2. Buka menu **Laporan Absensi** (`/admin/attendance-reports`).
3. Klik tombol ungu **Pulihkan dari Discord** di pojok kanan atas:
   - **Tab 1 — Copy-Paste Discord (Tanpa Bot, Paling Cepat):** Buka channel log duty EMS di Discord → sorot/blok chat minggu kemarin → `Ctrl+C` → tempel (`Ctrl+V`) ke kotak teks.
   - **Tab 2 — Tarik Otomatis (Bot):** Masukkan `Discord Channel ID` dan `Discord Bot Token` untuk menarik ribuan histori chat secara otomatis via API Discord.
   - **Tab 3 — Upload File Export:** Upload file `.json` / `.txt` / `.csv` dari DiscordChatExporter, export database FiveM, atau CSV Excel.
4. Klik **Simulasi & Preview (Dry-Run)** untuk mengecek kecocokan akun staf & durasi duty, lalu klik **Simpan & Pulihkan Absensi**.
5. *(Opsional)* Jika Payroll minggu kemarin sudah terlanjur di-generate sebelumnya, buka **Admin → Payroll → Regenerate Week** agar gaji minggu kemarin otomatis dihitung ulang.

---

## 1. Cara Menjalankan (3 Sumber Data)

### A. Tarik dari Endpoint GET API FiveM (Direkomendasikan)
Tambahkan di `.env`:
```env
FIVEM_DUTY_HISTORY_URL=http://IP_SERVER_FIVEM:PORT/api/duty-history
FIVEM_DUTY_HISTORY_KEY=isi_secret_api_key_fivem
FIVEM_DUTY_HISTORY_AUTH=api_key   # pilihan: api_key | bearer | query
FIVEM_DUTY_HISTORY_JOB=ambulance  # opsional, kosongkan jika endpoint sudah khusus EMS
```

Jalankan simulasi dulu (7 hari terakhir):
```bash
php artisan absensi:pull --days=7 --dry-run
```

Jika pratinjau sudah benar, jalankan impor sungguhan:
```bash
php artisan absensi:pull --days=7
```

Atau tentukan rentang tanggal spesifik (misal sejak Selasa):
```bash
php artisan absensi:pull --from=2026-12-01 --to=2026-12-06
```

Atau override langsung tanpa edit `.env`:
```bash
php artisan absensi:pull --url="https://api-fivem.example.com/duty-history" --api-key="SECRET" --days=7 --dry-run
```

---

### B. Tarik dari Channel Log Discord
Jika absensi EMS tercatat oleh webhook di channel Discord:
1. Buat Discord Bot (aktifkan intent **Message Content Intent** di Discord Developer Portal) dan invite ke server dengan izin **Read Message History** pada channel log duty.
2. Tambahkan di `.env`:
```env
DISCORD_BOT_TOKEN=MTIzNDU2Nzg5...
DISCORD_DUTY_CHANNEL_ID=123456789012345678
```
3. Jalankan:
```bash
php artisan absensi:pull --source=discord --days=7 --dry-run
php artisan absensi:pull --source=discord --days=7
```

---

### C. Impor dari File Export JSON Lokal
Jika dev FiveM mengirim file hasil export JSON dari database `mi-bossmenu`:
```bash
php artisan absensi:pull --source=file --file=storage/app/duty_export.json --days=7 --dry-run
php artisan absensi:pull --source=file --file=storage/app/duty_export.json --days=7
```

---

## 2. Spesifikasi Endpoint untuk Dev FiveM (Kirim bagian ini ke Dev FiveM)

Minta dev FiveM membuat 1 endpoint **`GET`** yang membaca tabel log duty (misal `mi-bossmenu` / database MySQL FiveM) untuk job `ambulance` / `ems`.

### Request yang dikirim Laravel:
```http
GET /duty-history?from=2026-12-01&to=2026-12-06&days=7&job=ambulance&limit=500&page=1
X-API-Key: <FIVEM_DUTY_HISTORY_KEY>
Accept: application/json
```
*(Laravel mengirim parameter `from`/`to`, `date_from`/`date_to`, `start_date`/`end_date`, dan `days` sekaligus agar cocok dengan query apapun di sisi FiveM.)*

### Format Response JSON yang didukung:
```json
{
  "success": true,
  "data": [
    {
      "player_id": "U6ID7709",
      "player_name": "Zoel Lysander",
      "job": "ambulance",
      "clock_in": "2026-12-02 19:00:00",
      "clock_out": "2026-12-02 21:30:00",
      "time_on_duty": "02:30:00"
    }
  ],
  "pagination": {
    "has_next": false
  }
}
```

**Catatan fleksibilitas untuk Dev FiveM:**
- Field `player_id` juga bisa bernama `citizen_id` / `citizenid` / `staff_id` / `identifier`.
- Field `player_name` juga bisa bernama `name` / `char_name` / `character_name`.
- Format `clock_in` / `clock_out` boleh `"YYYY-MM-DD HH:MM:SS"`, ISO-8601, ataupun Unix timestamp (detik/ms).
- Jika log di FiveM tersimpan terpisah per event (`action: "clock_in"` dan `action: "clock_out"`), Laravel akan **otomatis memasangkan** pasangan clock-in & clock-out per player secara kronologis.
- Jika `time_on_duty` tidak dikirim, Laravel akan **menghitung otomatis** dari selisih `clock_in` dan `clock_out`.
