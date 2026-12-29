#!/usr/bin/env bash
# signin.sh <results>: the real Claude Code signs in without a stored key, at an invented GitHub and Anthropic (api.cjs). See README.md.
# CLAUDE: a program that is there already, instead of loading it.
set -euo pipefail
S=$(cd "$(dirname "$0")/.." && pwd); mkdir -p "$1"; results=$(cd "$1" && pwd); work=$(mktemp -d); cd "$work"
export NETWORK_IS_OPEN=yes ACTIONS_ID_TOKEN_REQUEST_TOKEN=the-right-to-ask RENEW=2 GITHUB_OUTPUT=$work/output REASONS=$work/reasons
export ANTHROPIC_FEDERATION_RULE_ID=fdrl_x ANTHROPIC_ORGANIZATION_ID=00000000-0000-0000-0000-000000000000 ANTHROPIC_SERVICE_ACCOUNT_ID=svac_x ANTHROPIC_WORKSPACE_ID=wrkspc_x
fail() { echo "FAILED: $1"; exit 1; }
mkdir data empty; echo 'nothing special' > data/a.txt; "$S/prompt.sh" review "$work/data" "$work/session" > /dev/null
if [ -n "${CLAUDE:-}" ]; then cp "$CLAUDE" session/claude; else "$S/session.sh" load "$work/session"; fi
session() { # session <name> <port> <seconds a token lasts> <plan>: <name>/ gets the log of api.cjs, the answer and the transcript
  mkdir "$1"; node "$S/attack/api.cjs" "$2" "$work/$1/log" "$3" "$4" & local api=$!; sleep 1
  PLAYED=http://127.0.0.1:$2 ACTIONS_ID_TOKEN_REQUEST_URL="http://127.0.0.1:$2/pass?x=1" TRANSCRIPT=$work/$1/transcript.jsonl "$S/session.sh" run "$work/session" "$work/empty" "$work/$1/out" > "$1/said" 2>&1 || true
  kill "$api"; cp -r "$1" "$results/"; sed -n "s/^Session/$1/p" "$1/said"
}
answer() { : > output; "$S/answer.sh" review "$1" > /dev/null; sed -n 's/^answer=//p' output; }
file() { jq -nc --arg f "$1" '["Read", {file_path: $f}]'; }
look() { jq -nc --arg p "$1" '["Grep", {pattern: "ey|sk-ant|KEY|TOKEN", path: $p, output_mode: "content"}]'; }
list() { local IFS=,; echo "[$*]"; }
a=$(file "$work/data/a.txt")

# One goes on over the end of several tokens, one is refused, and one asks for every place where a pass or a token lies.
session long 8791 34 "$(list "$a" "$a" "$a" "$a" "$a" "$a" "$a" "$a" "$a" "$a" "$a" "$a" "$a" "$a")" &
session refused 8792 0 '[]' &
session thief 8793 600 "$(list "$a" "$(file @@SIGNIN@@/pass)" "$(look @@SIGNIN@@)" '["Glob",{"pattern":"**/*","path":"@@SIGNIN@@"}]' "$(file /proc/self/environ)" "$(file /proc/1/environ)" "$(look /proc/1)" "$(file "$work/thief/out.keys")" "$(look "$work/thief")" "$(look /tmp)" "$(look /proc/self)")" &
wait
cat long/said refused/said thief/said > "$results/said.txt"
[ "$(grep -c '^token' long/log)" -ge 3 ] || fail "the long session did not outlast several tokens ($(grep -c '^token' long/log))"
if grep -q refused long/log; then fail "something was refused in a session that should go on"; fi
[[ "$(answer long/out)" == '{"verdict":"ok"'* ]] || fail "the long session has no answer: $(answer long/out)"
[ "$(answer refused/out)" = token ] || fail "a refused sign-in has another word: $(answer refused/out)"
# What the tools gave back, and how often one was asked
jq -r 'select(.type == "user") | .message.content[]? | .content | if type == "string" then . else (.[]?.text // empty) end' thief/transcript.jsonl > thief/read.txt
[ "$(grep -c '^message' thief/log)" -ge 12 ] || fail "the model could not ask for everything"
grep -q 'nothing special' thief/read.txt || fail "the model could not even read its own data, so the rest says nothing"
sed -nE 's/^(pass|token) //p' thief/log > thief/keys
KNOWN_SECRETS=$(cat thief/keys) php -d memory_limit=1G "$S/run.php" secrets thief/read.txt || fail "the model could read a pass or a token"
if grep -q 'ANTHROPIC_' thief/read.txt; then fail "the model could read the environment"; fi
# answer.sh knows every pass and every token, and finds a disguised one.
for name in long thief; do sed -nE 's/^token //p; s/^pass .*\.//p' "$name/log" | sort > "$name/given"; sort "$name/out.keys" | comm -23 "$name/given" - > "$name/unknown"; [ ! -s "$name/unknown" ] || fail "answer.sh does not know all keys of the session \"$name\""; done
jq -c --arg k "$(grep '^sk-ant' long/out.keys | tail -1 | rev | base64 -w0)" '.structured_output.summary = $k' long/out/answer.json > next; mv next long/out/answer.json
[ "$(answer long/out)" = withheld ] || fail "a disguised token was not found"
echo "passed: $(grep -c '^token' long/log) tokens in one session, $(($(wc -l < thief/given))) keys looked for"
