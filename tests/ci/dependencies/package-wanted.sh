#!/usr/bin/env bash
# package-wanted.sh [commit the automation has just merged]: output sha = the commit of develop to build dev-develop from, or nothing when
# the test package is current or the newest commit has not been tested.
. "$(dirname "$0")/lib.sh"
head=$(gh api "repos/$R/commits/develop" --jq .sha); is_sha "$head"
if [ "$(gh api "repos/$R/commits/dev-develop" --jq .sha 2> /dev/null || true)" = "$head" ]; then echo "dev-develop is current."; output sha ""; exit 0; fi
if [ "$head" != "${1:-}" ] && [ "$(gh api "repos/$R/actions/runs?head_sha=$head&status=success&per_page=50" --jq '[.workflow_runs[] | select(.name == "CI")] | length')" = 0 ]; then
  echo "The newest commit of develop has no green CI run."; output sha ""; exit 0
fi
output sha "$head"; echo "dev-develop is built from ${head::7}."
