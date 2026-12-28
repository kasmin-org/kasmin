#!/usr/bin/env bash
# compare.sh <out> <file with reasons to stop> [known]: compares the installations in <out>/trees – old/release, new/release, old/tools, new/tools,
# and with "known" known/release and known/tools – and divides the texts among the sessions: <out>/input.json and <out>/input/session-<n>/.
# <out>/own.patch: the repair of Kasmin itself. Used by review.sh and by the attack tests.
. "$(dirname "$0")/lib.sh"
frame 20 "Comparing the installations" "$@"
out=$1 stops=$2; shift 2
doing "comparing the files"
tool compare "$out/trees" "$out" "$@"
# Would Node run a file that is no text? Compiled only, never started.
doing "asking Node about binary files"
node --experimental-vm-modules --no-warnings - "$out/release/programs" "$out/trees/new/release/" > "$out/programs" <<'JS'
const fs = require('fs'), vm = require('vm')
for (const file of fs.readFileSync(process.argv[2], 'utf8').split('\0').filter(Boolean)) {
  const text = fs.readFileSync(file, 'utf8')
  const runs = make => { try { make(); return true } catch { return false } }
  if (runs(() => new vm.Script(text)) || runs(() => new vm.SourceTextModule(text))) console.log(`${file.slice(process.argv[3].length)}: looks like no text, but Node would run it`)
}
JS
mapfile -t stops < <(cat "$stops" "$out/programs" | grep . || true)
doing "comparing the texts"
most=$(tool most)
for kind in release tools; do
  # The lines around a change show what it belongs to and what it wakes up; when there is too much, fewer of them.
  for lines in 10 3; do
    (cd "$out/$kind" && git -c core.quotepath=off diff --no-index --text --no-renames --no-ext-diff --no-textconv --no-color --patience "-U$lines" old new) > "$out/$kind.diff" 2> "$out/$kind.errors" || [ $? = 1 ]
    [ ! -s "$out/$kind.errors" ] || { cat "$out/$kind.errors" >&2; exit 1; }
    [ "$(cat "$out/$kind.diff" "$out/own.patch" | wc -c)" -gt "$most" ] || break
  done
done
doing "dividing the texts among the sessions"
tool sessions "$out" "${stops[@]}"
rm -rf "$out/release" "$out/tools"
