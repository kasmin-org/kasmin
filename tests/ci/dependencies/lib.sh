#!/usr/bin/env bash
# lib.sh: shared by the scripts of the nightly dependency updates. Sourced, never run.
set -euo pipefail
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
R=${GITHUB_REPOSITORY:?}
export BRANCHES=automation/dependencies # every branch of the automation begins with it
tool() { php "$here/run.php" "$@"; }
stop() { echo "::error::$1"; [ -z "${REASONS:-}" ] || echo "$1" >> "$REASONS"; exit 1; }
output() { echo "$1=$2" >> "${GITHUB_OUTPUT:-/dev/stdout}"; }
is_sha() { [[ "$1" =~ ^[0-9a-f]{40}$ ]]; }
# The GitHub App as author. APP_SLUG and GH_TOKEN come from actions/create-github-app-token.
as_app() {
  local id
  id=$(gh api "users/${APP_SLUG:?}%5Bbot%5D" --jq .id)
  export GIT_AUTHOR_NAME="${APP_SLUG}[bot]" GIT_AUTHOR_EMAIL="${id}+${APP_SLUG}[bot]@users.noreply.github.com"
  export GIT_COMMITTER_NAME=$GIT_AUTHOR_NAME GIT_COMMITTER_EMAIL=$GIT_AUTHOR_EMAIL
}
TRAILER='Co-Authored-By: Claude <noreply@anthropic.com>'
export TRAILER
# push <commit> <branch>: a new branch or a fast-forward, never forced. The token stays out of the configuration of git.
push() {
  local auth
  auth=$(printf 'x-access-token:%s' "$GH_TOKEN" | base64 -w0)
  echo "::add-mask::$auth"
  GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=http.https://github.com/.extraheader GIT_CONFIG_VALUE_0="Authorization: Basic $auth" \
    git push -q "https://github.com/$R.git" "$1:refs/heads/$2"
}
# apply_patch <file>: into the index and the working copy
apply_patch() { git apply --index --binary --whitespace=nowarn "$1"; }
