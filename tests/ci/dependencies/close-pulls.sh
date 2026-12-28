#!/usr/bin/env bash
# close-pulls.sh <main|develop> [number]: closes the open pull requests of the automation for a branch (all, or this one) and deletes their
# branches: every night begins anew from the current state.
. "$(dirname "$0")/lib.sh"
frame 3 "Closing the old pull requests" "$@"
target=$1
gh api --paginate "repos/$R/pulls?state=open&per_page=100" --jq ".[] | select(.head.repo.full_name == \"$R\" and (.head.ref | startswith(\"$BRANCHES-$target-\"))) | \"\(.number) \(.head.ref)\"" | while read -r number ref; do
  [ -z "${2:-}" ] || [ "$2" = "$number" ] || continue
  gh api -X PATCH "repos/$R/pulls/$number" -f state=closed > /dev/null
  gh api -X DELETE "repos/$R/git/refs/heads/$ref" > /dev/null
  echo "Closed #$number."
done
# Branches without a pull request: it could not be opened, or the branch could not be deleted.
[ -n "${2:-}" ] || gh api --paginate "repos/$R/git/matching-refs/heads/$BRANCHES-$target-" --jq '.[].ref' | while read -r ref; do
  gh api -X DELETE "repos/$R/git/$ref" > /dev/null; echo "Deleted ${ref#refs/heads/}."
done
