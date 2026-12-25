# Gayuhnet ISP Auto-PSB (`form-psb`)

Aplikasi web untuk input Pasang Baru (PSB) teknisi lapangan, auto-provisioning MikroTik RouterOS (PPPoE dan Static IP), pelaporan ke grup Telegram tim, serta monitoring dan rekapitulasi oleh NOC.

Untuk deployment produksi penuh di server VM, lihat [Panduan instalasi VM Debian 13 dan Ubuntu 26.04 LTS](docs/instalasi-vm.md).

## Prasyarat

- PHP `>= 8.3` (ekstensi `gd`, `pdo_mysql`, `mbstring`, `curl`, `xml`, `zip`)
- Composer
- MariaDB / MySQL
- Node.js & npm

## Quick Install

1. **Clone repositori**

```bash
git clone https://github.com/garxpuji/form-psb.git
cd form-psb
```

2. **Install dependensi dan salin konfigurasi environment**

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

3. **Atur `.env`**

Buat database MariaDB (default: `form_psb`), lalu sesuaikan variabel berikut di `.env`:

```env
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=form_psb
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database

TELEGRAM_BOT_TOKEN=
TELEGRAM_WEBHOOK_SECRET=
PPPOE_DEFAULT_PASSWORD=GANTI_PASSWORD_PPPOE
```

`PPPOE_DEFAULT_PASSWORD` dipakai untuk akun PPPoE pelanggan baru. Nilai contoh hanya berfungsi di development. Saat `APP_ENV=production`, provisioning PPPoE ditolak jika nilainya kosong atau masih contoh.

4. **Jalankan migrasi, data awal (seeder), dan build aset**

```bash
php artisan migrate --seed
npm run build
```

5. **Jalankan aplikasi**

Mode development terpadu (server, queue listener, log, dan Vite dev server):

```bash
composer dev
```

Atau jalankan masing-masing proses secara terpisah:

```bash
php artisan serve
php artisan queue:work --tries=5 --timeout=200
php artisan schedule:work
```

Akses aplikasi di `http://127.0.0.1:8000/login`.

## Akun Default Seeder

Data awal dari `DatabaseSeeder` (wajib ganti password sebelum dipakai di produksi):

| Role | Username | Password |
| --- | --- | --- |
| Admin NOC | `admin` | `password` |
| Teknisi (TEAM 1) | `andri` | `password` |
| Umum (Non-Tim) | `eko` | `password` |

## Perintah Operasional & Pengujian

```bash
# Sinkronisasi manual slot IP Simple Queue dari router distribusi MikroTik
php artisan mikrotik:sync-slots

# Sinkronisasi untuk satu router tertentu
php artisan mikrotik:sync-slots --router_id=2

# Periksa koneksi & autentikasi HMAC semua tenant billing CI3
php artisan billing:health-check

# Antre ulang sinkronisasi billing yang gagal atau baru punya rule
php artisan billing:retry-failed --include-unmatched

# Uji koneksi Google Sheets Service Account, buat tab rekap, & retry order yang gagal sinkron
php artisan gsheets:test
php artisan gsheets:setup-rekap
php artisan gsheets:retry-failed

# Jalankan seluruh automated test
php artisan test
```

Catatan produksi: pastikan cron menjalankan `php artisan schedule:run` setiap menit, aktifkan unit `systemd` untuk `php artisan queue:work --tries=5 --timeout=200` agar sinkronisasi billing CI3, Google Sheets, album foto Telegram, dan sync slot berjalan di background, serta jalankan `php artisan queue:restart` setiap kali deploy pembaruan kode. Panduan setup Google Sheets tersedia di `docs/google-sheets-setup.md`.
