#!/usr/bin/env bash
# decide.sh <input.json> <out>: the decision about the package sources, from the programs (input.json) and the verdicts of the sessions in
# VERDICT_1 … VERDICT_12. AI=true: Claude has read them. Without it (no pull request of Dependabot) only what the programs find harmless
# goes on. The cycle asks it for the report, the release job asks it again for itself.
. "$(dirname "$0")/lib.sh"
tool decide "$1" "${AI:-false}" "${COUNTS_FIRST:-}" "${COUNTS_LAST:-}" > "$2"
jq -r .state "$2"
