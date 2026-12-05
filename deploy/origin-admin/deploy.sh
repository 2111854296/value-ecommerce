#!/usr/bin/env bash
set -euo pipefail
test "$RUNNER_NAME" = value-ecommerce-linux
test "$(id -u)" != 0
test "$(uname -m)" = x86_64
ip -o -4 addr show | python3 -c 'import sys,hashlib; assert any(hashlib.sha256(l.split()[3].split("/")[0].encode()).hexdigest()=="ffaf87b7622c5638e482c1d4d5b9daa34260728f4739584258d6c0bbe4a63c36" for l in sys.stdin if len(l.split())>3), "Target host address not confirmed"'
umask 077
archive=$(realpath "$1")
digest="$2"
test "$(sha256sum "$archive" | cut -d' ' -f1)" = "$digest"
outer="$HOME/.local/share/value-ecommerce-nginx"
outerbin="$outer/nginx-1.30.8/sbin/nginx"
outerconf="$outer/conf/nginx.conf"
test -f "$outer/.value-ecommerce-managed"
test -f "$outerconf" && test ! -L "$outerconf"
test -x "$outerbin"
base="$HOME/.local/share/value-ecommerce-admin-preview"
unit="$HOME/.config/systemd/user/value-ecommerce-admin-preview.service"
service=value-ecommerce-admin-preview.service
export XDG_RUNTIME_DIR="/run/user/$(id -u)"
test -S "$XDG_RUNTIME_DIR/bus"
export DBUS_SESSION_BUS_ADDRESS="unix:path=$XDG_RUNTIME_DIR/bus"
systemctl --user is-active --quiet value-ecommerce-nginx.service
test ! -e "$base" && test ! -e "$unit" || { echo 'Existing admin preview found; refusing to overwrite its database'; exit 1; }
for port in 18765 18766; do test -z "$(ss -H -ltn "sport = :$port")"; done
test ! -L "$outer/.publish.lock"
exec 9>"$outer/.publish.lock"
flock -x -w 30 9
mkdir "$base"
touch "$base/.value-ecommerce-managed"
release="$base/release"
work="$base/run"
mkdir -p "$release" "$work/tmp" "$base/private" "$base/data"
dbpid=
route_changed=0
unit_created=0
success=0
diagnose_db(){
 python3 - "$work/mysql.log" "$work/db-start.log" "$work/mysql-start.log" <<'PY'
import pathlib,re,sys
patterns={
 'secure_file_priv':r'secure.file.priv|secure.file.priv.*directory',
 'socket_or_bind':r'bind|socket|address already in use',
 'permission':r'permission denied|errno: 13|not permitted',
 'file_path':r'no such file|cannot find|can.t open|does not exist',
 'aio_or_filesystem':r'native aio|io_setup|aio|filesystem|error number 22',
 'memory':r'out of memory|cannot allocate|buffer pool',
 'plugin':r'plugin|shared library',
 'mysql_system_tables':r'mysql\.(user|plugin|db)|system table',
 'invalid_option':r'unknown variable|unknown option',
 'innodb':r'innodb',
}
found=set()
for name in sys.argv[1:]:
 p=pathlib.Path(name)
 if not p.is_file(): continue
 for line in p.read_text(errors='replace').splitlines():
  if not re.search(r'error|fatal|abort|denied|fail|signal',line,re.I): continue
  for category,pattern in patterns.items():
   if re.search(pattern,line,re.I): found.add(category)
print('MySQL failure categories: '+(', '.join(sorted(found)) if found else 'no classified error; inspect private service logs'))
PY
}
cleanup(){
 rc=$?
 if test -n "$dbpid"; then kill "$dbpid" 2>/dev/null || true; wait "$dbpid" 2>/dev/null || true; fi
 if test "$success" != 1; then
   echo "Deployment did not complete (exit $rc); reverting only new project service and routes"
   diagnose_db || true
   if test "$route_changed" = 1; then
     cp "$base/private/original-nginx.conf" "$outerconf.rollback"
     mv "$outerconf.rollback" "$outerconf"
     "$outerbin" -p "$outer/" -c conf/nginx.conf -s reload >/dev/null 2>&1 || true
     if test -f "$base/private/original-approval"; then cp "$base/private/original-approval" "$outer/conf/.admin-preview-approved.sha256"; else rm -f "$outer/conf/.admin-preview-approved.sha256"; fi
   fi
   if test "$unit_created" = 1; then systemctl --user disable --now "$service" >/dev/null 2>&1 || true; rm -f "$unit"; systemctl --user daemon-reload || true; fi
   # This directory was newly created in this invocation, never an existing database.
   rm -rf "$base"
 fi
}
trap cleanup EXIT
tar -xzf "$archive" -C "$release" --no-same-owner
test "$(cat "$release/REVISION")" = "$GITHUB_SHA"
for name in php php-fpm nginx; do
 test -x "$release/bin/$name"
 if LD_LIBRARY_PATH="$release/php-lib" ldd "$release/bin/$name" | grep -q 'not found'; then echo "Missing native dependencies: $name"; exit 1; fi
done
cat > "$work/php.ini" <<INI
extension_dir="$release/ext"
extension=mysqlnd
extension=pdo
extension=pdo_mysql
extension=mbstring
extension=ctype
extension=fileinfo
extension=iconv
extension=tokenizer
display_errors=Off
log_errors=On
INI
php_run(){ PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$release/php-lib" "$release/bin/php" -c "$work/php.ini" "$@"; }
php_run -r 'foreach(["mysqlnd","PDO","pdo_mysql","mbstring","openssl","json"] as $m)if(!extension_loaded($m))exit(1);echo "Native PHP extensions available\n";'
db_run(){ LD_LIBRARY_PATH="$release/mysql/lib" "$release/mysql/bin/mysqld" --no-defaults "$@"; }
client(){ LD_LIBRARY_PATH="$release/mysql/lib" "$release/mysql/bin/mysql" --no-defaults --protocol=SOCKET --socket="$work/mysql.sock" "$@"; }
db_args=(--basedir="$release/mysql" --datadir="$base/data" --lc-messages-dir="$release/mysql/share" --plugin-dir="$release/mysql/plugin" --socket="$work/mysql.sock" --pid-file="$work/mysql.pid" --log-error="$work/mysql.log" --secure-file-priv=NULL --tmpdir="$work/tmp" --innodb-use-native-aio=0 --skip-name-resolve --performance-schema=OFF --innodb-buffer-pool-size=64M --max-connections=20)
db_run "${db_args[@]}" --initialize-insecure
LD_LIBRARY_PATH="$release/mysql/lib" "$release/mysql/bin/mysqld" --no-defaults "${db_args[@]}" --skip-networking >"$work/db-start.log" 2>&1 & dbpid=$!
for i in $(seq 1 40); do if client -uroot -e 'SELECT 1' >/dev/null 2>&1; then break; fi; if ! kill -0 "$dbpid" 2>/dev/null; then echo "MySQL startup process exited"; exit 1; fi; sleep 1; done
client -uroot -e 'SELECT 1' >/dev/null
rootpass=$(openssl rand -hex 24)
apppass=$(openssl rand -hex 24)
adminpass=$(openssl rand -hex 24)
printf '%s\n' "$adminpass" > "$base/private/admin-password"
client -uroot <<SQL
CREATE DATABASE value_ecommerce_preview CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'preview_app'@'127.0.0.1' IDENTIFIED BY '$apppass';
GRANT SELECT,INSERT,UPDATE ON value_ecommerce_preview.* TO 'preview_app'@'127.0.0.1';
ALTER USER 'root'@'localhost' IDENTIFIED BY '$rootpass';
SQL
for file in "$release"/migrations/*.sql; do MYSQL_PWD="$rootpass" client -uroot value_ecommerce_preview < "$file"; done
test "$(MYSQL_PWD="$rootpass" client -uroot -NB -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='value_ecommerce_preview' AND table_type='BASE TABLE'")" = 48
test "$(MYSQL_PWD="$rootpass" client -uroot -NB -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema='value_ecommerce_preview'")" = 89
hash=$(VALUE_INITIAL_ADMIN_PASSWORD="$adminpass" php_run -r 'echo password_hash(getenv("VALUE_INITIAL_ADMIN_PASSWORD"),PASSWORD_BCRYPT);')
MYSQL_PWD="$rootpass" client -uroot value_ecommerce_preview <<SQL
INSERT INTO users(id,public_id) VALUES (1,'preview-admin');
INSERT INTO roles(id,code,scope) VALUES (1,'platform-admin','platform');
INSERT INTO user_roles(user_id,role_id) VALUES (1,1);
INSERT INTO auth_credentials(user_id,login_name,password_hash) VALUES (1,'admin','$hash');
SQL
cat > "$base/private/env" <<ENV
DB_ROOT_PASSWORD=$rootpass
VALUE_DB_HOST=127.0.0.1
VALUE_DB_PORT=18766
VALUE_DB_NAME=value_ecommerce_preview
VALUE_DB_USER=preview_app
VALUE_DB_PASSWORD=$apppass
ENV
kill "$dbpid"; wait "$dbpid"; dbpid=
mkdir -p "$work"/{client,fastcgi,proxy,uwsgi,scgi}
# Use the tested isolated config, with self-contained MIME types and explicit local paths.
sed -e "s|@WORK@|$work|g" "$release/fpm.conf.in" > "$work/fpm.conf"
sed -e "s|@WORK@|$work|g" -e "s|@BACKEND@|$release/backend|g" -e 's|include /etc/nginx/mime.types;|types { text/html html; text/css css; application/javascript js; image/svg+xml svg; image/png png; image/webp webp; }|' -e "s|root $work/site;|root $release/site;|" "$release/nginx.conf.in" > "$work/nginx.conf"
"$release/bin/nginx" -e "$work/nginx-bootstrap.log" -p "$work/" -c "$work/nginx.conf" -t
cat > "$unit" <<'UNIT'
# value-ecommerce managed admin test service
[Unit]
Description=Value Ecommerce admin test stack
[Service]
Type=simple
ExecStart=/bin/bash %h/.local/share/value-ecommerce-admin-preview/release/serve.sh
Restart=on-failure
RestartSec=5
NoNewPrivileges=true
[Install]
WantedBy=default.target
UNIT
unit_created=1
systemctl --user daemon-reload
systemctl --user enable --now "$service"
for i in $(seq 1 60); do if curl -fsS --max-time 3 http://127.0.0.1:18765/api/v1/health >/dev/null 2>&1; then break; fi; sleep 1; done
systemctl --user is-active --quiet "$service"
python3 "$release/check.py" http://127.0.0.1:18765 "$base/private/admin-password"
# Public origin only proxies the tested private admin routes; no database/FPM ports exposed.
cp "$outerconf" "$base/private/original-nginx.conf"
if test -e "$outer/conf/.admin-preview-approved.sha256"; then cp "$outer/conf/.admin-preview-approved.sha256" "$base/private/original-approval"; fi
python3 - "$outerconf" "$base/private/new-nginx.conf" <<'PY'
import pathlib,sys
src,dest=map(pathlib.Path,sys.argv[1:])
s=src.read_text()
needle='location / { try_files $uri $uri/ =404; }'
assert s.count(needle)==1 and 'location = /admin/' not in s,'Unexpected origin config; not overwritten'
proxy='''location = /admin/ { proxy_pass http://127.0.0.1:18765; }
      location ^~ /admin/assets/ { proxy_pass http://127.0.0.1:18765; }
      location ^~ /api/v1/ { proxy_pass http://127.0.0.1:18765; }
      '''
dest.write_text(s.replace(needle,proxy+needle))
PY
"$outerbin" -p "$outer/" -c "$base/private/new-nginx.conf" -t
install -m 0644 "$base/private/new-nginx.conf" "$outerconf.new"
mv "$outerconf.new" "$outerconf"
route_changed=1
"$outerbin" -p "$outer/" -c conf/nginx.conf -s reload
for i in $(seq 1 20); do if curl -fsS --max-time 5 -H 'Host: b.aikissgo.com' http://127.0.0.1:8080/admin/ >/dev/null 2>&1; then break; fi; sleep 1; done
python3 "$release/check.py" http://127.0.0.1:8080 "$base/private/admin-password"
sha256sum "$outerconf" | cut -d' ' -f1 > "$outer/conf/.admin-preview-approved.sha256"
chmod 0600 "$outer/conf/.admin-preview-approved.sha256"
# Public login is checked via TLS with the actual private credential; it is never emitted.
python3 "$release/check.py" https://b.aikissgo.com "$base/private/admin-password"
success=1
echo 'Admin test stack running; HTTPS actual login verified; password stored in private/admin-password (0600)'
