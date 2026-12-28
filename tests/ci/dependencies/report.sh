#!/usr/bin/env bash
# report.sh <folder with attention.md and released.md>: the messages to the maintainer. GH_TOKEN with issues: write.
. "$(dirname "$0")/lib.sh"
dir=$1 LABEL=dependency-automation; : "${MAINTAINER:?}"
tool secrets "$dir/attention.md" "$dir/released.md" || stop "The report is withheld."
gh api "repos/$R/labels/$LABEL" > /dev/null 2>&1 || gh api -X POST "repos/$R/labels" -f name="$LABEL" -f color=1d76db -f description="Nightly dependency updates" > /dev/null
issue() { # issue <title> <file>: opens an issue with an assignee (that sends the notification) and prints its number
  jq -n --arg t "$1" --arg l "$LABEL" --arg a "$MAINTAINER" --rawfile b "$2" '{title: $t, body: $b, labels: [$l], assignees: [$a]}' | gh api -X POST "repos/$R/issues" --input - --jq .number
}
title="Dependency updates need a maintainer"
# Only an issue the workflow has opened itself.
open=$(gh api "repos/$R/issues?state=open&labels=$LABEL&per_page=50" --jq "[.[] | select(.title == \"$title\" and .user.login == \"github-actions[bot]\" and .pull_request == null)][0].number // empty")
if [ -s "$dir/attention.md" ]; then
  if [ -z "$open" ]; then
    echo "Opened #$(issue "$title" "$dir/attention.md")."
  else
    { gh api "repos/$R/issues/$open" --jq .body; gh api --paginate "repos/$R/issues/$open/comments?per_page=100" --jq '.[] | select(.user.login == "github-actions[bot]") | .body'; } > "$dir/before.md"
    if [ "$(tool mark "$dir/before.md")" != "$(tool mark "$dir/attention.md")" ]; then
      jq -n --rawfile b "$dir/attention.md" '{body: $b}' | gh api -X POST "repos/$R/issues/$open/comments" --input - > /dev/null; echo "Commented on #$open."
    fi
  fi
elif [ -n "$open" ]; then
  gh api -X POST "repos/$R/issues/$open/comments" -f body="Solved: the last run had nothing left for a maintainer." > /dev/null
  gh api -X PATCH "repos/$R/issues/$open" -f state=closed > /dev/null; echo "Closed #$open."
fi
if [ -s "$dir/released.md" ]; then
  number=$(issue "$(head -1 "$dir/released.md" | cut -d: -f1)" "$dir/released.md")
  gh api -X PATCH "repos/$R/issues/$number" -f state=closed -f state_reason=completed > /dev/null; echo "Reported the release in #$number."
fi
