#!/usr/bin/env bash
# selftest.sh: the way of a night from the candidate to the release and the message, in a throwaway repository with an invented GitHub (a
# command "gh" of its own). Reaches no network. Run by tests/Unit/Ci/DependencyScriptsTest.php; prints "ok" at the end.
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
dir=$(mktemp -d); trap 'rm -rf "$dir"' EXIT; cd "$dir"
export HOME=$dir GITHUB_REPOSITORY=o/r GH_TOKEN=x APP_SLUG=robot PAUSE=0 TRIES=2 FAKE=$dir/github GITHUB_OUTPUT=$dir/output REASONS=$dir/reasons.txt
mkdir -p bin github; export PATH=$dir/bin:$PATH
git config --global user.name x; git config --global user.email x@example.org; git config --global init.defaultBranch main
git config --global "url.$dir/remote.git.insteadOf" "https://github.com/o/r.git"
git init -q --bare remote.git; git clone -q remote.git work 2> /dev/null; cd work
echo '{"packages":[{"name":"a/b","version":"1.0","dist":{"url":"u1"}}],"packages-dev":[]}' > composer.lock
echo '{"packages":{}}' > package-lock.json; echo 0.1.0 > VERSION; mkdir -p app; echo old > app/A.php
printf 'parameters:\n\tignoreErrors:\n' > phpstan-baseline.neon
printf '# Changelog\n\n## [Unreleased]\n\n## [0.1.0] - 2026-01-01\n\n[Unreleased]: https://github.com/o/r/compare/v0.1.0...develop\n' > CHANGELOG.md
git add -A; git commit -qm first; git push -q origin HEAD:main; base=$(git rev-parse HEAD)

# The invented GitHub: each answer is a file named after the address; what is sent lies in sent.log.
cat > ../bin/gh <<'GH'
#!/usr/bin/env bash
set -euo pipefail
[ "$1" = api ]; shift
method=GET jq=. address="" input=""
while [ $# -gt 0 ]; do
  case "$1" in
    -X) method=$2; shift ;; --jq) jq=$2; shift ;; -H | -F) shift ;; --input) input=$(cat); shift ;; -f) input="$input$2 "; shift ;; --paginate) ;;
    *) address=$1 ;;
  esac; shift
done
file="$FAKE/$method $(tr '/?&=%' '_____' <<< "$address")"
[ "$method" = GET ] || printf '%s %s %s\n' "$method" "$address" "$(tr '\n' ' ' <<< "$input")" >> "$FAKE/sent.log"
[ -f "$file" ] || { echo "no answer for $method $address" >&2; exit 1; }
if [[ "$(head -c1 "$file")" =~ [\{\[] ]]; then jq -r "$jq" "$file"; else cat "$file"; fi
GH
chmod +x ../bin/gh
answer() { printf '%s' "$2" > "$FAKE/$(tr '/?&=%' '_____' <<< "$1" | sed 's/_/ /')"; } # answer "METHOD/address" <text>
expect() { [ "$1" = "$2" ] || { echo "expected: $2"; echo "got:      $1"; exit 1; }; }
value() { grep "^$1=" "$GITHUB_OUTPUT" | tail -1 | cut -d= -f2-; }
answer 'GET/users/robot%5Bbot%5D' '{"id":7}'
answer 'POST/repos/o/r/pulls' '{"number":5}'

# The candidate of candidate.sh, committed by the app.
mkdir ../old; cp composer.lock package-lock.json ../old/; echo '[]' > ../closed.json; echo '{}' > package.json
sed -i 's/1\.0/1.1/; s/u1/u2/' composer.lock
php "$here/run.php" release . 2026-02-02 ../old ../closed.json > /dev/null; rm package.json
expect "$(cat VERSION)" 0.1.1
git diff --binary --no-renames > ../candidate.patch; git reset -q --hard
jq -n --arg b "$base" '{target: "main", state: "ready", base: $b, merged: "", version: "0.1.1", reasons: [], updates: [], closed: [], remaining: [], left: []}' > ../result.json
"$here/open-pull.sh" ../result.json ../candidate.patch automation/dependencies-main-1 > /dev/null
sha=$(value sha); expect "$(value pull)" 5
expect "$(git -C ../remote.git show -s --format='%s|%an|%P' automation/dependencies-main-1)" "Release 0.1.1|robot[bot]|$base"
grep -q 'Trial, do not merge' "$FAKE/sent.log"

# A repair within the rules goes to the branch, one outside does not.
git fetch -q origin automation/dependencies-main-1; git checkout -q "$sha"
echo new > app/A.php; git diff --binary > ../good.patch; git reset -q --hard
echo 9.9.9 > VERSION; git diff --binary > ../bad.patch; git reset -q --hard
if "$here/apply-repair.sh" automation/dependencies-main-1 /dev/null ../bad.patch > /dev/null; then echo "a repair of VERSION was accepted"; exit 1; fi
grep -q 'VERSION must not be changed' "$REASONS"; git checkout -qf "$sha"
"$here/apply-repair.sh" automation/dependencies-main-1 /dev/null ../good.patch > /dev/null
fixed=$(value sha); expect "$(git -C ../remote.git show automation/dependencies-main-1:app/A.php)" new; git checkout -q "$sha"

# The CI: red with logs, then green.
runs="GET/repos/o/r/actions/runs?head_sha=$fixed&event=pull_request&per_page=20"
answer "$runs" '{"workflow_runs":[{"name":"CI","id":9,"status":"completed","conclusion":"failure"}]}'
answer 'GET/repos/o/r/actions/runs/9/jobs?per_page=100' '{"jobs":[{"id":3,"name":"Tests (PHP 8.3)","conclusion":"failure"},{"id":4,"name":"x","conclusion":"success"}]}'
answer 'GET/repos/o/r/actions/jobs/3/logs' $'2026-01-01T00:00:00.1Z FAILED ghp_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa\n'
"$here/wait-ci.sh" "$fixed" ../ci > /dev/null; expect "$(value ci)" red; expect "$(cat ../ci/ci-1.txt)" "Job: Tests (PHP 8.3) (log withheld)"
answer "$runs" '{"workflow_runs":[{"name":"CI","id":9,"status":"completed","conclusion":"success"}]}'
"$here/wait-ci.sh" "$fixed" ../ci > /dev/null; expect "$(value ci)" green

# The release: refused when main has moved or the CI is red, else merged and tagged.
pull=$(jq -nc --arg s "$fixed" '{state:"open",base:{ref:"main"},head:{sha:$s,ref:"automation/dependencies-main-1",repo:{full_name:"o/r"}}}')
answer 'GET/repos/o/r/pulls/5' "$pull"; answer 'GET/repos/o/r/commits/main' "{\"sha\":\"$sha\"}"
answer "GET/repos/o/r/contents/VERSION?ref=$base" 0.1.0; answer "GET/repos/o/r/contents/VERSION?ref=$fixed" 0.1.1
answer 'GET/repos/o/r/releases/latest' '{"tag_name":"v0.1.0"}'
git diff --binary --no-renames "$base" "$fixed" > ../whole.patch; answer "GET/repos/o/r/compare/$base...$fixed" "$(cat ../whole.patch)
"
merge=$(printf 'c%.0s' {1..40}); answer 'PUT/repos/o/r/pulls/5/merge' "{\"sha\":\"$merge\"}"; answer "GET/repos/o/r/commits/$merge" "{\"parents\":[{\"sha\":\"$base\"}]}"
answer 'POST/repos/o/r/git/tags' '{"sha":"tag"}'; answer 'POST/repos/o/r/git/refs' '{}'
if "$here/release.sh" main ../result.json 5 "$fixed" > /dev/null; then echo "released although main has moved"; exit 1; fi
answer 'GET/repos/o/r/commits/main' "{\"sha\":\"$base\"}"
answer 'GET/repos/o/r/releases/latest' '{"tag_name":"v0.2.0"}'
if "$here/release.sh" main ../result.json 5 "$fixed" > /dev/null; then echo "released behind a newer release"; exit 1; fi
if grep -q 'PUT' "$FAKE/sent.log"; then echo "merged too early"; exit 1; fi
answer 'GET/repos/o/r/releases/latest' '{"tag_name":"v0.1.0"}'
"$here/release.sh" main ../result.json 5 "$fixed" > /dev/null
grep -q "PUT repos/o/r/pulls/5/merge.*$fixed" "$FAKE/sent.log"; grep -q 'POST repos/o/r/git/refs ref=refs/tags/v0.1.1 sha=tag' "$FAKE/sent.log"

# The result of a cycle and the message.
in=../in; mkdir -p $in/candidate-main $in/review-main $in/verdict-main-1
cp ../result.json $in/candidate-main/; echo '{"count":1,"problems":[],"omitted":["x: not read"]}' > $in/review-main/input.json
state() { TARGET=main PULL=5 SHA=$fixed COUNT=1 "$here/result.sh" $in ../out > /dev/null; jq -r .state ../out/result-main.json; }
expect "$(state)" unreviewed
echo '{"verdict":"stop","summary":"","reasons":[{"package":"a/b","file":"x","why":"sends keys"}]}' > $in/verdict-main-1/verdict-1.json; expect "$(state)" suspicious
echo '{"verdict":"ok","summary":"","reasons":[]}' > $in/verdict-main-1/verdict-1.json; expect "$(state)" ready
mkdir -p $in/result-main; cp ../out/result-main.json $in/result-main/
answer 'GET/repos/o/r/labels/dependency-automation' '{}'; answer 'GET/repos/o/r/issues?state=open&labels=dependency-automation&per_page=50' '[]'
answer 'POST/repos/o/r/issues' '{"number":8}'; answer 'PATCH/repos/o/r/issues/8' '{}'
JOBS='{"main":{"result":"success"},"release":{"result":"success"}}' PUBLISH=true GITHUB_RUN_ID=1 "$here/finish.sh" $in ../report > /dev/null
MAINTAINER=someone "$here/report.sh" ../report > /dev/null
grep -q 'POST repos/o/r/issues .*Kasmin 0.1.1 is released.*someone' "$FAKE/sent.log"; [ ! -s ../report/attention.md ]
echo ok
