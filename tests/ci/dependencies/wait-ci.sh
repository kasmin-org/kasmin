#!/usr/bin/env bash
# wait-ci.sh <commit> <out>: waits for the run "CI" of the pull request with this commit. Outputs ci=green|red and counts (the numbers of
# tests, assertions and skipped tests). When it is red, the log excerpts of the failed jobs lie in <out> – for the repair, so without
# anything that looks like an access key.
. "$(dirname "$0")/lib.sh"
frame 95 "Waiting for the CI" "$@"
sha=$1 out=$2; mkdir -p "$out"; is_sha "$sha"
wait_for_run "$sha" CI
if [ -z "$RUN" ]; then output ci red; echo "GitHub started no CI run for the pull request." | tee -a "${REASONS:-/dev/null}"; : > "$out/jobs.txt"; exit 0; fi
gh api --paginate "repos/$R/actions/runs/$RUN/jobs?per_page=100" --jq '.jobs[] | "\(.id)\t\(.conclusion)\t\(.name)"' > "$out/all.txt"
job=$(awk -F'\t' '$3 == "Tests (PHP 8.5, mysql:8.4)" {print $1}' "$out/all.txt" | head -1)
if [ -n "$job" ] && gh api "repos/$R/actions/jobs/$job/logs" > "$out/log.raw" 2> /dev/null; then output counts "$(tool counts "$out/log.raw")"; fi
awk -F'\t' '$2 == "failure" || $2 == "timed_out" || $2 == "cancelled" {print $1 " " $3}' "$out/all.txt" > "$out/jobs.txt"; rm -f "$out/all.txt" "$out/log.raw"
if [ "$CONCLUSION" = success ]; then output ci green; echo "CI $RUN: green"; exit 0; fi
output ci red
echo "CI $RUN ended with $CONCLUSION. Red: $(cut -d' ' -f2- "$out/jobs.txt" | paste -sd, -)" | tee -a "${REASONS:-/dev/null}"
n=0
while read -r id name; do
  n=$((n + 1)); [ "$n" -le 6 ] || break
  gh api "repos/$R/actions/jobs/$id/logs" > "$out/log.raw" 2> /dev/null || echo "no log" > "$out/log.raw"
  { echo "Job: $name"; tool excerpt "$out/log.raw"; } > "$out/ci-$n.txt"
  tool secrets "$out/ci-$n.txt" > /dev/null || echo "Job: $name (log withheld)" > "$out/ci-$n.txt"
done < "$out/jobs.txt"
rm -f "$out/log.raw"
