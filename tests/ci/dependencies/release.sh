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
ci=$(GH_TOKEN=${READ_TOKEN:-$GH_TOKEN} gh api "repos/$R/actions/runs?head_sha=$sha&event=pull_request&per_page=30" --jq '[.workflow_runs[] | select(.name == "CI")][0].conclusion // "none"')
[ "$ci" = success ] || stop "The CI of this commit is not green ($ci)."
if [ "$target" = main ]; then
  old=$(gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/VERSION?ref=$base" | tr -d '[:space:]')
  [ "$version" = "$(tool next "$old")" ] || stop "Only the next patch version is released automatically."
  [ "$(gh api "repos/$R/releases/latest" --jq .tag_name)" = "v$old" ] || stop "The newest release is not v$old."
  [ "$(gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/VERSION?ref=$sha" | tr -d '[:space:]')" = "$version" ] || stop "VERSION of the pull request is not $version."
  diff=$(mktemp); gh api -H "Accept: application/vnd.github.diff" "repos/$R/compare/$base...$sha" > "$diff"
  versions=$(mktemp -d)
  while IFS= read -r path; do
    for side in "before $base" "after $sha"; do
      mkdir -p "$(dirname "$versions/${side% *}/$path")"
      gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/$path?ref=${side#* }" > "$versions/${side% *}/$path" 2> /dev/null || rm -f "$versions/${side% *}/$path"
    done
  done < <(tool paths "$diff")
  problems=$(tool guard release "$diff" "$versions") || stop "The pull request changes more than it may: $(paste -sd'; ' <<< "$problems")"
  title="Release $version (#$pull)"
else
  title="Dependency updates of develop (#$pull)"
fi
merge=$(jq -n --arg s "$sha" --arg t "$title" --arg m "$TRAILER" '{sha: $s, merge_method: "merge", commit_title: $t, commit_message: $m}' | gh api -X PUT "repos/$R/pulls/$pull/merge" --input - --jq .sha) || stop "GitHub refused to merge the pull request."
is_sha "$merge" || stop "GitHub refused to merge the pull request."
output merge "$merge"; echo "$target: #$pull merged as ${merge::7}"
gh api -X DELETE "repos/$R/git/refs/heads/$(field .head.ref)" > /dev/null 2>&1 || true
[ "$target" = main ] || exit 0
[ "$(gh api "repos/$R/commits/$merge" --jq '.parents[0].sha')" = "$base" ] || stop "main moved while it was merged: no tag was set."
tag=$(jq -n --arg v "v$version" --arg m "Kasmin $version" --arg o "$merge" '{tag: $v, message: $m, object: $o, type: "commit"}' | gh api -X POST "repos/$R/git/tags" --input - --jq .sha)
gh api -X POST "repos/$R/git/refs" -f ref="refs/tags/v$version" -f sha="$tag" > /dev/null
echo "Tag v$version is set."
