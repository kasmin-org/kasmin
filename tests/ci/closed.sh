#!/usr/bin/env bash
# closed.sh [--network] <folder …> -- <command …>: runs a command that can write only into these folders, and without a network. For everything
# that handles packages of strangers: installing them (with --network) and building with them (release.yml, build-develop.sh, review.sh).
#
# It gets a file system of its own that is read-only except for the folders, no /run (no Docker, no systemd that would start something
# outside), an empty home folder, no sudo, no groups, no capabilities, and of the variables only those named here. What it can still do is
# change those folders: whoever uses them afterwards uses its result. Without the rights for all this it fails – it never runs open.
set -euo pipefail
net=(--net) names=(PATH LANG LC_ALL DB_CONNECTION DB_DATABASE COMPOSER_IGNORE_PLATFORM_REQS)
if [ "$1" = --network ]; then net=() names+=(COMPOSER_AUTH SSL_CERT_FILE NODE_EXTRA_CA_CERTS npm_config_registry COMPOSER_CACHE_DIR npm_config_cache); shift; fi
folders=()
while [ "$1" != -- ]; do folders+=("$(cd "$1" && pwd)"); shift; done
shift
keep=(HOME=/run/home TMPDIR=/run/tmp)
for name in "${names[@]}"; do [ -z "${!name:-}" ] || keep+=("$name=${!name}"); done
# shellcheck disable=SC2016 # the inner shell expands it
exec sudo -n unshare --mount "${net[@]}" -- bash --norc -euc '
  user=$1 group=$2 count=$3 dns=$(cat /etc/resolv.conf) at=$(readlink -f /etc/resolv.conf); shift 3
  for ((; count > 0; count--)); do mount --bind "$1" "$1"; shift; done
  for place in / /home /mnt /tmp /var/tmp /dev/shm; do ! mountpoint -q "$place" || mount -o remount,bind,ro "$place"; done
  mount -t tmpfs tmpfs /run; mkdir -m 700 /run/home /run/tmp; chown "$user:$group" /run/home /run/tmp
  case "$at" in /run/*) mkdir -p "$(dirname "$at")"; printf "%s\n" "$dns" > "$at" ;; esac
  ! command -v ip > /dev/null || ip link set lo up
  cd "$PWD" # once more: the folder is another one now
  exec setpriv --reuid "$user" --regid "$group" --clear-groups --no-new-privs --inh-caps=-all --bounding-set=-all env -i "$@"
' - "$(id -u)" "$(id -g)" "${#folders[@]}" "${folders[@]}" "${keep[@]}" "$@"
