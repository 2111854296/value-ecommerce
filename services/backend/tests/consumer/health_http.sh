#!/usr/bin/env bash
set -euo pipefail

backend_dir="$(cd "$(dirname "$0")/../../src" && pwd)"
work="$(mktemp -d)"
pid=""
cleanup() {
  if test -n "$pid"; then kill "$pid" 2>/dev/null || true; fi
  rm -rf "$work"
}
trap cleanup EXIT

cd "$backend_dir"
port="${CONSUMER_API_TEST_PORT:-18762}"
php -S "127.0.0.1:${port}" -t public ../tests/router.php >"$work/server.log" 2>&1 &
pid=$!

for _ in $(seq 1 20); do
  status=$(curl -sS --max-time 2 -o "$work/consumer.json" -w '%{http_code}' "http://127.0.0.1:${port}/api/app/v1/health" || true)
  if test "$status" = 200; then break; fi
  sleep 1
done
if test "$status" != 200; then cat "$work/server.log"; cat "$work/consumer.json" 2>/dev/null || true; exit 1; fi

python3 - "$port" "$work" <<'PY'
import json
import sys
import urllib.error
import urllib.request

port, work = sys.argv[1:]
base = f"http://127.0.0.1:{port}"
http_requests = 0

def request(path):
    global http_requests
    http_requests += 1
    try:
        response = urllib.request.urlopen(base + path, timeout=5)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.headers, response.read()

status, headers, body = request("/api/app/v1/health")
assert status == 200, (status, body)
assert headers.get("Cache-Control") == "no-store", headers
assert json.loads(body) == {"data": {"status": "ok", "service": "consumer-api"}}, body

status, headers, body = request("/api/app/v1/health?unexpected=1")
assert status == 422, (status, body)
assert headers.get("Cache-Control") == "no-store", headers
assert json.loads(body) == {"code": "VALIDATION_ERROR", "message": "VALIDATION_ERROR"}, body

status, _, body = request("/api/v1/health")
assert status == 200, (status, body)
assert json.loads(body) == {"data": {"status": "ok", "service": "value-ecommerce-api"}}, body

for path in ("/api/app/v1/not-found", "/api/app/v1/auth/reset-password"):
    status, _, body = request(path)
    assert status == 404, (path, status, body)
    assert json.loads(body).get("code") == "NOT_FOUND", (path, body)

print(f"C-01A HTTP contract assertions passed ({http_requests} requests): C health, query validation, error/cache contract, unchanged A health, unknown C paths fail closed")
# Unapproved payment capabilities must never report a synthetic success.
for method, suffix in (("GET", "/payments/preview?order_id=fixture-pay-success"), ("GET", "/payments/result?status=success"), ("GET", "/payments/result?order_id=fixture-pay-success"), ("POST", "/payments/select-method"), ("POST", "/payments/attempt")):
    payload = json.dumps({"order_id": "fixture-pay-success", "method_id": "wechat", "action": "pay"}).encode() if method == "POST" else None
    req = urllib.request.Request(base + "/api/app/v1" + suffix, data=payload, method=method, headers={"Content-Type": "application/json"})
    try:
        response = urllib.request.urlopen(req, timeout=5)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        body = json.loads(response.read())
        assert response.status == 503, (suffix, response.status, body)
        assert response.headers.get("Cache-Control") == "no-store"
        assert body == {"code": "CAPABILITY_DISABLED", "message": "CAPABILITY_DISABLED"}, (suffix, body)
print("C-05 payment fail-closed HTTP assertions passed (5 requests)")
for method, path in (("GET", "/api/app/v1/products"), ("GET", "/api/app/v1/products/fixture-test"), ("GET", "/api/app/v1/categories"), ("GET", "/api/app/v1/videos"), ("GET", "/api/app/v1/videos/fixture-test/products"), ("GET", "/api/app/v1/videos/fixture-test"), ("GET", "/api/app/v1/food/categories"), ("GET", "/api/app/v1/food/stores"), ("GET", "/api/app/v1/food/menu/fixture-test"), ("GET", "/api/app/v1/local-life/categories"), ("GET", "/api/app/v1/local-life/services"), ("GET", "/api/app/v1/cart"), ("PATCH", "/api/app/v1/cart/items/fixture-test"), ("DELETE", "/api/app/v1/cart/items/fixture-test"), ("POST", "/api/app/v1/cart/stores/fixture-test/select"), ("POST", "/api/app/v1/cart/select-all"), ("DELETE", "/api/app/v1/cart/selected"), ("POST", "/api/app/v1/cart/checkout-preview")):
    req = urllib.request.Request(base + path, data=b'{}' if method in ("POST", "PATCH") else None, method=method, headers={"Content-Type": "application/json"})
    try:
        response = urllib.request.urlopen(req, timeout=5)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        body = json.loads(response.read())
        assert response.status == 503, (path, response.status, body)
        assert response.headers.get("Cache-Control") == "no-store"
        assert body == {"code": "CAPABILITY_DISABLED", "message": "CAPABILITY_DISABLED"}, (path, body)
print("C fixture public-route fail-closed HTTP assertions passed (18 requests)")
status, _, body = request("/api/app/v1/products/invalid%21id")
assert status == 404 and json.loads(body).get("code") == "NOT_FOUND", (status, body)
PY
