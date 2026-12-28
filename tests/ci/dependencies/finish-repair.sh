#!/usr/bin/env bash
# finish-repair.sh <out>: what Claude changed, as git sees it, checked before it leaves the job.
. "$(dirname "$0")/lib.sh"
frame 5 "Taking over the repair of Claude" "$@"
out=$1; mkdir -p "$out"
git add -A; changed --cached HEAD > "$out/claude.patch"
tool secrets "$out/claude.patch" || { : > "$out/claude.patch"; stop "The change is withheld."; }
git diff --cached --stat HEAD | tail -5
