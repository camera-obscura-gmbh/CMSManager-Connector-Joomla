#!/usr/bin/env bash
set -euo pipefail
cms=$1
version=$2
output=$3
root=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
sandbox=$(mktemp -d "${TMPDIR:-/tmp}/cmsmanager-site.XXXXXX")
server_pids=()
cleanup() {
  for pid in "${server_pids[@]:-}"; do
    if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; fi
  done
  for pid in "${server_pids[@]:-}"; do
    if [[ -n "$pid" ]]; then wait "$pid" 2>/dev/null || true; fi
  done
  rm -rf "$sandbox"
}
trap cleanup EXIT
php -d "sys_temp_dir=$sandbox" "$root/tests/connector-rate-limit.php"
admin_password=$(php -r 'echo bin2hex(random_bytes(16)) . "aZ9!";')
  curl -fsSL --retry 2 "https://github.com/joomla/joomla-cms/releases/download/$version/Joomla_${version}-Stable-Full_Package.zip" -o "$sandbox/cms.zip"
  mkdir "$sandbox/joomla"
  cd "$sandbox/joomla"
  unzip -q "$sandbox/cms.zip"
  php installation/joomla.php install --no-interaction \
    --site-name='CMSManager fixture' --admin-user='Test Admin' --admin-username=sandbox \
    --admin-password="$admin_password" --admin-email=sandbox@example.test \
    --db-type=mysqli --db-host="127.0.0.1:$CMS_DB_PORT" --db-user=cmsmanager --db-pass="$CMS_DB_PASSWORD" \
    --db-name=cmsmanager --db-prefix=cms_
  if [[ -d installation ]]; then mv installation "$sandbox/finished-installation"; fi
  php cli/joomla.php extension:install --no-interaction --path="$(printf '%s' "$output"/cmsmanager-joomla-*.zip)"
  php -r 'require $argv[1]; exit(1);' administrator/components/com_cmsmanager/connector-v1.php
  php cli/joomla.php user:add --no-interaction --username=second-admin --name='Second Admin' \
    --password="$admin_password" --email=second@example.test --usergroup='Super Users'
  php cli/joomla.php user:add --no-interaction --username=delegated --name='Delegated Admin' \
    --password="$admin_password" --email=delegated@example.test --usergroup=Manager
  php "$root/tests/joomla-setup.php"
  route='/api/index.php/v1/cmsmanager/status'
  mkdir "$sandbox/update"
  cp "$output/changelog.xml" "$output"/cmsmanager-joomla-*.zip "$sandbox/update/"
  sed 's@https://github.com/camera-obscura-gmbh/CMSManager-Connector-Joomla/releases/download/v[^/]*/@http://127.0.0.1:8099/__cmsmanager/@g' "$output/updates.xml" > "$sandbox/update/updates.xml"
  export CMSMANAGER_UPDATE_FIXTURE="$sandbox/update"
for port in 8099 8100; do
  php -d opcache.enable=0 -d "sys_temp_dir=$sandbox" -S "127.0.0.1:$port" "$root/tests/serve.php" > "$sandbox/server-$port.log" 2>&1 &
  server_pids+=("$!")
done
url="http://127.0.0.1:8099$route"
for attempt in {1..15}; do
  if curl -sS -H 'Accept: application/json' -o "$sandbox/failure.json" -w '%{http_code}' "$url" > "$sandbox/code" 2>/dev/null; then
    break
  fi
  sleep 1
done
if [[ $(cat "$sandbox/code") != 403 ]]; then
  cat "$sandbox/server-8099.log"
  cat "$sandbox/failure.json"
  if [[ "$cms" == joomla ]]; then
    curl -sS -H 'Accept: application/vnd.api+json' "$url"
  fi
  exit 1
fi
jq -e '.code == "connector_disabled" and (has("system") | not)' "$sandbox/failure.json" >/dev/null
CMS_ADMIN_PASSWORD="$admin_password" "$SCHEMA_PYTHON" "$root/tests/joomla-admin.py" "$sandbox/token"
token=$(cat "$sandbox/token")
[[ $(curl -sS -H 'Accept: application/json' -o "$sandbox/failure.json" -w '%{http_code}' "$url") == 401 ]]
jq -e '.code == "invalid_token" and (has("system") | not)' "$sandbox/failure.json" >/dev/null

good=$(curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $token" \
  -D "$sandbox/headers" -o "$sandbox/status.json" -w '%{http_code}' "$url")
if [[ "$good" != 200 ]]; then
  cat "$sandbox/server-8099.log"
  cat "$sandbox/status.json"
  exit 1
fi
code=$(curl -sS -X POST -H "Authorization: Bearer $token" -o "$sandbox/rejected.json" -w '%{http_code}' "$url")
[[ "$code" == 401 || "$code" == 403 || "$code" == 404 || "$code" == 405 ]]
if grep -q '"api_version"' "$sandbox/rejected.json"; then
  exit 1
fi
grep -qi '^Cache-Control: .*no-store' "$sandbox/headers"
jq -e --arg cms "$cms" --arg version "$version" \
  '.api_version == "1" and .cms.type == $cms and .cms.version == $version and
   (.system.php_version | length > 0) and (.extensions | length > 0)' "$sandbox/status.json" >/dev/null
"$SCHEMA_PYTHON" "$root/tests/validate-status.py" "$sandbox/status.json"

assert_transport() {
  local expected=$1 transport=$2 forwarded=$3 result
  result=$(curl -sS -H 'Accept: application/json' -H "Authorization: Bearer $token" \
    -H "X-CMSManager-Test-Transport: $transport" -H "X-Forwarded-Proto: $forwarded" \
    -o "$sandbox/transport.json" -w '%{http_code}' "$url")
  if [[ "$result" != "$expected" ]]; then
    printf 'Transport %s, forwarded scheme %s, expected %s, got %s\n' "$transport" "$forwarded" "$expected" "$result" >&2
    return 1
  fi
  if [[ "$expected" == 403 ]]; then
    jq -e '.code == "https_required" and (has("system") | not)' "$sandbox/transport.json" >/dev/null
  fi
}
assert_transport 403 plain ''
assert_transport 403 plain https
assert_transport 200 tls http
cp configuration.php "$sandbox/configuration-before-proxy.php"
"$SCHEMA_PYTHON" - <<'PY'
from pathlib import Path
import re

path = Path("configuration.php")
config, count = re.subn(r"(public\s+\$behind_loadbalancer\s*=)[^;]+;", r"\1 1;", path.read_text())
if not count:
    config = re.sub(r"(class\s+JConfig\s*\{)", r"\1\n    public $behind_loadbalancer = 1;", config, count=1)
path.write_text(config)
PY
assert_transport 200 plain https
assert_transport 403 plain http
assert_transport 403 plain 'https, http'
assert_transport 403 plain unrelated
assert_transport 403 tls http
mv "$sandbox/configuration-before-proxy.php" configuration.php

release_version=$(sed -n 's/.*<version>\([^<]*\)<\/version>.*/\1/p' "$output/updates.xml" | head -n 1)
php "$root/tests/joomla-update.php" "$release_version"
curl -fsS -H 'Accept: application/json' -H "Authorization: Bearer $token" "$url" > "$sandbox/status.json"
jq -e --arg version "$release_version" '.connector_version == $version and .api_version == "1"' "$sandbox/status.json" >/dev/null
"$SCHEMA_PYTHON" "$root/tests/validate-status.py" "$sandbox/status.json"

read -r package_id update_site_id < <(php "$root/tests/joomla-uninstall.php" ids)
php cli/joomla.php extension:remove --no-interaction "$package_id"
php "$root/tests/joomla-uninstall.php" "$package_id" "$update_site_id"
code=$(curl -sS -H 'Accept: application/vnd.api+json' -H "Authorization: Bearer $token" \
  -o "$sandbox/rejected.json" -w '%{http_code}' "$url")
if [[ "$code" != 401 && "$code" != 403 && "$code" != 404 ]] || grep -q '"api_version"' "$sandbox/rejected.json"; then
  printf 'Unexpected response for the removed Joomla route (HTTP %s)\n' "$code" >&2
  exit 1
fi
