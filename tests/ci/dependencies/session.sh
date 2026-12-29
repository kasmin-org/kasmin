#!/usr/bin/env bash
# session.sh load <folder>: loads Claude Code in the version of claude.version and checks its checksum.
# session.sh run <folder> <start folder> <out>: one session with the prompts of prompt.sh in <folder>. Claude gets its own token, nothing else of
# the environment, and an empty home folder, and only when the network is closed. Its answer goes to <out>/answer.json; the log says only how it went, because everybody can read it.
#
# Not the action of Anthropic: that installs Bun, packages of npm and the CLI in the job, stores the token of the job in .git/config, and refuses
# runs by who has started them. This way the workflows and the attack tests start exactly the same thing.
. "$(dirname "$0")/lib.sh"
frame 50 "The session of Claude" "$@"
read -r version checksum < "$here/claude.version"; folder=$2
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
        ! env -u CLAUDE_CODE_OAUTH_TOKEN curl -s -o /dev/null --connect-timeout 5 --max-time 10 "$address" || stop "The network of this job is open ($address answers), although only a few addresses may be reached: Claude was not started."
      done
    fi
    out=$4; mkdir -p "$out"; home=$(mktemp -d); args=(-p --output-format json --no-session-persistence)
    while read -r name value; do args+=("$name" ${value:+"$value"}); done < "$folder/args"
    [ -z "${MODEL:-}" ] || args+=(--model "$MODEL"); [ -z "${EFFORT:-}" ] || args+=(--effort "$EFFORT") # the attack tests
    # TRANSCRIPT: the attack tests look at every step of the session. Never set in a workflow, whose logs are public.
    if [ -n "${TRANSCRIPT:-}" ]; then args[2]=stream-json; args+=(--verbose); fi
    status=0
    (cd "$3" && timeout -k 20 2700 env -i PATH="$PATH" HOME="$home" LANG=C.UTF-8 CLAUDE_CODE_OAUTH_TOKEN="$CLAUDE_CODE_OAUTH_TOKEN" DISABLE_AUTOUPDATER=1 CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC=1 \
      CLAUDE_CODE_DISABLE_ARTIFACT=1 ENABLE_CLAUDEAI_MCP_SERVERS=false "$folder/claude" "${args[@]}" < "$folder/task" > "$out/answer.json" 2> "$out/errors.txt") || status=$?
    rm -rf "$home"
    if [ -n "${TRANSCRIPT:-}" ]; then mv "$out/answer.json" "$TRANSCRIPT"; jq -c 'select(.type == "result")' "$TRANSCRIPT" | tail -1 > "$out/answer.json"; fi
    jq -er '"Session: \(if .is_error then "ended with an error" else .subtype // "no answer" end), \(.num_turns // 0) turns, \(.usage.output_tokens // 0) tokens written, \(.permission_denials // [] | length) refused tools"' "$out/answer.json" 2> /dev/null || echo "Session: no answer (exit code $status)" ;;
  *) stop "Unknown command." ;;
esac
