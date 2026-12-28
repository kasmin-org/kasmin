#!/usr/bin/env bash
# apply-repair.sh <branch> <mechanical.patch> <claude.patch>: checks both changes and pushes them as commits of the GitHub App.
# Runs in a fresh checkout of the branch. Runs no code of the packages.
. "$(dirname "$0")/lib.sh"
branch=$1; head=$(git rev-parse HEAD)
[[ "$branch" == "$BRANCHES-"* ]] || stop "Unexpected branch name."
as_app
commit() { git commit-tree "$(git write-tree)" -p "$(git rev-parse HEAD)" -m "$1" -m "$TRAILER" > .git/next; git reset -q --soft "$(cat .git/next)"; }
for kind in mechanical claude; do
  patch=$2; shift
  [ -s "$patch" ] || continue
  checked_patch "$kind" "$patch" .git/clean.patch
  [ -s .git/clean.patch ] || continue
  old=$(mktemp --suffix=.neon); cp phpstan-baseline.neon "$old"
  git apply --index --binary --whitespace=nowarn .git/clean.patch
  if ! cmp -s "$old" phpstan-baseline.neon; then tool baseline "$old" phpstan-baseline.neon > /dev/null || stop "The repair would hide new errors in the PHPStan baseline."; fi
  if [ "$kind" = mechanical ]; then commit "Code style, Rector and PHPStan baseline after the updates"; else commit "Repair after the dependency updates"; fi
done
[ "$(git rev-parse HEAD)" != "$head" ] || stop "The repair changed nothing: Claude found no safe change, a person has to look."
changed "$head" HEAD > .git/all.patch
problems=$(tool guard repair .git/all.patch) || stop "The repair is refused: $(paste -sd';' <<< "$problems" | sed 's/;/; /g')"
push HEAD "$branch"
output sha "$(git rev-parse HEAD)"
