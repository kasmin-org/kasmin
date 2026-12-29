#!/usr/bin/env bash
# pack.sh <name> <folder>: builds the installable package <folder>/<name>.zip from the current folder after load.sh – assets, API description,
# .htaccess files, checksum – and requirements.json and openapi.json beside it. For release.yml and build-develop.sh, inside of closed.sh: this
# runs code of packages (Vite, artisan), and nothing outside handles what it leaves but as a finished file. What builds the image stays out: that
# needs the repository, and the image is published ready to use.
set -euo pipefail
name=${1:?} out=${2:?}
export DB_CONNECTION=sqlite DB_DATABASE=${TMPDIR:-/tmp}/spec.sqlite
npm run build
rm -rf node_modules
# JavaScript, styles and fonts of the admin interface (created by a Composer script that load.sh skips).
php artisan filament:assets
test -s public/js/filament/filament/app.js -a -s public/js/filament/support/support.js
# OpenAPI 3.1 spec of the REST API (X02): public/api/openapi.json. The generator reads the table structure, so it gets a temporary SQLite
# database with the migrations.
: > "$DB_DATABASE"; php artisan migrate --force -q; php -d memory_limit=1G artisan scramble:export
php artisan kasmin:requirements > "$out/requirements.json"
rm -f storage/framework/kasmin-db-unreachable
zip -qr "$out/$name.zip" . -x ".git" ".git/*" ".github/*" "tests/*" "Dockerfile" ".dockerignore" "docker/*" "compose.dev.yaml" "playwright.config.ts" ".env" "database/*.sqlite" "storage/logs/*.log" \
  "storage/framework/cache/data/[!.]*" "storage/framework/sessions/[!.]*" "storage/framework/views/*.php" "bootstrap/cache/*.php" "bootstrap/cache/release.txt"
# P02 (0.46.2): the .htaccess files that refuse every folder outside public/ (vendor/: written by BootCache).
for f in .htaccess app/.htaccess bootstrap/.htaccess config/.htaccess database/.htaccess storage/.htaccess vendor/.htaccess public/.user.ini; do
  unzip -l "$out/$name.zip" "$f" > /dev/null || { echo "::error::$f is missing in the package"; exit 1; }
done
if [ -f installer/build-setup.php ]; then
  unpacked=$(mktemp -d); unzip -q "$out/$name.zip" -d "$unpacked"
  (cd "$unpacked" && find . -type f ! -path ./installer/files.sha256 -print0 | sort -z | xargs -0 sha256sum > installer/files.sha256 && zip -q "$out/$name.zip" installer/files.sha256)
fi
cp public/api/openapi.json "$out/"
(cd "$out" && sha256sum "$name.zip" > "$name.zip.sha256")
