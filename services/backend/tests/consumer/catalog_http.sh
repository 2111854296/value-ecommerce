#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../../src"
work="$(mktemp -d)"
pid=''
cleanup(){ if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; fi; rm -rf "$work"; }
trap cleanup EXIT
export VALUE_CATALOG_IMAGE_ROOT="$work/images"
mkdir -m 700 "$VALUE_CATALOG_IMAGE_ROOT"
export CONSUMER_CATALOG_ENABLED=0
start(){
  php -S 127.0.0.1:18765 -t public ../tests/router.php >"$work/server.log" 2>&1 &
  pid=$!
  for i in $(seq 1 20); do if curl -fsS http://127.0.0.1:18765/api/app/v1/health >/dev/null 2>&1; then return; fi; sleep 1; done
  return 1
}
start
python3 - <<'PY'
import urllib.request,urllib.error,json
for path in ['products','products/994001','products/994001/cover','categories','merchants','merchants/catalog-ci-merchant','stores','stores/994001']:
    try: urllib.request.urlopen('http://127.0.0.1:18765/api/app/v1/'+path,timeout=10)
    except urllib.error.HTTPError as e:
        assert e.code==503 and json.load(e)['code']=='CAPABILITY_DISABLED',path
    else: raise AssertionError(path)
print('C02 default closed: 8 HTTP checks')
PY
kill "$pid"; wait "$pid" 2>/dev/null || true; pid=''
# Dedicated synthetic fixture, isolated CI DB only.
test "$VALUE_DB_NAME" = consumer_api_ci
php ../tests/consumer/catalog_seed.php
export CONSUMER_CATALOG_ENABLED=1
start
python3 ../tests/consumer/catalog_http.py enabled
php ../tests/consumer/catalog_seed.php revoke
python3 ../tests/consumer/catalog_http.py revoked
