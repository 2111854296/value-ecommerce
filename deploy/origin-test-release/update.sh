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
test "$(cat "$release/REVISION")" = 2f8c532b2d8d82d502b2d9cb8e78329d250c81a8
test "$(sha256sum "$release/site/admin/index.html" | cut -d' ' -f1)" = 206bab2d25e8cb8063fc79f6f76df86e3109d585eff845afdbe86408f2b72193
test -d "$base/data" && test ! -L "$base/data" && test -O "$base/data"
bundle=$(realpath "$1")
(cd "$bundle" && sha256sum -c SHA256SUMS >/dev/null)
test "$(cat "$bundle/REVISION")" = "$GITHUB_SHA"
app=$(cat "$bundle/APP_REVISION")
test "$app" = 8afb32c91815353134eaf11425e9f2140b1e18cb
client(){ MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$release/mysql/lib" "$release/mysql/bin/mysql" --no-defaults --protocol=SOCKET --socket="$run/mysql.sock" -uroot --default-character-set=utf8mb4 "$@"; }
dump(){ MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$bundle/mysql-lib:$release/mysql/lib" "$bundle/mysqldump" --no-defaults --protocol=SOCKET --socket="$run/mysql.sock" -uroot --default-character-set=utf8mb4 --single-transaction --quick --skip-lock-tables --skip-comments --skip-dump-date --hex-blob --order-by-primary --skip-extended-insert --set-gtid-purged=OFF value_ecommerce_preview; }
counts(){ client -NB "$VALUE_DB_NAME" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE'; SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE();"; }
test "$(client -NB -e 'SELECT VERSION()')" = 5.7.44
test "$(counts)" = "$(printf '48\n301\n89')"
test -x "$bundle/mysqldump"
parent="$base/private/direct-update-backups"
test -d "$parent" && test ! -L "$parent" && test -O "$parent" && test "$(stat -c %a "$parent")" = 700
work=$(mktemp -d "$parent/release.XXXXXX")
mkdir "$work"/{stage,original,failed,projections}
stage="$work/stage"
# A cold backup of the existing datadir includes all original MySQL schemas and accounts.
# No extra running database or shadow schema is created.
need=$(du -sk "$base/data" "$bundle" | awk '{s+=$1} END{print s*2+262144}')
test "$(df -Pk "$base" | awk 'NR==2{print $4}')" -ge "$need"
sha256sum "$outer/conf/nginx.conf" "$outer/site/index.html" "$base/private/env" > "$work/original-unchanged.sha256"
cp -a "$bundle/backend" "$stage/backend"
cp -a "$bundle/admin" "$stage/admin"
cp -a "$release/ext" "$stage/ext"
cp -a "$release/php-lib" "$stage/php-lib"
test ! -e "$stage/ext/gd.so"
cp "$bundle/gd-ext/gd.so" "$stage/ext/gd.so"
for f in "$bundle"/gd-lib/*; do
 dest="$stage/php-lib/$(basename "$f")"
 if test -e "$dest"; then cmp "$f" "$dest"; else cp "$f" "$dest"; fi
done
cp "$run/php.ini" "$stage/php.ini"
printf '\nextension=gd\n' >> "$stage/php.ini"
# Test the precise old PHP executable with staged GD and dependencies before stopping service.
sed "s|^extension_dir=.*|extension_dir=\"$stage/ext\"|" "$stage/php.ini" > "$stage/php-check.ini"
PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$stage/php-lib" "$release/bin/php" -c "$stage/php-check.ini" -r 'foreach(["pdo_mysql","fileinfo","gd","mbstring","openssl"] as $m)if(!extension_loaded($m))exit(1);$i=imagecreatetruecolor(2,2);if(!$i)exit(1);imagedestroy($i);echo "Target PHP GD and existing modules verified\n";'
PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$stage/php-lib" "$release/bin/php" -c "$stage/php-check.ini" -r 'require $argv[1];echo "Target Composer autoload verified\n";' "$stage/backend/vendor/autoload.php"
legacy="$base/media-staging/a59fdfd90060f5ac7112f598eab5850c273efa15/demo-products"
images="$base/private/catalog-images"
test -d "$legacy" && test ! -L "$legacy" && test -O "$legacy" && test -f "$legacy/SOURCES.json"
test "$(stat -c %a "$legacy")" = 700
if test -e "$images"; then test -d "$images" && test ! -L "$images" && test -O "$images"; else mkdir -m 700 "$images"; fi
test "$(stat -c %a "$images")" = 700
export VALUE_CATALOG_IMAGE_ROOT="$images" VALUE_CATALOG_LEGACY_IMAGE_ROOT="$legacy"
python3 - "$legacy" <<'PY'
import pathlib,sys,json,hashlib
p=pathlib.Path(sys.argv[1]); rows=json.loads((p/'SOURCES.json').read_text())
assert len(rows)==10
for a in rows:
    f=p/a['file']; assert f.is_file() and not f.is_symlink()
    assert f.stat().st_size==a['bytes'] and hashlib.sha256(f.read_bytes()).hexdigest()==a['sha256']
print('Ten existing staged demo photos verified; no existing associations overwritten')
PY
# Preserve existing service supervision and DB credentials; inject only the two private media roots.
python3 - "$release/serve.sh" "$stage/serve.sh" "$images" "$legacy" <<'PY'
import pathlib,sys,shlex
src,dst=map(pathlib.Path,sys.argv[1:3]);s=src.read_text()
needle='export VALUE_DB_HOST VALUE_DB_PORT VALUE_DB_NAME VALUE_DB_USER VALUE_DB_PASSWORD'
assert s.count(needle)==1 and 'VALUE_CATALOG_IMAGE_ROOT' not in s
s=s.replace(needle,needle+'\nexport VALUE_CATALOG_IMAGE_ROOT='+shlex.quote(sys.argv[3])+'\nexport VALUE_CATALOG_LEGACY_IMAGE_ROOT='+shlex.quote(sys.argv[4]))
dst.write_text(s)
PY
bash -n "$stage/serve.sh"
sed -e "s|@WORK@|$run|g" -e "s|@BACKEND@|$release/backend|g" -e 's|include /etc/nginx/mime.types;|types { text/html html; text/css css; application/javascript js; image/svg+xml svg; image/png png; image/webp webp; image/jpeg jpg jpeg; }|' -e "s|root $run/site;|root $release/site;|" "$bundle/nginx.template" > "$stage/nginx.conf"
sed -e "s|@WORK@|$run|g" "$bundle/fpm.template" > "$stage/fpm.conf"
printf '\nenv[VALUE_CATALOG_IMAGE_ROOT] = $VALUE_CATALOG_IMAGE_ROOT\nenv[VALUE_CATALOG_LEGACY_IMAGE_ROOT] = $VALUE_CATALOG_LEGACY_IMAGE_ROOT\n' >> "$stage/fpm.conf"
"$release/bin/nginx" -e "$run/nginx-bootstrap.log" -p "$run/" -c "$stage/nginx.conf" -t
PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$stage/php-lib" "$release/bin/php-fpm" -c "$stage/php-check.ini" -y "$stage/fpm.conf" -t
printf '%s\n' "$app" > "$stage/REVISION"
# Existing public homepage and outer routing remain unchanged. The same service is
# verified on a private alternate port while the public proxy has no listener.
test -z "$(ss -H -ltn 'sport = :18767')"
python3 - "$stage/nginx.conf" "$stage/nginx-private.conf" <<'PY'
import pathlib,sys
src,dst=map(pathlib.Path,sys.argv[1:])
s=src.read_text()
needle='listen 127.0.0.1:18765;'
assert s.count(needle)==1
dst.write_text(s.replace(needle,'listen 127.0.0.1:18767;'))
PY
"$release/bin/nginx" -e "$run/nginx-bootstrap.log" -p "$run/" -c "$stage/nginx-private.conf" -t
offline_pid=
stopped=0
data_changed=0
success=0
swapped=()
targets=()
shutdown_offline(){
 if test -n "$offline_pid"; then
   kill "$offline_pid" 2>/dev/null || true
   wait "$offline_pid" || true
   offline_pid=
 fi
}
rollback(){
 local rc=$?
 trap - EXIT TERM INT
 if test "$success" = 1; then exit "$rc"; fi
 set +e
 local failed=0
 shutdown_offline
 if test "$stopped" = 1; then
   systemctl --user stop "$service" || failed=1
   if systemctl --user is-active --quiet "$service"; then failed=1; fi
   if test -n "$(ss -H -ltn 'sport = :18766')"; then failed=1; fi
   if test "$failed" = 0; then
     for ((i=0;i<${#swapped[@]};i++)); do
       name="${swapped[i]}"; target="${targets[i]}"
       if test -e "$target"; then mv "$target" "$work/failed/$name" || { failed=1; break; }; fi
       mv "$work/original/$name" "$target" || { failed=1; break; }
     done
     if test "$data_changed" = 1 && test "$failed" = 0; then
       mv "$base/data" "$work/failed/data" && mv "$work/data-before" "$base/data" || failed=1
     fi
     if test "$failed" = 0; then systemctl --user start "$service" || failed=1; fi
     if test "$failed" = 0; then
       for i in $(seq 1 50); do curl -fsS --max-time 2 http://127.0.0.1:18765/api/v1/health >/dev/null 2>&1 && break; sleep 1; done
       curl -fsS --max-time 3 http://127.0.0.1:18765/api/v1/health >/dev/null || failed=1
       sha256sum -c "$work/original-unchanged.sha256" >/dev/null || failed=1
     fi
   fi
   if test "$failed" = 0; then echo 'Update failed; original test service restored, original data retained'; else echo 'ROLLBACK INCOMPLETE: private backup retained; inspect exact project service before further changes'; fi
 else
   echo 'Pre-maintenance validation failed; original application and database not changed'
 fi
 exit 1
}
trap rollback EXIT
trap 'exit 1' TERM INT
echo 'All target preconditions passed; stopping only existing admin test service'
stopped=1
systemctl --user stop "$service"
! systemctl --user is-active --quiet "$service"
test -z "$(ss -H -ltn 'sport = :18766')"
test -z "$(ss -H -ltn 'sport = :18765')"
test -z "$(pgrep -f -- "--datadir=$base/data" || true)"
cp -a --reflink=auto "$base/data" "$work/data-before"
(cd "$base/data" && find . -type f -print0 | sort -z | xargs -0 sha256sum > "$work/cold-data.sha256")
(cd "$work/data-before" && sha256sum -c "$work/cold-data.sha256" >/dev/null)
echo 'Cold backup of original database files verified'
data_changed=1
LD_LIBRARY_PATH="$release/mysql/lib" "$release/mysql/bin/mysqld" --no-defaults --basedir="$release/mysql" --datadir="$base/data" --lc-messages-dir="$release/mysql/share" --plugin-dir="$release/mysql/plugin" --socket="$run/mysql.sock" --pid-file="$run/mysql.pid" --log-error="$work/offline-mysql.log" --secure-file-priv=NULL --tmpdir="$run/tmp" --innodb-use-native-aio=0 --skip-name-resolve --performance-schema=OFF --innodb-buffer-pool-size=64M --max-connections=20 --skip-networking >"$work/offline-start.log" 2>&1 &
offline_pid=$!
for i in $(seq 1 50); do
 if client -e 'SELECT 1' >/dev/null 2>&1; then break; fi
 kill -0 "$offline_pid"; sleep 1
done
client -e 'SELECT 1' >/dev/null
test "$(counts)" = "$(printf '48\n301\n89')"
dump > "$work/live-before.sql"
test -s "$work/live-before.sql"
(cd "$work" && sha256sum live-before.sql > live-before.sha256 && sha256sum -c live-before.sha256 >/dev/null)
client -NB "$VALUE_DB_NAME" -e "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name" > "$work/tables"
snapshot(){
 local suffix=$1 t cols pk
 while IFS= read -r t; do
   [[ "$t" =~ ^[a-z0-9_]+$ ]]
   if test "$suffix" = before; then
     client -NB "$VALUE_DB_NAME" -e "SET SESSION group_concat_max_len=65535; SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='$t'" > "$work/projections/$t.cols"
     client -NB "$VALUE_DB_NAME" -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position) FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='$t' AND constraint_name='PRIMARY'" > "$work/projections/$t.pk"
   fi
   cols=$(cat "$work/projections/$t.cols"); pk=$(cat "$work/projections/$t.pk"); test "$pk" != NULL
   client -NB "$VALUE_DB_NAME" -e "SELECT $cols FROM $t ORDER BY $pk" > "$work/projections/$t.$suffix"
   if test "$suffix" != before; then cmp -s "$work/projections/$t.before" "$work/projections/$t.$suffix"; fi
 done < "$work/tables"
}
snapshot before
for f in "$bundle"/migrations/*.sql; do
 client "$VALUE_DB_NAME" < "$f" > "$work/migration-$(basename "$f").log" 2>&1 || { echo "Migration failed: $(basename "$f"); private error log retained"; exit 1; }
 echo "Applied $(basename "$f") to existing test schema"
done
counts > "$work/ACTUAL_COUNTS"
cmp "$work/ACTUAL_COUNTS" "$bundle/EXPECTED_COUNTS"
client -NB "$VALUE_DB_NAME" -e "SELECT table_name,column_name,column_type,is_nullable,COALESCE(column_default,'<NULL>'),extra FROM information_schema.columns WHERE table_schema=DATABASE() ORDER BY table_name,ordinal_position" > "$work/ACTUAL_COLUMNS"
cmp "$work/ACTUAL_COLUMNS" "$bundle/EXPECTED_COLUMNS" >/dev/null
client -NB "$VALUE_DB_NAME" -e "SELECT table_name,index_name,non_unique,seq_in_index,column_name,COALESCE(sub_part,0) FROM information_schema.statistics WHERE table_schema=DATABASE() ORDER BY table_name,index_name,seq_in_index" > "$work/ACTUAL_INDEXES"
cmp "$work/ACTUAL_INDEXES" "$bundle/EXPECTED_INDEXES" >/dev/null
snapshot after
echo 'All 48 original table projections identical; full current schema, column and index inventory verified'
echo 'Actual migrated table/column/FK counts:'
cat "$work/ACTUAL_COUNTS"
shutdown_offline
swap(){
 local name=$1 target=$2 source="$stage/$1"
 test -e "$target" && test ! -L "$target" && test -e "$source" && test ! -L "$source"
 mv "$target" "$work/original/$name"
 swapped+=("$name"); targets+=("$target")
 mv "$source" "$target"
}
swap backend "$release/backend"
swap admin "$release/site/admin"
swap ext "$release/ext"
swap php-lib "$release/php-lib"
swap php.ini "$run/php.ini"
swap serve.sh "$release/serve.sh"
mv "$stage/nginx.conf" "$stage/nginx-public.conf"
mv "$stage/nginx-private.conf" "$stage/nginx.conf"
swap nginx.conf "$run/nginx.conf"
swap fpm.conf "$run/fpm.conf"
swap REVISION "$release/REVISION"
systemctl --user start "$service"
for i in $(seq 1 60); do
 if curl -fsS --max-time 2 http://127.0.0.1:18767/api/v1/health >/dev/null 2>&1; then break; fi
 sleep 1
done
systemctl --user is-active --quiet "$service"
test -z "$(ss -H -ltn 'sport = :18765')"
python3 "$bundle/check.py" "$base/private/admin-password" "$release/site/admin" private
sha256sum -c "$work/original-unchanged.sha256" >/dev/null
test "$(cat "$release/REVISION")" = "$app"
test "$(counts)" = "$(cat "$bundle/EXPECTED_COUNTS")"
# Complete all rollback-eligible checks before allowing public writes.
systemctl --user stop "$service"
! systemctl --user is-active --quiet "$service"
test -z "$(ss -H -ltn 'sport = :18767')"
test -z "$(ss -H -ltn 'sport = :18766')"
cp "$stage/nginx-public.conf" "$run/nginx.conf"
"$release/bin/nginx" -e "$run/nginx-bootstrap.log" -p "$run/" -c "$run/nginx.conf" -t
# Commit point: after the original listener is started, never automatically discard
# the updated database (external writes may have occurred).
success=1
systemctl --user start "$service" || { echo 'Updated database retained: public listener start failed'; exit 1; }
for i in $(seq 1 60); do
 if curl -fsS --max-time 2 http://127.0.0.1:18765/api/v1/health >/dev/null 2>&1; then break; fi
 sleep 1
done
systemctl --user is-active --quiet "$service"
python3 "$bundle/check.py" "$base/private/admin-password" "$release/site/admin" || { echo 'Post-open verification failed; updated database and backups retained; no destructive rollback'; exit 1; }
sha256sum -c "$work/original-unchanged.sha256" >/dev/null
test "$(counts)" = "$(cat "$bundle/EXPECTED_COUNTS")"
echo "Existing test server updated to application $app; original schema upgraded in place; prior version and verified private backups retained"
