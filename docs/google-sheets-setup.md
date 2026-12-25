# Panduan Setup Integrasi Google Sheets (`form-psb`)

Panduan ini menyiapkan koneksi otomatis dari server `form-psb` ke Google Spreadsheet baru khusus data pemasangan PSB (tab rekap `ALL_PSB` + tab otomatis per prefix huruf ODP seperti `ODP K`, `ODP U`, `ODP AX`, `ODP GSMA`), tanpa paket Composer tambahan.

## 1. Buat Service Account di Google Cloud Console (Gratis)

1. Buka [Google Cloud Console](https://console.cloud.google.com/) dan buat project baru (misalnya `form-psb-sheets`).
2. Masuk ke menu **APIs & Services -> Library**, cari **Google Sheets API**, lalu klik **Enable**.
3. Masuk ke **IAM & Admin -> Service Accounts**, klik **Create Service Account**:
   - Nama: `form-psb-sync`
   - Role: boleh dilewati (akses diatur langsung lewat tombol Share di Google Sheet).
4. Buka Service Account yang baru dibuat -> tab **Keys** -> klik **Add Key -> Create new key -> JSON**.
5. Simpan file JSON yang terunduh dan catat alamat email Service Account-nya (contoh: `form-psb-sync@form-psb-sheets.iam.gserviceaccount.com`).

## 2. Buat Google Spreadsheet Baru & Beri Akses Editor

1. Buka [Google Sheets](https://sheets.google.com) dan buat 1 Spreadsheet kosong baru, misalnya beri judul **DATA CLIENT PSB**.
2. Salin **Spreadsheet ID** dari URL browser:
   ```text
   https://docs.google.com/spreadsheets/d/<SPREADSHEET_ID>/edit
   ```
3. Klik tombol **Share** di kanan atas, masukkan email Service Account dari Langkah 1, pilih peran **Editor**, lalu klik **Send** (matikan centang *Notify people* agar tidak mengirim email ke akun bot).

## 3. Pasang File Kunci & Konfigurasi `.env`

1. Salin file JSON Service Account ke folder privat aplikasi (folder ini masuk `.gitignore` dan tidak bisa diakses publik dari web):
   ```bash
   cp service-account.json storage/app/private/google-service-account.json
   chown www-data:www-data storage/app/private/google-service-account.json
   chmod 600 storage/app/private/google-service-account.json
   ```
2. Tambahkan konfigurasi berikut di file `.env`:
   ```dotenv
   GOOGLE_SHEETS_ENABLED=true
   GOOGLE_SHEETS_SPREADSHEET_ID=isi_spreadsheet_id_anda
   GOOGLE_SHEETS_CREDENTIALS_PATH=storage/app/private/google-service-account.json
   GOOGLE_SHEETS_TAB_STRATEGY=prefix
   GOOGLE_SHEETS_ALL_TAB=ALL_PSB
   GOOGLE_SHEETS_REKAP_TAB=REKAP_SALES
   GOOGLE_SHEETS_DATE_TAB=DATA_PER_TANGGAL
   GOOGLE_SHEETS_TIMEOUT=15
   GOOGLE_SHEETS_TIMEZONE=Asia/Jakarta
   ```
3. Jalankan migrasi dan muat ulang cache konfigurasi serta queue worker:
   ```bash
   php artisan migrate
   php artisan config:cache
   php artisan queue:restart
   ```

## 4. Uji Koneksi & Perintah Operasional

Jalankan tes koneksi dari terminal (atau klik **Test Koneksi Google Sheet** di menu **Master Data ODP**):

```bash
# Uji autentikasi Service Account dan akses ke Spreadsheet
php artisan gsheets:test

# Buat atau bangun ulang tab REKAP_SALES dan DATA_PER_TANGGAL
php artisan gsheets:setup-rekap --rebuild

# Jadwalkan ulang order yang gagal masuk ke Google Sheets
php artisan gsheets:retry-failed

# (Opsional) Kirim data PSB lama sejak tanggal tertentu ke Spreadsheet baru
php artisan gsheets:backfill --from=2026-12-01 --limit=100 --delay=4
```

## 5. Cara Kerja Pemisahan Tab Otomatis

- Setiap order PSB yang berhasil provisioning ke MikroTik (baik `PPPoE` ODP upgrade maupun `Static IP` ODP belum upgrade) otomatis dikirim melalui queue worker ke:
  1. Tab **`ALL_PSB`** (rekap kronologis seluruh pemasangan).
  2. Tab **`REKAP_SALES`** (rekapitulasi formula real-time total Sales vs Non-Sales, filter rentang tanggal, rincian per kode sales, rekap per bulan, dan rincian per hari, dibuat otomatis 1 kali).
  3. Tab **`DATA_PER_TANGGAL`** (data lengkap dari `ALL_PSB` untuk rentang tanggal di sel `B2` dan `D2`, terbaru di atas, dibuat otomatis 1 kali).
  4. Tab **`ODP <PREFIX>`** berdasarkan huruf awal nama ODP (`U15 B` -> `ODP U`, `K04 C` -> `ODP K`, `AX14` -> `ODP AX`, `GSMA-01` -> `ODP GSMA`).
- Filter tanggal di `REKAP_SALES`: klik dua kali sel **Dari Tanggal** (`G2`) dan **Sampai Tanggal** (`I2`), lalu pilih tanggalnya. Awalnya berisi tanggal 1 bulan ini sampai hari ini. Isi tanggal yang sama untuk rekap satu hari, atau kosongkan untuk tanpa batas. Filter berlaku untuk ringkasan di kanan atas, rincian per kode sales, dan rincian per hari (kolom `O` sampai `S`). Filter di `DATA_PER_TANGGAL` cara pakainya sama. Filter kembali ke isi awal setiap `gsheets:setup-rekap --rebuild` dijalankan.
- Jika tab tujuan belum ada di Spreadsheet, aplikasi otomatis membuatnya lengkap dengan 23 header kolom berwarna biru gelap dan `Freeze` baris 1.
- Untuk ODP yang ingin diarahkan ke nama tab khusus atau Spreadsheet berbeda, isi kolom opsional **Tab Google Sheet** atau **Spreadsheet ID Override** pada menu **Master Data ODP**.
