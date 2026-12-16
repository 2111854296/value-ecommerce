#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../../src"
test "$VALUE_DB_NAME" = consumer_api_ci
work="$(mktemp -d)"
pid=''
peer_pid=''
cleanup(){ if [[ -n "$peer_pid" ]]; then kill "$peer_pid" 2>/dev/null || true; wait "$peer_pid" 2>/dev/null || true; fi; if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; fi; rm -rf "$work"; }
trap cleanup EXIT
export CONSUMER_AUTH_ENABLED=1
export CONSUMER_ORDER_TRANSACTION_ENABLED=0
export CONSUMER_CART_ENABLED=0
export CONSUMER_CHECKOUT_PREVIEW_ENABLED=0
export CONSUMER_FAVORITES_WRITE_ENABLED=0
export CONSUMER_CATALOG_ENABLED=1
start(){
  php -S 127.0.0.1:18766 -t public ../tests/router.php >"$work/server.log" 2>&1 &
  pid=$!
  for i in $(seq 1 20); do if curl -fsS http://127.0.0.1:18766/api/app/v1/health >/dev/null 2>&1; then return; fi; sleep 1; done
  return 1
}
start
python3 ../tests/consumer/cart_http.py disabled
python3 ../tests/consumer/transaction_http.py disabled
kill "$pid"; wait "$pid" 2>/dev/null || true; pid=''
export CONSUMER_CART_ENABLED=1
start
python3 ../tests/consumer/cart_http.py enabled

python3 ../tests/consumer/checkout_preview_http.py disabled
kill "$pid"; wait "$pid" 2>/dev/null || true; pid=''
export CONSUMER_CHECKOUT_PREVIEW_ENABLED=1
export CONSUMER_ORDER_TRANSACTION_ENABLED=1
export CONSUMER_PAYMENT_STATUS_ENABLED=1
export CONSUMER_FAVORITES_WRITE_ENABLED=1
start
php -S 127.0.0.1:18767 -t public ../tests/router.php >"$work/peer.log" 2>&1 &
peer_pid=$!
ready=0
for i in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18767/api/app/v1/health >/dev/null 2>&1; then ready=1; break; fi
  sleep 1
done
test "$ready" = 1
python3 ../tests/consumer/checkout_preview_http.py enabled

php ../tests/consumer/catalog_seed.php restore-cart
python3 ../tests/consumer/transaction_http.py enabled
php ../tests/consumer/transaction_invariants.php
