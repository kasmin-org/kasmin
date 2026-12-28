#!/usr/bin/env bash
# release.sh <main|develop> <folder with result.json and input.json> <pull> <commit>: merges the pull request of the automation; for main it also sets the release
# tag, which starts "Release packages". Uses only the API: this job never has the code of the pull request in its hands. It trusts no
# earlier job and checks everything again that decides about a release, also the verdicts about the packages (decide.sh).
. "$(dirname "$0")/lib.sh"
frame 8 "Merging and tagging" "$@"
target=$1 result=$2/result.json input=$2/input.json pull=$3 sha=$4
is_sha "$sha" || stop "Unexpected commit."; [[ "$pull" =~ ^[0-9]+$ ]] || stop "Unexpected pull request."
base=$(jq -r .base "$result") version=$(jq -r .version "$result")
info=$(gh api "repos/$R/pulls/$pull")
field() { jq -r "$1" <<< "$info"; }
[ "$(field .state)" = open ] && [ "$(field .base.ref)" = "$target" ] && [ "$(field .head.sha)" = "$sha" ] || stop "The pull request is not the one that was checked."
[ "$(field .head.repo.full_name)" = "$R" ] && [[ "$(field .head.ref)" == "$BRANCHES-$target-"* ]] || stop "The pull request is not one of the automation."
[ "$(gh api "repos/$R/commits/$target" --jq .sha)" = "$base" ] || stop "$target has moved since the updates were checked; the next night tries again."
# The app may only write contents and pull requests: the state of the CI is read with the token of the workflow.
[ "$(jq -r .target "$result")" = "$target" ] && [ "$(jq -r .commit "$input")" = "$sha" ] || stop "The packages were reviewed for another commit."
decision=$("$here/decide.sh" "$input" "$(mktemp)")
[ "$decision" = ok ] || stop "The packages are not cleared ($decision)."
GH_TOKEN=${READ_TOKEN:-$GH_TOKEN} TRIES=1 wait_for_run "$sha" CI "$(field .head.ref)"
[ "$CONCLUSION" = success ] || stop "The CI of this commit is not green (${CONCLUSION:-none})."
# Somebody else's pull request from the same branch would have runs of the same name, commit and branch, tested against another base.
[ "$(gh api "repos/$R/pulls?state=all&head=${R%%/*}:$(field .head.ref)&per_page=5" --jq 'length')" = 1 ] || stop "Another pull request uses the branch of the automation."
if [ "$target" = main ]; then
  old=$(gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/VERSION?ref=$base" | tr -d '[:space:]')
  [ "$version" = "$(tool next "$old")" ] || stop "Only the next patch version is released automatically."
  [ "$(gh api "repos/$R/releases/latest" --jq .tag_name)" = "v$old" ] || stop "The newest release is not v$old."
  [ "$(gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/VERSION?ref=$sha" | tr -d '[:space:]')" = "$version" ] || stop "VERSION of the pull request is not $version."
  title="Release $version (#$pull)"
else
  title="Dependency updates of develop (#$pull)"
fi
# What was read, for everybody who builds from this commit (tests/ci/installation.sh).
read_=$(jq -r '.installation // ""' "$input"); [[ "$read_" =~ ^vendor=[0-9a-f]{64}\ node_modules=[0-9a-f]{64}$ ]] || stop "The checksum of what was read is missing."
merge=$(jq -n --arg s "$sha" --arg t "$title" --arg m "Reviewed-installation: $read_"$'\n'"$TRAILER" '{sha: $s, merge_method: "merge", commit_title: $t, commit_message: $m}' | gh api -X PUT "repos/$R/pulls/$pull/merge" --input - --jq .sha) || stop "GitHub refused to merge the pull request."
is_sha "$merge" || stop "GitHub refused to merge the pull request."
output merge "$merge"; echo "$target: #$pull merged as ${merge::7}"
gh api -X DELETE "repos/$R/git/refs/heads/$(field .head.ref)" > /dev/null 2>&1 || true
[ "$target" = main ] || exit 0
[ "$(gh api "repos/$R/commits/$merge" --jq '.parents[0].sha')" = "$base" ] || stop "main moved while it was merged: no tag was set."
tag=$(jq -n --arg v "v$version" --arg m "Kasmin $version" --arg o "$merge" '{tag: $v, message: $m, object: $o, type: "commit"}' | gh api -X POST "repos/$R/git/tags" --input - --jq .sha)
gh api -X POST "repos/$R/git/refs" -f ref="refs/tags/v$version" -f sha="$tag" > /dev/null
echo "Tag v$version is set."
