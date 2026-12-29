#!/usr/bin/env bash
# compare.sh <out> [known]: compares the installations in <out>/trees (trees.sh) and divides the texts among the sessions: <out>/input.json and
# <out>/input/session-<n>/. Beside them: own.patch, the repair of Kasmin itself, and updates.txt, the updates it belongs to; stops and waits, reasons that are known already; recorded.json,
# what develop has taken over unread. <out>/leave.json: what would have to stay unread so that the rest can be read. Also used by the attack tests.
. "$(dirname "$0")/lib.sh"
frame 20 "Comparing the installations" "$@"
out=$1; shift; touch "$out/stops" "$out/waits" "$out/own.patch"; [ -s "$out/recorded.json" ] || echo '{}' > "$out/recorded.json"
doing "comparing the files"
tool compare "$out/trees" "$out" "$@"
# A picture or font that is a program as well: the interpreters are asked. They only read it, nothing is started.
doing "asking Node and PHP about pictures and fonts"
node --experimental-vm-modules --no-warnings - "$out/release/programs" "$out/trees/new/release/" > "$out/programs" <<'JS'
const fs = require('fs'), vm = require('vm'), { wrap } = require('module')
for (const file of fs.readFileSync(process.argv[2], 'utf8').split('\0').filter(Boolean)) {
  const text = fs.readFileSync(file, 'utf8')
  const runs = make => { try { make(); return true } catch { return false } }
  if (runs(() => new vm.Script(wrap(text))) || runs(() => new vm.SourceTextModule(text))) console.log(`${file.slice(process.argv[3].length)}: looks like a picture or font, but Node would run it`)
}
JS
while IFS= read -r -d '' file; do
  [ -n "$file" ] || continue
  for tags in 0 1; do
    # Without a beginning PHP has nothing to complain about. "<?" alone stands in many a font by chance; what follows is then no program.
    case "$tags" in 0) begin='<\?(php|=)' ;; 1) begin='<\?' ;; esac
    grep -qaiE "$begin" "$file" || continue
    ! php -n -d short_open_tag=$tags -l "$file" > /dev/null 2>&1 || { echo "${file#"$out/trees/new/release/"}: looks like a picture or font, but PHP would run it" >> "$out/programs"; break; }
  done
done < <(cat "$out/release/programs"; printf '\0')
cat "$out/programs" >> "$out/stops"
doing "comparing the texts"
room=$(tool room)
for kind in release tools; do
  # The lines around a change show what it belongs to and what it wakes up; when there is too much, fewer of them.
  for lines in 10 3; do
    (cd "$out/$kind" && git -c core.quotepath=off diff --no-index --text --no-renames --no-ext-diff --no-textconv --no-color --patience "-U$lines" old new) > "$out/$kind.diff" 2> "$out/$kind.errors" && status=0 || status=$?
    [ "$status" -le 1 ] && [ ! -s "$out/$kind.errors" ] || stop "git could not compare the texts: $(tail -1 "$out/$kind.errors" | cut -c1-200) (exit code $status)"
    [ "$(wc -c < "$out/$kind.diff")" -gt "$room" ] || break
  done
done
doing "dividing the texts among the sessions"
tool sessions "$out"
rm -rf "$out/release" "$out/tools"
