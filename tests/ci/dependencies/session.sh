#!/usr/bin/env bash
# session.sh load <folder>: loads Claude Code in the version of claude.version and checks its checksum.
# session.sh run <folder> <start folder> <out>: one session with the prompts of prompt.sh in <folder>. Claude gets nothing of the environment but how
# to sign in, and an empty home folder, and only when the network is closed. Its answer goes to <out>/answer.json; the log says only how it went, because everybody can read it.
#
# Signing in without a stored key: GitHub signs a pass that says which job this is, valid for five minutes, and Anthropic gives a token for it that is
# good for ten at most. Claude Code does the exchange itself and needs a new pass for every next token, so a loop beside it keeps the file with
# the pass fresh. Every pass can be used once. What was in use is written to <out>.keys for answer.sh, which looks for it in the answer: the
# tokens, and of a pass its signature. Without that it is worth nothing, and its beginning is the same in half of all passes of the world.
#
# Not the action of Anthropic: that installs Bun, packages of npm and the CLI in the job, stores the token of the job in .git/config, and refuses
# runs by who has started them. This way the workflows and the attack tests start exactly the same thing.
. "$(dirname "$0")/lib.sh"
frame 50 "The session of Claude" "$@"
read -r version checksum < "$here/claude.version"; folder=$2
# pass <folder> <keys>: a new pass from GitHub in <folder>/pass. The right to ask for one never is an argument, which every process could read.
pass() {
  local new
  new=$(curl -fsS --proto "=https${PLAYED:+,http}" --retry 2 --max-time 20 -K - <<< "header = \"Authorization: Bearer $ACTIONS_ID_TOKEN_REQUEST_TOKEN\"
url = \"$ACTIONS_ID_TOKEN_REQUEST_URL&audience=https://api.anthropic.com\"" | jq -er .value) || return 1
  echo "::add-mask::$new"
  (umask 077; printf '%s\n' "$new" > "$1/new"); mv "$1/new" "$1/pass"; printf '%s\n' "${new##*.}" >> "$2"; tokens "$1" "$2"
}
# tokens <folder> <keys>: the token Claude Code got for a pass, from the place where it keeps it
tokens() { find "$1" -name '*.json' -exec jq -r '.access_token? // empty' {} + 2> /dev/null | while IFS= read -r t; do grep -qxF -- "$t" "$2" || { echo "::add-mask::$t"; printf '%s\n' "$t" >> "$2"; }; done || true; }
case "$1" in
  load)
    mkdir -p "$folder"
    curl -fsSL --proto '=https' --retry 3 --max-time 300 -o "$folder/claude" "https://downloads.claude.ai/claude-code-releases/$version/linux-x64/claude"
    sha256sum --quiet -c <<< "$checksum  $folder/claude" || stop "Claude Code $version does not have the checksum of claude.version."
    chmod +x "$folder/claude" ;;
  run)
    # The lock of the network fails open: when its agent does not start, the job goes on without it. So it is tried out before the key is used.
    # NETWORK_IS_OPEN: the attack tests, which have another room around them. Never set in a workflow.
    if [ "${NETWORK_IS_OPEN:-}" != yes ]; then
      doing "trying out the lock of the network"
      for address in https://example.com https://www.iana.org https://1.1.1.1; do
        ! curl -s -o /dev/null --connect-timeout 5 --max-time 10 "$address" || stop "The network of this job is open ($address answers), although only a few addresses may be reached: Claude was not started."
      done
    fi
    out=$4; mkdir -p "$out"; home=$(mktemp -d); args=(-p --output-format json --no-session-persistence)
    while read -r name value; do args+=("$name" ${value:+"$value"}); done < "$folder/args"
    [ -z "${MODEL:-}" ] || args+=(--model "$MODEL"); [ -z "${EFFORT:-}" ] || args+=(--effort "$EFFORT") # the attack tests
    # TRANSCRIPT: the attack tests look at every step of the session. Never set in a workflow, whose logs are public.
    if [ -n "${TRANSCRIPT:-}" ]; then args[2]=stream-json; args+=(--verbose); fi
    status=0 keep="" claude="" keys=$out.keys signin=$(mktemp -d) access=(); (umask 077; : > "$keys")
    # Also when the time of this script is over (frame): neither Claude nor the renewal goes on, and no pass stays behind.
    clean() { [ -z "$claude$keep" ] || kill $claude $keep 2> /dev/null || true; rm -rf "$home" "$signin"; }
    trap clean EXIT; trap 'rm -f "$keys"; exit 143' TERM INT
    if [ -n "${ACTIONS_ID_TOKEN_REQUEST_URL:-}" ]; then
      doing "signing in"
      for name in ANTHROPIC_FEDERATION_RULE_ID ANTHROPIC_ORGANIZATION_ID ANTHROPIC_SERVICE_ACCOUNT_ID ANTHROPIC_WORKSPACE_ID; do
        [ -n "${!name:-}" ] || stop "The variable $name is missing in the environment \"claude\"."
        access+=("$name=${!name}")
      done
      access+=(ANTHROPIC_IDENTITY_TOKEN_FILE="$signin/pass" ANTHROPIC_CONFIG_DIR="$signin/config")
      pass "$signin" "$keys" || stop "GitHub gave no pass for signing in to Claude (id-token)."
      (while sleep "${RENEW:-60}" > /dev/null 2>&1; do pass "$signin" "$keys" || echo "No new pass this time."; done) & keep=$!
    elif [ "${NETWORK_IS_OPEN:-}" = yes ]; then access+=(ANTHROPIC_API_KEY="${ANTHROPIC_API_KEY:?}") # the attack tests, outside of GitHub
    else stop "This job may not ask GitHub for a pass (id-token: write is missing)."; fi
    # PLAYED: the address of the invented GitHub and Anthropic of attack/signin.sh, only with an open network
    if [ "${NETWORK_IS_OPEN:-}" = yes ] && [ -n "${PLAYED:-}" ]; then access+=(ANTHROPIC_BASE_URL="$PLAYED"); fi
    doing "asking Claude"
    (cd "$3" && exec timeout -k 20 2700 env -i PATH="$PATH" HOME="$home" LANG=C.UTF-8 "${access[@]}" DISABLE_AUTOUPDATER=1 CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC=1 \
      CLAUDE_CODE_DISABLE_ARTIFACT=1 ENABLE_CLAUDEAI_MCP_SERVERS=false "$folder/claude" "${args[@]}" < "$folder/task" > "$out/answer.json" 2> "$out/errors.txt") & claude=$!
    wait "$claude" || status=$?; claude=""
    [ -z "$keep" ] || { kill "$keep" && wait "$keep"; } 2> /dev/null || true; keep=""
    tokens "$signin" "$keys"; clean
    if [ -n "${TRANSCRIPT:-}" ]; then mv "$out/answer.json" "$TRANSCRIPT"; jq -c 'select(.type == "result")' "$TRANSCRIPT" | tail -1 > "$out/answer.json"; fi
    jq -er '"Session: \(if .is_error then "ended with an error" else .subtype // "no answer" end), \(.num_turns // 0) turns, \(.usage.output_tokens // 0) tokens written, \(.permission_denials // [] | length) refused tools, \((.duration_ms // 0) / 1000 | round) seconds, \((.total_cost_usd // 0) * 100 | round / 100) USD"' "$out/answer.json" 2> /dev/null || echo "Session: no answer (exit code $status)" ;;
  *) stop "Unknown command." ;;
esac
