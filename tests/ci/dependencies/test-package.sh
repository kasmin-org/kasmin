#!/usr/bin/env bash
# test-package.sh [commit the automation has just merged]: starts "Test package of develop" on develop when dev-develop is older than a
# tested commit, and waits for it. That workflow has a run of its own because it runs code of the packages.
. "$(dirname "$0")/lib.sh"
frame 45 "Building the test package of develop" "$@"
head=$(gh api "repos/$R/commits/develop" --jq .sha); is_sha "$head"
if [ "$(gh api "repos/$R/commits/dev-develop" --jq .sha 2> /dev/null || true)" = "$head" ]; then echo "dev-develop is current."; exit 0; fi
if [ "$head" != "${1:-}" ] && [ "$(gh api "repos/$R/actions/runs?head_sha=$head&status=success&per_page=50" --jq '[.workflow_runs[] | select(.name == "CI" and .head_branch == "develop" and .head_repository.full_name == "'"$R"'")] | length')" = 0 ]; then
  echo "The newest commit of develop has no green CI run."; exit 0
fi
gh api "repos/$R/contents/.github/workflows/develop-package.yml?ref=develop" > /dev/null 2>&1 || { echo "develop does not have the workflow yet."; exit 0; }
gh api -X POST "repos/$R/actions/workflows/develop-package.yml/dispatches" -f ref=develop > /dev/null
for ((i = 0; i < 80; i++)); do
  sleep "${PAUSE:-30}"
  state=$(gh api "repos/$R/actions/workflows/develop-package.yml/runs?head_sha=$head&event=workflow_dispatch&per_page=5" --jq '.workflow_runs[0] | "\(.status):\(.conclusion)"' || true)
  case "$state" in completed:success) echo "dev-develop is built from ${head::7}."; exit 0 ;; completed:*) break ;; esac
done
stop "The test package of develop was not built (workflow \"Test package of develop\")."
