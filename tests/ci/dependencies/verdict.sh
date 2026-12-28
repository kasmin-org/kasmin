#!/usr/bin/env bash
# verdict.sh: hands the structured answer of Claude (VERDICT) on as one line, or nothing when it is no answer or holds an access key.
. "$(dirname "$0")/lib.sh"
frame 3 "Taking over the verdict of Claude" "$@"
file=$(mktemp); printf '%s' "${VERDICT:-}" > "$file"
if [ ! -s "$file" ]; then echo "Claude gave no answer."; exit 0; fi
tool secrets "$file" || { echo "The answer is withheld."; exit 1; }
line=$(jq -ce 'select(type == "object") | {verdict, read, summary, reasons}' "$file") || { echo "The answer has another form."; exit 1; }
output verdict "$line"; jq -r '"Verdict: \(.verdict), files read: \(.read | length), findings: \(.reasons | length)"' <<< "$line"
