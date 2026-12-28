#!/usr/bin/env bash
# collect.sh <main|develop> <out>: the open pull requests of Dependabot for a branch, with the names of their files and their lock files.
# Reads only (GH_TOKEN with pull-requests: read). The files are data: only names of packages are taken from them.
set -euo pipefail
target=$1 out=$2 R=$GITHUB_REPOSITORY here=$(cd "$(dirname "$0")" && pwd)
mkdir -p "$out/pulls"
gh api --paginate "repos/$R/pulls?state=open&base=$target&per_page=100" | jq -s 'add // [] | map(select(.user.login == "dependabot[bot]"))' > "$out/pulls-raw.json"
echo '[]' > "$out/pulls.json"
for n in $(jq -r '.[].number' "$out/pulls-raw.json"); do
  gh api --paginate "repos/$R/pulls/$n/files?per_page=100" --jq '.[].filename' | jq -R . | jq -s . > "$out/files.json"
  jq --argjson n "$n" --slurpfile f "$out/files.json" --slurpfile a "$out/pulls.json" '$a[0] + [.[] | select(.number == $n) + {files: $f[0]}]' "$out/pulls-raw.json" > "$out/next.json"
  mv "$out/next.json" "$out/pulls.json"
done
php "$here/run.php" choose "$out/pulls.json" "$target" "$R" > "$out/chosen.json"
for n in $(jq -r '.take[]' "$out/chosen.json"); do
  sha=$(jq -r --argjson n "$n" '.[] | select(.number == $n) | .head.sha' "$out/pulls.json")
  [[ "$sha" =~ ^[0-9a-f]{40}$ ]]
  mkdir -p "$out/pulls/$n"
  for f in composer.lock package-lock.json; do
    gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/$f?ref=$sha" > "$out/pulls/$n/$f"
  done
done
echo "Taken over: $(jq -c .take "$out/chosen.json"), left: $(jq -c '[.left[].number]' "$out/chosen.json")"
