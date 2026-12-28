#!/usr/bin/env bash
# plan.sh <folder with composer.json, composer.lock, package.json, package-lock.json>: lets Composer and npm say what they would install,
# with and without the tools. Installs nothing. Writes into <folder>/plan, one name or path a line:
#   composer   the packages of "composer install --no-dev"      npm-build  the folders of "npm ci --omit=dev"
#   npm        the folders of "npm ci"                          elsewhere  the entries of the lock file npm's own check refuses on our systems
. "$(dirname "$0")/lib.sh"
dir=$(cd "$1" && pwd); mkdir -p "$dir/plan"; cd "$dir"
COMPOSER=${COMPOSER_BIN:-composer} NPM=${NPM_BIN:-npm}
"$COMPOSER" install --dry-run --no-dev --no-scripts --no-plugins --no-interaction --no-progress --no-ansi --ignore-platform-reqs > plan/composer.log 2>&1 \
  || { tail -5 plan/composer.log; stop "Composer cannot install this lock file."; }
sed -nE 's/^  - Installing ([a-z0-9_.-]+\/[a-z0-9_.-]+) \(.*/\1/p' plan/composer.log > plan/composer
count=$(sed -nE 's/^Package operations: ([0-9]+) installs?, 0 updates, 0 removals$/\1/p; s/^Nothing to install, update or remove$/0/p' plan/composer.log)
[ "$(wc -l < plan/composer)" = "$count" ] || stop "The answer of Composer cannot be read."
folders() { # folders <file> [option of npm ci]
  "$NPM" ci --dry-run --json --ignore-scripts --no-audit --no-fund "${@:2}" > plan/answer.json 2> plan/npm.log || { tail -5 plan/npm.log; stop "npm cannot install this lock file."; }
  # npm hides parts of a path that look like a key; only what follows our own folder counts.
  jq -r '.add[]?.path | sub("^.*?/node_modules/"; "node_modules/")' plan/answer.json > "$1"
  if grep -qvE '^node_modules/' "$1" || [ "$(jq '.added // 0' plan/answer.json)" != "$(sort -u "$1" | wc -l)" ]; then stop "The answer of npm cannot be read."; fi
}
folders plan/npm; folders plan/npm-build --omit=dev
# The check of npm itself (npm-install-checks), for the computers that build Kasmin. Whatever it does not clearly refuse is installed.
node - "$("$NPM" root -g)/npm/node_modules/npm-install-checks" package-lock.json > plan/elsewhere <<'JS' || stop "The platform check of npm did not work."
const { checkPlatform } = require(process.argv[2])
const packages = JSON.parse(require('fs').readFileSync(process.argv[3], 'utf8')).packages ?? {}
for (const [path, entry] of Object.entries(packages)) {
  try {
    checkPlatform({ ...entry, _id: path }, false, { os: 'linux', cpu: 'x64', libc: 'glibc' })
  } catch (error) {
    if (error.code !== 'EBADPLATFORM') throw error
    if (path.startsWith('node_modules/') && !/\n/.test(path)) console.log(path)
  }
}
JS
echo "Composer: $(wc -l < plan/composer), npm: $(wc -l < plan/npm) (without tools $(wc -l < plan/npm-build)), for other systems: $(wc -l < plan/elsewhere)"
