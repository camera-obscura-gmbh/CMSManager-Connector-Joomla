#!/bin/sh
set -eu
root=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
mkdir -p "$1"
output=$(CDPATH='' cd -- "$1" && pwd)
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT
export TZ=UTC

archive() (
    cd "$1"
    find . -type f -exec touch -t 202001010000 {} +
    find . -type f | LC_ALL=C sort | zip -q -X "$2" -@
)

version=$(sed -n 's/^[[:space:]]*<version>\(.*\)<\/version>$/\1/p' "$root/pkg_cmsmanager.xml")
test -n "$version"
grep -Fq "<version>$version</version>" "$root/component/com_cmsmanager.xml"
grep -Fq "<version>$version</version>" "$root/webservices/cmsmanager.xml"
grep -Fq "const VERSION = '$version';" "$root/component/admin/src/Service/Settings.php"
mkdir "$stage/package"
cp -R "$root/component" "$root/webservices" "$stage/"
cp "$root/api/connector-v1.php" "$stage/component/admin/"
archive "$stage/component" "$stage/package/com_cmsmanager.zip"
archive "$stage/webservices" "$stage/package/plg_webservices_cmsmanager.zip"
cp "$root/pkg_cmsmanager.xml" "$root/LICENSE" "$stage/package/"
archive "$stage/package" "$output/cmsmanager-joomla-$version.zip"
python3 "$root/scripts/release-metadata.py" "$output"
