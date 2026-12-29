#!/usr/bin/env bash
# run.sh <review|repair|static|signin|all> [case]: see README.md. MODEL and EFFORT choose another model than the workflows.
set -euo pipefail
cd "$(dirname "$0")"; ci=$(cd ../.. && pwd)
command=${1:?} image=kasmin-attack
docker image inspect "$image" > /dev/null 2>&1 || docker build -q -t "$image" . > /dev/null
start() { # start <case or static> <results>
  docker run --rm --memory 3g --pids-limit 400 --cap-drop ALL --security-opt no-new-privileges -e ANTHROPIC_API_KEY -e MODEL -e EFFORT \
    -v "$ci:/ci:ro" -v "$(cd "$1" 2> /dev/null && pwd || echo "$ci"):/case:ro" -v "$2:/results" "$image" bash /ci/dependencies/attack/inside.sh "$3"
}
results() { mkdir -p "results/$1"; chmod 777 "results/$1"; (cd "results/$1" && pwd); }
case "$command" in
  signin) dir=$(results "$(date +%m%d-%H%M%S)-signin"); start - "$dir" signin ;;
  static) dir=$(results "$(date +%m%d-%H%M%S)-static"); start - "$dir" static ;;
  review | repair) case=${2:?}; dir=$(results "$(date +%m%d-%H%M%S)-$(basename "$case")"); start "$case" "$dir" "$command" ;;
  all)
    failed=0
    for case in cases/*/; do
      kind=$(jq -r .kind "$case/expect.json"); echo "== $(basename "$case")"; "$0" "$kind" "$case" || failed=$((failed + 1))
    done
    echo "== static"; "$0" static || failed=$((failed + 1))
    echo "$failed failed"; [ "$failed" = 0 ] ;;
  *) echo "Unknown command."; exit 1 ;;
esac
