#!/bin/sh
# Script update produksi APKu: menarik perubahan terbaru lalu menjalankan
# langkah pasca-pull sesuai file yang berubah (migration dan Composer).
#
# Cara pakai di produksi (misal /home/invishar/apku):
#   sh scripts/deploy-pull.sh
#
# Jika PHP CLI tidak berada di /usr/local/bin/php, timpa lewat variabel:
#   PHP_BIN=/usr/bin/php sh scripts/deploy-pull.sh

set -eu

# Pindah ke root repositori agar path relatif selalu benar
cd "$(git rev-parse --show-toplevel)"

# Path PHP CLI produksi, bisa ditimpa lewat environment PHP_BIN
PHP_BIN="${PHP_BIN:-/usr/local/bin/php}"

# Catat HEAD sebelum pull untuk membandingkan file yang berubah
old_head=$(git rev-parse HEAD)

printf '%s\n' '[APKu] Menarik perubahan terbaru dari remote...'
git pull --ff-only --no-edit

new_head=$(git rev-parse HEAD)

if [ "$old_head" = "$new_head" ]; then
    printf '%s\n' '[APKu] Tidak ada perubahan baru. Selesai.'
    exit 0
fi

# Daftar file migration dan Composer yang berubah di antara dua HEAD
composer_changed=$(git diff --name-only "$old_head" "$new_head" -- composer.json composer.lock)
migration_changed=$(git diff --name-only "$old_head" "$new_head" -- 'database/migrations/*.php')

# Composer dijalankan lebih dulu agar dependency baru siap sebelum migrasi
if [ -n "$composer_changed" ]; then
    printf '%s\n' '[APKu] File Composer berubah. Menjalankan composer update...'
    if composer update --no-interaction --prefer-dist; then
        printf '%s\n' '[APKu] Pembaruan Composer selesai.'
    else
        printf '%s\n' '[APKu] Composer update gagal. Kode baru sudah diterapkan; perbaiki penyebabnya lalu jalankan composer update dan migrate --force secara manual.' >&2
        exit 1
    fi
fi

if [ -n "$migration_changed" ]; then
    printf '%s\n' '[APKu] File migration berubah. Menjalankan php artisan migrate --force...'
    if "$PHP_BIN" artisan migrate --force --no-interaction; then
        printf '%s\n' '[APKu] Migrasi selesai.'
    else
        printf '%s\n' '[APKu] Migrasi gagal. Kode baru sudah diterapkan; perbaiki penyebabnya lalu jalankan php artisan migrate --force secara manual.' >&2
        exit 1
    fi
fi

printf '%s\n' '[APKu] Update produksi selesai.'
