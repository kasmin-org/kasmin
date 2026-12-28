#!/usr/bin/env bash
# prompt.sh <repair|review> <folder with the data> <folder for the system prompt>: the prompts for a session of Claude, from the files in
# prompts/ of main. Puts a border with a marker of this run around every file of the data. Outputs prompt and args for the action.
. "$(dirname "$0")/lib.sh"
frame 5 "Writing the prompts" "$@"
kind=$1 data=$(cd "$2" && pwd) out=$3; case "$kind" in repair | review) ;; *) stop "Unknown prompt." ;; esac
mkdir -p "$out"; out=$(cd "$out" && pwd)
# Drawn after the data was fixed, so nothing in it can know the marker.
marker=$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')
[ -z "$(find "$data" -mindepth 1 ! -type f)" ] || stop "The data for Claude holds something else than files."
if grep -rqF "$marker" "$data"; then stop "The marker stands in the data."; fi
for file in "$data"/*; do
  { echo "===== $marker BEGIN OF DATA ====="; cat "$file"; echo; echo "===== $marker END OF DATA ====="; } > "$out/wrapped"; cat "$out/wrapped" > "$file"
done
rm -f "$out/wrapped"
folders=$(tool allowed | sed 's/^/- /')
fill() { MARKER=$marker DATA=$data SYSTEM=$out/system.md FOLDERS=$folders SCHEMA=$(tool schema) perl -pe 's/\@\@([A-Z]+)\@\@/$ENV{$1}/g' "$here/prompts/$1"; }
fill "$kind-system.md" > "$out/system.md"
for name in task args; do
  file=$kind-$name.md; [ "$name" = task ] || file=$kind-args.txt
  { echo "$name<<$marker"; fill "$file"; echo "$marker"; } >> "${GITHUB_OUTPUT:-/dev/stdout}"
done
