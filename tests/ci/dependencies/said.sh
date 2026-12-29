#!/usr/bin/env bash
# said.sh: hands the lines the scripts wrote to REASONS on as the output "reasons" of the job, also when a script stopped.
. "$(dirname "$0")/lib.sh"
mark="end-$(od -An -N12 -tx1 /dev/urandom | tr -d ' \n')"
{ echo "reasons<<$mark"; head -c 20000 "${REASONS:?}"; echo; echo "$mark"; } >> "$GITHUB_OUTPUT"
