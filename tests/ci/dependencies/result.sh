#!/usr/bin/env bash
# result.sh <folder with the artifacts of a cycle> <out>: puts everything together as result-<branch>.json and decides the state.
. "$(dirname "$0")/lib.sh"
in=$1 out=$2; mkdir -p "$out"; : "${TARGET:?}"
result="$in/candidate-$TARGET/result.json"
if [ ! -s "$result" ]; then
  jq -n --arg t "$TARGET" '{target: $t, state: "failed", reasons: ["The updates could not be resolved (job \"Which versions\")."]}' > "$out/result-$TARGET.json"; output state failed; exit 0
fi
state=$(jq -r .state "$result"); echo '{"state":"","reasons":[]}' > "$out/verdict"; echo '{"omitted":[]}' > "$out/input"
if [ "$state" = ready ]; then
  state=failed
  if [ -n "${SHA:-}" ] && [ -s "$in/review-$TARGET/input.json" ]; then
    cp "$in/review-$TARGET/input.json" "$out/input"
    mkdir -p "$out/verdicts"; cp "$in"/verdict-"$TARGET"-*/verdict-*.json "$out/verdicts/" 2> /dev/null || true
    tool verdict "$out/verdicts" "${COUNT:?}" "$out/input" > "$out/verdict"
    state=$(jq -r .state "$out/verdict"); [ "$state" != ok ] || state=ready
  fi
fi
# The reasons of a failed round matter only when no later one was green.
: > "$out/reasons"
if [ "$state" = failed ]; then cat "$in"/reasons-"$TARGET"-*/*.txt > "$out/reasons" 2> /dev/null || true; fi
jq --arg state "$state" --arg pull "${PULL:-}" --arg sha "${SHA:-}" --rawfile r "$out/reasons" --slurpfile v "$out/verdict" --slurpfile i "$out/input" \
  '. + {state: $state, pull: $pull, sha: $sha, omitted: $i[0].omitted, reasons: (.reasons + $v[0].reasons + ($r | split("\n") | map(select(. != ""))))}' "$result" > "$out/result-$TARGET.json"
output state "$state"; output sha "${SHA:-}"; output version "$(jq -r .version "$result")"
rm -rf "$out/verdict" "$out/input" "$out/reasons" "$out/verdicts"; echo "$TARGET: $state"
