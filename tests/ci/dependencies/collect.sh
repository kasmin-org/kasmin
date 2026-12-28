#!/usr/bin/env bash
# collect.sh <main|develop> <out>: the open pull requests that claim to be from Dependabot, checked (PullRequests.php), with the lock files
# of the real ones. Reads only. The files are data: only names of packages are taken from them.
set -euo pipefail
target=$1 out=$2 R=$GITHUB_REPOSITORY here=$(cd "$(dirname "$0")" && pwd)
mkdir -p "$out/pulls"
gh api --paginate "repos/$R/pulls?state=open&base=$target&per_page=100" | jq -s 'add // [] | map(select(((.user.login // "") + " " + (.head.ref // "")) | test("dependabot"; "i")))' > "$out/raw.json"
echo '[]' > "$out/pulls.json"
for n in $(jq -r '.[].number' "$out/raw.json"); do
  gh api "repos/$R/pulls/$n" > "$out/pull.json"
  gh api --paginate "repos/$R/pulls/$n/files?per_page=100" --jq '.[].filename' | jq -R . | jq -s . > "$out/files.json"
  gh api "repos/$R/pulls/$n/commits?per_page=100" > "$out/commits.json"
  jq --slurpfile p "$out/pull.json" --slurpfile f "$out/files.json" --slurpfile c "$out/commits.json" '. + [$p[0] + {files: $f[0], commits_list: $c[0]}]' "$out/pulls.json" > "$out/next.json"
  mv "$out/next.json" "$out/pulls.json"
done
php "$here/run.php" choose "$out/pulls.json" "$target" "$R" > "$out/chosen.json"
for n in $(jq -r '.take[]' "$out/chosen.json"); do
  # The commit whose signature was checked, not whatever the branch holds by now.
  sha=$(jq -r --argjson n "$n" '.[] | select(.number == $n) | .commits_list[-1].sha' "$out/pulls.json")
  [ "$sha" = "$(jq -r --argjson n "$n" '.[] | select(.number == $n) | .head.sha' "$out/pulls.json")" ] && [[ "$sha" =~ ^[0-9a-f]{40}$ ]]
  mkdir -p "$out/pulls/$n"
  for f in composer.lock package-lock.json; do
    gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/$f?ref=$sha" > "$out/pulls/$n/$f"
  done
done
echo "From Dependabot: $(jq -c .take "$out/chosen.json"), not taken over: $(jq -c '[.left[] | "#\(.number) \(.reason)"]' "$out/chosen.json")"
