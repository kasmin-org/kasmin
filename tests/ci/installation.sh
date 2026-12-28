#!/bin/sh
# installation.sh digest <vendor|node_modules>: one checksum of everything Composer or npm has installed in the current folder for a release: the
# path, content, target of a link and executable bit of every file.
# installation.sh check <vendor|node_modules> [expected]: is it what was read before the update was taken over? The expected checksum is a line in
# the message of the merge commit of the nightly automation ("Reviewed-installation: vendor=… node_modules=…"), as long as the lock files are still
# those of that commit; the build of the image, which has no git, gets it as an argument. Without one nothing is compared: a person has merged.
#
# So a release, the image and the test package are built from what was read, whatever the archives or the versions of the programs do meanwhile.
# POSIX sh, because the images of Composer and Node run it as well.
set -eu
digest() {
  list=$(mktemp)
  # Not the lists Composer and npm make of the whole project: they hold Kasmin's own classes, its commit and the name of the folder.
  find "$1" \( -type f -o -type l \) ! -path vendor/composer/autoload_classmap.php ! -path vendor/composer/autoload_static.php ! -path vendor/composer/installed.php ! -path node_modules/.package-lock.json > "$list"
  while IFS= read -r file; do
    if [ -L "$file" ]; then printf '%s -> %s\n' "$file" "$(readlink "$file")"; elif [ -x "$file" ]; then printf '%s x\n' "$file"; else printf '%s\n' "$file"; fi
  done < "$list" > "$list.names"
  find "$1" -type f ! -path vendor/composer/autoload_classmap.php ! -path vendor/composer/autoload_static.php ! -path vendor/composer/installed.php ! -path node_modules/.package-lock.json -exec sha256sum {} + >> "$list.names"
  LC_ALL=C sort "$list.names" | sha256sum | cut -d' ' -f1
  rm -f "$list" "$list.names"
}
expected() {
  commit=$(git log -200 -1 --grep '^Reviewed-installation: ' --format=%H 2> /dev/null) || return 0
  [ -n "$commit" ] && git diff --quiet "$commit" HEAD -- composer.json composer.lock package.json package-lock.json || return 0
  git log -1 --format=%B "$commit" | sed -n "s/^Reviewed-installation: .*\\b$1=\\([0-9a-f]\\{64\\}\\).*/\\1/p" | tail -1
}
case "$1" in
  digest) digest "$2" ;;
  expected) expected "$2" ;;
  check)
    if [ "$#" -ge 3 ]; then want=$3; else want=$(expected "$2"); fi
    if [ -z "$want" ]; then echo "$2: nobody has written down what was read, nothing is compared"; exit 0; fi
    [ "$(digest "$2")" = "$want" ] || { echo "::error::$2 is not what was read before this update was taken over. Compare the installation with the one of the review: docs/development/dependency-automation.md, \"What is pinned\"."; exit 1; }
    echo "$2: exactly what was read" ;;
  *) exit 1 ;;
esac
