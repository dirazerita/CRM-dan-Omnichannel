#!/usr/bin/env bash
# Memasang paket web di folder kosong dengan langkah README, lalu membukanya seperti pemilik bisnis baru.
# Pakai: scripts/rilis/uji-paket.sh paket.zip [port]. Basis data diambil dari DB_* di lingkungan, bawaannya SQLite.
set -euo pipefail
ZIP=$(realpath "$1"); PORT=${2:-8099}; D=$(mktemp -d); URL="http://127.0.0.1:$PORT"
unzip -q "$ZIP" -d "$D"; cd "$D/crm-omnichannel"
isi() { if grep -qE "^#? ?$1=" .env; then sed -i -E "s|^#? ?$1=.*|$1=$2|" .env; else echo "$1=$2" >> .env; fi; }
cp .env.example .env
isi APP_ENV production; isi APP_DEBUG false; isi APP_URL "$URL"; isi SHOW_DEMO_LOGIN false
if [ -n "${DB_HOST:-}" ]; then for k in DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD; do isi $k "${!k}"; done; else touch database/database.sqlite; fi
unset DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD || true
php artisan key:generate --force
php artisan migrate --force
php artisan storage:link
php artisan optimize
php artisan serve --host=127.0.0.1 --port="$PORT" > server.log 2>&1 & S=$!
trap 'kill $S' EXIT
for i in $(seq 1 30); do curl -sf -o /dev/null "$URL/masuk" && break; sleep 1; done
MEREK='Dibuat Oleh : Harindra Darmawan. Powered By'
galat() { echo "GAGAL: $1"; tail -5 server.log; tail -30 storage/logs/*.log 2>/dev/null || true; exit 1; }
buka() { local k; k=$(curl -s -b k.txt -c k.txt -o isi.html -w '%{http_code}' "$URL/$1"); [ "$k" = 200 ] || galat "/$1 menjawab $k"; grep -q "$MEREK" isi.html || galat "/$1 tanpa merek"; echo "ok /$1"; }
buka masuk; grep -q demo12345 isi.html && galat 'tombol akun contoh masih tampil'
buka daftar
T=$(grep -oE 'name="_token" value="[^"]+' isi.html | head -1 | sed 's/.*value="//')
SANDI="Uji$(date +%s)aman"
L=$(curl -s -b k.txt -c k.txt -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "_token=$T" -d business='Usaha Uji' -d name='Pemilik Uji' -d email='pemilik@contoh.test' -d password="$SANDI" -d password_confirmation="$SANDI" "$URL/daftar")
echo "daftar: $L"; [[ "$L" == 302*app* ]] || galat 'pendaftaran bisnis pertama'
for h in app app/inbox app/kontak app/deal app/tiket app/tugas app/kunjungan app/telepon app/kanal app/alur app/otomasi app/ai app/broadcast app/produk app/pesanan app/langganan app/jadwal-booking app/halaman app/halaman/situs app/laporan app/aplikasi app/integrasi app/pengaturan app/profil; do buka "$h"; done
A=$(grep -oE '/build/assets/[^"]+\.(css|js)' isi.html | sort -u); for a in $A; do curl -sf -o /dev/null "$URL$a" || galat "berkas tampilan $a"; done; echo "ok $(echo "$A" | wc -l) berkas tampilan"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/.env")" != 200 ] || galat '.env terbuka'
php artisan schedule:run
! grep -q 'ERROR' storage/logs/*.log 2>/dev/null || galat 'ada galat di catatan aplikasi'
echo "PAKET TERPASANG DAN TERBUKA"
