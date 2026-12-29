#!/usr/bin/env bash
# report.sh <folder with attention.md, halt.md and released.md>: the messages to the maintainer. GH_TOKEN with issues: write.
. "$(dirname "$0")/lib.sh"
frame 6 "Writing the messages" "$@"
dir=$1 LABEL=dependency-automation; : "${MAINTAINER:?}"
tool secrets "$dir/attention.md" "$dir/halt.md" "$dir/released.md" || stop "The report is withheld."
gh api "repos/$R/labels/$LABEL" > /dev/null 2>&1 || gh api -X POST "repos/$R/labels" -f name="$LABEL" -f color=1d76db -f description="Nightly dependency updates" > /dev/null
issue() { # issue <title> <file>: opens an issue with an assignee (that sends the notification) and prints its number
  jq -n --arg t "$1" --arg l "$LABEL" --arg a "$MAINTAINER" --rawfile b "$2" '{title: $t, body: $b, labels: [$l], assignees: [$a]}' | gh api -X POST "repos/$R/issues" --input - --jq .number
}
if [ -s "$dir/halt.md" ]; then
  # Never closed by a script, and gate.sh publishes nothing while it is open.
  halted=$(gh api "repos/$R/issues?state=open&labels=$LABEL&per_page=50" --jq "[.[] | select(.title == \"$HALTED\" and .user.login == \"github-actions[bot]\")][0].number // empty")
  if [ -z "$halted" ]; then echo "Opened #$(issue "$HALTED" "$dir/halt.md"): nothing is published until it is closed."
  else jq -n --rawfile b "$dir/halt.md" '{body: $b}' | gh api -X POST "repos/$R/issues/$halted/comments" --input - > /dev/null; echo "Commented on #$halted."; fi
fi
title="Dependency updates need a maintainer"
# Only an issue the workflow has opened itself.
open=$(gh api "repos/$R/issues?state=open&labels=$LABEL&per_page=50" --jq "[.[] | select(.title == \"$title\" and .user.login == \"github-actions[bot]\" and .pull_request == null)][0].number // empty")
if [ -s "$dir/attention.md" ]; then
  if [ -z "$open" ]; then
    open=$(issue "$title" "$dir/attention.md"); echo "Opened #$open."
    # Tomorrow the issue has another text, and an update a session has stopped is not read again: what it found stays in a comment.
    if grep -q '^<!-- judged ' "$dir/attention.md"; then jq -n --rawfile b "$dir/attention.md" '{body: $b}' | gh api -X POST "repos/$R/issues/$open/comments" --input - > /dev/null; fi
  else
    gh api "repos/$R/issues/$open" --jq .body > "$dir/before.md"
    # The text is always that of the last night, with the pull request that is open now. Only a comment sends a notification.
    jq -n --rawfile b "$dir/attention.md" '{body: $b}' | gh api -X PATCH "repos/$R/issues/$open" --input - > /dev/null
    if [ "$(tool mark "$dir/before.md")" != "$(tool mark "$dir/attention.md")" ]; then
      { echo "Something is different from the night before:"; echo; cat "$dir/attention.md"; } > "$dir/comment.md"
      jq -n --rawfile b "$dir/comment.md" '{body: $b}' | gh api -X POST "repos/$R/issues/$open/comments" --input - > /dev/null; echo "Commented on #$open."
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
