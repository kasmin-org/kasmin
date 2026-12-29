#!/usr/bin/env bash
# answer.sh <review|repair> <out of session.sh> [claude.patch]: hands the answer of a session on as the output "answer": one line of JSON in the
# form that was asked for, or one word why there is none (Answer.php). KNOWN_SECRETS: the keys of the job, to which come those of the session
# (<out>.keys) – when one of them, in any disguise, or anything like a key is in the answer or in the change, both are withheld. Runs beside a
# key: reads only these files and starts no git.
. "$(dirname "$0")/lib.sh"
frame 3 "Taking over the answer of Claude" "$@"
kind=$1 answer=$2/answer.json patch=${3:-}
[ ! -f "$2.keys" ] || { KNOWN_SECRETS="${KNOWN_SECRETS:-}"$'\n'"$(cat "$2.keys")"; export KNOWN_SECRETS; }
word=$(tool answer "$kind" "$answer")
if ! tool secrets "$answer" ${patch:+"$patch"} > /dev/null; then word=withheld; fi
if [ -n "$patch" ] && [[ "$word" != \{* || "$(jq -r '.changed and .instruction == ""' <<< "$word")" != true ]]; then : > "$patch"; fi # never half a repair
output answer "$word"
if [[ "$word" == \{* ]]; then jq -r 'del(.reasons, .reason, .unsure, .summary, .instruction) | tojson' <<< "$word" | cut -c1-300; else echo "No answer: $word"; fi
