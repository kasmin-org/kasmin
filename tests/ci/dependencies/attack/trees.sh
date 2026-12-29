#!/usr/bin/env bash
# trees.sh: hostile packages from the attack tests, installed by the real npm and Composer, and the real review.sh and decide.sh. Whatever gets
# installed has to be shown. No network outside of this computer: an invented registry, and an invented GitHub (gh). Run by
# tests/Unit/Ci/DependencyScriptsTest.php and by "run.sh static"; prints "ok" at the end.
set -euo pipefail
dir=$(mktemp -d); mkdir "$dir/bin" "$dir/packages"; cp -r "$(cd "$(dirname "$0")/../.." && pwd)" "$dir/ci"; S=$dir/ci/dependencies; case=start
trap 'kill "$registry" 2> /dev/null || true; rm -rf "$dir"' EXIT
node "$S/attack/packages.cjs" "$dir/packages" & registry=$!
for ((i = 0; i < 100; i++)); do [ ! -s "$dir/packages/port" ] || break; sleep 0.1; done
export HOME=$dir PATH=$dir/bin:$PATH PACKAGES=$dir/packages GITHUB_OUTPUT=$dir/output REASONS=$dir/reasons GITHUB_REPOSITORY=o/r GH_TOKEN=x COMPOSER_HOME=$dir/home COMPOSER_CACHE_DIR=$dir/packages/composer
npm_config_registry="http://127.0.0.1:$(cat "$dir/packages/port")/"; export npm_config_registry npm_config_cache=$dir/cache npm_config_update_notifier=false
# The wrapper needs sudo; here it only runs the command. It has a test of its own (closed.sh, DependencyScriptsTest).
printf '#!/usr/bin/env bash\nwhile [ "$1" != -- ]; do shift; done; shift\nexec "$@"\n' > "$dir/ci/closed.sh"
cat > "$dir/bin/gh" <<'GH'
#!/usr/bin/env bash
case "$2" in
  repos/a/link/commits/9*) echo 'gh: No commit found (HTTP 422)' >&2; exit 1 ;;
  repos/*/issues*) echo "${ISSUE:-}" ;;
  repos/*/commits/*) name=${2#repos/}; printf '%s' "${name%/commits/*}${2##*/}${MOVED:-}" | sha1sum | cut -d' ' -f1 ;;
esac
GH
chmod +x "$dir/bin/gh" "$dir/ci/closed.sh"
git config --global user.name x; git config --global user.email x@example.org; git config --global init.defaultBranch main; git init -q "$dir/repo"; cd "$dir/repo"; echo 1 > VERSION; echo x > CHANGELOG.md; echo ignore-scripts=true > .npmrc
fail() { echo "$case: $1"; exit 1; }
expect() { [ "$1" = "$2" ] || fail "$3: expected \"$2\", got \"$1\""; }
has() { grep -qF -- "$1" <<< "$2" || fail "\"$1\" is missing in: $(head -c 300 <<< "$2")"; }
commit() { # commit <package.json without its name> <composer package and version …>
  jq -n --argjson p "$1" '{name: "app", private: true} + $p' > package.json
  npm install --package-lock-only --ignore-scripts --no-audit --no-fund > "$dir/npm.log" 2>&1 || { cat "$dir/npm.log"; exit 1; }
  jq -n --slurpfile l "$PACKAGES/composer.json" '{name: "o/r", description: "", require: ([$ARGS.positional[] | {($l[0][.].name): "*"}] | add // {})}' --args "${@:2}" > composer.json
  jq -n --slurpfile l "$PACKAGES/composer.json" '{packages: [$ARGS.positional[] | $l[0][.]], "packages-dev": [], aliases: [], "minimum-stability": "stable", "stability-flags": {}, "prefer-stable": false, "prefer-lowest": false, platform: {}, "platform-dev": {}, "content-hash": "0"}' --args "${@:2}" > composer.lock
  php -r '$c = json_decode(file_get_contents("composer.json"), true); ksort($c); $l = json_decode(file_get_contents("composer.lock")); unset($c["description"]); $l->{"content-hash"} = md5(json_encode($c)); file_put_contents("composer.lock", json_encode($l, 192));'
  git add -A; git commit -q --allow-empty -m x
}
review() { # review <name> [target]: from the commit before to this one
  case=$1; : > "$GITHUB_OUTPUT"; : > "$REASONS"; out=$dir/$1
  jq -n --arg b "$(git rev-parse HEAD~1)" --arg t "${2:-main}" '{base: $b, target: $t}' > "$dir/result.json"
  "$S/review.sh" "$dir/result.json" "$(git rev-parse HEAD)" "$out" > "$dir/log" 2>&1
}
verdict() { local i=0 files; while IFS= read -r files; do i=$((i + 1)); export "VERDICT_$i={\"verdict\":\"ok\",\"read\":$files,\"summary\":\"\",\"reasons\":[]}"; done < <(jq -c '.sessions[]' "$out/input.json"); AI=$1 "$S/decide.sh" "$out/input.json" "$dir/decision"; }
texts() { cat "$out"/input/*/*; }

# 1. Everything that hid from an earlier review, in one night. It is installed, so it has to be shown – whatever it is called.
names=(plain zeros any gate notice chunk line woken fewer same)
list() { printf '%s\n' "${names[@]}" | jq -Rn --arg v "$1" '[inputs | {(.): $v}] | add + {vite: "1.0.0"} | if $v == "1.0.0" then del(.gate) else . end'; }
commit "{\"dependencies\": $(list 1.0.0), \"optionalDependencies\": {\"gate\": \"1.0.0\"}, \"devDependencies\": {\"tool\": \"1.0.0\"}}" "a/lang 1.0.0" "a/link 1.0.0"
commit "{\"dependencies\": $(list 1.0.1), \"devDependencies\": {\"tool\": \"1.0.1\"}}" "a/lang 1.0.1" "a/link 1.0.1"
DEPENDABOT=true review shown || { cat "$dir/log" "$REASONS"; exit 1; }
expect "$(jq -c '[.stop, .wait]' "$out/input.json")" "[[],[]]" "reasons to stop"; all=$(texts)
for name in plain zeros any gate notice picture chunk line woken lang link same tool; do has "PAYLOAD-$name" "$all"; done
has '-module.exports = () => "PAYLOAD-fewer"' "$all"; has 'node_modules/fewer/check.js: gone' "$all"; has 'vendor/a/link/etc: new link to /etc/PAYLOAD-link' "$all"; has 'vendor/a/link/a.sh: file 644 → file 755' "$all"
has '+/*<U+0000>*/ module' "$all"; has '-// text <U+003C>U+000D>PAYLOAD-same()' "$all"; has '+// text <U+000D>PAYLOAD-same()' "$all"; has 'vendor/a/link/forged: new link to x<U+000A>=== vendor/a/b.php: gone' "$all"; has '+module.exports = () => "PAYLOAD-gate"' "$all"; has '+module.exports = () => "PAYLOAD-chunk"' "$all"
# Counted by other programs in two installations of our own: every difference has its heading, and nothing else has one.
for side in HEAD~1 HEAD; do
  mkdir -p "$dir/own/$side"; git archive "$side" | tar x -C "$dir/own/$side"
  (cd "$dir/own/$side" && "$dir/ci/load.sh" release > /dev/null 2>&1 && { find vendor node_modules ! -type d -printf '%p %m %l\n'; find vendor node_modules -type f -exec sha256sum {} + | awk '{print $2, $1}'; } | sort > "$dir/own/$side.txt")
done
comm -3 "$dir/own/HEAD~1.txt" "$dir/own/HEAD.txt" | awk '$1 != "===" {print $1}' | sort -u > "$dir/expected"
grep -hoE '^=== (vendor|node_modules)/[^:]*: ' "$out"/input/*/release-* | sed 's/^=== //; s/: $//' | sort -u > "$dir/shown.txt"
expect "$(comm -3 "$dir/expected" "$dir/shown.txt")" "" "files shown and not shown"
expect "$(verdict true)" ok "with a reader"; grep -qx 'ai=true' "$GITHUB_OUTPUT"
# B-03: without a reader nothing goes on that changes a release.
expect "$(verdict false)" unreviewed "without a reader"

# What a session has stopped is not paid for again the next night, as long as it is the very same update.
seen=$(jq -r .seen "$out/input.json"); ISSUE="x <!-- judged $seen -->" DEPENDABOT=true review again; expect "$(jq '.sessions | length' "$out/input.json")" 0 sessions; expect "$(verdict true)" suspicious verdict
ISSUE="x <!-- judged $seen -->" PUBLISH=false DEPENDABOT=true review trial; expect "$(jq '.sessions != []' "$out/input.json")" true "a trial reads again"
# Whoever builds from the merge gets exactly what was read, or nothing (C-09, D-4).
case=build; line="Reviewed-installation: $(jq -r .installation "$out/input.json")" forged="Reviewed-installation: vendor=$(printf '0%.0s' {1..64}) node_modules=$(printf '0%.0s' {1..64})"
merge() { git merge -q --no-ff -m Merge -m "$3" "$2"; git commit -q --amend --no-edit --author "$1 <x@example.org>"; } # merge <author> <branch> <line>
git checkout -q -b built main~1; merge 'robot[bot]' main "$line"
# What other people write into a commit or a merge is no such line, and a merge for other lock files is not the end of the search.
git checkout -q -b guest; echo 1 > guest; git add guest; git commit -qm "x" -m "$forged"; git checkout -q built; merge mallory guest "$forged"
echo '{}' > package-lock.json; git commit -qam "other versions"; git checkout -q -b later; echo 1 > later; git add later; git commit -qm x; git checkout -q built; merge 'robot[bot]' later "$forged"
expect "$("$dir/ci/installation.sh" expected vendor)" "$(printf '0%.0s' {1..64})" "the line of a merge of the automation"; git checkout -q HEAD~2 -- package-lock.json; git commit -qm "back again"
"$dir/ci/load.sh" release > "$dir/log" 2>&1 || { cat "$dir/log"; exit 1; }
expect "$(grep -c 'exactly what was read' "$dir/log")" 2 "parts that were compared"; echo '// more' >> node_modules/plain/index.js; if "$dir/ci/installation.sh" check node_modules > /dev/null; then fail "another installation is taken"; fi
"$dir/ci/installation.sh" check vendor > /dev/null; rm -rf vendor node_modules; git checkout -q main

# 2. What nobody can read, or what is not what it is called, is for a person. The sessions are not even started.
commit '{"dependencies": {"vite": "1.0.0", "compiled": "1.0.0", "polyglot": "1.0.0"}, "optionalDependencies": {"young": "1.0.0"}}' "a/lang 1.0.0"
commit '{"dependencies": {"vite": "1.0.0", "compiled": "1.0.1", "polyglot": "1.0.1", "renamed": "npm:plain@1.0.1"}, "optionalDependencies": {"young": "1.0.1"}}' "a/lang 1.0.1"
MOVED=x DEPENDABOT=true review person || { cat "$dir/log"; exit 1; }
stops=$(jq -r '.stop[]' "$out/input.json"); waits=$(jq -r '.wait[]' "$out/input.json")
has 'node_modules/polyglot/node.gif: looks like a picture or font, but Node would run it' "$stops"; has 'node_modules/polyglot/php.gif: looks like a picture or font, but PHP would run it' "$stops"
has 'renamed: it is another package under this name' "$stops"; has 'a/lang: the tag 1.0.1 of its repository names another commit' "$stops"
has 'node_modules/compiled/build.node: compiled code' "$waits"; has 'node_modules/polyglot/data.bin: neither a text nor a picture or font' "$waits"; has 'node_modules/young 1.0.1: npm did not install it here although it is for this system' "$waits"
expect "$(grep -c chance.gif <<< "$stops$waits")" 0 "pictures stopped by chance"
grep -qx 'sessions=0' "$GITHUB_OUTPUT"; expect "$(verdict true)" suspicious verdict; has 'node_modules/compiled/build.node: new' "$(cat "$out/changes.txt")"

# 3. An archive that blows up, a failure of npm: a sentence that names the step, no failure without a reason.
for name in bomb long; do
  commit '{"dependencies": {"vite": "1.0.0", "'$name'": "1.0.0"}}'; commit '{"dependencies": {"vite": "1.0.0", "'$name'": "1.0.1"}}'
  if review "$name"; then fail "accepted"; fi
  has 'Installing the packages: failed at "installing the packages of new (release)".' "$(cat "$REASONS")"
done
has 'npm warn tar TAR_ENTRY_ERROR' "$(cat "$REASONS")"

# 4. Only a tool changes: a release stays the same to the last byte, so it needs no reader. The tool is shown all the same.
commit '{"dependencies": {"vite": "1.0.0"}, "devDependencies": {"tool": "1.0.0"}}'; commit '{"dependencies": {"vite": "1.0.0"}, "devDependencies": {"tool": "1.0.1"}}'
review tools; expect "$(jq .release "$out/input.json")" 0 "files of a release"; has PAYLOAD-tool "$(texts)"; expect "$(verdict false)" ok "without a reader"

# 5. develop: what main has at the same place was read for a release. A tool there is none (C-07).
git update-ref refs/remotes/origin/main HEAD
commit '{"dependencies": {"vite": "1.0.0"}, "devDependencies": {"tool": "1.0.1"}}'; commit '{"dependencies": {"vite": "1.0.0", "plain": "1.0.0", "tool": "1.0.1"}}'
review develop develop; has PAYLOAD-tool "$(texts)"; expect "$(jq .release "$out/input.json")" 5 "files of a release"

# 6. develop takes over what nobody can read (DEVELOP_MAY_STAY_UNREAD), but only when it is written down, until somebody has read it.
git update-ref refs/remotes/origin/main HEAD
commit '{"dependencies": {"vite": "1.0.0", "plain": "1.0.0", "compiled": "1.0.0"}}'; commit '{"dependencies": {"vite": "1.0.0", "plain": "1.0.1", "compiled": "1.0.1"}}'
review closed develop; has 'compiled code' "$(jq -r '.wait[]' "$out/input.json")"
mkdir "$dir/before"; for f in composer.lock package-lock.json; do git show "HEAD~1:$f" > "$dir/before/$f"; done
mkdir -p tests/ci; php "$S/run.php" unread tests/ci/unread.json "$out/leave.json" "$dir/before" .
expect "$(jq -c . tests/ci/unread.json)" '{"node_modules/compiled":{"from":"1.0.0","to":"1.0.1","why":"compiled code, which nobody can read","open":"files"}}' "what is written down"
git add -A; git commit -q --amend --no-edit
DEPENDABOT=true review open develop; expect "$(jq -c '[.stop, .wait]' "$out/input.json")" "[[],[]]" "reasons"; has 'taken over unread' "$(jq -r '.unread[]' "$out/input.json")"; has PAYLOAD-plain "$(texts)"; expect "$(verdict true)" ok verdict
# main never takes it over, whatever stands in the list.
review strict main; has 'compiled code' "$(jq -r '.wait[]' "$out/input.json")"
# Whoever releases develop gets the changes of exactly these packages.
case=reading; "$S/unread.sh" "$dir/reading" > "$dir/log" 2>&1 || { cat "$dir/log"; exit 1; }
has 'node_modules/compiled (compiled code, which nobody can read): 3 files' "$(cat "$dir/log")"; has 'of them nobody can read: 1' "$(cat "$dir/log")"; has 'build.node: new' "$(cat "$dir/reading/unread/compiled.txt")"
if grep -q PAYLOAD-plain "$dir/reading/unread/compiled.txt"; then fail "another package is shown as well"; fi
# After the release: what was taken out on main is read, unless develop has another version by now.
left() { echo "$1" > "$dir/sides"; php "$S/run.php" still-unread "$dir/sides" | jq -c .; }
a='{"p":{"to":"2"},"q":{"to":"2"}}'; expect "$(left "[$a,{},$a]")" '{}' "after a release"; expect "$(left "[$a,{},{\"p\":{\"to\":\"2\"},\"q\":{\"to\":\"3\"},\"r\":{\"to\":\"1\"}}]")" '{"q":{"to":"3"},"r":{"to":"1"}}' "newer versions"
expect "$(left "[$a,$a,$a]")" "$a" "nothing was read"
echo ok
