#!/usr/bin/env bash
# finish-repair.sh <out>: what Claude changed, as git sees it, as <out>/claude.patch. Runs git in the folder Claude could change: with the copy of
# .git from before the session (GIT_COPY, start-repair.sh), so no setting and no hook in there starts anything. answer.sh looks at the patch afterwards.
. "$(dirname "$0")/lib.sh"
frame 5 "Taking over the repair of Claude" "$@"
out=$1; mkdir -p "$out"
if [ -n "${GIT_COPY:-}" ]; then export GIT_DIR=$GIT_COPY GIT_WORK_TREE=$PWD; fi
git add -A; changed --cached HEAD > "$out/claude.patch"
git diff --cached --shortstat HEAD # no names: everybody can read this log, and nothing has looked for a key in them yet
