#!/usr/bin/env bash
# build-develop.sh <out>: the package of the test release "dev-develop" from the checkout of develop it is started in, built as the job
# "package" of release.yml does. Publishes nothing. Runs code of the packages: its job has no secret and no write access.
set -euo pipefail
mkdir -p "$1"; out=$(cd "$1" && pwd); sha=$(git rev-parse HEAD); ci=$(cd "$(dirname "$0")/.." && pwd)
version="$(tr -d '[:space:]' < VERSION)+develop.${sha::7}"; printf '%s\n' "$version" > VERSION
"$ci/closed.sh" --network . -- "$ci/load.sh" release
"$ci/closed.sh" . "$out" -- "$ci/pack.sh" kasmin-dev-develop "$out"
[ "$(jq -r .version "$out/requirements.json")" = "$version" ]
echo "$version" > "$out/version"; ls -l "$out"
