#!/usr/bin/env bash
# gate.sh: may this run do anything, may it publish, and is the last release complete? Outputs run, publish, unpublished.
# MODE is the repository variable KASMIN_DEPENDENCY_AUTOMATION: "on" = every night, with publishing; "trial" = every night, nothing is merged;
# "off" = nothing, not even by hand; anything else, also a missing one = "manual": only when somebody starts it.
# Only the schedule and a manual start by a maintainer on main of the original repository count – this decides where Claude is started from.
. "$(dirname "$0")/lib.sh"
frame 4 "Deciding whether this night may do anything" "$@"
run=true publish=false
case "${MODE:-}" in on | trial | off) ;; *) MODE=manual ;; esac
[ "$R" = kasmin-org/kasmin ] && [ "$GITHUB_REF" = refs/heads/main ] || run=false
case "$GITHUB_EVENT_NAME" in
  schedule)
    [ "$MODE" != on ] || publish=true
    [ "$MODE" != manual ] || run=false ;;
  workflow_dispatch)
    role=$(gh api "repos/$R/collaborators/$GITHUB_TRIGGERING_ACTOR/permission" --jq .role_name 2> /dev/null || echo unknown)
    case "$role" in admin | maintain) ;; *) run=false; echo "Started by somebody who is no maintainer ($role)." ;; esac
    [ "${PUBLISH:-}" != true ] || publish=true ;;
  *) run=false ;;
esac
[ "$MODE" != off ] || run=false
[ "$run" = true ] || publish=false
if [ "$publish" = true ]; then
  halted=$(gh api "repos/$R/issues?state=open&labels=dependency-automation&per_page=50" --jq "[.[] | select(.title == \"$HALTED\" and .user.login == \"github-actions[bot]\")][0].number // empty") || stop "The open issues could not be read."
  if [ -n "$halted" ]; then publish=false; echo "Halted by #$halted. Only a trial until a person has closed it."; fi
fi
unpublished=""
if [ "$run" = true ]; then
  version=$(gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/VERSION?ref=main" | tr -d '[:space:]')
  [[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || stop "VERSION of main could not be read."
  # Only "not found" means that there is none; an outage of GitHub says nothing about the release.
  answer=$(mktemp)
  if assets=$(gh api "repos/$R/releases/tags/v$version" --jq '.assets[].name' 2> "$answer"); then grep -qx "kasmin-v$version.zip.sha256" <<< "$assets" || unpublished=$version
  elif grep -q 'HTTP 404' "$answer"; then unpublished=$version
  else stop "GitHub gave no answer about the release v$version."; fi
fi
output run "$run"; output publish "$publish"; output unpublished "$unpublished"
echo "run: $run, publish: $publish, KASMIN_DEPENDENCY_AUTOMATION: $MODE${unpublished:+, the release of $unpublished is not complete}"
