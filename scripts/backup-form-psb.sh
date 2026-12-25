#!/usr/bin/env bash
#
# Backup Form PSB di VM Debian/Ubuntu: database MariaDB, storage/app/private, dan .env.
# Jalankan sebagai root. Panduan cron dan uji restore ada di docs/instalasi-vm.md.
#
# Variabel opsional:
#   APP_DIR         lokasi aplikasi        (bawaan /var/www/form-psb)
#   BACKUP_DIR      lokasi hasil backup    (bawaan /var/backups/form-psb)
#   RETENTION_DAYS  umur backup lokal      (bawaan 14 hari)

set -Eeuo pipefail
umask 077

APP_DIR=${APP_DIR:-/var/www/form-psb}
BACKUP_DIR=${BACKUP_DIR:-/var/backups/form-psb}
RETENTION_DAYS=${RETENTION_DAYS:-14}

work_dir=''

log() {
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"
}

fail() {
    log "GAGAL: $*" >&2
    exit 1
}

cleanup() {
    local status=$?

    if [[ -n $work_dir && -d $work_dir ]]; then
        rm -rf -- "$work_dir"
    fi
    if ((status != 0)); then
        log "Backup tidak selesai (kode keluar $status)." >&2
    fi
}

env_value() {
    local value

    value=$(sed -n "s/^[[:space:]]*$1[[:space:]]*=[[:space:]]*//p" "$APP_DIR/.env" | tail -n 1)
    value=${value%$'\r'}
    value=${value%%[[:space:]]#*}
    value=${value%"${value##*[![:space:]]}"}
    value=${value#[\"\']}
    printf '%s' "${value%[\"\']}"
}

trap cleanup EXIT
trap 'log "GAGAL: perintah pada baris $LINENO." >&2' ERR
trap 'exit 130' INT
trap 'exit 143' TERM

[[ $(id -u) -eq 0 ]] || fail 'Jalankan sebagai root.'
[[ $BACKUP_DIR == /* ]] || fail 'BACKUP_DIR harus berupa path absolut.'
[[ $BACKUP_DIR/ != "${APP_DIR%/}"/* ]] || fail 'BACKUP_DIR tidak boleh berada di dalam APP_DIR.'
[[ $RETENTION_DAYS =~ ^[1-9][0-9]*$ ]] || fail 'RETENTION_DAYS harus berupa angka minimal 1.'
[[ -s $APP_DIR/.env ]] || fail "$APP_DIR/.env tidak ditemukan atau kosong."
[[ -d $APP_DIR/storage/app/private ]] || fail "$APP_DIR/storage/app/private tidak ditemukan."

db_name=$(env_value DB_DATABASE)
db_host=$(env_value DB_HOST)
[[ $db_name =~ ^[A-Za-z0-9_]+$ ]] || fail 'DB_DATABASE di .env kosong atau tidak valid.'
case $db_host in
    127.0.0.1 | localhost | ::1) ;;
    *) fail 'DB_HOST bukan database lokal. Skrip ini hanya mem-backup MariaDB di VM yang sama.' ;;
esac

mkdir -p -- "$BACKUP_DIR"
exec 9>"$BACKUP_DIR/.lock"
flock -n 9 || fail 'Backup lain masih berjalan.'

stamp=$(date '+%Y%m%d-%H%M%S')
target="$BACKUP_DIR/$stamp"
[[ ! -e $target ]] || fail "$target sudah ada."
work_dir=$(mktemp -d "$BACKUP_DIR/.tmp-XXXXXXXX")

# Database lebih dulu: foto yang dirujuk isi dump sudah pasti ada saat arsip foto dibuat.
log "Backup database $db_name."
mariadb-dump --single-transaction --quick --routines --triggers --events \
    --default-character-set=utf8mb4 "$db_name" | gzip >"$work_dir/database.sql.gz"
last_line=$(gzip -dc "$work_dir/database.sql.gz" | tail -n 1)
[[ $last_line == *'Dump completed'* ]] || fail 'Dump database tidak lengkap.'

log 'Backup storage/app/private.'
tar -C "$APP_DIR" -cf "$work_dir/storage-private.tar" storage/app/private
tar -tf "$work_dir/storage-private.tar" >/dev/null

log 'Backup .env.'
install -m 600 "$APP_DIR/.env" "$work_dir/env"

(cd "$work_dir" && sha256sum database.sql.gz storage-private.tar env >SHA256SUMS)

# Nama akhir hanya muncul setelah semua langkah berhasil.
mv -- "$work_dir" "$target"
work_dir=''

log "Hapus backup lokal yang lebih tua dari $RETENTION_DAYS hari."
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d \
    -name '[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]' \
    -mtime "+$RETENTION_DAYS" -exec rm -rf -- {} +

log "Selesai: $target"
