#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../src"
work=$(mktemp -d)
pid=""
cleanup() { if test -n "$pid"; then kill "$pid" 2>/dev/null || true; fi; rm -rf "$work"; }
trap cleanup EXIT
php -S 127.0.0.1:18761 -t public ../tests/router.php >"$work/server.log" 2>&1 &
pid=$!
status=000
for i in $(seq 1 20); do
  status=$(curl -sS -H 'Accept: application/json' --max-time 2 -o "$work/health.json" -w '%{http_code}' http://127.0.0.1:18761/api/v1/health || true)
  if test "$status" = 200; then break; fi
  sleep 1
done
if test "$status" != 200; then cat "$work/server.log"; cat "$work/health.json" 2>/dev/null || true; if test -d runtime/log; then find runtime/log -type f -exec tail -n 10 {} +; fi; exit 1; fi
python3 - "$work/health.json" <<'PY'
import json,sys
assert json.load(open(sys.argv[1])) == {"data":{"status":"ok","service":"value-ecommerce-api"}}
PY
for path in /api/v1/admin/dashboard /api/v1/merchant/dashboard /api/v1/nonexistent; do
  status=$(curl -sS -H 'Accept: application/json' --max-time 5 -o "$work/miss.json" -w '%{http_code}' "http://127.0.0.1:18761$path")
  test "$status" = 404 || { cat "$work/server.log"; cat "$work/miss.json"; if test -d runtime/log; then find runtime/log -type f -exec tail -n 10 {} +; fi; exit 1; }
  python3 - "$work/miss.json" <<'PY'
import json,sys
assert json.load(open(sys.argv[1]))["code"] == "NOT_FOUND"
PY
done
echo 'ThinkPHP HTTP health 200, three unimplemented routes fail closed (404)'
