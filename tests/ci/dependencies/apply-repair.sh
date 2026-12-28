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
  problems=$(tool guard "$kind" "$patch") || stop "The repair ($kind) is refused: $(paste -sd'; ' <<< "$problems")"
  old=$(mktemp --suffix=.neon); cp phpstan-baseline.neon "$old"
  apply_patch "$patch"
  if ! cmp -s "$old" phpstan-baseline.neon; then tool baseline "$old" phpstan-baseline.neon || stop "The repair would hide new errors in the PHPStan baseline."; fi
  if [ "$kind" = mechanical ]; then commit "Code style, Rector and PHPStan baseline after the updates"; else commit "Repair after the dependency updates"; fi
done
[ "$(git rev-parse HEAD)" != "$head" ] || stop "The repair changed nothing."
git diff --binary --no-renames "$head" HEAD > .git/all.patch
problems=$(tool guard release .git/all.patch) || stop "The repair is refused: $(paste -sd'; ' <<< "$problems")"
push HEAD "$branch"
output sha "$(git rev-parse HEAD)"
