#!/usr/bin/env bash
# wait-ci.sh <commit> <out>: waits for the run "CI" of the pull request with this commit. Output ci=green|red; when it is red, the log
# excerpts of the failed jobs lie in <out> – for the repair, so without anything that looks like an access key.
. "$(dirname "$0")/lib.sh"
sha=$1 out=$2; mkdir -p "$out"; is_sha "$sha"
PAUSE=${PAUSE:-60} TRIES=${TRIES:-90}
run="" state=""
for ((i = 0; i < TRIES; i++)); do
  # The newest run counts: a failed one may have been started again.
  read -r run state < <(gh api "repos/$R/actions/runs?head_sha=$sha&event=pull_request&per_page=20" --jq '[.workflow_runs[] | select(.name == "CI")][0] | "\(.id // "") \(.status // ""):\(.conclusion // "")"' || true) || true
  [[ "$state" == completed:* ]] && break
  if [ -z "$run" ] && [ "$i" -ge 15 ]; then break; fi
  sleep "$PAUSE"
done
if [ "$state" = completed:success ]; then output ci green; echo "CI $run: green"; exit 0; fi
output ci red
if [ -z "$run" ]; then echo "GitHub started no CI run for the pull request." | tee -a "${REASONS:-/dev/null}"; exit 0; fi
gh api --paginate "repos/$R/actions/runs/$run/jobs?per_page=100" --jq '.jobs[] | select(.conclusion == "failure" or .conclusion == "timed_out" or .conclusion == "cancelled") | "\(.id) \(.name)"' > "$out/jobs.txt"
echo "CI $run ended with ${state#completed:}. Red: $(cut -d' ' -f2- "$out/jobs.txt" | paste -sd, -)" | tee -a "${REASONS:-/dev/null}"
n=0
while read -r id name; do
  n=$((n + 1)); [ "$n" -le 6 ] || break
  gh api "repos/$R/actions/jobs/$id/logs" > "$out/log.raw" 2> /dev/null || echo "no log" > "$out/log.raw"
  { echo "Job: $name"; tool excerpt "$out/log.raw"; } > "$out/ci-$n.txt"
  tool secrets "$out/ci-$n.txt" || echo "Job: $name (log withheld)" > "$out/ci-$n.txt"
done < "$out/jobs.txt"
rm -f "$out/log.raw"
