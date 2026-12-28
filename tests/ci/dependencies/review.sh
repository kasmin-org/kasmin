#!/usr/bin/env bash
# review.sh <result.json> <first commit of the pull request> <out>: what the update changes, as texts for the sessions that read it. Runs in a
# checkout of the green commit. DEPENDABOT=true: a real pull request started the run.
#
# Composer and npm install the lock files of the base and of the update, once as for a release and once with the tools for checks and tests
# (tests/ci/load.sh; no code of a package runs). The difference of the two, byte by byte, is all there is to read (Trees.php, Review.php).
# For develop also main: what a release already has was read for it. Beside that only what two installations cannot show: the origin.
# <out>/input.json: {commit, sessions: [[file …] …], stop, wait, unread, release, repaired}; <out>/input/session-<n>/: the texts.
. "$(dirname "$0")/lib.sh"
frame 40 "Comparing the installations" "$@"
result=$1 first=$2 out=$3 ci=$(cd "$here/.." && pwd); base=$(jq -r .base "$result"); is_sha "$base" && is_sha "$first"
mkdir -p "$out"; out=$(cd "$out" && pwd)
git merge-base --is-ancestor "$first" HEAD || stop "The commits of the pull request do not follow each other."
# Only the first commit brings versions; the checks of the repair already refuse them, this is the second lock on that door.
files=(composer.json composer.lock package.json package-lock.json .npmrc)
git diff --quiet "$first" HEAD -- "${files[@]}" VERSION CHANGELOG.md || stop "The repair changed the versions."
# Code first; the baseline of PHPStan is checked by program (Baseline.php) and would only hide the rest by its size.
{ changed "$first" HEAD -- ':(exclude)phpstan-baseline.neon' ':(exclude)tests' ':(exclude)lang'; changed "$first" HEAD -- tests lang; } > "$out/own.patch"

sides=("old $base" "new HEAD"); known=()
if [ "$(jq -r .target "$result")" = develop ]; then sides+=("known origin/main"); known=(known); fi
# The token of the workflow, which may only read, because GitHub allows few downloads without one.
export COMPOSER_AUTH; COMPOSER_AUTH=$(jq -nc --arg t "${GH_TOKEN:-}" 'if $t == "" then {} else {"github-oauth": {"github.com": $t}} end')
for side in "${sides[@]}"; do
  for kind in release tools; do
    doing "installing the packages of ${side#* } ($kind)"
    dir=$out/trees/${side%% *}/$kind; mkdir -p "$dir"
    for file in "${files[@]}"; do git show "${side#* }:$file" > "$dir/$file" 2> /dev/null || [ "$file" = .npmrc ]; done
    (cd "$dir" && "$ci/closed.sh" --network . -- "$ci/load.sh" "$kind" > "$out/load.log" 2>&1) || { tail -15 "$out/load.log" >&2; exit 1; }
  done
done

doing "looking for the origin of the new versions"
tool origins "$out/trees/old/release" "$out/trees/new/release" > "$out/origins.json"
mapfile -t stops < <(jq -r '.stop[]' "$out/origins.json")
while IFS=$'\t' read -r name repository version commit; do
  # GitHub answers 404 or 422 when there is no such tag; anything else is no answer.
  if sha=$(gh api "repos/$repository/commits/$version" --jq .sha 2> "$out/answer"); then
    [ "$sha" = "$commit" ] || stops+=("$name: the tag $version of its repository names another commit than the lock file: it was moved")
  elif grep -qE 'HTTP (404|422)' "$out/answer"; then stops+=("$name: its repository has no tag $version")
  else stop "GitHub gave no answer about the tag $version of $name."; fi
done < <(jq -r '.tags[] | [.name, .repository, .version, .commit] | @tsv' "$out/origins.json")

doing "comparing them"
printf '%s\n' "${stops[@]}" > "$out/stops"
"$here/compare.sh" "$out" "$out/stops" "${known[@]}"
jq --arg commit "$(git rev-parse HEAD)" '{commit: $commit} + .' "$out/input.json" > "$out/next.json"; mv "$out/next.json" "$out/input.json"
rm -rf "$out/trees"
ai=${DEPENDABOT:-false}; [ "$REVIEW_WITHOUT_DEPENDABOT" != yes ] || ai=true
output ai "$ai"; output sessions "$(jq '.sessions | length' "$out/input.json")"
