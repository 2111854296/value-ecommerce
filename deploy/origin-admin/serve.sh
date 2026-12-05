#!/usr/bin/env bash
set -euo pipefail
umask 077
base=$(cd "$(dirname "$0")/.." && pwd)
release="$base/release"
work="$base/run"
source "$base/private/env"
export VALUE_DB_HOST VALUE_DB_PORT VALUE_DB_NAME VALUE_DB_USER VALUE_DB_PASSWORD
pids=()
cleanup(){ for p in "${pids[@]}"; do kill "$p" 2>/dev/null || true; done; wait || true; }
trap cleanup EXIT
trap 'exit 0' TERM INT
export LD_LIBRARY_PATH="$release/mysql/lib"
"$release/mysql/bin/mysqld" --no-defaults --basedir="$release/mysql" --datadir="$base/data" --lc-messages-dir="$release/mysql/share" --plugin-dir="$release/mysql/plugin" --socket="$work/mysql.sock" --pid-file="$work/mysql.pid" --log-error="$work/mysql.log" --secure-file-priv=NULL --tmpdir="$work/tmp" --innodb-use-native-aio=0 --skip-name-resolve --performance-schema=OFF --innodb-buffer-pool-size=64M --max-connections=20 --bind-address=127.0.0.1 --port="$VALUE_DB_PORT" >"$work/mysql-start.log" 2>&1 & pids+=("$!")
unset LD_LIBRARY_PATH
dbpid="${pids[0]}"
for i in $(seq 1 40); do if MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$release/mysql/lib" "$release/mysql/bin/mysql" --no-defaults --socket="$work/mysql.sock" -uroot -e 'SELECT 1' >/dev/null 2>&1; then break; fi; if ! kill -0 "$dbpid" 2>/dev/null; then echo "MySQL service startup process exited"; exit 1; fi; sleep 1; done
MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$release/mysql/lib" "$release/mysql/bin/mysql" --no-defaults --socket="$work/mysql.sock" -uroot -e 'SELECT 1' >/dev/null
PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$release/php-lib" "$release/bin/php-fpm" -c "$work/php.ini" -y "$work/fpm.conf" -F >"$work/fpm-start.log" 2>&1 & pids+=("$!")
for i in $(seq 1 20); do test ! -S "$work/fpm.sock" || break; sleep 1; done
test -S "$work/fpm.sock"
"$release/bin/nginx" -e "$work/nginx-bootstrap.log" -p "$work/" -c "$work/nginx.conf" -g 'daemon off;' >"$work/nginx-start.log" 2>&1 & pids+=("$!")
wait -n "${pids[@]}"
exit 1
