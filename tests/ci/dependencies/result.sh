#!/usr/bin/env bash
# result.sh <folder with result.json of the candidate and input.json of the review> <file to write>: puts a cycle together and decides its state.
# JOBS: "name=result …" of its jobs. What they said comes in REASONS_<NAME>, the verdicts in VERDICT_*, the answers of the repairs in ANSWER_1
# and ANSWER_2. A job that failed and said nothing makes the cycle "unexplained": that halts everything (finish.sh).
. "$(dirname "$0")/lib.sh"
frame 5 "Putting the result together" "$@"
in=$1 file=$2; : "${TARGET:?}" "${JOBS:?}"
[ -s "$in/result.json" ] || jq -n --arg t "$TARGET" '{target: $t, state: "failed", reasons: []}' > "$in/result.json"
state=$(jq -r .state "$in/result.json"); echo '{"state":"","reasons":[]}' > "$in/decision"
if [ "$state" = ready ]; then
  state=failed
  if [ -s "$in/input.json" ] && [ -n "${SHA:-}" ] && [ "$(jq -r .commit "$in/input.json")" = "$SHA" ]; then
    state=$("$here/decide.sh" "$in/input.json" "$in/decision"); [ "$state" != ok ] || state=ready
  fi
fi
unexplained=()
for job in $JOBS; do
  name=${job%%=*} said=REASONS_$(tr '[:lower:]' '[:upper:]' <<< "${job%%=*}")
  case "${job#*=}" in failure | cancelled) [ -n "$(tr -d '[:space:]' <<< "${!said:-}")" ] || unexplained+=("$TARGET/$name") ;; esac
done
# What a repair says decides as well: an attack stays one, whatever the second round did.
for answer in "${ANSWER_1:-}" "${ANSWER_2:-}"; do
  [ -n "$answer" ] || continue
  said=$(ANSWER=$answer tool repaired | jq -r .state)
  case "$said" in withheld) state=withheld ;; suspicious) [ "$state" = withheld ] || state=suspicious ;; esac
done
[ -s "$in/input.json" ] || echo '{"unread":[]}' > "$in/input.json"
# The texts of a failed round matter only when no later one was green.
texts=""; case "$state" in ready | none | waiting) ;; *) texts=$(printf '%s\n' "${REASONS_CANDIDATE:-}" "${REASONS_OPEN:-}" "${REASONS_CI:-}" "${REASONS_ROUND1:-}" "${REASONS_ROUND2:-}" "${REASONS_SOURCES:-}"; for i in {1..12}; do said=REASONS_REVIEW$i; echo "${!said:-}"; done) ;; esac
jq --arg state "$state" --arg pull "${PULL:-}" --arg sha "${SHA:-}" --arg r "$texts" --arg u "${unexplained[*]:-}" --slurpfile d "$in/decision" --slurpfile i "$in/input.json" \
  '. + {state: $state, pull: $pull, sha: $sha, unread: $i[0].unread, seen: ($i[0].seen // ""), unexplained: ($u | split(" ") | map(select(. != ""))), reasons: (.reasons + $d[0].reasons + ($r | split("\n") | map(select(. != ""))) | reduce .[] as $x ([]; if index($x) then . else . + [$x] end))}' "$in/result.json" > "$file"
output state "$state"; echo "$TARGET: $state${unexplained[*]:+, without a reason: ${unexplained[*]}}"; jq -r '.reasons[]' "$file" | head -20
