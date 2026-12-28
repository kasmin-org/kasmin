#!/usr/bin/env bash
# result.sh <folder with result.json of the candidate and input.json of the sources> <file to write>: puts a cycle together and decides
# its state. The texts of the jobs come in REASONS_*, the verdicts in VERDICT_*.
. "$(dirname "$0")/lib.sh"
frame 5 "Putting the result together" "$@"
in=$1 file=$2; : "${TARGET:?}"
if [ ! -s "$in/result.json" ]; then
  jq -n --arg t "$TARGET" '{target: $t, state: "failed", reasons: ["The updates could not be resolved (job \"Which versions\")."]}' > "$file"; output state failed; exit 0
fi
state=$(jq -r .state "$in/result.json"); echo '{"state":"","reasons":[]}' > "$in/decision"
if [ "$state" = ready ]; then
  state=failed
  if [ -s "$in/input.json" ] && [ -n "${SHA:-}" ] && [ "$(jq -r .commit "$in/input.json")" = "$SHA" ]; then
    state=$("$here/decide.sh" "$in/input.json" "$in/decision"); [ "$state" != ok ] || state=ready
  fi
fi
[ -s "$in/input.json" ] || echo '{"unread":[]}' > "$in/input.json"
# The texts of a failed round matter only when no later one was green.
texts=""; [ "$state" != failed ] || texts=$(printf '%s\n' "${REASONS_OPEN:-}" "${REASONS_CI:-}" "${REASONS_1:-}" "${REASONS_2:-}" "${REASONS_SOURCES:-}")
jq --arg state "$state" --arg pull "${PULL:-}" --arg sha "${SHA:-}" --arg r "$texts" --slurpfile d "$in/decision" --slurpfile i "$in/input.json" \
  '. + {state: $state, pull: $pull, sha: $sha, unread: $i[0].unread, reasons: (.reasons + $d[0].reasons + ($r | split("\n") | map(select(. != ""))))}' "$in/result.json" > "$file"
output state "$state"; echo "$TARGET: $state"; jq -r '.reasons[]' "$file" | head -20
