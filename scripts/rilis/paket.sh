#!/usr/bin/env bash
# Membuat paket web siap pasang dari commit yang sedang aktif. Pakai: scripts/rilis/paket.sh 1.0.0-beta.1 folder-hasil
# Kode diambil dari git, bukan dari folder kerja, jadi .env, basis data, dan berkas unggahan lokal tidak mungkin ikut.
set -euo pipefail
VERSI=$1; HASIL=$(mkdir -p "$2" && cd "$2" && pwd); KERJA=$(mktemp -d); NAMA=crm-omnichannel
mkdir "$KERJA/$NAMA"
git archive HEAD | tar -x -C "$KERJA/$NAMA"
cd "$KERJA/$NAMA"
rm -rf ./android ./ios ./tests ./scripts ./.github ./CLAUDE.md ./phpunit.xml ./package.json ./package-lock.json ./vite.config.js ./.npmrc ./.editorconfig ./.gitattributes
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist --no-progress
echo "$VERSI" > VERSI
rm -f ./bootstrap/cache/*.php
cd "$KERJA"
# Tolak paket yang memuat rahasia atau data.
if find "$NAMA" \( -name '.env' -o -name '*.sqlite' -o -name '*.p8' -o -name '*.jks' -o -name '*.keystore' -o -name 'auth.json' -o -name 'google-services.json' -o -name '*.log' -o -path '*/.git/*' \) | grep .; then echo 'Paket memuat berkas yang tidak boleh ikut.'; exit 1; fi
if grep -rIlE --exclude-dir=vendor -e '-----BEGIN [A-Z ]*PRIVATE KEY' -e 'sk-ant-api' -e 'AIza[0-9A-Za-z_-]{35}' -e 'base64:[A-Za-z0-9+/]{43}=' -e 'xnd_production_' "$NAMA"; then echo 'Paket memuat kunci.'; exit 1; fi
test -f "$NAMA/public/build/manifest.json"
zip -qr9 "$HASIL/crm-omnichannel-web-$VERSI.zip" "$NAMA"
ls -l "$HASIL"
