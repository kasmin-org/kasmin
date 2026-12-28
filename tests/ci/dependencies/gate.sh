#!/usr/bin/env bash
# gate.sh: may this run do anything, may it publish, and is the last release complete? Outputs run, publish, unpublished.
# Only the schedule and a manual start by a maintainer on main of the original repository count – this decides where Claude is started from.
. "$(dirname "$0")/lib.sh"
frame 4 "Deciding whether this night may do anything" "$@"
run=true publish=false
[ "$R" = kasmin-org/kasmin ] && [ "$GITHUB_REF" = refs/heads/main ] || run=false
case "$GITHUB_EVENT_NAME" in
  schedule) [ "${MODE:-}" != on ] || publish=true ;;
  workflow_dispatch)
    role=$(gh api "repos/$R/collaborators/$GITHUB_TRIGGERING_ACTOR/permission" --jq .role_name 2> /dev/null || echo unknown)
    case "$role" in admin | maintain) ;; *) run=false; echo "Started by somebody who is no maintainer ($role)." ;; esac
    [ "${PUBLISH:-}" != true ] || publish=true ;;
  *) run=false ;;
esac
[ "${MODE:-}" != off ] || run=false
[ "$run" = true ] || publish=false
if [ "$publish" = true ]; then
  halted=$(gh api "repos/$R/issues?state=open&labels=dependency-automation&per_page=50" --jq "[.[] | select(.title == \"$HALTED\" and .user.login == \"github-actions[bot]\")][0].number // empty") || stop "The open issues could not be read."
  if [ -n "$halted" ]; then publish=false; echo "Halted by #$halted: a failure nobody has explained yet. Only a trial."; fi
fi
unpublished=""
if [ "$run" = true ]; then
  version=$(gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/VERSION?ref=main" | tr -d '[:space:]')
  gh api "repos/$R/releases/tags/v$version" --jq '.assets[].name' 2> /dev/null | grep -qx "kasmin-v$version.zip.sha256" || unpublished=$version
fi
output run "$run"; output publish "$publish"; output unpublished "$unpublished"
echo "run: $run, publish: $publish, KASMIN_DEPENDENCY_AUTOMATION: ${MODE:-not set}${unpublished:+, the release of $unpublished is not complete}"
