#!/usr/bin/env bash
# finish.sh <folder with the results of both cycles> <out>: what was merged in the end, and the texts for the maintainer.
. "$(dirname "$0")/lib.sh"
in=$1 out=$2; mkdir -p "$out/results"; : "${JOBS:?}" "${PUBLISH:?}"
finish() { # finish <branch> <job that merges>
  local file="$in/result-$1/result-$1.json" job reasons
  [ -s "$file" ] || return 0
  job=$(jq -r --arg j "$2" '.[$j].result // ""' <<< "$JOBS"); reasons=$(cat "$in/reasons-$2"/*.txt 2> /dev/null || true)
  jq --arg job "$job" --arg r "$reasons" 'if .state == "ready" and $job == "success" then .state = "merged"
    elif .state == "ready" and $job == "failure" then .state = "blocked" | .reasons += ($r | split("\n") | map(select(. != ""))) else . end' "$file" > "$out/results/result-$1.json"
}
finish main release; finish develop merge
tool report "$out/results" "$JOBS" "$PUBLISH" "https://github.com/$R/actions/runs/${GITHUB_RUN_ID:-0}" "$out"
