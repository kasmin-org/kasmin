#!/usr/bin/env bash
# candidate.sh <main|develop> <out>: resolves the updates in the checkout it is started in and writes the change as <out>/candidate.patch
# and the facts as <out>/result.json. For develop it merges origin/main first. Resolves only: no package is installed, no script or
# plugin runs, nothing is pushed. <out> comes from collect.sh.
#
# A version younger than COOLDOWN days waits. Exception: when the branch has a high or critical advisory of Composer, the packages of
# Composer that close an advisory may be younger – the CI is green only without any of them, so the less severe ones have to go along.
# For npm the exception holds for itself: its advisories do not make the CI of a pull request red (Outcome.php).
set -euo pipefail
target=$1 out=$2 here=$(cd "$(dirname "$0")" && pwd)
COOLDOWN=${COOLDOWN:-3} COMPOSER=${COMPOSER_BIN:-composer} NPM=${NPM_BIN:-npm}
# Older ones ignore the waiting time without a word.
newer() { [ "$(printf '%s\n' "$1" "$2" | sort -V | head -1)" = "$1" ]; }
newer 2.11.0 "$("$COMPOSER" --version 2> /dev/null | grep -oE 'Composer version [0-9.]+' | cut -d' ' -f3)" || { echo "::error::Composer 2.11 or newer is needed."; exit 1; }
newer 11.10.0 "$("$NPM" --version)" || { echo "::error::npm 11.10 or newer is needed."; exit 1; }
tool() { php "$here/run.php" "$@"; }
base=$(git rev-parse HEAD)
mkdir -p "$out/old" "$out/base"
cp composer.lock package-lock.json "$out/old/"
cp composer.lock package-lock.json "$out/base/"
: > "$out/composer.names"; : > "$out/npm.names"; : > "$out/reasons"; echo '[]' > "$out/notices.json"
merged="" version="" exempt_composer=() exempt_npm=() pins=()

finish() { # finish <state>
  state=$1
  if [ ! -s "$out/candidate.patch" ]; then : > "$out/candidate.patch"; fi
  tool updates "$out/old" . > "$out/updates.json"
  jq -n --arg target "$target" --arg state "$state" --arg base "$base" --arg merged "$merged" --arg version "$version" --rawfile reasons "$out/reasons" \
    --slurpfile notices "$out/notices.json" --slurpfile updates "$out/updates.json" --slurpfile closed "$out/closed.json" --slurpfile remaining "$out/after.json" --slurpfile chosen "$out/chosen.json" \
    '{target: $target, state: $state, base: $base, merged: $merged, version: $version, reasons: ($reasons | split("\n") | map(select(. != ""))),
      dependabot: ($chosen[0].take | length > 0), notices: $notices[0], updates: $updates[0], closed: $closed[0], remaining: $remaining[0],
      left: $chosen[0].left}' > "$out/result.json"
  echo "$target: $state"
  exit 0
}
audit() { # audit <name>: <out>/<name>.json, one list for Composer and npm
  "$COMPOSER" audit --locked --format=json --no-plugins --no-interaction > "$out/$1-composer.json" 2> "$out/$1-composer.log" || true
  "$NPM" audit --json --package-lock-only > "$out/$1-npm.json" 2> "$out/$1-npm.log" || true
  tool advisories "$out/$1-composer.json" "$out/$1-npm.json" > "$out/$1.json"
}

echo '[]' > "$out/closed.json"; echo '[]' > "$out/after.json"

if [ "$target" = develop ] && ! git merge-base --is-ancestor origin/main HEAD; then
  merged=$(git rev-parse "origin/main^{commit}")
  git -c core.quotepath=off diff --name-only --no-renames "$(git merge-base HEAD origin/main)" origin/main > "$out/main-files"
  if grep -q '^\.github/' "$out/main-files"; then
    echo "main has changes in .github/, which only a maintainer brings to develop." >> "$out/reasons"; finish blocked
  fi
  git merge --no-commit --no-ff origin/main > "$out/merge.log" 2>&1 || true
  # The lock files are resolved anew below, in every case: two merged lock files need not fit together.
  git show origin/main:composer.lock > "$out/main-composer.lock"; git show origin/main:package-lock.json > "$out/main-npm.lock"
  # The baseline of develop follows the code of develop.
  git checkout -q "$base" -- composer.lock package-lock.json phpstan-baseline.neon
  tool newer composer composer.lock "$out/main-composer.lock" > "$out/composer.names"
  tool newer npm package-lock.json "$out/main-npm.lock" > "$out/npm.names"
  # What a release has already does not wait again, and develop gets the same version.
  mapfile -t exempt_composer < "$out/composer.names"; mapfile -t exempt_npm < "$out/npm.names"
  mapfile -t pins < <(jq -r --rawfile n "$out/composer.names" '($n | split("\n")) as $names | (.packages + ."packages-dev")[] | select(.name as $x | $names | index($x)) | "--with=" + .name + ":" + (.version | ltrimstr("v"))' "$out/main-composer.lock")
  while IFS= read -r f; do
    case "$f" in
      CHANGELOG.md) tool resolve-changelog CHANGELOG.md ;;
      composer.json | package.json) git checkout -q --ours -- "$f" ;; # develop has packages of its own
      *) echo "Conflict between main and develop in $f." >> "$out/reasons"; continue ;;
    esac
    git add -- "$f"
  done < <(git -c core.quotepath=off diff --name-only --diff-filter=U)
  if [ -s "$out/reasons" ]; then git merge --abort; finish blocked; fi
fi

audit before
urgent_composer=$(tool urgent "$out/before.json" composer) urgent_npm=$(tool urgent "$out/before.json" npm)
for dir in "$out"/pulls/*/; do
  [ -d "$dir" ] || continue
  n=$(basename "$dir")
  tool names composer composer.json composer.lock "$dir/composer.lock" > "$out/n1.json"
  tool names npm package.json package-lock.json "$dir/package-lock.json" > "$out/n2.json"
  jq -r '.names[]' "$out/n1.json" >> "$out/composer.names"; jq -r '.names[]' "$out/n2.json" >> "$out/npm.names"
  major=$(jq -rs 'map(.major[]) | join(", ")' "$out/n1.json" "$out/n2.json")
  if [ -n "$major" ]; then
    jq --argjson n "$n" --arg r "major step of $major" --slurpfile p "$out/pulls.json" \
      '.left += [{number: $n, title: ([$p[0][] | select(.number == $n) | .title][0]), reason: $r}]' "$out/chosen.json" > "$out/next.json"
    mv "$out/next.json" "$out/chosen.json"
  fi
done
tool packages "$out/before.json" composer >> "$out/composer.names"
tool packages "$out/before.json" npm >> "$out/npm.names"

composer_update() { # composer_update <exempt package …>
  mapfile -t names < <(sort -u "$out/composer.names")
  [ "${#names[@]}" -gt 0 ] || return 0
  local dir hash
  dir=$(mktemp -d); hash=$(jq -r '."content-hash"' composer.lock)
  cp composer.lock "$dir/"; tool policy composer.json "$COOLDOWN days" "$@" > "$dir/composer.json"
  if ! (cd "$dir" && "$COMPOSER" update "${names[@]}" "${pins[@]}" --with-dependencies --minimal-changes --no-install --no-scripts --no-plugins --no-interaction --no-progress --ignore-platform-req='ext-*') > "$out/composer.log" 2>&1; then
    tail -20 "$out/composer.log"; echo "Composer finds no versions that fit together." >> "$out/reasons"; finish blocked
  fi
  # The policy above is not part of composer.json: the lock file gets the hash of the real file back.
  HASH=$hash perl -0pi -e 's/("content-hash": ")[0-9a-f]+/$1$ENV{HASH}/' "$dir/composer.lock"
  cp "$dir/composer.lock" composer.lock; rm -rf "$dir"
  if ! "$COMPOSER" validate --no-check-publish --no-check-all --no-plugins --quiet; then
    "$COMPOSER" update --lock --no-install --no-scripts --no-plugins --no-interaction --quiet --ignore-platform-req='ext-*'
  fi
}
npm_update() { # npm_update <exempt package …>
  mapfile -t names < <(sort -u "$out/npm.names")
  [ "${#names[@]}" -gt 0 ] || return 0
  local exempt=() name
  for name in "$@"; do exempt+=("--min-release-age-exclude=$name"); done
  name=$(jq -r .name package-lock.json)
  if ! "$NPM" update "${names[@]}" --package-lock-only --ignore-scripts --no-audit --no-fund --no-save "--min-release-age=$COOLDOWN" "${exempt[@]}" > "$out/npm.log" 2>&1; then
    tail -20 "$out/npm.log"; echo "npm finds no versions that fit together." >> "$out/reasons"; finish blocked
  fi
  # npm takes the name of the folder.
  NAME=$name perl -0pi -e 's/\A(\{\s*"name": ")[^"]*/$1$ENV{NAME}/' package-lock.json
}

if [ "$urgent_composer" = yes ]; then mapfile -t more < <(tool packages "$out/before.json" composer); exempt_composer+=("${more[@]}"); fi
if [ "$urgent_npm" = yes ]; then mapfile -t more < <(tool packages "$out/before.json" npm); exempt_npm+=("${more[@]}"); fi
composer_update "${exempt_composer[@]}"; npm_update "${exempt_npm[@]}"
audit after
# An updated package may have an advisory of its own, or need a younger version of one that closes it: once more with those.
again=no
for manager in composer npm; do
  [ "$(jq --arg m "$manager" '[.[] | select(.manager == $m)] | length' "$out/after.json")" -gt 0 ] || continue
  urgent=$urgent_composer; [ "$manager" = composer ] || urgent=$urgent_npm
  if [ "$urgent" = yes ] || [ "$(tool urgent "$out/after.json" "$manager")" = yes ]; then
    mapfile -t more < <(tool packages "$out/after.json" "$manager"); printf '%s\n' "${more[@]}" >> "$out/$manager.names"
    if [ "$manager" = composer ]; then exempt_composer+=("${more[@]}"); composer_update "${exempt_composer[@]}"; else exempt_npm+=("${more[@]}"); npm_update "${exempt_npm[@]}"; fi
    again=yes
  fi
done
if [ "$again" = yes ]; then audit after; fi
tool closed "$out/before.json" "$out/after.json" > "$out/closed.json"

changed=true
if [ -z "$merged" ] && git diff --quiet "$base" -- composer.lock package-lock.json; then changed=false; fi
tool outcome "$out/before.json" "$out/after.json" "$changed" > "$out/outcome.json"
jq -r '.reasons[]' "$out/outcome.json" >> "$out/reasons"; jq .notices "$out/outcome.json" > "$out/notices.json"
state=$(jq -r .state "$out/outcome.json")
[ "$state" = ready ] || finish "$state"
if [ "$target" = main ]; then version=$(tool release . "$(TZ=Europe/Vienna date +%F)" "$out/old" "$out/closed.json"); fi
git add -A -- composer.lock package-lock.json composer.json package.json VERSION CHANGELOG.md
git -c core.quotepath=off diff --cached --binary --no-renames "$base" > "$out/candidate.patch"
finish ready
