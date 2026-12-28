#!/usr/bin/env bash
# finish.sh <folder with result-main.json and result-develop.json> <out>: what was merged in the end, and the texts for the maintainer.
. "$(dirname "$0")/lib.sh"
frame 3 "Summing up the night" "$@"
in=$1 out=$2; mkdir -p "$out/results"; : "${JOBS:?}" "${PUBLISH:?}"
finish() { # finish <branch> <job that merges> <what that job says>
  local file="$in/result-$1.json" job
  [ -s "$file" ] || return 0
  job=$(jq -r --arg j "$2" '.[$j].result // ""' <<< "$JOBS")
  jq --arg job "$job" --arg r "$3" 'if .state == "ready" and $job == "success" then .state = "merged"
    elif .state == "ready" and $job == "failure" then .state = "blocked" | .reasons += ($r | split("\n") | map(select(. != ""))) else . end' "$file" > "$out/results/result-$1.json"
}
finish main release "${REASONS_RELEASE:-}"; finish develop merge "${REASONS_MERGE:-}"
if [ -n "${UNPUBLISHED:-}" ]; then
  jq -n --arg v "$UNPUBLISHED" '{target: "main", state: "unpublished", reasons: ["VERSION on main is \($v), but there is no complete release v\($v): its tag or its package is missing. Until then no update of main is released."]}' > "$out/results/result-main.json"
fi
# A cycle that ended with a reason of its own, a merge that said why: those failures are explained. Everything else is not.
explained=()
for target in main develop; do
  file="$out/results/result-$target.json"
  if [ -s "$file" ] && [ "$(jq '(.state | IN("failed", "blocked", "suspicious", "unreviewed")) and (.reasons | length > 0)' "$file")" = true ]; then explained+=("$target"); fi
done
[ -z "${REASONS_RELEASE:-}" ] || explained+=(release)
[ -z "${REASONS_MERGE:-}" ] || explained+=(merge)
[ -z "${REASONS_PACKAGE:-}" ] || explained+=(package)
tool report "$out/results" "$JOBS" "${explained[*]:-}" "$PUBLISH" "https://github.com/$R/actions/runs/${GITHUB_RUN_ID:-0}" "$out"
