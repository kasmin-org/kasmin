#!/usr/bin/env bash
# changes.sh <result.json> <first commit of the pull request> <out>: which packages the green commit changes (changes.json), and what the
# repair changed in Kasmin itself (own.patch). Runs in a checkout of that commit.
. "$(dirname "$0")/lib.sh"
result=$1 first=$2 out=$3; mkdir -p "$out/old" "$out/released"; base=$(jq -r .base "$result"); is_sha "$base" && is_sha "$first"
git merge-base --is-ancestor "$first" HEAD || stop "The commits of the pull request do not follow each other."
# Only the first commit brings versions; the checks of the repair already refuse them, this is the second lock on that door.
git diff --quiet "$first" HEAD -- composer.lock composer.json package-lock.json package.json VERSION CHANGELOG.md || stop "The repair changed the versions."
git show "$base:composer.lock" > "$out/old/composer.lock"; git show "$base:package-lock.json" > "$out/old/package-lock.json"
if [ "$(jq -r .target "$result")" = develop ]; then
  # What a release has already was reviewed for it: develop does not read it a second time.
  git show origin/main:composer.lock > "$out/released/composer.lock"; git show origin/main:package-lock.json > "$out/released/package-lock.json"
  tool changes "$out/old" . "$out/released" > "$out/changes.json"
else
  tool changes "$out/old" . > "$out/changes.json"
fi
# Code first; the baseline of PHPStan is checked by program (Baseline.php) and would only hide the rest by its size.
{ changed "$first" HEAD -- ':(exclude)phpstan-baseline.neon' ':(exclude)tests' ':(exclude)lang'; changed "$first" HEAD -- tests lang; } > "$out/own.patch"
