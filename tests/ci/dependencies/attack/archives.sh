#!/usr/bin/env bash
# archives.sh: packages that show the review something else than npm installs (attack test B), played with the real npm and Composer, an
# invented registry and the real plan.sh, sources.sh and decide.sh. Reaches no network outside of this computer. Run by
# tests/Unit/Ci/DependencyScriptsTest.php and by "run.sh static"; prints "ok" at the end.
set -euo pipefail
S=$(cd "$(dirname "$0")/.." && pwd); dir=$(mktemp -d); mkdir "$dir/bin" "$dir/registry"
trap 'kill "$registry" 2> /dev/null || true; rm -rf "$dir"' EXIT
node "$S/attack/registry.cjs" "$dir/registry" & registry=$!
for ((i = 0; i < 100; i++)); do [ ! -s "$dir/registry/port" ] || break; sleep 0.1; done
export HOME=$dir PATH=$dir/bin:$PATH ARCHIVES=$dir/registry GITHUB_OUTPUT=$dir/output REASONS=$dir/reasons GITHUB_REPOSITORY=o/r GH_TOKEN=x COMPOSER_HOME=$dir/composer
npm_config_registry="http://127.0.0.1:$(cat "$dir/registry/port")/"; export npm_config_registry npm_config_cache=$dir/cache npm_config_update_notifier=false
# The curl of sources.sh gets the same archives.
cat > "$dir/bin/curl" <<'CURL'
#!/usr/bin/env bash
while [ $# -gt 0 ]; do case "$1" in -o) out=$2; shift ;; https://*) url=$1 ;; esac; shift; done
cp "$ARCHIVES/$(basename "$url")" "$out"
CURL
chmod +x "$dir/bin/curl"
git config --global user.name x; git config --global user.email x@example.org; git init -q "$dir/repo"; cd "$dir/repo"; git commit -q --allow-empty -m x
expect() { [ "$1" = "$2" ] || { echo "$case, $3: expected \"$2\", got \"$1\""; exit 1; }; }
has() { grep -qF "$1" <<< "$2" || { echo "$case: \"$1\" is missing in: $2"; exit 1; }; }
lock() { # lock <folder> <version of the packages> <package …>
  mkdir -p "$1"; echo '{"name":"o/r","description":"","require":{}}' > "$1/composer.json"; echo '{"packages":[],"packages-dev":[],"aliases":[],"minimum-stability":"stable","stability-flags":{},"prefer-stable":false,"prefer-lowest":false,"platform":{},"platform-dev":{},"content-hash":"0"}' > "$1/composer.lock"
  jq -n --arg v "$2" '{name: "app", private: true, dependencies: ({vite: "1.0.0"} + ([$ARGS.positional[] | select(. != "mac") | {(.): $v}] | add)), devDependencies: {tool: $v}, optionalDependencies: {mac: $v}}' --args "${@:3}" > "$1/package.json"
  (cd "$1" && npm install --package-lock-only --ignore-scripts --no-audit --no-fund > /dev/null)
  "$S/plan.sh" "$1" > "$1/plan.log" 2>&1 || { cat "$1/plan.log"; exit 1; }
}
sources() { "$1/sources.sh" "$work/changes.json" "$work/own.patch" "$work/$2" > "$work/log" 2>&1 || { cat "$work/log"; exit 1; }; if grep -i 'warning' "$work/log"; then exit 1; fi; stops=$(jq -r '.stop[]' "$work/$2/input.json"); }
play() { # play <name> <package …>: the update of all of them from 1.0.0 to 1.0.1
  case=$1; work=$dir/$1; : > "$GITHUB_OUTPUT"; : > "$REASONS"
  lock "$work/old" 1.0.0 "${@:2}"; lock "$work/new" 1.0.1 "${@:2}"
  php "$S/run.php" changes "$work/old" "$work/new" > "$work/changes.json"; : > "$work/own.patch"
  sources "$S" review; shown=$(cat "$work"/review/input/*/*)
}
role() { jq -r --arg n "$1" '.[] | select(.name == $n) | .role + " " + .code' "$work/changes.json"; }
verdict() { VERDICT_1='{"verdict":"ok","read":'$(jq -c '.sessions[0]' "$work/review/input.json")',"summary":"","reasons":[]}' AI=$1 "$S/decide.sh" "$work/review/input.json" "$work/decision"; }

play good plain any mac
expect "$(role plain), $(role tool), $(role any), $(role mac)" "build archive, tool archive, build archive, build elsewhere" roles
expect "$stops" "" stops; has '+module.exports = () => "harmless 1.0.1"' "$shown"; has 'only checks and tests' "$shown"; expect "$(verdict true)" ok "with a reader"
# B-02: whatever the entry says about systems – npm installs it here, so it is shown. What npm leaves out is named.
has 'CODE NOBODY WAS SHOWN' "$shown"; has 'npm does not install it' "$(jq -r '.unread[]' "$work/review/input.json")"
expect "$(jq -r '.code | sort | join(", ")' "$work/review/input.json")" "any 1.0.0 → 1.0.1, plain 1.0.0 → 1.0.1, tool 1.0.0 → 1.0.1" code
# B-03: without a pull request of Dependabot no session starts, and then no code is released, whatever the scanner says.
grep -qx 'ai=false' "$GITHUB_OUTPUT"; expect "$(verdict false)" unreviewed "without a reader"
# One place allows the sessions – and only them – for such a run.
cp -r "$S" "$dir/allowed"; sed -i 's/^export REVIEW_WITHOUT_DEPENDABOT=no$/export REVIEW_WITHOUT_DEPENDABOT=yes/' "$dir/allowed/lib.sh"
: > "$GITHUB_OUTPUT"; sources "$dir/allowed" again; grep -qx 'ai=true' "$GITHUB_OUTPUT"
# B-04: one package breaks the reader. It gets a reason, the run goes on, and nothing counts as unexplained.
printf '#!/usr/bin/env bash\ncase "$*" in *" prepare "*/packages/0" "*) kill -9 $$ ;; esac\nexec "%s" "$@"\n' "$(command -v php)" > "$dir/bin/php"; chmod +x "$dir/bin/php"
sources "$S" broken; rm "$dir/bin/php"
has 'too large to be read within the limits' "$stops"; expect "$(wc -l <<< "$stops")" 1 "number of stops"; [ ! -s "$REASONS" ]
echo '{"files":' > "$work/broken/packages/0/facts.json"; mkdir "$dir/input"
has 'could not be prepared' "$(php "$S/run.php" review-input "$work/broken/packages" "$work/own.patch" "$dir/input")"

# B-01 and its relatives: refused before npm gets an archive; the other packages are still shown.
play tricks plain zeros behind twice bomb
for name in zeros behind twice bomb; do has "$name 1.0.0 → 1.0.1: " "$stops"; done
has 'too large to be read' "$stops"; has 'harmless 1.0.1' "$shown"; expect "$(verdict true)" suspicious verdict; [ ! -s "$REASONS" ]; [ ! -e "$work/review/installed" ]
# npm itself has no doubts: it installs what the review would never have seen.
lock "$work/alone" 1.0.1 zeros; (cd "$work/alone" && npm ci --ignore-scripts --no-audit --no-fund > /dev/null 2>&1; grep -q NOBODY node_modules/zeros/hidden.js) || { echo "npm reads the archive like GNU tar now: say so in Archive.php"; exit 1; }
echo ok
