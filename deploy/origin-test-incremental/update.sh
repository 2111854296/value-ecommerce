#!/usr/bin/env bash
set -euo pipefail
umask 077
test "$RUNNER_NAME" = value-ecommerce-linux
test "$(id -u)" != 0
ip -o -4 addr show | python3 -c 'import sys,hashlib; assert any(hashlib.sha256(l.split()[3].split("/")[0].encode()).hexdigest()=="ffaf87b7622c5638e482c1d4d5b9daa34260728f4739584258d6c0bbe4a63c36" for l in sys.stdin if len(l.split())>3)'
base="$HOME/.local/share/value-ecommerce-admin-preview"
outer="$HOME/.local/share/value-ecommerce-nginx"
release="$base/release"
run="$base/run"
service=value-ecommerce-admin-preview.service
test -d "$base" && test ! -L "$base" && test -O "$base"
test -f "$base/.value-ecommerce-managed" && test -f "$outer/.value-ecommerce-managed"
test ! -L "$outer/.publish.lock"
exec 9>"$outer/.publish.lock"
flock -x -w 30 9
test -O "$base/private/env" && test ! -L "$base/private/env" && test "$(stat -c %a "$base/private/env")" = 600
source "$base/private/env"
test "$VALUE_DB_NAME" = value_ecommerce_preview && test "$VALUE_DB_HOST" = 127.0.0.1 && test "$VALUE_DB_PORT" = 18766 && test "$VALUE_DB_USER" = preview_app
export VALUE_DB_HOST VALUE_DB_PORT VALUE_DB_NAME VALUE_DB_USER VALUE_DB_PASSWORD
export XDG_RUNTIME_DIR="/run/user/$(id -u)" DBUS_SESSION_BUS_ADDRESS="unix:path=/run/user/$(id -u)/bus"
systemctl --user is-active --quiet "$service"
systemctl --user is-active --quiet value-ecommerce-nginx.service
test "$(cat "$release/REVISION")" = 8afb32c91815353134eaf11425e9f2140b1e18cb
bundle=$(realpath "$1")
(cd "$bundle" && sha256sum -c SHA256SUMS >/dev/null)
test "$(cat "$bundle/REVISION")" = "$GITHUB_SHA"
app=$(cat "$bundle/APP_REVISION")
test "$app" = b2f49c87a954f1aef3839c7adca1882ef022acf2
test -d "$base/data" && test -O "$base/data" && test ! -L "$base/data"
python3 - "$release" "$bundle/BASELINE.json" <<'PY'
import hashlib,json,pathlib,sys
p=pathlib.Path(sys.argv[1]);expected=json.loads(pathlib.Path(sys.argv[2]).read_text())
for rel,want in expected.items():
    f=p/rel
    assert f.is_file() and not f.is_symlink() and hashlib.sha256(f.read_bytes()).hexdigest()==want, ('current release mismatch',rel)
assert {f.relative_to(p).as_posix() for f in (p/'site/admin').rglob('*') if f.is_file()}=={k for k in expected if k.startswith('site/admin/')}
print('Current deployed source and admin assets match prior accepted release')
PY
client(){ MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$release/mysql/lib" "$release/mysql/bin/mysql" --no-defaults --protocol=SOCKET --socket="$run/mysql.sock" -uroot --default-character-set=utf8mb4 "$@"; }
dump(){ MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$bundle/mysql-lib:$release/mysql/lib" "$bundle/mysqldump" --no-defaults --protocol=SOCKET --socket="$run/mysql.sock" -uroot --default-character-set=utf8mb4 --single-transaction --quick --skip-lock-tables --skip-comments --skip-dump-date --hex-blob --order-by-primary --skip-extended-insert --set-gtid-purged=OFF "$VALUE_DB_NAME"; }
counts(){ client -NB "$VALUE_DB_NAME" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE'; SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE();"; }
test "$(client -NB -e 'SELECT VERSION()')" = 5.7.44
test "$(counts)" = "$(printf '154\n1491\n305')"
parent="$base/private/direct-update-backups"
test -d "$parent" && test ! -L "$parent" && test -O "$parent" && test "$(stat -c %a "$parent")" = 700
work=$(mktemp -d "$parent/incremental.XXXXXX")
mkdir "$work"/{stage,original,failed}
stage="$work/stage"
schema(){
 counts > "$work/counts"
 cmp "$work/counts" "$bundle/EXPECTED_COUNTS"
 client -NB "$VALUE_DB_NAME" -e "SELECT table_name,column_name,column_type,is_nullable,COALESCE(column_default,'<NULL>'),extra FROM information_schema.columns WHERE table_schema=DATABASE() ORDER BY table_name,ordinal_position" > "$work/columns"
 cmp -s "$work/columns" "$bundle/EXPECTED_COLUMNS"
 client -NB "$VALUE_DB_NAME" -e "SELECT table_name,index_name,non_unique,seq_in_index,column_name,COALESCE(sub_part,0) FROM information_schema.statistics WHERE table_schema=DATABASE() ORDER BY table_name,index_name,seq_in_index" > "$work/indexes"
 cmp -s "$work/indexes" "$bundle/EXPECTED_INDEXES"
}
schema
echo 'Existing 154-table, 1491-column, 305-FK schema and column/index inventory verified'
# No DDL/DML, no datadir replacement, no new database. Private consistent backup.
need=$(du -sk "$base/data" "$bundle" | awk '{s+=$1} END{print s*2+262144}')
test "$(df -Pk "$base" | awk 'NR==2{print $4}')" -ge "$need"
dump > "$work/live-before.sql" 2>"$work/dump.err"
test -s "$work/live-before.sql"
(cd "$work" && sha256sum live-before.sql > live-before.sha256 && sha256sum -c live-before.sha256 >/dev/null)
echo 'Private consistent database backup verified'
sha256sum "$outer/conf/nginx.conf" "$outer/site/index.html" "$base/private/env" "$release/serve.sh" "$run/php.ini" "$run/fpm.conf" > "$work/unchanged.sha256"
cp -a "$bundle/admin" "$stage/admin"
cp "$bundle/backend/app/AdminUserRead.php" "$stage/AdminUserRead.php"
cp "$bundle/backend/app/AuthApi.php" "$stage/AuthApi.php"
cp "$bundle/backend/route/app.php" "$stage/app.php"
printf '%s\n' "$app" > "$stage/REVISION"
for f in AdminUserRead.php AuthApi.php app.php; do
 PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$release/php-lib" "$release/bin/php" -c "$run/php.ini" -l "$stage/$f" >/dev/null
done
# Extend only the current exact route allowlist, preserving every other rule.
test -f "$run/nginx.conf" && test ! -L "$run/nginx.conf" && test -O "$run/nginx.conf"
python3 - "$run/nginx.conf" "$stage/nginx.conf" <<'PY'
import pathlib,sys,re
src,dst=map(pathlib.Path,sys.argv[1:]);s=src.read_text()
lines=[x for x in s.splitlines() if 'location ~ ^/api/v1/(' in x]
assert len(lines)==1 and 'admin/users/v2/profile' in lines[0]
line=lines[0]
assert 'admin/users/v2/tiers' not in s and 'admin/users/v2/business' in line and 'admin/products/v2/publication/execute' not in line
assert s.count('admin/users/v2/profile')==1
dst.write_text(s.replace('admin/users/v2/profile','admin/users/v2/profile|admin/users/v2/tiers'))
PY
"$release/bin/nginx" -e "$run/nginx-bootstrap.log" -p "$run/" -c "$stage/nginx.conf" -t
stopped=0
success=0
swapped=()
targets=()
wait_health(){
 for i in $(seq 1 50); do
   if curl -fsS --max-time 2 http://127.0.0.1:18765/api/v1/health >/dev/null 2>&1; then return 0; fi
   sleep 1
 done
 return 1
}
rollback(){
 rc=$?
 trap - EXIT TERM INT
 if test "$success" = 1; then exit "$rc"; fi
 set +e
 if test "$stopped" = 0; then echo 'Pre-update check failed; application and database unchanged'; exit 1; fi
 systemctl --user stop "$service" || { echo 'Application rollback blocked by service stop'; exit 1; }
 if systemctl --user is-active --quiet "$service" || test -n "$(ss -H -ltn 'sport = :18766')" || test -n "$(ss -H -ltn 'sport = :18765')"; then echo 'Application rollback blocked; original files and data retained'; exit 1; fi
 for ((i=${#swapped[@]}-1;i>=0;i--)); do
   name="${swapped[i]}";target="${targets[i]}"
   if test -e "$target"; then mv "$target" "$work/failed/$name" || exit 1; fi
   mv "$work/original/$name" "$target" || exit 1
 done
 systemctl --user start "$service" && wait_health && schema && sha256sum -c "$work/unchanged.sha256" >/dev/null || { echo 'Application rollback verification failed; private evidence retained'; exit 1; }
 echo 'Previous application restored; database not rolled back or replaced'
 exit 1
}
trap rollback EXIT
trap 'exit 1' TERM INT
stopped=1
systemctl --user stop "$service"
! systemctl --user is-active --quiet "$service"
test -z "$(ss -H -ltn 'sport = :18765')"
test -z "$(ss -H -ltn 'sport = :18766')"
swap(){
 local name=$1 target=$2
 test -e "$target" && test ! -L "$target" && test -O "$target" && test -e "$stage/$name"
 mv "$target" "$work/original/$name"
 swapped+=("$name"); targets+=("$target")
 mv "$stage/$name" "$target"
}
swap admin "$release/site/admin"
swap AdminUserRead.php "$release/backend/app/AdminUserRead.php"
swap AuthApi.php "$release/backend/app/AuthApi.php"
swap app.php "$release/backend/route/app.php"
swap nginx.conf "$run/nginx.conf"
swap REVISION "$release/REVISION"
systemctl --user start "$service"
wait_health
systemctl --user is-active --quiet "$service"
python3 "$bundle/check.py" "$base/private/admin-password" "$release/site/admin"
schema
sha256sum -c "$work/unchanged.sha256" >/dev/null
test "$(cat "$release/REVISION")" = "$app"
for rel in app/AdminUserRead.php app/AuthApi.php route/app.php; do cmp -s "$bundle/backend/$rel" "$release/backend/$rel"; done
success=1
echo "Existing test server updated to application $app; verified unchanged 154-table schema and configuration; no migrations executed"
