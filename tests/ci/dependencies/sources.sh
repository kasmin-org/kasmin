#!/usr/bin/env bash
# sources.sh <changes.json> <own.patch> <out>: loads the old and the new source of every updated package, writes the differences and the
# texts for the review sessions. Unpacks archives only, runs nothing of them. Outputs count and shards (a JSON list for the matrix).
. "$(dirname "$0")/lib.sh"
changes=$1 own=$2 out=$3; mkdir -p "$out/raw" "$out/input"
load() { # load <address> <folder>
  mkdir -p "$2"; [ -n "$1" ] || return 0
  local auth=() file
  file=$(mktemp)
  case "$1" in
    https://api.github.com/repos/*) auth=(-H "Authorization: Bearer ${GH_TOKEN:?}") ;; # curl drops it on the way to another host
    https://registry.npmjs.org/*) ;;
    *) echo "unknown address"; return 1 ;;
  esac
  curl -fsSL --proto '=https' --proto-redir '=https' --retry 3 --max-time 120 --max-filesize 80000000 "${auth[@]}" -o "$file" "$1" || { echo "download failed"; rm -f "$file"; return 1; }
  case "$1" in
    *registry.npmjs.org*) tar -xzf "$file" -C "$2" --no-same-owner --no-same-permissions --strip-components=1 2> /dev/null || { echo "archive cannot be read"; return 1; } ;;
    *) mkdir "$2.zip" && unzip -q "$file" -d "$2.zip" && mv "$2.zip"/*/* "$2"/ 2> /dev/null; (shopt -s dotglob nullglob; for f in "$2.zip"/*/.[!.]*; do mv "$f" "$2"/; done); rm -rf "$2.zip"
      [ -n "$(ls -A "$2")" ] || { echo "archive cannot be read"; return 1; } ;;
  esac
  rm -f "$file"; find "$2" -type l -delete
}
one() { # one <number>
  local i=$1 dir error="" change
  change=$(jq -c ".[$i]" "$changes"); dir=$(mktemp -d)
  if [ "$(jq -r .platform <<< "$change")" != true ]; then
    error=$(load "$(jq -r .old_url <<< "$change")" "$dir/old" && load "$(jq -r .new_url <<< "$change")" "$dir/new") || true
    if [ -z "$error" ]; then (cd "$dir" && git diff --no-index --no-renames --no-ext-diff --no-textconv --no-color -U3 old new) > "$out/raw/$i.diff" || true; fi
  fi
  rm -rf "$dir"
  jq -n --argjson c "$change" --arg d "$([ -f "$out/raw/$i.diff" ] && echo "$out/raw/$i.diff")" --arg e "$error" '{change: $c, diff: $d, error: $e}' > "$out/raw/$i.json"
}
n=$(jq length "$changes")
for ((i = 0; i < n; i++)); do
  one "$i" &
  (((i + 1) % 6)) || wait
done
wait
jq -s . "$out"/raw/*.json > "$out/sources.json" 2> /dev/null || echo '[]' > "$out/sources.json"
[ "$(jq length "$out/sources.json")" = "$n" ] || stop "Not every package could be prepared for the review."
tool review-input "$out/sources.json" "$own" "$out/input" > "$out/input.json"
count=$(jq .count "$out/input.json")
output count "$count"; output shards "$(jq -nc --argjson n "$count" '[range(1; $n + 1)]')"
jq -r '"Sessions: \(.count), problems: \(.problems | length), not read: \(.omitted | length)"' "$out/input.json"
