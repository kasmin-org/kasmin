#!/usr/bin/env bash
# apply-repair.sh <branch> <mechanical.patch> <claude.patch>: checks both changes and pushes them as commits of the GitHub App. ANSWER: what
# Claude says about its change (answer.sh), empty when it was not needed. The change is only taken with an answer that says so.
# Runs in a fresh checkout of the branch. Runs no code of the packages.
. "$(dirname "$0")/lib.sh"
frame 8 "Checking and pushing the repair" "$@"
branch=$1; head=$(git rev-parse HEAD)
[[ "$branch" == "$BRANCHES-"* ]] || stop "Unexpected branch name."
if [ -n "${ANSWER:-}" ]; then
  tool repaired > .git/answer
  [ "$(jq -r .state .git/answer)" = ok ] || stop "$(jq -r .reason .git/answer)"
  [ -s "$3" ] || stop "Claude says that it changed something, but there is no change."
elif [ -s "$3" ]; then stop "There is a change without an answer of Claude."; fi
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
[ "$(git rev-parse HEAD)" != "$head" ] || stop "The repair changed nothing."
push HEAD "$branch"
output sha "$(git rev-parse HEAD)"
