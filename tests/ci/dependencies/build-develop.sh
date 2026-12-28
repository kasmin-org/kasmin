#!/usr/bin/env bash
# build-develop.sh <out>: the package of the test release "dev-develop" from the checkout of develop it is started in, built as the job
# "package" of release.yml does. Publishes nothing. Runs code of the packages: its job has no secret and no write access.
set -euo pipefail
out=$1; mkdir -p "$out"; sha=$(git rev-parse HEAD)
version="$(tr -d '[:space:]' < VERSION)+develop.${sha::7}"; printf '%s\n' "$version" > VERSION
export DB_CONNECTION=sqlite DB_DATABASE=/tmp/spec.sqlite
composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --no-scripts --no-plugins
# Without the tools, once package.json of develop separates them from the build.
omit=(); [ "$(jq -r '.dependencies.vite // ""' package.json)" = "" ] || omit=(--omit=dev)
npm ci "${omit[@]}" --ignore-scripts --no-audit --no-fund
rm -f /tmp/spec.sqlite; touch /tmp/spec.sqlite
# Everything is loaded: from here on code of packages runs, without a network.
tests/ci/offline.sh bash -euo pipefail -c '
  npm run build; rm -rf node_modules
  php artisan filament:assets
  test -s public/js/filament/filament/app.js -a -s public/js/filament/support/support.js
  php artisan migrate --force -q; php -d memory_limit=1G artisan scramble:export
'
tests/ci/offline.sh php artisan kasmin:requirements > "$out/requirements.json"
[ "$(jq -r .version "$out/requirements.json")" = "$version" ]
rm -f storage/framework/kasmin-db-unreachable
zip="$out/kasmin-dev-develop.zip"
zip -qr "$zip" . -x ".git" ".git/*" ".github/*" "tests/*" "docker/dev/*" "compose.dev.yaml" "playwright.config.ts" ".env" "database/*.sqlite" "storage/logs/*.log" \
  "storage/framework/cache/data/[!.]*" "storage/framework/sessions/[!.]*" "storage/framework/views/*.php" "bootstrap/cache/*.php" "bootstrap/cache/release.txt"
for f in .htaccess app/.htaccess bootstrap/.htaccess config/.htaccess database/.htaccess storage/.htaccess vendor/.htaccess public/.user.ini; do
  unzip -l "$zip" "$f" > /dev/null || { echo "::error::$f is missing in the package"; exit 1; }
done
if [ -f installer/build-setup.php ]; then
  unpacked=$(mktemp -d); unzip -q "$zip" -d "$unpacked"
  (cd "$unpacked" && find . -type f ! -path ./installer/files.sha256 -print0 | sort -z | xargs -0 sha256sum > installer/files.sha256 && zip -q "$zip" installer/files.sha256)
fi
cp public/api/openapi.json "$out/"
(cd "$out" && sha256sum kasmin-dev-develop.zip > kasmin-dev-develop.zip.sha256)
echo "$version" > "$out/version"; ls -l "$out"
