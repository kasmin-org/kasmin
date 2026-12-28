#!/usr/bin/env bash
# mechanical.sh <out>: what needs no judgement after an update of the tools – code style, Rector, the PHPStan baseline. Runs code of the
# packages, so its job has no secret and no write access, and its patch is checked like one of a stranger (apply-repair.sh).
# Output quality=ok|red: is the job "Code style, static analysis, audit" green now?
. "$(dirname "$0")/lib.sh"
out=$1; mkdir -p "$out"
composer install --no-interaction --prefer-dist --no-progress > "$out/composer.log" 2>&1 || { tail -30 "$out/composer.log" > "$out/quality.txt"; : > "$out/mechanical.patch"; output quality red; exit 0; }
stan() { vendor/bin/phpstan analyse --no-progress --memory-limit=2G "$@"; }
vendor/bin/pint --parallel > /dev/null || true
vendor/bin/rector process --no-progress-bar --no-diffs > /dev/null || true
vendor/bin/pint --parallel > /dev/null || true
if ! stan > "$out/stan.txt" 2>&1; then
  cp phpstan-baseline.neon "$out/old.neon"
  stan --generate-baseline=phpstan-baseline.neon --allow-empty-baseline > /dev/null 2>&1 || true
  cp phpstan-baseline.neon "$out/new.neon"
  tool baseline "$out/old.neon" "$out/new.neon" phpstan-baseline.neon
fi
quality=ok
check() { # check <name> <command …>
  local name=$1; shift
  if "$@" > "$out/check.log" 2>&1; then echo "$name: ok"; return; fi
  quality=red; echo "$name: red"; { echo "Check: $name"; tool excerpt "$out/check.log"; } >> "$out/quality.txt"
}
: > "$out/quality.txt"
check "code style (Pint)" vendor/bin/pint --test --parallel
check "static analysis (PHPStan)" stan
check "Rector" vendor/bin/rector --dry-run --no-progress-bar
check "composer audit" composer audit
tool secrets "$out/quality.txt" || echo "withheld" > "$out/quality.txt"
# Only files the repository has: the programs leave files of their own (storage/framework).
git add -u; git diff --cached --binary --no-renames HEAD > "$out/mechanical.patch"
output quality "$quality"
