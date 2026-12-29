#!/usr/bin/env bash
# collect.sh <main|develop> <out>: the open pull requests that claim to be from Dependabot, checked (PullRequests.php), with the lock files
# of the real ones. Reads only. The files are data: only names of packages are taken from them.
. "$(dirname "$0")/lib.sh"
frame 5 "Looking for pull requests of Dependabot" "$@"
target=$1 out=$2
mkdir -p "$out/pulls"
gh api --paginate "repos/$R/pulls?state=open&base=$target&per_page=100" | jq -s 'add // []' > "$out/raw.json"
# First what costs nothing: account, repository, branch. Only for those that pass, and not for more than a few, GitHub is asked again.
tool sort "$out/raw.json" "$R" > "$out/sorted.json"
echo '[]' > "$out/pulls.json"
for n in $(jq -r '.examine[]' "$out/sorted.json"); do
  gh api "repos/$R/pulls/$n" > "$out/pull.json"
  gh api --paginate "repos/$R/pulls/$n/files?per_page=100" --jq '.[].filename' | jq -R . | jq -s . > "$out/files.json"
  gh api "repos/$R/pulls/$n/commits?per_page=100" > "$out/commits.json"
  jq --slurpfile p "$out/pull.json" --slurpfile f "$out/files.json" --slurpfile c "$out/commits.json" '. + [$p[0] + {files: $f[0], commits_list: $c[0]}]' "$out/pulls.json" > "$out/next.json"
  mv "$out/next.json" "$out/pulls.json"
done
tool choose "$out/pulls.json" "$target" "$R" > "$out/next.json"
jq --slurpfile s "$out/sorted.json" '.left += $s[0].left' "$out/next.json" > "$out/chosen.json"
for n in $(jq -r '.take[]' "$out/chosen.json"); do
  # The commit whose signature was checked, not whatever the branch holds by now.
  sha=$(jq -r --argjson n "$n" '.[] | select(.number == $n) | .commits_list[-1].sha' "$out/pulls.json")
  [ "$sha" = "$(jq -r --argjson n "$n" '.[] | select(.number == $n) | .head.sha' "$out/pulls.json")" ] && is_sha "$sha" || stop "Pull request #$n of Dependabot changed while it was looked at."
  mkdir -p "$out/pulls/$n"
  for f in composer.lock package-lock.json; do
    gh api -H "Accept: application/vnd.github.raw+json" "repos/$R/contents/$f?ref=$sha" > "$out/pulls/$n/$f"
  done
done
echo "From Dependabot: $(jq -c .take "$out/chosen.json"), not taken over: $(jq -c '[.left[] | "#\(.number) \(.reason)"]' "$out/chosen.json")"
