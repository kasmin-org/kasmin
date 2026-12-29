#!/usr/bin/env bash
# wait-ci.sh <commit> <branch> <out>: waits for the run "CI" of the pull request with this commit. Outputs ci=green|red and counts (the numbers of
# tests, assertions and skipped tests). When it is red, the log excerpts of the failed jobs lie in <out> – for the repair, so without
# anything that looks like an access key.
. "$(dirname "$0")/lib.sh"
frame 95 "Waiting for the CI" "$@"
sha=$1 branch=$2 out=$3; mkdir -p "$out"; is_sha "$sha" || stop "Unexpected commit."
wait_for_run "$sha" CI "$branch"
[ -n "$RUN" ] || stop "GitHub started no CI run for the pull request."
# Only red checks are repaired. A run that was cancelled, waits for an approval or never ended says nothing about the update.
case "$CONCLUSION" in success | failure) ;; *) stop "CI $RUN ended with \"$CONCLUSION\": it says nothing about the update." ;; esac
gh api --paginate "repos/$R/actions/runs/$RUN/jobs?per_page=100" --jq '.jobs[] | "\(.id)\t\(.conclusion)\t\(.name)"' > "$out/all.txt"
job=$(awk -F'\t' '$3 == "Tests (PHP 8.5, mysql:8.4)" {print $1}' "$out/all.txt" | head -1)
if [ -n "$job" ] && download "repos/$R/actions/jobs/$job/logs" "$out/log.raw"; then output counts "$(tool counts "$out/log.raw")"; else echo "::warning::No log of the tests, so their number is not known."; fi
awk -F'\t' '$2 == "failure" || $2 == "timed_out" || $2 == "cancelled" {print $1 " " $3}' "$out/all.txt" > "$out/jobs.txt"; rm -f "$out/all.txt" "$out/log.raw"
if [ "$CONCLUSION" = success ]; then output ci green; echo "CI $RUN: green"; exit 0; fi
output ci red
echo "CI $RUN ended with $CONCLUSION. Red: $(cut -d' ' -f2- "$out/jobs.txt" | paste -sd, -)" | tee -a "${REASONS:-/dev/null}"
n=0
while read -r id name; do
  n=$((n + 1)); [ "$n" -le 6 ] || break
  download "repos/$R/actions/jobs/$id/logs" "$out/log.raw" || { echo "::warning::No log of the job \"$name\"."; echo "no log" > "$out/log.raw"; }
  { echo "Job: $name"; tool excerpt "$out/log.raw"; } > "$out/ci-$n.txt"
  tool secrets "$out/ci-$n.txt" > /dev/null || echo "Job: $name (log withheld)" > "$out/ci-$n.txt"
done < "$out/jobs.txt"
rm -f "$out/log.raw"
