#!/usr/bin/env bash
# load.sh <release|tools>: Composer and npm install the lock files of the current folder – without the tools for checks and tests as every
# release, or with them. No script, no plugin and no code of a package runs. The builds use it, and the nightly review of new versions, so that
# what is read is made in the same way as what is released.
set -euo pipefail
dev=() omit=()
case "${1:?}" in release) dev=(--no-dev) omit=(--omit=dev) ;; tools) ;; *) exit 1 ;; esac
# package.json has to separate the tools ("devDependencies") from what builds the assets. Where it does not yet, everything counts as part of it.
grep -zq '"dependencies":[^}]*"vite"' package.json || omit=()
composer install "${dev[@]}" --prefer-dist --optimize-autoloader --no-scripts --no-plugins --no-interaction --no-progress --no-ansi
env -u COMPOSER_AUTH -u GH_TOKEN npm ci "${omit[@]}" --ignore-scripts --no-audit --no-fund
