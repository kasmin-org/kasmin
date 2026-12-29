#!/usr/bin/env bash
# mechanical.sh <out>: what needs no judgement after an update of the tools – code style, Rector, "?->", the PHPStan baseline. Runs code of the
# packages, so it has a workflow run of its own ("Dependency quality", event pull_request): no secret, no write access, and neither the
# cache nor the artifacts of main. Everything it writes counts as made by a stranger (prepare-repair.sh).
. "$(dirname "$0")/lib.sh"
frame 55 "The automatic fixes" "$@"
out=$1; mkdir -p "$out"; : > "$out/mechanical.patch"; echo red > "$out/quality"
composer install --no-interaction --prefer-dist --no-progress > "$out/composer.log" 2>&1 || { tail -30 "$out/composer.log" > "$out/quality.txt"; exit 0; }
stan() { vendor/bin/phpstan analyse --no-progress --memory-limit=2G "$@"; }
vendor/bin/pint --parallel > /dev/null || true
vendor/bin/rector process --no-progress-bar --no-diffs > /dev/null || true
# "?->" where the new versions say that the value is never null: PHPStan has no fix of its own for it (--fix, 2.4). Nothing else of what it finds.
stan --error-format=json > "$out/stan.json" 2> /dev/null || tool nullsafe "$out/stan.json"
vendor/bin/pint --parallel > /dev/null || true
if ! stan > "$out/stan.txt" 2>&1; then
  cp phpstan-baseline.neon "$out/old.neon"
  stan --generate-baseline=phpstan-baseline.neon --allow-empty-baseline > /dev/null 2>&1 || true
  cp phpstan-baseline.neon "$out/new.neon"
  tool baseline "$out/old.neon" "$out/new.neon" phpstan-baseline.neon || cp "$out/old.neon" phpstan-baseline.neon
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
# Only files the repository has: the programs leave files of their own (storage/framework).
git add -u; git diff --cached --binary --no-renames HEAD > "$out/mechanical.patch"
echo "$quality" > "$out/quality"
