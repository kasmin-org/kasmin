#!/usr/bin/env bash
# changes.sh <result.json> <first commit of the pull request> <out>: which packages the green commit changes (changes.json; Composer and npm
# are asked what they install, plan.sh), and what the repair changed in Kasmin itself (own.patch). Runs in a checkout of that commit.
# <out>/new: the lock files that will be installed.
. "$(dirname "$0")/lib.sh"
result=$1 first=$2 out=$3; mkdir -p "$out/old" "$out/new" "$out/released"; base=$(jq -r .base "$result"); is_sha "$base" && is_sha "$first"
git merge-base --is-ancestor "$first" HEAD || stop "The commits of the pull request do not follow each other."
# Only the first commit brings versions; the checks of the repair already refuse them, this is the second lock on that door.
git diff --quiet "$first" HEAD -- composer.lock composer.json package-lock.json package.json VERSION CHANGELOG.md || stop "The repair changed the versions."
for file in composer.json composer.lock package.json package-lock.json; do git show "$base:$file" > "$out/old/$file"; git show "HEAD:$file" > "$out/new/$file"; done
"$here/plan.sh" "$out/old"; "$here/plan.sh" "$out/new"
if [ "$(jq -r .target "$result")" = develop ]; then
  # What a release has already was reviewed for it: develop does not read it a second time.
  git show origin/main:composer.lock > "$out/released/composer.lock"; git show origin/main:package-lock.json > "$out/released/package-lock.json"
  tool changes "$out/old" "$out/new" "$out/released" > "$out/changes.json"
else
  tool changes "$out/old" "$out/new" > "$out/changes.json"
fi
# Code first; the baseline of PHPStan is checked by program (Baseline.php) and would only hide the rest by its size.
{ changed "$first" HEAD -- ':(exclude)phpstan-baseline.neon' ':(exclude)tests' ':(exclude)lang'; changed "$first" HEAD -- tests lang; } > "$out/own.patch"
