#!/usr/bin/env bash
# open-pull.sh <result.json> <candidate.patch> <branch>: checks the candidate, commits it as the GitHub App and opens the pull request.
# Runs in a fresh checkout of the target branch at the commit the candidate was made from.
. "$(dirname "$0")/lib.sh"
frame 6 "Opening the pull request" "$@"
result=$1 patch=$2 branch=$3
target=$(jq -r .target "$result") base=$(jq -r .base "$result") merged=$(jq -r .merged "$result") version=$(jq -r .version "$result")
case "$target" in main | develop) ;; *) stop "Unknown target branch." ;; esac
[[ "$branch" == "$BRANCHES-$target-"* ]] || stop "Unexpected branch name."
is_sha "$base" && [ "$(git rev-parse HEAD)" = "$base" ] || stop "$target has moved since the updates were resolved."
also=$(mktemp)
if [ -n "$merged" ]; then
  [ "$target" = develop ] && [ "$(git rev-parse origin/main)" = "$merged" ] || stop "main has moved since the updates were resolved."
  git -c core.quotepath=off diff --name-only --no-renames "$(git merge-base HEAD "$merged")" "$merged" > "$also"
fi
checked_patch candidate "$patch" .git/candidate.patch "$also"
if [ "$target" = main ]; then
  [ "$version" = "$(tool next "$(git show HEAD:VERSION)")" ] || stop "Only the next patch version is released automatically."
fi
[ -s .git/candidate.patch ] || stop "The candidate changes nothing."
git apply --index --binary --whitespace=nowarn .git/candidate.patch
if [ "$target" = main ]; then
  [ "$(cat VERSION)" = "$version" ] || stop "VERSION is not $version."
  title="Release $version (dependency updates)" message="Release $version"
else
  title="Dependency updates of develop" message="Dependency updates"
  [ -z "$merged" ] || message="Merge main into develop, with the dependency updates"
fi
[ "${PUBLISH:-false}" = true ] || title="Trial, do not merge: $title"
as_app
commit=$(git commit-tree "$(git write-tree)" -p "$base" ${merged:+-p "$merged"} -m "$message" -m "$TRAILER")
push "$commit" "$branch"
{
  echo "Made by the workflow *Dependency updates* (docs/development/dependency-automation.md)."
  echo; tool body "$result"
  echo "🤖 Generated with [Claude Code](https://claude.com/claude-code)"
} > "$also"
pull=$(jq -n --arg t "$title" --arg h "$branch" --arg b "$target" --rawfile body "$also" '{title: $t, head: $h, base: $b, body: $body}' | gh api -X POST "repos/$R/pulls" --input - --jq .number)
output pull "$pull"; output sha "$commit"; output branch "$branch"
