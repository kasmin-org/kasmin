#!/usr/bin/env bash
# unread.sh <out>: for whoever prepares a release from develop – what the packages in tests/ci/unread.json have changed since the last release
# (origin/main), one text for each in <out>/unread. Runs in a checkout of the branch that is to be released, on Linux with sudo, PHP, Composer,
# Node and gh. No code of a package runs. What to do with the texts: docs/development/dependency-automation.md, "A release from develop".
. "$(dirname "$0")/lib.sh"
frame 60 "Showing what nobody has read" "$@"
out=${1:?}; list=tests/ci/unread.json
[ -s "$list" ] && [ "$(jq length "$list")" != 0 ] || { echo "Everything was read: $list has no entry."; exit 0; }
mkdir -p "$out/unread"; out=$(cd "$out" && pwd)
"$here/trees.sh" "$out" origin/main HEAD; "$here/compare.sh" "$out" > /dev/null
[ ! -s "$out/stops" ] || { echo "Before anything else:"; cat "$out/stops"; }
while IFS=$'\t' read -r package why; do
  text=$out/unread/$(tr / _ <<< "${package#*/}").txt
  # Every line of a content begins with a blank, "+", "-" or "\", so only a heading of ours begins with "===".
  awk -v heading="=== $package/" '/^=== / {on = index($0, heading) == 1} on' "$out/changes.txt" > "$text"
  echo "$package ($why): $(grep -c '^=== ' "$text") files, $(wc -c < "$text") bytes, of them nobody can read: $(grep -cE '^=== .*\[(compiled|an archive|neither)' "$text")  $text"
done < <(jq -r 'to_entries[] | [.key, .value.why] | @tsv' "$list")
