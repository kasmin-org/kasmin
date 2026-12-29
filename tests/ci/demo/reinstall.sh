#!/usr/bin/env bash
# reinstall.sh <verify|install|clean>: installs a release anew on the empty web space of a demo instance (.github/workflows/deploy-demo.yml,
# "reinstall"). Uploads two small files by FTPS – the signed set-up script of the release and start.php –; the server then downloads,
# checks and unpacks the package itself, as at a club that uses the set-up script.
#
#   verify   loads the set-up script of the release $TAG and checks its signature with the public key in this repository
#   install  looks whether the web space is empty, uploads, and calls the start file until everything is in place
#   clean    removes what "install" uploaded, also after a failure (a step of its own with "always()")
#
# Environment: TAG, HOST, LOCALE; FTP_SERVER, FTP_USERNAME, LFTP_PASSWORD (read by lftp); APP_KEY, DB_DATABASE, DB_USERNAME, DB_PASSWORD, MAIL_HOST,
# MAIL_USERNAME, MAIL_PASSWORD, HOOK_TOKEN. No secret is an argument of a program or part of an address.
set -euo pipefail
umask 077
here=$(cd "$(dirname "$0")" && pwd); repository=$(cd "$here/../../.." && pwd)
dir=${RUNNER_TEMP:?}/kasmin-demo; mkdir -p "$dir"
fail() { echo "::error::$*"; exit 1; }
[[ ${TAG:?} =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "'${TAG}' is no release."
[[ ${HOST:?} =~ ^[a-z0-9][a-z0-9.-]*$ ]] || fail "'${HOST}' is no host name."

# ftp: the commands on standard input, encrypted and with the certificate checked; stops at the first error.
ftp() {
  [[ ${FTP_SERVER:?} =~ ^[A-Za-z0-9.-]+$ && ${FTP_USERNAME:?} =~ ^[A-Za-z0-9._@-]+$ ]] || fail "The FTP server or the FTP user has unexpected characters."
  {
    printf '%s\n' "set cmd:fail-exit true" "set ftp:ssl-force true" "set ftp:ssl-protect-data true" "set ssl:verify-certificate true" \
      "set net:max-retries 3" "set net:reconnect-interval-base 5" "set net:timeout 30" "set xfer:log false" "open --env-password -u \"$FTP_USERNAME\" \"$FTP_SERVER\""
    cat
  } > "$dir/ftp"
  timeout "${FTP_SECONDS:-120}" lftp -f "$dir/ftp"
}
names() { sed -E 's#^\./##; s#[/@*]$##' | grep -vxE '|\.|\.\.' || true; } # one name per line, as lftp lists them

# call <action>: one request to the start file; the answer is in $dir/answer.json, the status in $status.
call() {
  jq --arg action "$1" '.action = $action' "$dir/settings.json" > "$dir/request.json"
  status=$(curl -s -o "$dir/answer.json" -w '%{http_code}' --max-time 110 -H @"$dir/key" -H 'Content-Type: application/json' \
    --data-binary @"$dir/request.json" "https://${HOST}/kasmin-start-$(cat "$dir/id").php" || true)
}
answer() { jq -r ".$1 // empty" "$dir/answer.json" 2>/dev/null || true; }

case ${1:-} in
verify)
  gh release download "$TAG" -R "$GITHUB_REPOSITORY" --pattern 'kasmin-setup.php*' --dir "$dir" --clobber
  # The signature names the file and the release, so the script of an older release does not pass.
  # shellcheck disable=SC2016
  php -r '
    define("KASMIN_SETUP_FUNCTIONS_ONLY", true);
    require $argv[1]."/installer/kasmin-setup.php";
    try {
      $signature = (string) @file_get_contents($argv[2].".minisig");
      $key = ks_minisign_verify($argv[2], $signature, "kasmin-setup.php");
      in_array("tag:".$argv[3], preg_split("/\s+/", $signature), true) || throw new RuntimeException("the signature belongs to another release");
      echo "kasmin-setup.php of ", $argv[3], ": signature valid (key ", $key, ").\n";
    } catch (Throwable $e) {
      echo "::error::kasmin-setup.php of ", $argv[3], ": ", $e->getMessage(), "\n";
      exit(1);
    }
  ' "$repository" "$dir/kasmin-setup.php" "$TAG"
  touch "$dir/verified"
  ;;
install)
  [ -f "$dir/verified" ] || fail "The set-up script was not verified."
  # First only looking: nothing is uploaded to a web space that is not empty. The start file looks again, also into the database.
  # shellcheck disable=SC2016
  php -r 'define("KASMIN_SETUP_FUNCTIONS_ONLY", true); require $argv[1]."/installer/kasmin-setup.php"; echo implode("\n", KASMIN_TOLERATED), "\n";' "$repository" > "$dir/tolerated"
  ftp <<< 'cls -1a' > "$dir/root.txt" || fail "The web space of ${HOST} cannot be listed by FTPS."
  names < "$dir/root.txt" > "$dir/root"
  : > "$dir/public"
  if grep -qx public "$dir/root"; then
    ftp <<< 'cls -1a --basename public/' > "$dir/public.txt" || fail "The folder public of ${HOST} cannot be listed by FTPS."
    names < "$dir/public.txt" > "$dir/public"
  fi
  foreign=$({ grep -vxF -f "$dir/tolerated" "$dir/root" | grep -vxE 'public|\.kasmin-setup-[0-9a-f]{32}'
    grep -vxE '\.well-known|cgi-bin|\.ftpquota|error_log|kasmin-start-[0-9a-f]{32}\.php' "$dir/public" | sed 's#^#public/#'; } | head -10 | paste -sd ' ' || true)
  [ -z "$foreign" ] || fail "The web space of ${HOST} is not empty (${foreign}). Nothing was uploaded. A running demo updates itself (method: self); to install it anew, make a backup and empty the web space and the database first."

  id=$(openssl rand -hex 16); key=$(openssl rand -hex 32)
  echo "::add-mask::${key}"
  printf 'X-Kasmin-Start: %s\n' "$key" > "$dir/key"
  mkdir -p "$dir/upload"
  printf '%s' "$key" | sha256sum | cut -d' ' -f1 > "$dir/upload/key.sha256"
  cp "$dir/kasmin-setup.php" "$dir/upload/"
  URL="https://${HOST}" jq -n '{action: "", settings: {tag: env.TAG, locale: env.LOCALE, url: env.URL, app_key: env.APP_KEY, db_name: env.DB_DATABASE, db_user: env.DB_USERNAME,
    db_password: env.DB_PASSWORD, mail_host: env.MAIL_HOST, mail_user: env.MAIL_USERNAME, mail_password: env.MAIL_PASSWORD, hook_token: env.HOOK_TOKEN}}' > "$dir/settings.json"
  printf '%s\n' "$id" > "$dir/id" # from here on "clean" has something to do
  ftp > /dev/null <<EOF || fail "The upload to ${HOST} failed."
mkdir -p -f public
mkdir .kasmin-setup-${id}
put -O .kasmin-setup-${id} "$dir/upload/kasmin-setup.php"
put -O .kasmin-setup-${id} "$dir/upload/key.sha256"
put "$here/start.php" -o public/kasmin-start-${id}.php
EOF

  # A request that was cut off (Cloudflare after 100 seconds) is no failure: the next one goes on where it stopped.
  action=check lost=0 before=""
  for (( calls = 0; calls < 200; calls++ )); do
    call "$action"
    case $status in
      200) lost=0 action=step phase=$(answer phase)
        [ "$phase" = "$before" ] || echo "${HOST}: ${phase} ($(answer percent) %)"
        before=$phase
        [ "$phase" != "done" ] || { echo "${TAG} is in place on ${HOST}."; exit 0; } ;;
      409) sleep 5 ;; # the request before is still at work
      422) fail "${HOST}: $(answer error)" ;;
      404) fail "The start file does not answer on https://${HOST}. The domain must point to the folder public of the FTP user." ;;
      *) lost=$((lost + 1)); echo "${HOST} answered ${status} (${lost})."
        [ "$lost" -lt 6 ] || fail "${HOST} does not answer."
        sleep 5 ;;
    esac
  done
  fail "The installation on ${HOST} takes too long."
  ;;
clean)
  [ -f "$dir/id" ] || { rm -rf "$dir"; echo "Nothing was uploaded."; exit 0; }
  id=$(cat "$dir/id")
  # The start file deletes its folder with everything downloaded in seconds; by FTP, file by file, it takes long. FTP is for the rest.
  for _ in 1 2 3; do
    call clean
    [[ "$status" != 200 && "$status" != 404 ]] || break
    sleep 5
  done
  FTP_SECONDS=600 ftp > /dev/null 2>&1 <<EOF || true
set cmd:fail-exit false
rm -f public/kasmin-start-${id}.php
rm -r -f .kasmin-setup-${id}
EOF
  left=$( { ftp <<< 'cls -1a'; ftp <<< 'cls -1a --basename public/'; } 2>&1) || fail "${HOST} cannot be listed by FTPS: look whether public/kasmin-start-${id}.php and .kasmin-setup-${id} are gone."
  rm -rf "$dir"
  if grep -q "$id" <<< "$left"; then fail "Delete public/kasmin-start-${id}.php and .kasmin-setup-${id} on ${HOST} by FTP."; fi
  echo "The start file and its folder are gone."
  ;;
*) fail "reinstall.sh <verify|install|clean>" ;;
esac
