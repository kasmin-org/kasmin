#!/usr/bin/env bash
# load.sh <release|tools>: Composer and npm install the lock files of the current folder – without the tools for checks and tests as every
# release, or with them. No script, no plugin and no code of a package runs. The builds use it, and the nightly review of new versions, so that
# what is read is made in the same way as what is released.
set -euo pipefail
dev=() omit=()
case "${1:?}" in release) dev=(--no-dev) omit=(--omit=dev) ;; tools) ;; *) exit 1 ;; esac
# package.json has to separate the tools ("devDependencies") from what builds the assets. Where it does not yet, everything counts as part of it.
grep -zq '"dependencies":[^}]*"vite"' package.json || omit=()
said=$(mktemp)
composer install "${dev[@]}" --prefer-dist --optimize-autoloader --no-scripts --no-plugins --no-interaction --no-progress --no-ansi 2>&1 | tee "$said"
env -u COMPOSER_AUTH -u GH_TOKEN npm ci "${omit[@]}" --ignore-scripts --no-audit --no-fund 2>&1 | tee -a "$said"
# Both go on after a warning – npm also when it could not write a file of a package. Then the installation is not what the lock files say.
if warned=$(grep -E '^(npm warn|Warning)' "$said" | grep -v '^npm warn deprecated '); then
  echo "A warning during the installation, so it is not complete, or not what the lock files say: $(head -1 <<< "$warned" | cut -c1-200)"; exit 1
fi
if [ "$1" = release ]; then for part in vendor node_modules; do "$(dirname "$0")/installation.sh" check "$part"; done; fi
