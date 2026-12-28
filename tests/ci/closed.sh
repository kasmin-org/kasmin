#!/usr/bin/env bash
# closed.sh [--network] <folder …> -- <command …>: runs a command that can write only into these folders, and without a network. For everything
# that handles packages of strangers: installing them (with --network) and building with them (release.yml, build-develop.sh, review.sh).
#
# It gets a file system of its own that is read-only except for the folders, only its own processes – through /proc/<pid>/root another one
# would be a door –, no /run (no Docker, no systemd that would start something outside), an empty home folder, no sudo, no groups, no
# capabilities, and of the variables only those named here. When it ends, everything it has started ends. What it can still do is change those
# folders: whoever uses them afterwards uses its result.
#
# Before the command starts, the room is looked at from the inside. When something is open, the command does not run.
set -euo pipefail
net=(--net) names=(PATH LANG LC_ALL DB_CONNECTION DB_DATABASE COMPOSER_IGNORE_PLATFORM_REQS)
if [ "$1" = --network ]; then net=() names+=(COMPOSER_AUTH SSL_CERT_FILE NODE_EXTRA_CA_CERTS npm_config_registry COMPOSER_CACHE_DIR npm_config_cache); shift; fi
folders=()
while [ "$1" != -- ]; do folders+=("$(cd "$1" && pwd)"); shift; done
shift
keep=(HOME=/run/home TMPDIR=/run/tmp)
for name in "${names[@]}"; do [ -z "${!name:-}" ] || keep+=("$name=${!name}"); done
# shellcheck disable=SC2016 # the inner shell expands it
exec sudo -n unshare --mount --pid --fork --mount-proc --kill-child "${net[@]}" -- bash --norc -euc '
  user=$1 group=$2 count=$3 network=$4 dns=$(cat /etc/resolv.conf) at=$(readlink -f /etc/resolv.conf); shift 4
  own=("${@:1:count}")
  for ((; count > 0; count--)); do mount --bind "$1" "$1"; shift; done
  # Every other file system becomes read-only, wherever it is mounted; those of the kernel are none.
  while read -r _ place type _; do
    place=$(printf "%b" "$place")
    case "$type" in proc | sysfs | devtmpfs | devpts | mqueue | cgroup* | *fs_stub | autofs | binfmt_misc | tracefs | debugfs | configfs | securityfs | pstore | bpf | hugetlbfs | nsfs | fusectl) continue ;; esac
    for ((i = 0; i < ${#own[@]}; i++)); do [ "$place" != "${own[i]}" ] || continue 2; done
    mount -o remount,bind,ro "$place" 2> /dev/null || true
  done < /proc/self/mounts
  mount -t tmpfs tmpfs /run; mkdir -m 700 /run/home /run/tmp; chown "$user:$group" /run/home /run/tmp
  case "$at" in /run/*) mkdir -p "$(dirname "$at")"; printf "%s\n" "$dns" > "$at" ;; esac
  # /sys still shows the devices of the computer; the own one shows those of the room.
  [ "$network" = yes ] || { mount -t sysfs -o ro sysfs /sys; ! command -v ip > /dev/null || ip link set lo up; }
  cd "$PWD" # once more: the folder is another one now
  inside=(setpriv --reuid "$user" --regid "$group" --clear-groups --no-new-privs --inh-caps=-all --bounding-set=-all env -i "$@")
  while [ "${1#*=}" != "$1" ]; do shift; done
  "${inside[@]:0:${#inside[@]}-$#}" bash --norc -c "
    open() { echo \"closed.sh: the room is open (\$1), nothing is run\" >&2; exit 1; }
    if [ $network = no ]; then
      [ \"\$(tail -n +3 /proc/net/dev | cut -d: -f1 | tr -d \" \n\")\" = lo ] || open \"network devices\"
      [ \"\$(tail -n +2 /proc/net/route | wc -l)\" = 0 ] || open \"routes\"
    fi
    grep -q \"^CapEff:.0*\$\" /proc/self/status && grep -q \"^NoNewPrivs:.1\$\" /proc/self/status || open rights
    for place in / /tmp /var/tmp /dev/shm /mnt /usr/local/bin; do ! touch \"\$place/.closed-\$\$\" 2> /dev/null || open \"\$place\"; done
    [ \"\$(find /proc -maxdepth 1 -name \"[0-9]*\" | wc -l)\" -lt 12 ] || open processes
  "
  exec "${inside[@]}"
' - "$(id -u)" "$(id -g)" "${#folders[@]}" "$([ "${#net[@]}" = 0 ] && echo yes || echo no)" "${folders[@]}" "${keep[@]}" "$@"
