#!/usr/bin/env bash
# lib.sh: shared by the scripts of the nightly dependency updates. Sourced, never run.
set -euo pipefail
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
R=${GITHUB_REPOSITORY:-kasmin-org/kasmin}
export BRANCHES=automation/dependencies # every branch of the automation begins with it
# May Claude read packages (never repair anything) when no pull request of Dependabot started the run? "no": the pull request then waits for a
# maintainer. This is the only place that decides it (sources.sh hands it on as "ai").
export REVIEW_WITHOUT_DEPENDABOT=no
# The issue that stops all publishing until a person closes it (report.sh, gate.sh).
export HALTED="Dependency automation is halted: a failure without a reason"
# LIMIT=<seconds> in front of it: for what comes from outside and could be made to take forever.
tool() { ${LIMIT:+timeout -k 5 "$LIMIT"} php -d memory_limit=1G -d display_errors=stderr "$here/run.php" "$@"; }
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
# changed [arguments of git diff]: what git says has changed, in the one form the guard reads
changed() { git -c core.quotepath=off -c diff.noprefix=false -c diff.mnemonicPrefix=false diff --binary --no-renames --no-ext-diff --no-textconv --no-color --src-prefix=a/ --dst-prefix=b/ "$@"; }
# checked_patch <kind> <patch> <file to write> [file with further allowed paths]: applies the patch to a copy of the index, checks what git
# itself finds changed there, and writes that. Only this second patch is ever used – what the first one hides or says twice is gone.
checked_patch() {
  local kind=$1 patch=$2 clean=$3 index problems
  shift 3
  : > "$clean"; [ -s "$patch" ] || return 0
  index=$(mktemp -u); cp "$(git rev-parse --git-path index)" "$index"
  if ! GIT_INDEX_FILE=$index git apply --cached --binary --whitespace=nowarn "$patch" 2> "$clean.log"; then rm -f "$index"; stop "The change ($kind) cannot be applied."; fi
  GIT_INDEX_FILE=$index changed --cached HEAD > "$clean"; rm -f "$index" "$clean.log"
  problems=$(tool guard "$kind" "$clean" "$@") || stop "The change ($kind) is refused: $(paste -sd';' <<< "$problems" | sed 's/;/; /g')"
}
# wait_for_run <commit> <name>: sets RUN and CONCLUSION of the newest run with this name for a pull request with the commit
wait_for_run() {
  local state="" i
  RUN="" CONCLUSION=""
  for ((i = 0; i < ${TRIES:-90}; i++)); do
    read -r RUN state < <(gh api "repos/$R/actions/runs?head_sha=$1&event=pull_request&per_page=30" --jq "[.workflow_runs[] | select(.name == \"$2\")][0] | \"\\(.id // \"\") \\(.status // \"\"):\\(.conclusion // \"\")\"" || true) || true
    if [[ "$state" == completed:* ]]; then CONCLUSION=${state#completed:}; return 0; fi
    if [[ ! "$RUN" =~ ^[0-9]+$ ]]; then RUN=""; [ "$i" -lt 15 ] || return 0; fi
    sleep "${PAUSE:-60}"
  done
  # shellcheck disable=SC2034 # read by the scripts that call this
  CONCLUSION=timeout
}
