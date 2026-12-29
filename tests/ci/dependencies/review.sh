#!/usr/bin/env bash
# review.sh <result.json> <first commit of the pull request> <out>: what the update changes, as texts for the sessions that read it. Runs in a
# checkout of the green commit. DEPENDABOT=true: a real pull request started the run.
#
# Composer and npm install the lock files of the base and of the update (trees.sh). The difference of the two, byte by byte, is all there is to
# read (compare.sh). For develop also main: what a release already has was read for it.
# <out>/input.json: {commit, seen, sessions: [[file …] …], stop, wait, unread, release, repaired, hold, installation}; <out>/input/session-<n>/: the texts;
# <out>/changes.txt: all changes of a release in one text, for a person.
. "$(dirname "$0")/lib.sh"
frame 40 "Comparing the installations" "$@"
result=$1 first=$2 out=$3; base=$(jq -r .base "$result"); is_sha "$base" && is_sha "$first"
mkdir -p "$out"; out=$(cd "$out" && pwd)
git merge-base --is-ancestor "$first" HEAD || stop "The commits of the pull request do not follow each other."
# Only the first commit brings versions; the checks of the repair already refuse them, this is the second lock on that door.
files=(composer.json composer.lock package.json package-lock.json .npmrc)
git diff --quiet "$first" HEAD -- "${files[@]}" VERSION CHANGELOG.md || stop "The repair changed the versions."
# Code first; the baseline of PHPStan is checked by program (Baseline.php) and would only hide the rest by its size.
{ changed "$first" HEAD -- ':(exclude)phpstan-baseline.neon' ':(exclude)tests' ':(exclude)lang'; changed "$first" HEAD -- tests lang; } > "$out/own.patch"
jq -r '.updates // [] | .[] | select(.platform | not) | "\(.name) \(if .from == "" then "new" else .from end) → \(.to)"' "$result" > "$out/updates.txt"

target=$(jq -r .target "$result"); known=()
if [ "$target" = develop ]; then known=(origin/main); fi
doing "installing the packages"
"$here/trees.sh" "$out" "$base" HEAD "${known[@]}"
doing "comparing the installations"
[ "$DEVELOP_MAY_STAY_UNREAD" = yes ] && [ "$target" = develop ] && git show HEAD:tests/ci/unread.json > "$out/recorded.json" 2> /dev/null || echo '{}' > "$out/recorded.json"
"$here/compare.sh" "$out" ${known:+known}
# A session has judged exactly this update before: it is not paid for again every night. The mark stands in the open issue (Report.php). A trial
# (PUBLISH=false) always reads.
seen=$(cat "$out/release.diff" "$out/release.json" "$out/own.patch" | sha256sum | cut -d' ' -f1)
if [ "${PUBLISH:-true}" = true ] && [ "$(jq '.stop == [] and .wait == []' "$out/input.json")" = true ] && gh api "repos/$R/issues?state=open&labels=dependency-automation&per_page=50" --jq '.[] | select(.user.login == "github-actions[bot]") | .body' 2> /dev/null | grep -qF "<!-- judged $seen -->"; then
  jq '.sessions = [] | .stop += ["A session has stopped exactly this update in an earlier night; it was not read again. What it found stands in that run and in the comments of the issue."]' "$out/input.json" > "$out/next.json"; mv "$out/next.json" "$out/input.json"
fi
doing "writing down what was read"
installation=$(cd "$out/trees/new/release" && echo "vendor=$("$here/../installation.sh" digest vendor) node_modules=$("$here/../installation.sh" digest node_modules)")
hold=false; if [ "$target" = main ] && [ "$REPAIRED_MAIN_WAITS" = yes ]; then hold=$(jq .repaired "$out/input.json"); fi
jq --arg commit "$(git rev-parse HEAD)" --arg seen "$seen" --argjson hold "$hold" --arg i "$installation" '{commit: $commit, seen: $seen, hold: $hold, installation: $i} + .' "$out/input.json" > "$out/next.json"; mv "$out/next.json" "$out/input.json"
rm -rf "$out/trees"
output ai "${DEPENDABOT:-false}"; output sessions "$(jq '.sessions | length' "$out/input.json")"
