#!/usr/bin/env bash
# offline.sh <command …>: runs a command without a network, for the steps of a build that run code of packages after everything was
# loaded (release.yml, build-develop.sh). The command cannot get the network back: it has no sudo, no group (docker) and no capability, and
# of the variables only those named here. It is no prison: it may change the files of its user, so a job with a key never runs it.
set -euo pipefail
keep=()
for name in PATH HOME LANG LC_ALL TMPDIR DB_CONNECTION DB_DATABASE; do [ -z "${!name:-}" ] || keep+=("$name=${!name}"); done
# "lo" is needed by programs that talk to themselves. Without the rights for all this the build stops – it never goes on with a network.
# shellcheck disable=SC2016 # the inner shell expands it
exec sudo -n unshare --net -- sh -c 'ip link set lo up && exec "$@"' - \
  setpriv --reuid "$(id -u)" --regid "$(id -g)" --clear-groups --no-new-privs --inh-caps=-all --bounding-set=-all env -i "${keep[@]}" "$@"
