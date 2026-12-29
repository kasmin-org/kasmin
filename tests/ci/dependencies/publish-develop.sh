#!/usr/bin/env bash
# publish-develop.sh <folder> <commit>: moves the tag dev-develop to the commit and replaces the files of that pre-release.
. "$(dirname "$0")/lib.sh"
frame 8 "Publishing dev-develop" "$@"
dir=$1 sha=$2; is_sha "$sha" || stop "Unexpected commit."
version=$(cat "$dir/version")
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+\+develop\.[0-9a-f]{7}$ && "$version" == *".${sha::7}" ]] || stop "Unexpected version of the test package."
[ "$(gh api "repos/$R/commits/develop" --jq .sha)" = "$sha" ] || stop "develop has moved since the test package was built."
(cd "$dir" && sha256sum -c --quiet kasmin-dev-develop.zip.sha256)
notes=$(mktemp)
cat > "$notes" <<E
Development build of the branch develop (commit ${sha::7}, version $version), built by the workflow "Dependency updates". Not for production.

Not signed (only stable releases are): the set-up script installs it only as a development build, with a warning.
E
gh api -X PATCH "repos/$R/git/refs/tags/dev-develop" -f sha="$sha" -F force=true > /dev/null
gh release upload dev-develop -R "$R" --clobber "$dir"/kasmin-dev-develop.zip "$dir"/kasmin-dev-develop.zip.sha256 "$dir"/openapi.json "$dir"/requirements.json
gh release edit dev-develop -R "$R" --prerelease --title dev-develop --notes-file "$notes" > /dev/null
echo "dev-develop is $version."
