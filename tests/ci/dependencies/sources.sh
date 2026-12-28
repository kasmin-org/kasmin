#!/usr/bin/env bash
# sources.sh <changes.json> <own.patch> <out>: loads the old and the new source of every updated package, checks what a program can check
# (checksum, tag, archive, scanner), compares it with what Composer and npm really install, and writes the texts for the sessions that read
# the rest. Runs nothing of a package. What goes wrong with one package becomes a reason that names it and stops only the release.
# Beside changes.json: new/ with the lock files and the plan (changes.sh). DEPENDABOT=true: a real pull request started the run.
# <out>/input.json: {commit, sessions: [[file …] …], stop, look, unread, code}; <out>/input/session-<n>/: the texts.
. "$(dirname "$0")/lib.sh"
changes=$1 own=$2 out=$3 new=$(dirname "$1")/new; mkdir -p "$out/packages" "$out/input"
load() { # load <address> <checksum of npm> <commit> <folder>: unpacks into <folder>, lists the files in <folder>.json, prints what went wrong
  mkdir -p "$4"; [ -n "$1" ] || return 0
  local auth=() file=$4.archive kind=composer
  case "$1" in
    https://api.github.com/repos/*) auth=(-H "Authorization: Bearer ${GH_TOKEN:?}") ;; # curl drops it on the way to another host
    https://registry.npmjs.org/*) kind=npm ;;
    *) echo "its archive has an unknown address"; return 0 ;;
  esac
  curl -fsSL --proto '=https' --proto-redir '=https' --retry 3 --max-time 180 --max-filesize 120000000 "${auth[@]}" -o "$file" "$1" || { echo "its archive could not be loaded"; return 0; }
  if [ "$kind" = npm ] && [ "$2" != "sha512-$(openssl dgst -sha512 -binary "$file" | base64 -w0)" ]; then echo "its archive does not have the checksum of the lock file"; return 0; fi
  if ! LIMIT=240 tool unpack "$kind" "$file" "$4" "$3" > "$4.said" 2> "$4.errors"; then
    if [ -s "$4.said" ] && [ ! -s "$4.errors" ]; then head -c 400 "$4.said" | head -1; else echo "its archive could not be unpacked within the limits for time and memory"; fi
    return 0
  fi
  mv "$4.said" "$4.json"; rm -f "$file"
}
tag() { # tag <repository> <version> <commit>: does the tag of the repository name the commit of the lock file?
  local sha; [[ "$1" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ && "$2" =~ ^v?[0-9][A-Za-z0-9.+-]*$ ]] || { echo "its repository or version cannot be checked"; return 0; }
  sha=$(gh api "repos/$1/commits/$2" --jq .sha 2> /dev/null) || { echo "its repository has no tag $2"; return 0; }
  [ "$sha" = "$3" ] || echo "the tag $2 of its repository names another commit than the lock file: it was moved"
}
broken() { while IFS= read -r reason; do [ -z "$reason" ] || tool broken "$1/facts.json" "$reason"; done <<< "$2"; } # broken <folder of the package> <reasons>
facts() { jq "${@:2}" "$1/facts.json" > "$1/next" && mv "$1/next" "$1/facts.json"; } # facts <folder> <arguments of jq>
one() { # one <number>
  local dir=$out/packages/$1 change said status=0
  mkdir -p "$dir/show/old" "$dir/show/new"; change=$(jq -c ".[$1]" "$changes"); echo "$change" > "$dir/change.json"; : > "$dir/diff"
  field() { jq -r ".$1" <<< "$change"; }
  echo '{"files":[],"notes":[],"unread":[],"stop":[],"broken":[]}' > "$dir/facts.json"
  case "$(field code)" in
    none) ;;
    elsewhere) facts "$dir" '.unread = ["npm does not install it on the systems Kasmin is built on"]' ;;
    archive)
      said=$(load "$(field new_url)" "$(field new_integrity)" "$([ "$(field manager)" != composer ] || field commit)" "$dir/new")
      if [ -n "$said" ]; then touch "$dir/unsafe"; broken "$dir" "$said"; else
        mv "$dir/new.json" "$dir/files.json"
        said=$(load "$(field old_url)" "$(field old_integrity)" "" "$dir/old")
        # An old version nobody can read for sure counts as none: everything is shown as new.
        [ -z "$said" ] || { rm -rf "$dir/old"; mkdir "$dir/old"; }
        if LIMIT=240 tool prepare "$dir" "$(field role)" > "$dir/next"; then mv "$dir/next" "$dir/facts.json"; else broken "$dir" "it is too large to be read within the limits for time and memory"; fi
        [ -z "$said" ] || facts "$dir" --arg s "$said" '.notes += ["Shown as new, because the old version could not be read: \($s)"]'
        (cd "$dir" && timeout -k 5 240 git -c core.quotepath=off diff --no-index --text --no-renames --no-ext-diff --no-textconv --no-color --patience -U40 show/old show/new) > "$dir/diff" || status=$?
        [ "$status" -le 1 ] || broken "$dir" "its changes could not be compared within the limit for time"
      fi
      if [ "$(field manager)" = composer ]; then said=$(tag "$(field repository)" "$(field tag)" "$(field commit)"); [ -z "$said" ] || facts "$dir" --arg s "$said" '.stop += [$s]'; fi ;;
    *) facts "$dir" '.stop = ["there is no archive to read"]' ;;
  esac
  rm -rf "$dir/old" "$dir/new" "$dir/show"; rm -f "$dir"/*.archive; touch "$dir/ready"
}
n=$(jq length "$changes")
for ((i = 0; i < n; i++)); do
  one "$i" &
  (((i + 1) % 6)) || wait
done
wait
for ((i = 0; i < n; i++)); do
  dir=$out/packages/$i; [ ! -e "$dir/ready" ] || continue
  rm -rf "$dir/old" "$dir/new" "$dir/show"; mkdir -p "$dir"; touch "$dir/unsafe"; : > "$dir/diff"; jq ".[$i]" "$changes" > "$dir/change.json"
  broken "$dir" "it could not be prepared for the review (time, memory or space)"
done
: > "$out/stop"
# Only archives nobody can misread are given to Composer and npm: a bomb or a trick stops the release before that.
if [ -z "$(find "$out/packages" -name unsafe -print -quit)" ]; then
  "$here/installed.sh" "$new" "$out/installed"
  tool compare "$out/installed" "$out/packages" "$new" > "$out/stop"; rm -rf "$out/installed"
fi
tool review-input "$out/packages" "$own" "$out/input" "$out/stop" > "$out/sessions.json"
jq --arg commit "$(git rev-parse HEAD)" '{commit: $commit} + .' "$out/sessions.json" > "$out/input.json"
ai=${DEPENDABOT:-false}; [ "$REVIEW_WITHOUT_DEPENDABOT" != yes ] || ai=true
output ai "$ai"; output sessions "$(jq '.sessions | length' "$out/input.json")"
jq -r '"Sessions: \(.sessions | length), stop: \(.stop | length), to look at: \(.look | length), not read: \(.unread | length)", (.stop[:20][] | "stop: \(.)")' "$out/input.json"
