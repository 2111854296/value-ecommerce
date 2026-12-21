#!/usr/bin/env bash
set -euo pipefail

: "$VALUE_DB_HOST" "$VALUE_DB_NAME" "$VALUE_DB_USER" "$VALUE_DB_PASSWORD" "$VALUE_DB_PORT"
backend_dir="$(cd "$(dirname "$0")/../../src" && pwd)"
work="$(mktemp -d)"
pid=""
parallel_pid=""
cleanup() {
  for server_pid in "$pid" "$parallel_pid"; do
    if test -n "$server_pid"; then
      for child in $(pgrep -P "$server_pid" 2>/dev/null || true); do kill "$child" 2>/dev/null || true; done
      kill "$server_pid" 2>/dev/null || true
      wait "$server_pid" 2>/dev/null || true
    fi
  done
  rm -rf "$work"
}
trap cleanup EXIT
stop_server() {
  if test -n "$pid"; then
    for child in $(pgrep -P "$pid" 2>/dev/null || true); do kill "$child" 2>/dev/null || true; done
    kill "$pid" 2>/dev/null || true
    wait "$pid" 2>/dev/null || true
    pid=""
  fi
}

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
stop_server

export CONSUMER_AUTH_ENABLED=1
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-enabled.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18764 -t public ../tests/router.php >"$work/server-enabled-parallel.log" 2>&1 &
parallel_pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18764/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
python3 ../tests/consumer/auth_enabled_http.py "$work" || { cat "$work/server-enabled.log"; cat "$work/server-enabled-parallel.log"; exit 1; }
php ../tests/consumer/verify_auth_storage.php "$work/consumer-token.txt"
for child in $(pgrep -P "$parallel_pid" 2>/dev/null || true); do kill "$child" 2>/dev/null || true; done
kill "$parallel_pid" 2>/dev/null || true
wait "$parallel_pid" 2>/dev/null || true
parallel_pid=""
stop_server
# Fresh rate bucket so prior auth throttle/lockout fixtures do not block re-login.
export CONSUMER_AUTH_RATE_DIR="$work/rate-after-sales"
mkdir -p "$CONSUMER_AUTH_RATE_DIR"
export CONSUMER_AFTER_SALES_APPLY_ENABLED=1
export CONSUMER_AFTER_SALES_WITHDRAW_ENABLED=1
export CONSUMER_REVIEW_SUBMIT_ENABLED=1
export CONSUMER_REVIEW_ARCHIVE_ENABLED=1
export CONSUMER_INVOICE_APPLY_ENABLED=1
export CONSUMER_INVOICE_CANCEL_ENABLED=1
export CONSUMER_TASKS_ENABLED=1
export CONSUMER_TASK_SUBMIT_ENABLED=1
# Must be set before php -S: getenv is process-start only for built-in server workers.
export CONSUMER_CONFIRM_RECEIPT_ENABLED=1
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-after-sales.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
# Clear host-local login rate files between suites (PHP workers already hold RATE_DIR path).
clear_rate() {
  rm -rf "$CONSUMER_AUTH_RATE_DIR"
  mkdir -p "$CONSUMER_AUTH_RATE_DIR"
}
clear_rate
python3 ../tests/consumer/after_sales_apply_http.py "$work" || { cat "$work/server-after-sales.log"; exit 1; }
clear_rate
python3 ../tests/consumer/after_sales_withdraw_http.py "$work" || { cat "$work/server-after-sales.log"; exit 1; }
clear_rate
python3 ../tests/consumer/review_submit_http.py "$work" || { cat "$work/server-after-sales.log"; exit 1; }
clear_rate
python3 ../tests/consumer/review_archive_http.py "$work" || { cat "$work/server-after-sales.log"; exit 1; }
clear_rate
python3 ../tests/consumer/invoice_apply_http.py "$work" || { cat "$work/server-after-sales.log"; exit 1; }
clear_rate
python3 ../tests/consumer/invoice_cancel_http.py "$work" || { cat "$work/server-after-sales.log"; exit 1; }
clear_rate
python3 ../tests/consumer/task_submit_http.py "$work" || { cat "$work/server-after-sales.log"; exit 1; }
clear_rate
python3 ../tests/consumer/confirm_receipt_http.py "$work" || { cat "$work/server-after-sales.log"; exit 1; }
# Messaging send + voucher reads use a fresh rate bucket and dedicated gates.
stop_server
export CONSUMER_AUTH_RATE_DIR="$work/rate-messaging"
mkdir -p "$CONSUMER_AUTH_RATE_DIR"
export CONSUMER_CHAT_SEND_ENABLED=1
export CONSUMER_VOUCHERS_ENABLED=1
unset CONSUMER_AFTER_SALES_APPLY_ENABLED CONSUMER_AFTER_SALES_WITHDRAW_ENABLED CONSUMER_REVIEW_SUBMIT_ENABLED CONSUMER_REVIEW_ARCHIVE_ENABLED CONSUMER_INVOICE_APPLY_ENABLED CONSUMER_INVOICE_CANCEL_ENABLED CONSUMER_TASK_SUBMIT_ENABLED CONSUMER_CONFIRM_RECEIPT_ENABLED
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-messaging.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
python3 ../tests/consumer/chat_send_http.py "$work" || { cat "$work/server-messaging.log"; exit 1; }
clear_rate
python3 ../tests/consumer/voucher_http.py "$work" || { cat "$work/server-messaging.log"; exit 1; }
stop_server
export CONSUMER_AUTH_RATE_DIR="$work/rate-batch1"
mkdir -p "$CONSUMER_AUTH_RATE_DIR"
export CONSUMER_BROWSING_HISTORY_ENABLED=1
export CONSUMER_STORE_FAVORITES_ENABLED=1
export CONSUMER_SUPPORT_ENABLED=1
export CONSUMER_NOTIFICATION_PREFERENCES_ENABLED=1
unset CONSUMER_CHAT_SEND_ENABLED CONSUMER_VOUCHERS_ENABLED CONSUMER_AFTER_SALES_APPLY_ENABLED CONSUMER_AFTER_SALES_WITHDRAW_ENABLED CONSUMER_REVIEW_SUBMIT_ENABLED CONSUMER_REVIEW_ARCHIVE_ENABLED CONSUMER_INVOICE_APPLY_ENABLED CONSUMER_INVOICE_CANCEL_ENABLED CONSUMER_TASK_SUBMIT_ENABLED CONSUMER_CONFIRM_RECEIPT_ENABLED
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-batch1.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
python3 ../tests/consumer/c_dep_batch1_http.py "$work" || { cat "$work/server-batch1.log"; exit 1; }
stop_server
export CONSUMER_AUTH_RATE_DIR="$work/rate-batch2"
mkdir -p "$CONSUMER_AUTH_RATE_DIR"
export CONSUMER_LOCAL_LIFE_ENABLED=1
export CONSUMER_VIDEO_PLAYBACK_ENABLED=1
export CONSUMER_INVOICE_CANCEL_ENABLED=1
unset CONSUMER_BROWSING_HISTORY_ENABLED CONSUMER_STORE_FAVORITES_ENABLED CONSUMER_SUPPORT_ENABLED CONSUMER_NOTIFICATION_PREFERENCES_ENABLED CONSUMER_CHAT_SEND_ENABLED CONSUMER_VOUCHERS_ENABLED CONSUMER_AFTER_SALES_APPLY_ENABLED CONSUMER_AFTER_SALES_WITHDRAW_ENABLED CONSUMER_REVIEW_SUBMIT_ENABLED CONSUMER_REVIEW_ARCHIVE_ENABLED CONSUMER_INVOICE_APPLY_ENABLED CONSUMER_TASK_SUBMIT_ENABLED CONSUMER_CONFIRM_RECEIPT_ENABLED
php ../tests/consumer/seed_batch2_issued_invoice.php
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-batch2.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
python3 ../tests/consumer/c_dep_batch2_http.py "$work" || { cat "$work/server-batch2.log"; exit 1; }
stop_server
export CONSUMER_AUTH_RATE_DIR="$work/rate-wrapup"
mkdir -p "$CONSUMER_AUTH_RATE_DIR"
export CONSUMER_LOCAL_LIFE_ENABLED=1
export CONSUMER_TASKS_ENABLED=1
unset CONSUMER_VIDEO_PLAYBACK_ENABLED CONSUMER_INVOICE_CANCEL_ENABLED CONSUMER_BROWSING_HISTORY_ENABLED CONSUMER_STORE_FAVORITES_ENABLED CONSUMER_SUPPORT_ENABLED CONSUMER_NOTIFICATION_PREFERENCES_ENABLED CONSUMER_CHAT_SEND_ENABLED CONSUMER_VOUCHERS_ENABLED CONSUMER_AFTER_SALES_APPLY_ENABLED CONSUMER_AFTER_SALES_WITHDRAW_ENABLED CONSUMER_REVIEW_SUBMIT_ENABLED CONSUMER_REVIEW_ARCHIVE_ENABLED CONSUMER_INVOICE_APPLY_ENABLED CONSUMER_TASK_SUBMIT_ENABLED CONSUMER_CONFIRM_RECEIPT_ENABLED
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-wrapup.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
python3 ../tests/consumer/c_dep_wrapup_http.py "$work" || { cat "$work/server-wrapup.log"; exit 1; }
stop_server
export CONSUMER_AUTH_RATE_DIR="$work/rate-joint"
mkdir -p "$CONSUMER_AUTH_RATE_DIR"
export CONSUMER_AUTH_ENABLED=1
export CONSUMER_VIDEO_ENABLED=1
export CONSUMER_VIDEO_PLAYBACK_ENABLED=1
export CONSUMER_CATALOG_ENABLED=1
export CONSUMER_AFTER_SALES_APPLY_ENABLED=1
export VALUE_VIDEO_STORAGE_ROOT="$work/private-video"
mkdir -p "$VALUE_VIDEO_STORAGE_ROOT"
unset CONSUMER_LOCAL_LIFE_ENABLED CONSUMER_TASKS_ENABLED CONSUMER_INVOICE_CANCEL_ENABLED CONSUMER_BROWSING_HISTORY_ENABLED CONSUMER_STORE_FAVORITES_ENABLED CONSUMER_SUPPORT_ENABLED CONSUMER_NOTIFICATION_PREFERENCES_ENABLED CONSUMER_CHAT_SEND_ENABLED CONSUMER_VOUCHERS_ENABLED CONSUMER_AFTER_SALES_WITHDRAW_ENABLED CONSUMER_REVIEW_SUBMIT_ENABLED CONSUMER_REVIEW_ARCHIVE_ENABLED CONSUMER_INVOICE_APPLY_ENABLED CONSUMER_TASK_SUBMIT_ENABLED CONSUMER_CONFIRM_RECEIPT_ENABLED
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18763 -t public ../tests/router.php >"$work/server-joint.log" 2>&1 &
pid=$!
for _ in $(seq 1 20); do
  if curl -fsS http://127.0.0.1:18763/api/app/v1/health >/dev/null 2>&1; then break; fi
  sleep 1
done
php ../tests/consumer/video_publication_joint.php || { cat "$work/server-joint.log"; exit 1; }
php ../tests/consumer/refund_review_joint.php "$work" || { cat "$work/server-joint.log"; cat "$work/refund-review-joint.json"; exit 1; }
stop_server
