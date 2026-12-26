#!/usr/bin/env bash
#
# Backup Form PSB di VM Debian/Ubuntu: database MariaDB, storage/app/private, dan .env.
# Jalankan sebagai root. Panduan cron dan uji restore ada di docs/instalasi-vm.md.
#
# Pemakaian:
#   form-psb-backup                  buat backup sekarang (dipakai cron harian)
#   form-psb-backup --if-requested   buat backup hanya jika diminta dari panel NOC
#
# Variabel opsional:
#   APP_DIR         lokasi aplikasi        (bawaan /var/www/form-psb)
#   BACKUP_DIR      lokasi hasil backup    (bawaan /var/backups/form-psb)
#   RETENTION_DAYS  umur backup lokal      (bawaan 14 hari)
#   STATUS_DIR      laporan untuk panel    (bawaan /var/lib/form-psb-backup)
#   WEB_GROUP       grup web server        (bawaan www-data)
#   OFFSITE_CERT    sertifikat publik untuk mengenkripsi salinan Telegram
#                   (bawaan /etc/form-psb-backup/publik.pem; salinan dibuat hanya jika file ini ada)
#   OFFSITE_PART    ukuran maksimal per file, bot Telegram dibatasi 50 MB (bawaan 45M)

set -Eeuo pipefail
umask 077

APP_DIR=${APP_DIR:-/var/www/form-psb}
BACKUP_DIR=${BACKUP_DIR:-/var/backups/form-psb}
RETENTION_DAYS=${RETENTION_DAYS:-14}
STATUS_DIR=${STATUS_DIR:-/var/lib/form-psb-backup}
WEB_GROUP=${WEB_GROUP:-www-data}
OFFSITE_CERT=${OFFSITE_CERT:-/etc/form-psb-backup/publik.pem}
OFFSITE_PART=${OFFSITE_PART:-45M}

request_file="$STATUS_DIR/request/backup"
trigger=schedule
work_dir=''
offsite_dir=''
offsite=off
started_at=''
fail_message=''
report_status=0
step='Persiapan backup'

log() {
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"
}

fail() {
    fail_message=$*
    log "GAGAL: $*" >&2
    exit 1
}

list_backups() {
    find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d \
        -name '[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]' "$@"
}

# Folder status milik root: aplikasi hanya bisa membaca status dan menaruh permintaan.
prepare_status() {
    install -d -o root -g "$WEB_GROUP" -m 750 "$STATUS_DIR" &&
        install -d -o root -g "$WEB_GROUP" -m 770 "$STATUS_DIR/request" "$STATUS_DIR/outbox"
}

# Isinya hanya waktu, ukuran, dan pesan singkat. Lokasi serta isi backup tidak ikut ditulis.
write_status() {
    local state=$1 finished_at=$2 message=$3 backups='' dir tmp

    while IFS= read -r dir; do
        backups+="${backups:+,}{\"name\":\"${dir##*/}\",\"created_at\":$(stat -c %Y -- "$dir"),\"size_bytes\":$(du -sb -- "$dir" | cut -f1)}"
    done < <(list_backups | sort -r)

    tmp=$(mktemp "$STATUS_DIR/.status-XXXXXXXX") &&
        printf '{"state":"%s","trigger":"%s","started_at":%s,"finished_at":%s,"message":"%s","retention_days":%s,"offsite":"%s","backups":[%s]}\n' \
            "$state" "$trigger" "$started_at" "$finished_at" "${message//[\"\\]/}" "$RETENTION_DAYS" "$offsite" "$backups" >"$tmp" &&
        chgrp "$WEB_GROUP" "$tmp" &&
        chmod 640 "$tmp" &&
        mv -f -- "$tmp" "$STATUS_DIR/status.json"
}

# Laporan status tidak boleh menggagalkan backup.
report() {
    ((report_status == 1)) || return 0
    write_status "$@" || log 'PERINGATAN: status untuk panel NOC tidak bisa ditulis.' >&2
}

# Enkripsi stdin menjadi <nama>.tar.cms, dipecah jika melebihi OFFSITE_PART.
encrypt_offsite() {
    local parts

    openssl cms -encrypt -binary -stream -outform DER -aes-256-gcm \
        -recip "$OFFSITE_CERT" -keyopt rsa_padding_mode:oaep |
        split -b "$OFFSITE_PART" -d -a 3 - "$offsite_dir/$1.tar.cms." || return 1

    parts=("$offsite_dir/$1.tar.cms."*)
    ((${#parts[@]} > 1)) || mv -- "${parts[0]}" "$offsite_dir/$1.tar.cms"
}

# Siapkan salinan terenkripsi di outbox untuk dikirim aplikasi ke Telegram. Database dan .env selalu
# lengkap; foto hanya yang baru sejak salinan terakhir. Dipanggil dalam `if`, jadi set -e tidak berlaku.
export_offsite() {
    local file photos marker="$STATUS_DIR/.foto-tersalin" newer=()

    offsite_dir=$(mktemp -d "$STATUS_DIR/.outbox-XXXXXXXX") || return 1
    tar -C "$target" -cf - database.sql.gz env SHA256SUMS | encrypt_offsite "psb-$stamp-data" || return 1

    [[ ! -e $marker ]] || newer=(-newer "$marker")
    photos="$offsite_dir/.daftar"
    find "$APP_DIR/storage/app/private" -type f "${newer[@]}" -printf 'storage/app/private/%P\0' >"$photos" || return 1
    if [[ -s $photos ]]; then
        tar -C "$APP_DIR" --null --verbatim-files-from --no-recursion -T "$photos" -cf - |
            encrypt_offsite "psb-$stamp-foto" || return 1
    fi

    for file in "$offsite_dir"/psb-*; do
        chgrp "$WEB_GROUP" "$file" && chmod 640 "$file" &&
            mv -fT -- "$file" "$STATUS_DIR/outbox/${file##*/}" || return 1
    done

    # Mundur satu jam supaya foto yang diunggah saat backup berjalan tidak terlewat.
    touch -d "@$((started_at - 3600))" "$marker"
}

cleanup() {
    local status=$?

    if [[ -n $work_dir && -d $work_dir ]]; then
        rm -rf -- "$work_dir"
    fi
    if [[ -n $offsite_dir && -d $offsite_dir ]]; then
        rm -rf -- "$offsite_dir"
    fi
    if ((status != 0)); then
        log "Backup tidak selesai (kode keluar $status)." >&2
        report failed "$(date +%s)" "${fail_message:-Backup terhenti sebelum selesai.}"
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
trap 'fail_message="$step gagal (baris $LINENO)."; log "GAGAL: perintah pada baris $LINENO." >&2' ERR
trap 'exit 130' INT
trap 'exit 143' TERM

case ${1:-} in
    '') ;;
    --if-requested)
        [[ -e $request_file ]] || exit 0
        trigger=panel
        ;;
    *) fail "Pilihan tidak dikenal: $1" ;;
esac

[[ $(id -u) -eq 0 ]] || fail 'Jalankan sebagai root.'
[[ $BACKUP_DIR == /* ]] || fail 'BACKUP_DIR harus berupa path absolut.'
[[ $BACKUP_DIR/ != "${APP_DIR%/}"/* ]] || fail 'BACKUP_DIR tidak boleh berada di dalam APP_DIR.'
[[ $RETENTION_DAYS =~ ^[1-9][0-9]*$ ]] || fail 'RETENTION_DAYS harus berupa angka minimal 1.'
[[ $STATUS_DIR == /* ]] || fail 'STATUS_DIR harus berupa path absolut.'

mkdir -p -- "$BACKUP_DIR"
exec 9>"$BACKUP_DIR/.lock"
if ! flock -n 9; then
    # Permintaan dari panel tetap tersimpan dan dicoba lagi pada menit berikutnya.
    [[ $trigger == schedule ]] || exit 0
    fail 'Backup lain masih berjalan.'
fi

started_at=$(date +%s)
if prepare_status; then
    report_status=1
else
    log 'PERINGATAN: folder status untuk panel NOC tidak bisa disiapkan.' >&2
fi
rm -f -- "$request_file"
[[ ! -s $OFFSITE_CERT ]] || offsite=ok
report running null ''

[[ -s $APP_DIR/.env ]] || fail "$APP_DIR/.env tidak ditemukan atau kosong."
[[ -d $APP_DIR/storage/app/private ]] || fail "$APP_DIR/storage/app/private tidak ditemukan."

db_name=$(env_value DB_DATABASE)
db_host=$(env_value DB_HOST)
[[ $db_name =~ ^[A-Za-z0-9_]+$ ]] || fail 'DB_DATABASE di .env kosong atau tidak valid.'
case $db_host in
    127.0.0.1 | localhost | ::1) ;;
    *) fail 'DB_HOST bukan database lokal. Skrip ini hanya mem-backup MariaDB di VM yang sama.' ;;
esac

stamp=$(date '+%Y%m%d-%H%M%S')
target="$BACKUP_DIR/$stamp"
[[ ! -e $target ]] || fail "$target sudah ada."
work_dir=$(mktemp -d "$BACKUP_DIR/.tmp-XXXXXXXX")

# Database lebih dulu: foto yang dirujuk isi dump sudah pasti ada saat arsip foto dibuat.
step='Backup database'
log "Backup database $db_name."
mariadb-dump --single-transaction --quick --routines --triggers --events \
    --default-character-set=utf8mb4 "$db_name" | gzip >"$work_dir/database.sql.gz"
last_line=$(gzip -dc "$work_dir/database.sql.gz" | tail -n 1)
[[ $last_line == *'Dump completed'* ]] || fail 'Dump database tidak lengkap.'

step='Backup foto'
log 'Backup storage/app/private.'
tar -C "$APP_DIR" -cf "$work_dir/storage-private.tar" storage/app/private
tar -tf "$work_dir/storage-private.tar" >/dev/null

step='Backup .env'
log 'Backup .env.'
install -m 600 "$APP_DIR/.env" "$work_dir/env"

(cd "$work_dir" && sha256sum database.sql.gz storage-private.tar env >SHA256SUMS)

# Nama akhir hanya muncul setelah semua langkah berhasil.
mv -- "$work_dir" "$target"
work_dir=''

step='Hapus backup lama'
log "Hapus backup lokal yang lebih tua dari $RETENTION_DAYS hari."
list_backups -mtime "+$RETENTION_DAYS" -exec rm -rf -- {} +

# Kegagalan salinan Telegram dilaporkan terpisah karena backup di server tetap sah.
if ((report_status == 1)) && [[ $offsite == ok ]]; then
    log 'Siapkan salinan terenkripsi untuk Telegram.'
    if ! export_offsite; then
        offsite=failed
        log 'PERINGATAN: salinan terenkripsi untuk Telegram gagal dibuat.' >&2
    fi
fi

report success "$(date +%s)" ''
log "Selesai: $target"
