#!/usr/bin/env bash
# wait-release.sh <version>: waits until "Release packages" has published the release.
. "$(dirname "$0")/lib.sh"
frame 35 "Waiting for the package of the release" "$@"
version=$1
for ((i = 0; i < 60; i++)); do
  if gh api "repos/$R/releases/tags/v$version" --jq '.assets[].name' 2> /dev/null | grep -qx "kasmin-v$version.zip.sha256"; then echo "v$version is published."; exit 0; fi
  state=$(gh api "repos/$R/actions/runs?event=push&branch=v$version&per_page=10" --jq '[.workflow_runs[] | select(.name == "Release packages")][0].conclusion // ""' 2> /dev/null || true)
  [[ "$state" =~ ^(failure|cancelled|timed_out)$ ]] && break
  sleep "${PAUSE:-30}"
done
stop "The tag v$version is set, but its package was not published (workflow \"Release packages\")."
