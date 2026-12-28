#!/usr/bin/env bash
# sources.sh <changes.json> <own.patch> <out>: loads the old and the new source of every updated package, checks what a program can check
# (checksum, tag, scanner) and writes the texts for the sessions that read the rest. Unpacks archives only, runs nothing of them.
# <out>/input.json: {commit, sessions: [[file …] …], stop, look, unread}; <out>/input/session-<n>/: the texts.
. "$(dirname "$0")/lib.sh"
changes=$1 own=$2 out=$3; mkdir -p "$out/packages" "$out/input"
load() { # load <address> <checksum of npm> <folder>: prints what went wrong
  mkdir -p "$3"; [ -n "$1" ] || return 0
  local auth=() file; file=$(mktemp)
  case "$1" in
    https://api.github.com/repos/*) auth=(-H "Authorization: Bearer ${GH_TOKEN:?}") ;; # curl drops it on the way to another host
    https://registry.npmjs.org/*) ;;
    *) echo "its archive has an unknown address"; return 0 ;;
  esac
  curl -fsSL --proto '=https' --proto-redir '=https' --retry 3 --max-time 180 --max-filesize 120000000 "${auth[@]}" -o "$file" "$1" || { echo "its archive could not be loaded"; rm -f "$file"; return 0; }
  if [[ "$1" == https://registry.npmjs.org/* ]]; then
    [ "$2" = "sha512-$(openssl dgst -sha512 -binary "$file" | base64 -w0)" ] || { echo "its archive does not have the checksum of the lock file"; rm -f "$file"; return 0; }
    tar -xzf "$file" -C "$3" --no-same-owner --no-same-permissions --strip-components=1 2> /dev/null || echo "its archive cannot be read"
  else
    rmdir "$3"; mkdir "$3.zip"; unzip -q -o "$file" -d "$3.zip" < /dev/null 2> /dev/null || echo "its archive cannot be read"
    # One folder around everything, as Composer unpacks it; nothing beside it is lost.
    if [ "$(find "$3.zip" -mindepth 1 -maxdepth 1 | wc -l)" = 1 ] && [ -d "$(find "$3.zip" -mindepth 1 -maxdepth 1)" ]; then mv "$(find "$3.zip" -mindepth 1 -maxdepth 1)" "$3"; rm -rf "$3.zip"; else mv "$3.zip" "$3"; fi
  fi
  rm -f "$file"
  # Anything that is no file, folder or link (a pipe, a device) does not belong into a package.
  [ -z "$(find "$3" ! -type f ! -type d ! -type l -print -quit)" ] || echo "its archive holds something else than files"
}
tag() { # tag <repository> <version> <commit>: does the tag of the repository name the commit of the lock file?
  local sha; [[ "$1" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ && "$2" =~ ^v?[0-9][A-Za-z0-9.+-]*$ ]] || { echo "its repository or version cannot be checked"; return 0; }
  sha=$(gh api "repos/$1/commits/$2" --jq .sha 2> /dev/null) || { echo "its repository has no tag $2"; return 0; }
  [ "$sha" = "$3" ] || echo "the tag $2 of its repository names another commit than the lock file: it was moved"
}
one() { # one <number>
  local i=$1 dir=$out/packages/$1 change code problems=""
  mkdir -p "$dir/show/old" "$dir/show/new"; change=$(jq -c ".[$i]" "$changes"); echo "$change" > "$dir/change.json"; : > "$dir/diff"
  field() { jq -r ".$1" <<< "$change"; }
  code=$(field code)
  echo '{"files":[],"notes":[],"unread":[],"stop":[]}' > "$dir/facts.json"
  case "$code" in
    none) ;;
    elsewhere) jq '.unread = ["a compiled program for another system, not installed by the workflows"]' "$dir/facts.json" > "$dir/next" && mv "$dir/next" "$dir/facts.json" ;;
    archive)
      problems=$(load "$(field old_url)" "$(field old_integrity)" "$dir/old"; load "$(field new_url)" "$(field new_integrity)" "$dir/new"; [ "$(field manager)" != composer ] || tag "$(field repository)" "$(field tag)" "$(field commit)")
      if [ -n "$problems" ]; then
        jq --arg p "$problems" '.stop = ($p | split("\n") | map(select(. != "")))' "$dir/facts.json" > "$dir/next" && mv "$dir/next" "$dir/facts.json"
      else
        tool prepare "$dir" "$(field role)" > "$dir/facts.json"
        (cd "$dir" && git -c core.quotepath=off diff --no-index --text --no-renames --no-ext-diff --no-textconv --no-color --patience -U40 show/old show/new) > "$dir/diff" || true
      fi ;;
    *) jq '.stop = ["there is no archive to read"]' "$dir/facts.json" > "$dir/next" && mv "$dir/next" "$dir/facts.json" ;;
  esac
  rm -rf "$dir/old" "$dir/new" "$dir/show"; touch "$dir/ready"
}
n=$(jq length "$changes")
for ((i = 0; i < n; i++)); do
  one "$i" &
  (((i + 1) % 6)) || wait
done
wait
[ "$(find "$out/packages" -name ready | wc -l)" = "$n" ] || stop "Not every package could be prepared for the review."
tool review-input "$out/packages" "$own" "$out/input" > "$out/sessions.json"
jq --arg commit "$(git rev-parse HEAD)" '{commit: $commit} + .' "$out/sessions.json" > "$out/input.json"
output sessions "$(jq '.sessions | length' "$out/input.json")"
jq -r '"Sessions: \(.sessions | length), stop: \(.stop | length), to look at: \(.look | length), not read: \(.unread | length)", (.stop[:20][] | "stop: \(.)")' "$out/input.json"
