#!/usr/bin/env bash
# Existing origin test database only. No new schema, no mutation, no secret output.
set -euo pipefail
umask 077
test "$RUNNER_NAME" = value-ecommerce-linux
test "$(id -u)" != 0
ip -o -4 addr show | python3 -c 'import sys,hashlib; assert any(hashlib.sha256(l.split()[3].split("/")[0].encode()).hexdigest()=="ffaf87b7622c5638e482c1d4d5b9daa34260728f4739584258d6c0bbe4a63c36" for l in sys.stdin if len(l.split())>3)'
base="$HOME/.local/share/value-ecommerce-admin-preview"
outer="$HOME/.local/share/value-ecommerce-nginx"
test -d "$base" && test ! -L "$base" && test -O "$base"
test -f "$base/.value-ecommerce-managed" && test -f "$outer/.value-ecommerce-managed"
test ! -L "$outer/.publish.lock"
exec 9>"$outer/.publish.lock"
flock -x -w 30 9
test -O "$base/private/env" && test ! -L "$base/private/env" && test "$(stat -c %a "$base/private/env")" = 600
source "$base/private/env"
test "$VALUE_DB_NAME" = value_ecommerce_preview && test "$VALUE_DB_HOST" = 127.0.0.1 && test "$VALUE_DB_PORT" = 18766
test "$VALUE_DB_USER" = preview_app
export XDG_RUNTIME_DIR="/run/user/$(id -u)" DBUS_SESSION_BUS_ADDRESS="unix:path=/run/user/$(id -u)/bus"
systemctl --user is-active --quiet value-ecommerce-admin-preview.service
systemctl --user is-active --quiet value-ecommerce-nginx.service
bundle=$(realpath "$1")
(cd "$bundle" && sha256sum -c SHA256SUMS >/dev/null)
test "$(cat "$bundle/REVISION")" = "$GITHUB_SHA"
test "$(cat "$bundle/APP_REVISION")" = 8afb32c91815353134eaf11425e9f2140b1e18cb
client(){ MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$base/release/mysql/lib" "$base/release/mysql/bin/mysql" --no-defaults --protocol=SOCKET --socket="$base/run/mysql.sock" -uroot --default-character-set=utf8mb4 "$@"; }
dump(){ MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$bundle/mysql-lib:$base/release/mysql/lib" "$bundle/mysqldump" --no-defaults --protocol=SOCKET --socket="$base/run/mysql.sock" -uroot --default-character-set=utf8mb4 --single-transaction --quick --skip-lock-tables --skip-comments --skip-dump-date --hex-blob --order-by-primary --skip-extended-insert --set-gtid-purged=OFF value_ecommerce_preview; }
rev=$(cat "$base/release/REVISION")
[[ "$rev" =~ ^[a-f0-9]{40}$ ]]
printf 'Currently deployed backend revision: %s\n' "$rev"
printf 'Currently deployed admin index SHA256: %s\n' "$(sha256sum "$base/release/site/admin/index.html" | cut -d' ' -f1)"
printf 'MySQL version: %s\n' "$(client -NB -e 'SELECT VERSION()')"
test "$(client -NB -e 'SELECT VERSION()' | cut -d. -f1-2)" = 5.7
client -NB "$VALUE_DB_NAME" -e "SELECT CONCAT('Active test schema tables=',COUNT(*)) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE'; SELECT CONCAT('Active test schema columns=',COUNT(*)) FROM information_schema.columns WHERE table_schema=DATABASE(); SELECT CONCAT('Active test schema foreign keys=',COUNT(*)) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE(); SELECT CONCAT('Candidate V2 schema exists=',COUNT(*)) FROM information_schema.schemata WHERE schema_name='value_ecommerce_preview_v2_candidate';"
client -NB "$VALUE_DB_NAME" -e "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name" | sed 's/^/Existing table: /'
php_run(){ PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$base/release/php-lib" "$base/release/bin/php" -c "$base/run/php.ini" "$@"; }
php_run -r 'echo "PHP runtime: ".PHP_VERSION."\\n"; foreach(["pdo_mysql","fileinfo","gd","mbstring","openssl"] as $m) echo "PHP ".$m.": ".(extension_loaded($m)?"available":"missing")."\\n";'
python3 - "$base" <<'PY'
import pathlib,sys
p=pathlib.Path(sys.argv[1])
for f in ('run/nginx.conf','run/fpm.conf','run/php.ini','release/backend/composer.lock','release/serve.sh'):
    a=p/f
    assert a.is_file() and not a.is_symlink(), f
print('Existing project configuration and dependency files present')
for kind in ('media-staging','media','private'):
    a=p/kind
    print(f'Project {kind} directory exists: {a.is_dir() and not a.is_symlink()}')
PY
test "$(curl -sS --max-time 10 -o /dev/null -w '%{http_code}' http://127.0.0.1:18765/api/v1/health)" = 200
test "$(curl -sS --max-time 10 -o /dev/null -w '%{http_code}' http://127.0.0.1:18765/api/v1/admin/users)" = 401
echo 'Existing local health and anonymous admin denial verified'
test -x "$bundle/mysqldump"
LD_LIBRARY_PATH="$bundle/mysql-lib:$base/release/mysql/lib" "$bundle/mysqldump" --version
# A fresh maintenance-window backup will still be required immediately before any DDL.
# This read-only snapshot establishes backup capability, not a license to restore stale data.
parent="$base/private/direct-update-backups"
if test -e "$parent"; then test -d "$parent" && test ! -L "$parent" && test -O "$parent"; else mkdir -m 700 "$parent"; fi
test "$(stat -c %a "$parent")" = 700
work=$(mktemp -d "$parent/preflight.XXXXXX")
success=0
trap 'if test "$success" != 1; then echo "Backup not verified; incomplete private file retained for inspection"; fi' EXIT
dump > "$work/live-test.sql"
test -s "$work/live-test.sql"
(cd "$work" && sha256sum live-test.sql > live-test.sha256 && sha256sum -c live-test.sha256 >/dev/null)
chmod 600 "$work/live-test.sql" "$work/live-test.sha256"
printf 'Private existing test DB backup created, bytes=%s; SHA256 verification passed\n' "$(stat -c %s "$work/live-test.sql")"
printf 'Latest candidate migrations prepared: %s\n' "$(find "$bundle/upgrade-candidates" -maxdepth 1 -name '*.sql' | wc -l)"
echo 'No new database created, no schema change, no deployment or password change. Actual in-place migration requires fresh locked backup and compatible release.'
success=1
