#!/usr/bin/env bash
# finish.sh <folder with result-main.json and result-develop.json> <out>: what was merged in the end, and the texts for the maintainer.
# CANCELLED=true: a person has ended the run, so nothing that was cut off is a riddle.
. "$(dirname "$0")/lib.sh"
frame 3 "Summing up the night" "$@"
in=$1 out=$2; mkdir -p "$out/results"; : "${JOBS:?}" "${PUBLISH:?}"
said() { jq -Rn --arg r "$1" '$r | split("\n") | map(select(. != ""))'; }
write() { jq -n --arg t "$1" --arg s "$2" --argjson r "$(said "$3")" '{target: $t, state: $s, reasons: $r}' > "$out/results/result-$1.json"; } # write <name> <state> <reasons>
finish() { # finish <branch> <job that merges> <what that job says>
  local file="$in/result-$1.json"
  [ -s "$file" ] || return 0
  jq --arg job "$(jq -r --arg j "$2" '.[$j].result // ""' <<< "$JOBS")" --argjson r "$(said "$3")" 'if .state == "ready" and $job == "success" then .state = "merged"
    elif .state == "ready" and $job == "failure" then .state = "blocked" | .reasons += $r else . end' "$file" > "$out/results/result-$1.json"
}
finish main release "${REASONS_RELEASE:-}"; finish develop merge "${REASONS_MERGE:-}"
if [ -n "${UNPUBLISHED:-}" ]; then
  write main unpublished "VERSION on main is $UNPUBLISHED, but there is no complete release v$UNPUBLISHED, so no update of main is released. When the tag is missing: set it on the merge commit of the release and push it. When only the package is missing: run \"Release packages\" for that tag again."
fi
[ -z "${REASONS_GATE:-}" ] || write gate failed "$REASONS_GATE"
[ -z "${REASONS_PACKAGE:-}" ] || write dev-develop failed "$REASONS_PACKAGE"
# A failed job is explained when it, or for a cycle every job in it, has said why. Everything else halts the automation.
explained=()
for target in main develop; do
  file="$in/result-$target.json"; [ -s "$file" ] || continue
  if [ "$(jq '(.unexplained // [] | length) == 0 and (.reasons | length) > 0' "$file")" = true ]; then explained+=("$target"); fi
  JOBS=$(jq --slurpfile r "$file" '. + ($r[0].unexplained // [] | map({(.): {result: "failure"}}) | add // {})' <<< "$JOBS")
done
for job in gate release merge package; do said=REASONS_${job^^}; [ -z "${!said:-}" ] || explained+=("$job"); done
[ "${CANCELLED:-false}" != true ] || JOBS='{}'
tool report "$out/results" "$JOBS" "${explained[*]:-}" "$PUBLISH" "https://github.com/$R/actions/runs/${GITHUB_RUN_ID:-0}" "$out"
