#!/usr/bin/env bash
# trees.sh <out> <old> <new> [known]: installs the lock files of these commits ("." = the files of this folder) as <out>/trees/old, new and known,
# each once as for a release and once with the tools for checks and tests (tests/ci/load.sh; no code of a package runs). Beside that what two
# installations cannot show: <out>/stops, where the new versions come from, and <out>/waits, what npm has left out here.
. "$(dirname "$0")/lib.sh"
frame 30 "Installing the packages" "$@"
mkdir -p "$1"; out=$(cd "$1" && pwd) ci=$(cd "$here/.." && pwd); refs=(old "$2" new "$3"); [ -z "${4:-}" ] || refs+=(known "$4")
# The token of the workflow, which may only read, because GitHub allows few downloads without one.
export COMPOSER_AUTH; COMPOSER_AUTH=$(jq -nc --arg t "${GH_TOKEN:-}" 'if $t == "" then {} else {"github-oauth": {"github.com": $t}} end')
# What Composer (in a box, before the usage), npm or load.sh give as the reason, in one line: the last one is what the maintainer gets to read.
cause() { awk '/^In .* line [0-9]+:$/ {box = 1; text = ""; next} /^[a-z-]+ \[/ {box = 0} box || /^A warning/ || (/^npm error / && !/A complete log/ && ++n < 4) {text = text " " $0} END {gsub(/ +/, " ", text); print "The reason:" substr(text, 1, 350)}' "$1"; }
for ((i = 0; i < ${#refs[@]}; i += 2)); do
  for kind in release tools; do
    doing "installing the packages of ${refs[i]} ($kind)"
    dir=$out/trees/${refs[i]}/$kind; mkdir -p "$dir"
    for file in composer.json composer.lock package.json package-lock.json .npmrc; do
      if [ "${refs[i + 1]}" = . ]; then cp "$file" "$dir/"; else git show "${refs[i + 1]}:$file" > "$dir/$file"; fi
    done
    (cd "$dir" && "$ci/closed.sh" --network . -- "$ci/load.sh" "$kind") > "$out/load.log" 2>&1 || { tail -25 "$out/load.log" >&2; cause "$out/load.log" >&2; exit 1; }
  done
done

doing "looking for the origin of the new versions"
tool origins "$out/trees/old/release" "$out/trees/new/release" > "$out/origins.json"
jq -r '.stop[]' "$out/origins.json" > "$out/stops"
while IFS=$'\t' read -r name repository version commit; do
  # GitHub answers 404 or 422 when there is no such tag; anything else is no answer.
  if sha=$(gh api "repos/$repository/commits/$version" --jq .sha 2> "$out/answer"); then
    [ "$sha" = "$commit" ] || echo "$name: the tag $version of its repository names another commit than the lock file: it was moved" >> "$out/stops"
  elif grep -qE 'HTTP (404|422)' "$out/answer"; then echo "$name: its repository has no tag $version" >> "$out/stops"
  else stop "GitHub gave no answer about the tag $version of $name."; fi
done < <(jq -r '.tags[] | [.name, .repository, .version, .commit] | @tsv' "$out/origins.json")

# npm leaves out an optional package without a word: when it is for another system – or when it asks for another Node, or its download failed. In
# the last two cases the next computer installs it, unread. So npm's own check of the system has to be the reason.
doing "looking for packages npm has left out"
node - "$out/trees/old/tools" "$out/trees/new/tools" "$(npm root -g)/npm/node_modules/npm-install-checks" > "$out/waits" <<'JS'
const fs = require('fs'), { checkPlatform } = require(process.argv[4])
const packages = dir => JSON.parse(fs.readFileSync(`${dir}/package-lock.json`, 'utf8')).packages ?? {}
const fits = entry => { try { checkPlatform({ ...entry, _id: 'x' }, false, { os: 'linux', cpu: 'x64', libc: 'glibc' }); return true } catch (e) { if (e.code !== 'EBADPLATFORM') throw e; return false } }
const [old, now] = [packages(process.argv[2]), packages(process.argv[3])]
for (const [path, entry] of Object.entries(now)) {
  if (path === '' || entry.inBundle || JSON.stringify(entry) === JSON.stringify(old[path]) || fs.existsSync(`${process.argv[3]}/${path}`) || !fits(entry)) continue
  console.log(`${path.replace(/[^\w@./-]/g, '?')} ${String(entry.version).replace(/[^\w.+-]/g, '?')}: npm did not install it here although it is for this system. With another version of Node, or in the next try, it would – and nobody has read it`)
}
JS
