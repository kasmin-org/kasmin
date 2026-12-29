#!/usr/bin/env bash
# start-repair.sh <mechanical.patch>: the checkout Claude starts from – with the automatic repair, checked once more here so that nothing
# in it (a CLAUDE.md, a setting) can speak to Claude.
. "$(dirname "$0")/lib.sh"
frame 5 "Starting the repair" "$@"
clean=$(mktemp); checked_patch mechanical "$1" "$clean"
[ ! -s "$clean" ] || git apply --index --binary --whitespace=nowarn "$clean"
# GIT_COPY: finish-repair.sh works with this copy, so nothing Claude could write into .git ever counts
git -c user.name=automation -c user.email=automation@localhost commit -q --allow-empty -m "Start of the repair"
[ -z "${GIT_COPY:-}" ] || cp -a "$(git rev-parse --absolute-git-dir)" "$GIT_COPY"
