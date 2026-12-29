#!/usr/bin/env bash
# lib.sh: shared by the scripts of the nightly dependency updates. Sourced, never run.
set -euo pipefail
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# Only session.sh may ask GitHub for a pass (id-token); the runner gives every step of the job the right to.
[ "$(basename "$0")" = session.sh ] || unset ACTIONS_ID_TOKEN_REQUEST_URL ACTIONS_ID_TOKEN_REQUEST_TOKEN
R=${GITHUB_REPOSITORY:-kasmin-org/kasmin}
export BRANCHES=automation/dependencies # every branch of the automation begins with it
# frame <minutes> <name of the step> "$@": the first line of every script. It runs the script itself as a second process and turns whatever ends
# that one – an error, a warning of PHP, no memory, a full disk, the time – into a sentence with the name of the step, unless the script has
# given a reason of its own (LIMIT: other seconds, for the tests). So a failure without a reason (finish.sh) did not come from our scripts.
frame() {
  local minutes=$1 name=$2 status=0 before why
  shift 2
  [ "${FRAMED:-}" != "$0" ] || return 0
  [ -z "${REASONS:-}" ] || touch "$REASONS"
  before=$(wc -c < "${REASONS:-/dev/null}"); DOING=$(mktemp); export DOING
  FRAMED=$0 timeout -k 20 "${LIMIT:-$((minutes * 60))}" bash "$0" "$@" 2> "$DOING.errors" || status=$?
  cat "$DOING.errors" >&2
  if [ "$status" != 0 ] && [ "$(wc -c < "${REASONS:-/dev/null}")" = "$before" ]; then
    case "$status" in 124 | 137) why="it was ended after $minutes minutes, or because there was no memory left" ;; *) why=$({ grep -vE '^($|#[0-9]|Stack trace|npm error A complete log|npm notice|install \[)' "$DOING.errors" || true; } | tail -2 | paste -sd' ' | sed 's/.*The reason: //' | cut -c1-400) ;; esac
    stop "$name: failed$(sed 's/^/ at "/; s/$/"/' "$DOING"). ${why:-It gave no reason (exit code $status).}"
  fi
  rm -f "$DOING" "$DOING.errors"; exit "$status"
}
doing() { echo "$1" > "${DOING:-/dev/null}"; } # doing <what>: for the message, when it goes wrong
# The two switches of the automation. Each is decided here and nowhere else.
#
# Does a repaired update of main wait for a person although the CI and the sessions found nothing? "no": it is released in the same night. The
# only readers of the repair are then two sessions that see nothing else (Review.php), and each of them can stop it.
export REPAIRED_MAIN_WAITS=no
# May develop take an update although something in it could not be read (compiled code, too much text)? "yes": what stayed unread is written
# down in unread.json (candidate.sh), and no release is built while main has an entry in it (release.yml).
export DEVELOP_MAY_STAY_UNREAD=yes
# The issue that stops all publishing until a person closes it (report.sh, gate.sh).
export HALTED="Dependency automation is halted"
tool() { XDEBUG_MODE=off php -d memory_limit=1G -d display_errors=stderr "$here/run.php" "$@"; }
stop() { echo "::error::$1"; [ -z "${REASONS:-}" ] || echo "$1" >> "$REASONS"; exit 1; }
# download <address> <file>: an answer as it is – a log, an archive. Newer versions of gh refuse whatever holds an escape character (every coloured
# log does) unless they are told otherwise; older ones do not know the option.
download() {
  local as_it_is=() help
  help=$(gh api --help 2>&1 || true); [[ "$help" != *--allow-escape-sequences* ]] || as_it_is=(--allow-escape-sequences)
  gh api "${as_it_is[@]}" "$1" > "$2"
}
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
  local kind=$1 patch=$2 clean=$3 index problems versions path
  shift 3
  : > "$clean"; [ -s "$patch" ] || return 0
  index=$(mktemp -u); cp "$(git rev-parse --git-path index)" "$index"
  if ! GIT_INDEX_FILE=$index git apply --cached --binary --whitespace=nowarn "$patch" 2> "$clean.log"; then rm -f "$index"; stop "The change ($kind) cannot be applied."; fi
  GIT_INDEX_FILE=$index changed --cached HEAD > "$clean"; versions=$(mktemp -d)
  while IFS= read -r path; do
    mkdir -p "$(dirname "$versions/before/$path")" "$(dirname "$versions/after/$path")"
    git show "HEAD:$path" > "$versions/before/$path" 2> /dev/null || true
    GIT_INDEX_FILE=$index git show ":$path" > "$versions/after/$path" 2> /dev/null || true
  done < <(tool paths "$clean")
  rm -f "$index" "$clean.log"
  problems=$(tool guard "$kind" "$clean" "$versions" "$@") || stop "The change ($kind) is refused: $(paste -sd';' <<< "$problems" | sed 's/;/; /g')"
}
# wait_for_run <commit> <name> <branch>: sets RUN and CONCLUSION of the newest run with this name for our pull request. Anybody can open one of
# their own with the same commit, so the branch has to be in this repository.
wait_for_run() {
  local state="" i
  RUN="" CONCLUSION=""
  for ((i = 0; i < ${TRIES:-90}; i++)); do
    read -r RUN state < <(gh api "repos/$R/actions/runs?head_sha=$1&branch=$3&event=pull_request&per_page=100" --jq "[.workflow_runs[] | select(.name == \"$2\" and .head_branch == \"$3\" and .head_repository.full_name == \"$R\")][0] | \"\\(.id // \"\") \\(.status // \"\"):\\(.conclusion // \"\")\"" || true) || true
    if [[ "$state" == completed:* ]]; then CONCLUSION=${state#completed:}; return 0; fi
    if [[ ! "$RUN" =~ ^[0-9]+$ ]]; then RUN=""; [ "$i" -lt 15 ] || return 0; fi
    sleep "${PAUSE:-60}"
  done
  # shellcheck disable=SC2034 # read by the scripts that call this
  CONCLUSION=timeout
}
