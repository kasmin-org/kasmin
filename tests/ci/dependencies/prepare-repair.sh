#!/usr/bin/env bash
# prepare-repair.sh <commit> <branch> <folder with the results of wait-ci.sh> <result.json> <out>: fetches what the run "Dependency quality" has made, checks it
# like something of a stranger, and decides whether Claude is needed. Runs in a checkout of the commit, runs no code of a package.
# Output claude=true|false. AI=true only when a pull request of Dependabot started this night.
. "$(dirname "$0")/lib.sh"
frame 70 "Preparing the repair" "$@"
sha=$1 branch=$2 ci=$3 result=$4 out=$5; mkdir -p "$out/input" "$out/patch"; is_sha "$sha" && [ "$(git rev-parse HEAD)" = "$sha" ] || stop "Unexpected commit."
: > "$out/patch/mechanical.patch"; quality=red
wait_for_run "$sha" "Dependency quality" "$branch"
if [ -n "$RUN" ] && [ "$CONCLUSION" = success ]; then
  id=$(gh api "repos/$R/actions/runs/$RUN/artifacts?per_page=100" --jq '[.artifacts[] | select(.name == "mechanical" and .size_in_bytes < 20000000)][0].id // empty')
  if [ -n "$id" ]; then
    gh api "repos/$R/actions/artifacts/$id/zip" > "$out/raw.zip"
    # Three files by name; whatever else is in the archive is not unpacked.
    mkdir "$out/raw"; unzip -q -o "$out/raw.zip" mechanical.patch quality quality.txt -d "$out/raw" || true
    find "$out/raw" ! -type f ! -type d -delete
    [ ! -f "$out/raw/quality" ] || [ "$(head -c 10 "$out/raw/quality" | tr -d '[:space:]')" != ok ] || quality=ok
    if [ -s "$out/raw/mechanical.patch" ]; then
      checked_patch mechanical "$out/raw/mechanical.patch" "$out/patch/mechanical.patch"
      old=$(mktemp); git show HEAD:phpstan-baseline.neon > "$old"
      GIT_INDEX_FILE=$out/index git read-tree HEAD; GIT_INDEX_FILE=$out/index git apply --cached --binary --whitespace=nowarn "$out/patch/mechanical.patch"
      GIT_INDEX_FILE=$out/index git show :phpstan-baseline.neon > "$out/new.neon"
      tool baseline "$old" "$out/new.neon" > /dev/null || stop "The repair would hide new errors in the PHPStan baseline."
    fi
    if [ -s "$out/raw/quality.txt" ]; then
      { echo "The checks after the automatic fixes:"; head -c 60000 "$out/raw/quality.txt" | iconv -f utf-8 -t utf-8 -c | tr -d '\000'; } > "$out/input/quality.txt"
      tool secrets "$out/input/quality.txt" > /dev/null || echo "withheld" > "$out/input/quality.txt"
    fi
  fi
fi
rm -rf "$out/raw" "$out/raw.zip" "$out/index" "$out/new.neon"
other=$(grep -v " Code style, static analysis, audit$" "$ci/jobs.txt" | grep -c . || true)
if [ "$quality" = ok ] && [ "$other" = 0 ]; then
  [ -s "$out/patch/mechanical.patch" ] || stop "The checks are green after the automatic fixes, but there was nothing to fix."
  output claude false; exit 0
fi
[ "${AI:-false}" = true ] || stop "The update needs a repair, and no pull request of Dependabot started this run: the AI is not started."
find "$ci" -maxdepth 1 -name 'ci-*.txt' -type f -exec cp {} "$out/input/" \;
[ -n "$(ls -A "$out/input")" ] || stop "There is no log that says what is wrong."
jq -r '.updates[] | select(.platform | not) | "\(.name) \(if .from == "" then "new" else .from end) → \(.to)"' "$result" > "$out/input/updates.txt"
output claude true
