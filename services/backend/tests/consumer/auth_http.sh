#!/usr/bin/env bash
set -euo pipefail

: "$VALUE_DB_HOST" "$VALUE_DB_NAME" "$VALUE_DB_USER" "$VALUE_DB_PASSWORD" "$VALUE_DB_PORT"
backend_dir="$(cd "$(dirname "$0")/../../src" && pwd)"
work="$(mktemp -d)"
pid=""
cleanup() {
  if test -n "$pid"; then kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; fi
  rm -rf "$work"
}
trap cleanup EXIT

cd "$backend_dir"
export CONSUMER_AUTH_RATE_DIR="$work/rate"
unset CONSUMER_AUTH_ENABLED
php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-off.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
python3 ../tests/consumer/auth_http.py "$work"
kill "$pid"
wait "$pid" || true
pid=""

export CONSUMER_AUTH_ENABLED=1
php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-enabled.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
python3 ../tests/consumer/auth_enabled_http.py "$work" || { cat "$work/server-enabled.log"; exit 1; }
php ../tests/consumer/verify_auth_storage.php "$work/consumer-token.txt"
