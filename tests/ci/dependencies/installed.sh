#!/usr/bin/env bash
# installed.sh <folder with composer.json, composer.lock, package.json, package-lock.json> <folder>: lets Composer and npm install the lock
# files as the workflows and the Docker image do, only to compare the files with what the review was shown (Installation.php). No script, no
# plugin and no code of a package runs. sources.sh calls it after every new archive was found to be in order.
. "$(dirname "$0")/lib.sh"
from=$(cd "$1" && pwd); mkdir -p "$2"; cd "$2"
COMPOSER=${COMPOSER_BIN:-composer} NPM=${NPM_BIN:-npm}
cp "$from"/composer.json "$from"/composer.lock "$from"/package.json "$from"/package-lock.json .
# The token of the workflow, which may only read, because GitHub allows few downloads without one.
export COMPOSER_AUTH; COMPOSER_AUTH=$(jq -nc --arg t "${GH_TOKEN:-}" 'if $t == "" then {} else {"github-oauth": {"github.com": $t}} end')
packages() { timeout -k 10 900 "$COMPOSER" install --prefer-dist --no-scripts --no-plugins --no-interaction --no-progress --no-ansi --ignore-platform-reqs "$@" > composer.log 2>&1 || { tail -5 composer.log; stop "Composer could not install the new versions."; }; }
modules() { (unset GH_TOKEN COMPOSER_AUTH; timeout -k 10 900 "$NPM" ci --ignore-scripts --no-audit --no-fund "$@") > npm.log 2>&1 || { tail -5 npm.log; stop "npm could not install the new versions."; }; }
packages --no-dev; jq -r '.packages[].name' vendor/composer/installed.json > vendor.names
packages
modules --omit=dev; jq -r '.packages | keys[]' node_modules/.package-lock.json > node_modules.names
# The list of npm is only a list: the folders have to be there as well.
while IFS= read -r path; do [ -d "$path" ] || stop "npm says it has installed $path, but it is not there."; done < node_modules.names
modules
