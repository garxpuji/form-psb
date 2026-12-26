# Instalasi Form PSB di Debian 13 dan Ubuntu 26.04 LTS

Panduan ini memakai VM baru, Nginx, PHP-FPM, dan MariaDB di VM yang sama. Jalankan perintah dari Bash sebagai pengguna SSH dengan akses `sudo`. Contoh memakai `/var/www/form-psb` dan `psb.example.com`. Ganti domain contoh di `.env`, konfigurasi Nginx, dan perintah HTTPS.

## 1. Siapkan VM dan paket

Gunakan VM `amd64` atau `arm64` yang dapat menjangkau GitHub, repositori paket, dan router yang dikelola. Untuk domain publik, arahkan DNS ke VM dan izinkan TCP 80 serta 443 masuk. Siapkan akses HTTPS ke `api.telegram.org` jika memakai laporan Telegram. MariaDB diakses dari dalam VM melalui `127.0.0.1`.

Periksa rilis dengan `cat /etc/os-release`. Pilih blok yang sesuai, lalu lanjutkan di sesi Bash yang sama.

**Debian 13 (Trixie)**

```bash
PHP_VERSION=8.4
sudo apt update
```

**Ubuntu 26.04 LTS (Resolute)**

```bash
PHP_VERSION=8.5
sudo apt update
sudo apt install -y software-properties-common
sudo add-apt-repository -y universe
sudo apt update
```

Pasang paket. Ekstensi `gd` dipakai aplikasi untuk memproses foto PSB. [Paket PHP-FPM Debian](https://packages.debian.org/trixie/php8.4-fpm) · [Paket PHP Ubuntu](https://packages.ubuntu.com/resolute/php/) · [Persyaratan Laravel](https://laravel.com/docs/13.x/deployment)

```bash
sudo apt install -y git curl ca-certificates openssl unzip xz-utils acl nano \
  nginx mariadb-server composer cron \
  "php${PHP_VERSION}-cli" "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-mysql" \
  "php${PHP_VERSION}-curl" "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-xml" \
  "php${PHP_VERSION}-zip" "php${PHP_VERSION}-gd" "php${PHP_VERSION}-intl"

sudo systemctl enable --now nginx mariadb "php${PHP_VERSION}-fpm"
php -v
composer --version
```

## 2. Pasang Node.js untuk Vite

Gunakan Node.js 24 LTS. Blok ini memakai versi `v24.22.3` dan memeriksa arsip dengan checksum dari Node.js. Jika ada patch 24 LTS yang lebih baru, sesuaikan `NODE_VERSION`. [Rilis Node.js](https://nodejs.org/en/about/previous-releases) · [Arsip v24.22.3](https://nodejs.org/en/download/archive/v24.22.3)

```bash
(
  set -eu
  NODE_VERSION=v24.22.3
  case "$(uname -m)" in
    x86_64) NODE_ARCH=x64 ;;
    aarch64) NODE_ARCH=arm64 ;;
    *) printf 'Gunakan VM amd64 atau arm64.\n' >&2; exit 1 ;;
  esac

  node_dir="node-${NODE_VERSION}-linux-${NODE_ARCH}"
  archive="${node_dir}.tar.xz"
  work_dir=$(mktemp -d)
  trap 'rm -rf -- "$work_dir"' EXIT
  cd "$work_dir"
  curl -fsSLO "https://nodejs.org/dist/${NODE_VERSION}/${archive}"
  curl -fsSLO "https://nodejs.org/dist/${NODE_VERSION}/SHASUMS256.txt"
  awk -v file="$archive" '$2 == file' SHASUMS256.txt | sha256sum -c -
  mkdir -p "$HOME/.local/share/form-psb-node"
  tar -xJf "$archive" -C "$HOME/.local/share/form-psb-node"
  ln -sfn "$HOME/.local/share/form-psb-node/$node_dir" "$HOME/.local/share/form-psb-node/current"
)

export PATH="$HOME/.local/share/form-psb-node/current/bin:$PATH"
node --version
npm --version
```

Jalankan kembali baris `export PATH` jika build dimulai dari sesi SSH baru.

## 3. Buat database dan konfigurasi aplikasi

Buat kata sandi database dengan `openssl rand -hex 24`. Buka konsol dengan `sudo env MYSQL_HISTFILE=/dev/null mariadb`. Ganti `GANTI_PASSWORD_DB` dengan kata sandi tersebut sebelum menjalankan SQL ini.

```sql
CREATE DATABASE form_psb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'form_psb'@'127.0.0.1' IDENTIFIED BY 'GANTI_PASSWORD_DB';
GRANT ALL PRIVILEGES ON form_psb.* TO 'form_psb'@'127.0.0.1';
EXIT;
```

Uji akses dengan `mariadb -h 127.0.0.1 -u form_psb -p form_psb -e 'SELECT 1;'`. Kata sandi diminta lewat prompt.

Siapkan akses GitHub untuk akun deploy jika repositori bersifat privat.

```bash
sudo install -d -o "$(id -un)" -g www-data -m 0755 /var/www/form-psb
git clone https://github.com/garxpuji/form-psb.git /var/www/form-psb
cd /var/www/form-psb
install -m 600 .env.example .env
nano .env
```

Sesuaikan nilai di `.env` dan tambahkan `SESSION_SECURE_COOKIE`. Isi kata sandi database dan kata sandi PPPoE yang Anda tentukan. Masukkan token bot resmi jika memakai Telegram. Nilai webhook dapat diisi saat mendaftarkan `/cekid`.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://psb.example.com
APP_TIMEZONE=Asia/Jakarta
# Isi IP proxy/Cloudflare jika memakai reverse proxy di depan Nginx (kosongkan jika langsung)
TRUSTED_PROXIES=
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=form_psb
DB_USERNAME=form_psb
DB_PASSWORD=GANTI_PASSWORD_DB

SESSION_LIFETIME=480
SESSION_SECURE_COOKIE=true
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=240

TELEGRAM_BOT_TOKEN=
TELEGRAM_WEBHOOK_SECRET=
TELEGRAM_SYNC_TIMEOUT=5
# Grup untuk peringatan job gagal (kosong = grup ALL TEAM PSB)
TELEGRAM_NOC_CHAT_ID=
TELEGRAM_NOC_THREAD_ID=
PPPOE_DEFAULT_PASSWORD=GANTI_PASSWORD_PPPOE
```

`PPPOE_DEFAULT_PASSWORD` wajib diganti. Di production, provisioning PPPoE ditolak selama nilainya kosong, `123456`, atau masih `GANTI_PASSWORD_PPPOE`. Order tetap tersimpan sebagai gagal dengan penjelasan di Error Log, dan bisa di-retry setelah `.env` diperbaiki dan `config:cache` dijalankan. Nilai ini hanya dipakai untuk akun baru, jadi password pelanggan lama tidak berubah.

## 4. Build aplikasi dan buat admin

Jalankan Composer dan npm sebagai pemilik checkout. PHP-FPM membutuhkan akses baca ke `.env` dan akses tulis ke direktori runtime Laravel. ACL bawaan menjaga akses kedua akun saat file baru dibuat.

```bash
cd /var/www/form-psb
sudo chgrp www-data .env
chmod 640 .env
sudo chmod -R o-rwx storage bootstrap/cache
sudo setfacl -R -m "u:$(id -un):rwX,u:www-data:rwX" storage bootstrap/cache
sudo find storage bootstrap/cache -type d \
  -exec setfacl -m "d:u:$(id -un):rwx,d:u:www-data:rwx" {} +

composer install --no-dev --prefer-dist --optimize-autoloader
composer check-platform-reqs --no-dev
php artisan key:generate --force
npm ci --include=dev
npm run build
test -s public/build/manifest.json
sudo -u www-data php artisan migrate --force
```

Jalankan `key:generate` sekali pada instalasi baru. Cadangkan `.env` karena kredensial router terenkripsi bergantung pada `APP_KEY`. Migrasi membuat tabel kosong, siap diisi dengan akun dan konfigurasi asli. Seeder proyek berisi akun dan alamat jaringan contoh untuk pengembangan. [Seeder proyek](../database/seeders/DatabaseSeeder.php)

Blok ini meminta username dan kata sandi melalui prompt. Model `User` akan menyimpan hash kata sandi.

```bash
read -r -p 'Username admin: ' admin_username
read -r -s -p 'Kata sandi admin: ' admin_password
printf '\n'

printf '%s\n%s\n' "$admin_username" "$admin_password" | php -r '
  require "vendor/autoload.php";
  $app = require "bootstrap/app.php";
  $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  $username = strtolower(trim((string) fgets(STDIN)));
  $password = rtrim((string) fgets(STDIN), "\r\n");
  if ($username === "" || mb_strlen($username) > 100 || mb_strlen($password) < 12 || strlen($password) > 72) {
      fwrite(STDERR, "Gunakan username 1–100 karakter dan kata sandi minimal 12 karakter, maksimal 72 byte.\n");
      exit(1);
  }
  App\Models\User::create([
      "name" => "Admin NOC",
      "username" => $username,
      "password" => $password,
      "role" => "admin",
      "is_active" => true,
  ]);
  echo "Akun admin dibuat.\n";
'
unset admin_username admin_password
```

## 5. Konfigurasi Nginx dan HTTPS

Form PSB menerima lima foto dengan batas 10 MB per file. Atur batas ukuran permintaan gabungan ke 64 MB di PHP-FPM dan Nginx. [Validasi foto PSB](../app/Http/Requests/StorePsbOrderRequest.php)

```bash
PHP_VERSION=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
sudo tee "/etc/php/${PHP_VERSION}/fpm/conf.d/99-form-psb.ini" >/dev/null <<'INI'
upload_max_filesize = 12M
post_max_size = 64M
memory_limit = 256M
INI
sudo systemctl restart "php${PHP_VERSION}-fpm"
ls -l /run/php/*.sock
sudo nano /etc/nginx/sites-available/form-psb
```

Isi konfigurasi berikut. Ganti `server_name` dan cocokkan `fastcgi_pass` dengan socket yang tampil. Ubuntu 26.04 memakai `/run/php/php8.5-fpm.sock`. Direktori `public/` menjadi document root. Aplikasi menyajikan dokumen PSB yang tersimpan di `storage/app/private` melalui rute yang memeriksa akses pengguna. [Konfigurasi penyimpanan](../config/filesystems.php)

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name psb.example.com;
    root /var/www/form-psb/public;
    index index.php;
    client_max_body_size 64m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }

    location ~ \.php(?:/|$) {
        return 404;
    }

    location ~ /\.(?!well-known/) {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/form-psb /etc/nginx/sites-enabled/form-psb
sudo nginx -t
sudo systemctl reload nginx
curl -fsS -H 'Host: psb.example.com' http://127.0.0.1/up
```

Untuk domain publik, gunakan Certbot setelah DNS dan port 80 dapat dijangkau. Untuk VM internal, gunakan sertifikat dari CA yang dipercaya perangkat teknisi. Mulai login dan unggah data pelanggan setelah HTTPS berfungsi. [Panduan Certbot](https://eff-certbot.readthedocs.io/en/stable/using.html)

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx --redirect -d psb.example.com
curl -fsS https://psb.example.com/up
sudo certbot renew --dry-run
```

## 6. Isi data operasional dan uji integrasi

Masuk melalui `https://psb.example.com/login`, lalu isi data operasional berikut.

1. Di **Master Router**, masukkan alamat yang dapat dijangkau VM melalui jaringan privat atau VPN, beserta port dan kredensial API. Tandai router pusat PPPoE dan isi antarmuka LAN pada router distribusi yang memakai Static ARP. Jalankan **Tes Koneksi** per router. Form PSB memilih API-SSL saat port tersimpan `8729`. [Layanan RouterOS](https://help.mikrotik.com/docs/spaces/ROS/pages/103841820/Services) · [Pemilihan transport aplikasi](../app/Services/MikrotikProvisionerService.php)
2. Di **Master Sales**, **Master ODP**, dan **Master Paket**, isi pemetaan router distribusi, status upgrade ODP, profil PPPoE, dan limit Simple Queue sesuai jaringan Anda.
3. Di **Grup Telegram**, masukkan `chat_id` serta `thread_id` untuk grup yang memakai topik. Tandai satu grup utama **ALL TEAM PSB**. Beri bot akses kirim ke grup tujuan. Setelah mengisi `TELEGRAM_BOT_TOKEN`, jalankan `sudo -u www-data php artisan config:cache`, lalu klik **Tes Koneksi Bot** untuk memeriksa identitas bot.
4. Di **Manajemen User**, buat akun teknisi dan tetapkan grup Telegram. Di **Slot Monitor IP**, klik **Sync Router Ini** untuk satu router distribusi dan periksa waktu pembaruan serta daftar slot.
5. Jika memakai billing CI3, isi **Paket billing** untuk setiap tenant dengan nama paket yang persis sama seperti di billing. PSB dengan paket yang belum dipetakan ditahan dengan status billing gagal dan bisa dikirim ulang setelah pemetaannya diisi.
6. *(Opsional)* Jika ingin mengaktifkan pencatatan otomatis ke Google Sheets (tab `ALL_PSB`, `REKAP_SALES`, dan tab per prefix ODP), ikuti langkah di [Panduan Setup Google Sheets](google-sheets-setup.md) lalu uji dengan `sudo -u www-data php artisan gsheets:test`.

### Opsional untuk perintah Telegram `/cekid`

Jika bot juga menerima `/cekid`, buat nilai `TELEGRAM_WEBHOOK_SECRET` dengan `openssl rand -hex 32`, simpan di `.env`, dan jalankan `sudo -u www-data php artisan config:cache`. Daftarkan webhook setelah URL HTTPS dapat dijangkau Telegram. Ganti domain contoh dan masukkan token serta secret saat diminta.

```bash
read -r -s -p 'Token bot Telegram: ' bot_token
printf '\n'
read -r -s -p 'Secret webhook dari .env: ' webhook_secret
printf '\n'
curl --fail-with-body --silent --show-error --config - <<EOF
url = "https://api.telegram.org/bot${bot_token}/setWebhook"
data-urlencode = "url=https://psb.example.com/api/telegram/webhook"
data-urlencode = "secret_token=${webhook_secret}"
EOF
unset bot_token webhook_secret
```

Setelah Telegram mengembalikan `ok: true`, kirim `/cekid` di grup yang Anda kelola untuk memperoleh ID chat dan ID topik jika tersedia. [Telegram `setWebhook`](https://core.telegram.org/bots/api#setwebhook)

## 7. Aktifkan worker queue (`systemd`) dan sinkronisasi terjadwal

Aplikasi menjalankan pengiriman album 5 foto Telegram, sinkronisasi pelanggan baru ke 50 tenant billing CI3, sinkronisasi Google Sheets, dan sinkronisasi slot IP manual melalui antrean database (`QUEUE_CONNECTION=database`). Pasang unit `systemd` berikut agar worker selalu aktif dan otomatis dimulai ulang jika berhenti.

```bash
sudo tee /etc/systemd/system/form-psb-worker.service >/dev/null <<'SERVICE'
[Unit]
Description=Form PSB Laravel Queue Worker
After=network.target mariadb.service

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/form-psb
ExecStart=/usr/bin/php /var/www/form-psb/artisan queue:work database --sleep=3 --tries=5 --timeout=200 --max-time=3600
Restart=always
RestartSec=5
KillSignal=SIGTERM
TimeoutStopSec=30

[Install]
WantedBy=multi-user.target
SERVICE

sudo systemctl daemon-reload
sudo systemctl enable --now form-psb-worker
sudo systemctl status form-psb-worker --no-pager
```

Pasang juga satu entri cron untuk penjadwal Laravel (`mikrotik:sync-slots` tiap 15 menit dan pemeriksaan `failed_jobs` tiap jam). Jika ada job gagal, jumlahnya dikirim ke grup Telegram NOC. Pesan berikutnya hanya dikirim jika jumlahnya berubah. [Penjadwal Laravel](https://laravel.com/docs/13.x/scheduling) · [Jadwal proyek](../routes/console.php)

```bash
cd /var/www/form-psb
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan schedule:list

sudo tee /etc/cron.d/form-psb >/dev/null <<'CRON'
* * * * * www-data cd /var/www/form-psb && /usr/bin/php artisan schedule:run >/dev/null 2>&1
CRON
sudo chmod 644 /etc/cron.d/form-psb
sudo systemctl enable --now cron
```

### Cadangan harian MariaDB dan foto privat

[Skrip backup](../scripts/backup-form-psb.sh) menyimpan database, `storage/app/private`, dan `.env` ke `/var/backups/form-psb/<tanggal>-<jam>/`. Hasilnya hanya bisa dibaca `root`. Backup lokal yang berumur lebih dari 14 hari dihapus setelah backup baru berhasil. Jika satu langkah gagal, skrip keluar dengan kode selain 0 dan backup lama tetap ada.

Skrip memakai login `root` MariaDB lewat socket lokal, bawaan paket Debian dan Ubuntu. Pasang salinan milik `root`, lalu coba sekali:

```bash
sudo install -o root -g root -m 750 /var/www/form-psb/scripts/backup-form-psb.sh /usr/local/sbin/form-psb-backup
sudo /usr/local/sbin/form-psb-backup
sudo ls -lR /var/backups/form-psb
```

Ulangi perintah `install` jika skrip berubah setelah pembaruan aplikasi.

**Salinan ke luar VM**

Backup di VM yang sama ikut hilang jika VM rusak. Contoh ini memakai `restic` lewat SFTP karena isinya terenkripsi sebelum dikirim. Ganti `backup@backup.example.com` dengan server Anda. Akun `root` di VM harus bisa login ke server itu dengan kunci SSH. [Dokumentasi restic](https://restic.readthedocs.io/en/stable/)

```bash
sudo apt install -y restic
sudo install -d -m 700 /root/.config/form-psb
sudo sh -c 'umask 077; openssl rand -hex 32 > /root/.config/form-psb/restic-password'

sudo tee /usr/local/sbin/form-psb-backup-harian >/dev/null <<'SCRIPT'
#!/bin/sh
set -eu
export HOME=/root
export RESTIC_REPOSITORY=sftp:backup@backup.example.com:form-psb
export RESTIC_PASSWORD_FILE=/root/.config/form-psb/restic-password
/usr/local/sbin/form-psb-backup
restic backup --tag form-psb /var/backups/form-psb
restic forget --tag form-psb --keep-daily 14 --keep-monthly 6 --prune
SCRIPT
sudo chmod 700 /usr/local/sbin/form-psb-backup-harian

sudo restic -r sftp:backup@backup.example.com:form-psb \
  --password-file /root/.config/form-psb/restic-password init
```

Simpan salinan `restic-password` di pengelola kata sandi, di luar VM. Tanpa kata sandi itu, salinan di server backup tidak bisa dibuka.

**Cron harian**

Cron mengikuti zona waktu VM. Periksa dengan `timedatectl`, lalu atur ke WIB dengan `sudo timedatectl set-timezone Asia/Jakarta` jika perlu. Jika belum memakai salinan ke luar VM, ganti perintahnya dengan `/usr/local/sbin/form-psb-backup`.

```bash
sudo tee /etc/cron.d/form-psb-backup >/dev/null <<'CRON'
30 2 * * * root /usr/local/sbin/form-psb-backup-harian >>/var/log/form-psb-backup.log 2>&1 || echo "Backup Form PSB gagal" | logger -t form-psb-backup -p user.err
* * * * * root /usr/local/sbin/form-psb-backup --if-requested >>/var/log/form-psb-backup.log 2>&1 || echo "Backup Form PSB gagal" | logger -t form-psb-backup -p user.err
CRON
sudo chmod 644 /etc/cron.d/form-psb-backup
```

Baris kedua menjalankan backup yang diminta dari panel NOC. Jika aplikasi tidak berada di `/var/www/form-psb`, tambahkan `APP_DIR=/lokasi/aplikasi` sebelum perintah di kedua baris.

**Halaman Backup di panel NOC**

Menu **Sistem > Backup** menampilkan status, daftar backup, dan tombol **Backup sekarang**. Statusnya muncul setelah backup pertama berjalan. Aplikasi hanya membaca `/var/lib/form-psb-backup/status.json` dan menaruh permintaan di folder `request`. Skrip tetap berjalan sebagai `root`, dan file backup tidak bisa dibuka atau diunduh dari web karena berisi foto KTP dan `.env`. Jika `STATUS_DIR` skrip diubah, samakan `BACKUP_STATUS_DIR` di `.env`.

Aplikasi mengirim peringatan ke grup Telegram NOC jika backup gagal atau backup terbaru lebih tua dari 26 jam. Pemeriksaannya setiap jam dan memerlukan scheduler Laravel. Peringatan ini ikut mati jika VM mati, dan tidak mencakup kegagalan salinan `restic`, jadi tetap periksa `sudo tail /var/log/form-psb-backup.log` dan `sudo journalctl -t form-psb-backup` secara berkala.

**Salinan terenkripsi ke Telegram**

Setelah setiap backup, skrip bisa membuat salinan terenkripsi yang dikirim bot ke grup Telegram khusus. Database dan `.env` selalu lengkap, sedangkan foto hanya yang baru sejak salinan terakhir. File yang lebih besar dari 45 MB dipecah. VM hanya menyimpan sertifikat publik, jadi file di grup tidak bisa dibuka tanpa kunci pribadi.

1. Di komputer Anda, bukan di VM, buat pasangan kunci. OpenSSL 3 diperlukan dan tersedia di Git Bash. Perintah ini meminta kata sandi baru untuk mengunci kunci pribadi.

```bash
MSYS_NO_PATHCONV=1 openssl req -x509 -newkey rsa:4096 -days 36500 -subj "/CN=form-psb-backup" \
  -keyout psb-backup-kunci.pem -out psb-backup-publik.pem
```

Simpan `psb-backup-kunci.pem` dan kata sandinya di dua tempat di luar VM dan Telegram. Jika salah satunya hilang, salinan tidak bisa dibuka oleh siapa pun.

2. Pasang sertifikat publiknya di VM.

```bash
sudo install -d -m 755 /etc/form-psb-backup
sudo install -o root -g root -m 644 psb-backup-publik.pem /etc/form-psb-backup/publik.pem
```

3. Buat grup Telegram khusus, masukkan bot, lalu isi `BACKUP_TELEGRAM_CHAT_ID` di `.env` dan jalankan `sudo -u www-data php artisan config:cache`. Jangan pakai grup teknisi.

4. Jalankan `form-psb-backup`, lalu `sudo -u www-data php artisan backup:send-telegram --now`. Setelah itu scheduler Laravel memeriksa outbox setiap lima menit dan mencoba lagi 30 menit setelah pengiriman gagal.

Untuk membuka salinan, unduh filenya dari Telegram. File yang dipecah digabung sesuai urutan nomor.

```bash
openssl cms -decrypt -binary -inform DER -inkey psb-backup-kunci.pem -in psb-<waktu>-data.tar.cms -out data.tar
cat psb-<waktu>-foto.tar.cms.* > foto.tar.cms
openssl cms -decrypt -binary -inform DER -inkey psb-backup-kunci.pem -in foto.tar.cms -out foto.tar
```

Pakai hasilnya hanya jika perintah selesai tanpa error. Memulihkan semua foto memerlukan seluruh file `foto` sejak salinan pertama. Untuk mengirim ulang semua foto, misalnya setelah mengganti kunci, hapus `/var/lib/form-psb-backup/.foto-tersalin` lalu jalankan backup lagi.

**Uji restore**

Lakukan minimal sebulan sekali. Langkah ini memakai database dan folder sementara, jadi data asli tidak tersentuh. Jalankan semua blok di sesi Bash yang sama.

1. Pilih backup terbaru dan periksa checksum. Untuk menguji salinan di luar VM, ambil dulu dengan `restic restore latest --target <folder>` lalu arahkan `backup` ke folder hasilnya.

```bash
backup=$(sudo find /var/backups/form-psb -mindepth 1 -maxdepth 1 -type d -name '20*' | sort | tail -n 1)
echo "$backup"
sudo sh -c 'cd "$1" && sha256sum -c SHA256SUMS' sh "$backup"
```

2. Pulihkan database ke `form_psb_restore_test`, lalu bandingkan jumlah baris. Selisih kecil wajar jika ada order baru setelah backup dibuat.

```bash
sudo mariadb -e 'CREATE DATABASE form_psb_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
sudo gzip -dc "$backup/database.sql.gz" | sudo mariadb form_psb_restore_test
for db in form_psb form_psb_restore_test; do
  sudo mariadb -t -e "SELECT '$db' AS db, (SELECT COUNT(*) FROM $db.users) AS users, (SELECT COUNT(*) FROM $db.routers) AS routers, (SELECT COUNT(*) FROM $db.psb_orders) AS orders"
done
```

3. Pulihkan foto ke folder sementara dan hitung isinya.

```bash
restore_dir=$(sudo mktemp -d /var/tmp/form-psb-restore.XXXXXX)
sudo tar -C "$restore_dir" -xf "$backup/storage-private.tar"
sudo find "$restore_dir/storage/app/private" -type f | wc -l
sudo find /var/www/form-psb/storage/app/private -type f | wc -l
```

4. Pastikan `APP_KEY` di backup bisa membuka kata sandi router. Perintah ini hanya menampilkan jumlahnya.

```bash
sudo mariadb -N -e 'SELECT password FROM form_psb_restore_test.routers' | sudo php -r '
  require "/var/www/form-psb/vendor/autoload.php";
  $env = Dotenv\Dotenv::parse(file_get_contents($argv[1]));
  $key = base64_decode(substr($env["APP_KEY"], strlen("base64:")));
  $encrypter = new Illuminate\Encryption\Encrypter($key, "AES-256-CBC");
  $count = 0;
  while (($line = fgets(STDIN)) !== false) {
      $encrypter->decryptString(trim($line));
      $count++;
  }
  echo "{$count} kata sandi router terbaca.\n";
' "$backup/env"
```

5. Hapus hasil uji.

```bash
sudo mariadb -e 'DROP DATABASE form_psb_restore_test'
sudo rm -rf -- "${restore_dir:?}"
unset backup restore_dir
```

Untuk pemulihan sungguhan di VM baru, ikuti langkah 1 sampai 4 panduan ini, tetapi pakai file `env` dari backup sebagai `.env` dan lewati `key:generate`. Impor dump ke `form_psb` sebelum menjalankan `migrate --force`, ekstrak `storage-private.tar` ke `/var/www/form-psb`, lalu jalankan lagi perintah izin dan ACL di langkah 4.

## 8. (Opsional) Aktifkan Scan Nama KTP Lokal (RapidOCR)

Fitur ini memindai **nama pelanggan** secara otomatis dari foto KTP di HP teknisi menggunakan model PaddleOCR (ONNX) yang berjalan **100% lokal di VM** (`127.0.0.1:8765`), gratis tanpa batas kuota, dan foto KTP tidak pernah dikirim ke layanan pihak ketiga.

```bash
sudo apt install -y python3 python3-venv

cd /var/www/form-psb
python3 -m venv /var/www/form-psb/scripts/ktp-ocr/.venv
/var/www/form-psb/scripts/ktp-ocr/.venv/bin/pip install --upgrade pip
/var/www/form-psb/scripts/ktp-ocr/.venv/bin/pip install -r /var/www/form-psb/scripts/ktp-ocr/requirements.txt
```

Pasang unit `systemd` agar service OCR lokal selalu aktif:

```bash
sudo tee /etc/systemd/system/form-psb-ktp-ocr.service >/dev/null <<'SERVICE'
[Unit]
Description=Form PSB Local KTP OCR Service (RapidOCR)
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/form-psb/scripts/ktp-ocr
Environment=KTP_OCR_HOST=127.0.0.1
Environment=KTP_OCR_PORT=8765
ExecStart=/var/www/form-psb/scripts/ktp-ocr/.venv/bin/python /var/www/form-psb/scripts/ktp-ocr/server.py
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
SERVICE

sudo systemctl daemon-reload
sudo systemctl enable --now form-psb-ktp-ocr
curl -fsS http://127.0.0.1:8765/health
```

Aktifkan di `/var/www/form-psb/.env`, lalu perbarui cache konfigurasi Laravel:

```dotenv
KTP_OCR_ENABLED=true
KTP_OCR_URL=http://127.0.0.1:8765
KTP_OCR_TIMEOUT=15
```

```bash
cd /var/www/form-psb
sudo -u www-data php artisan config:cache
```

Setelah aktif, tombol **Scan KTP** muncul di samping input **Nama Pelanggan**. Foto KTP yang dipindai otomatis terpasang juga di bagian **4. Foto KTP Pelanggan** (teknisi cukup foto 1x). Jika suatu saat service OCR sedang berhenti, formulir tetap berjalan normal dengan input nama manual.

## Pembaruan dan pemecahan masalah

Sebelum pembaruan, jalankan `sudo /usr/local/sbin/form-psb-backup` dan pastikan baris terakhirnya `Selesai`. Periksa juga `PPPOE_DEFAULT_PASSWORD` di `.env`: jika masih `123456`, kosong, atau nilai contoh, ganti sebelum memperbarui karena versi ini menolaknya di production. Uji versi yang akan dipasang dan jadwalkan waktu pemeliharaan.

```bash
cd /var/www/form-psb
export PATH="$HOME/.local/share/form-psb-node/current/bin:$PATH"
PHP_VERSION=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
sudo -u www-data php artisan down
git pull --ff-only
composer install --no-dev --prefer-dist --optimize-autoloader
npm ci --include=dev
npm run build
test -s public/build/manifest.json
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan view:clear
sudo -u www-data php artisan queue:restart
sudo systemctl reload "php${PHP_VERSION}-fpm"
sudo -u www-data php artisan up
curl -fsS https://psb.example.com/up
```

| Gejala | Pemeriksaan |
| --- | --- |
| `502 Bad Gateway` | Cocokkan `fastcgi_pass` dengan socket di `/run/php/`. Periksa status unit PHP-FPM dengan `systemctl`. |
| `Vite manifest not found` | Jalankan `npm ci --include=dev` dan `npm run build`. Pastikan `public/build/manifest.json` terbentuk di checkout yang dipakai Nginx. |
| HTTP `413` atau foto gagal diunggah | Periksa `client_max_body_size`, `post_max_size`, `memory_limit`, dan batas dimensi foto (`4096x4096`). Restart PHP-FPM setelah mengubah INI dan uji Nginx dengan `sudo nginx -t` sebelum reload. |
| Status billing tertahan di `BILLING ANTRE` atau foto Telegram tidak terkirim | Periksa unit worker `sudo systemctl status form-psb-worker` dan jalankan `sudo -u www-data php artisan queue:failed`. |
| Laravel gagal menulis log atau sesi | Periksa ACL `storage` dan `bootstrap/cache`. Cek koneksi database dan status tabel dengan `sudo -u www-data php artisan migrate:status`. |
| Router gagal sinkron | Periksa hasil **Tes Koneksi** serta port dan izin API. Jalankan sync per router, lalu lihat `storage/logs/laravel.log`. |
| Bot gagal terhubung | Periksa `TELEGRAM_BOT_TOKEN`, jalankan `sudo -u www-data php artisan config:cache`, lalu ulangi **Tes Koneksi Bot**. |
