#!/usr/bin/env bash
set -euo pipefail
# Feasibility test only: no execution or package installation on the project origin.
test "${RUNNER_ENVIRONMENT:-}" = github-hosted
test "$(id -u)" != 0
test "$(uname -m)" = x86_64
umask 077
work=$(mktemp -d /tmp/ve-runtime.XXXXXX)
cid=
dbpid=
fpmpid=
cleanup(){
 for p in "$fpmpid" "$dbpid"; do if test -n "$p"; then kill "$p" 2>/dev/null || true; wait "$p" 2>/dev/null || true; fi; done
 if test -n "$cid"; then docker rm "$cid" >/dev/null 2>&1 || true; fi
 rm -rf "$work"
}
trap cleanup EXIT
mkdir -p "$work/debs" "$work/php" "$work/mysql/bin" "$work/mysql/lib" "$work/data"
# apt downloads are authenticated by the hosted runner's signed package indexes.
# Extract the selected packages without dpkg installation, postinstall scripts, or system config edits.
(
 cd "$work/debs"
 apt-get download php8.3-cli php8.3-fpm php8.3-common php8.3-mysql php8.3-mbstring libonig5
 for p in *.deb; do
  dpkg-deb -f "$p" Package Version Architecture
  dpkg-deb -x "$p" "$work/php"
 done
)
php="$work/php/usr/bin/php8.3"
fpm="$work/php/usr/sbin/php-fpm8.3"
ext=$(find "$work/php/usr/lib/php" -type f -name pdo_mysql.so -printf '%h\n')
test -n "$ext" && test -f "$ext/pdo.so" && test -f "$ext/mysqlnd.so"
cat > "$work/php.ini" <<INI
extension_dir="$ext"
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
php_run(){ PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$work/php/usr/lib/x86_64-linux-gnu" "$php" -c "$work/php.ini" "$@"; }
fpm_run(){ PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$work/php/usr/lib/x86_64-linux-gnu" "$fpm" -c "$work/php.ini" "$@"; }
php_run -r 'if(PHP_MAJOR_VERSION!==8||PHP_MINOR_VERSION!==3)exit(1);foreach(["mysqlnd","PDO","pdo_mysql","mbstring","openssl","json"] as $m)if(!extension_loaded($m))exit(2);echo "Extracted PHP ".PHP_VERSION." required extensions available\n";'
# Docker is only a package-source tool on the disposable hosted runner.
# The tested database server below is the extracted native executable, not a container.
docker pull mysql:5.7.44
docker image inspect mysql:5.7.44 --format '{{json .RepoDigests}}'
cid=$(docker create mysql:5.7.44)
for name in mysqld mysql; do
 path=$(docker run --rm --entrypoint sh mysql:5.7.44 -c "command -v $name")
 test -n "$path"
 docker cp -L "$cid:$path" "$work/mysql/bin/$name"
 docker run --rm --entrypoint sh mysql:5.7.44 -c "ldd '$path'" > "$work/$name.ldd"
done
# Use host glibc/loader; copy only non-core linked libraries from the selected image.
awk '$2=="=>" && $3 ~ /^\// {print $1,$3}' "$work/"*.ldd | sort -u | while read -r soname path; do
 case "$soname" in libc.so.*|libm.so.*|libpthread.so.*|libdl.so.*|librt.so.*|libresolv.so.*|libnss_*.so.*|ld-linux*) continue;; esac
 case "$soname" in *[!a-zA-Z0-9._+-]*) exit 1;; esac
 docker cp -L "$cid:$path" "$work/mysql/lib/$soname"
done
docker cp -L "$cid:/usr/share/mysql" "$work/mysql/share"
docker cp -L "$cid:/usr/lib64/mysql/plugin" "$work/mysql/plugin"
db_run(){ LD_LIBRARY_PATH="$work/mysql/lib" "$work/mysql/bin/mysqld" --no-defaults "$@"; }
client(){ LD_LIBRARY_PATH="$work/mysql/lib" "$work/mysql/bin/mysql" --no-defaults --protocol=SOCKET --socket="$work/mysql.sock" "$@"; }
db_run --version
db_args=(--basedir="$work/mysql" --datadir="$work/data" --lc-messages-dir="$work/mysql/share" --plugin-dir="$work/mysql/plugin" --socket="$work/mysql.sock" --pid-file="$work/mysql.pid" --log-error="$work/mysql.log")
db_run "${db_args[@]}" --initialize-insecure
# First start with no TCP listener. Set random isolated credentials before any TCP access.
LD_LIBRARY_PATH="$work/mysql/lib" "$work/mysql/bin/mysqld" --no-defaults "${db_args[@]}" --skip-networking >"$work/db-start.log" 2>&1 & dbpid=$!
for i in $(seq 1 30); do if client -uroot -e 'SELECT 1' >/dev/null 2>&1; then break; fi; sleep 1; done
client -uroot -e 'SELECT VERSION()'
rootpass=$(openssl rand -hex 24)
apppass=$(openssl rand -hex 24)
client -uroot <<SQL
CREATE DATABASE value_ecommerce_ci CHARACTER SET utf8mb4;
CREATE USER 'ci_app'@'127.0.0.1' IDENTIFIED BY '$apppass';
GRANT SELECT,INSERT,UPDATE ON value_ecommerce_ci.* TO 'ci_app'@'127.0.0.1';
ALTER USER 'root'@'localhost' IDENTIFIED BY '$rootpass';
SQL
for file in services/backend/database/migrations/*.sql; do MYSQL_PWD="$rootpass" client -uroot value_ecommerce_ci < "$file"; done
tables=$(MYSQL_PWD="$rootpass" client -uroot -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='value_ecommerce_ci' AND table_type='BASE TABLE'")
test "$tables" = 48
kill "$dbpid"; wait "$dbpid"; dbpid=
LD_LIBRARY_PATH="$work/mysql/lib" "$work/mysql/bin/mysqld" --no-defaults "${db_args[@]}" --bind-address=127.0.0.1 --port=18766 >"$work/db-start.log" 2>&1 & dbpid=$!
for i in $(seq 1 30); do if MYSQL_PWD="$rootpass" client -uroot -e 'SELECT 1' >/dev/null 2>&1; then break; fi; sleep 1; done
export VALUE_DB_HOST=127.0.0.1 VALUE_DB_PORT=18766 VALUE_DB_NAME=value_ecommerce_ci VALUE_DB_USER=ci_app VALUE_DB_PASSWORD="$apppass"
php_run -r '$pdo=new PDO("mysql:host=".getenv("VALUE_DB_HOST").";port=".getenv("VALUE_DB_PORT").";dbname=".getenv("VALUE_DB_NAME"),getenv("VALUE_DB_USER"),getenv("VALUE_DB_PASSWORD"),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn()!==0)exit(1);if(!str_starts_with($pdo->query("SELECT VERSION()")->fetchColumn(),"5.7.44"))exit(2);echo "Native user-level MySQL 5.7.44, 48 migrated tables and PHP PDO loopback connection passed\n";try{$pdo->exec("CREATE TABLE forbidden_probe (id INT)");exit(3);}catch(PDOException $e){if(($e->errorInfo[1]??0)!==1142)throw $e;}echo "Application CREATE denied\n";'
sed -e "s|@WORK@|$work|g" deploy/admin-preview/php-fpm.ci.conf.in > "$work/fpm.conf"
fpm_run -y "$work/fpm.conf" -t
PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$work/php/usr/lib/x86_64-linux-gnu" "$fpm" -c "$work/php.ini" -y "$work/fpm.conf" -F >"$work/fpm-start.log" 2>&1 & fpmpid=$!
for i in $(seq 1 20); do test ! -S "$work/fpm.sock" || break; sleep 1; done
test -S "$work/fpm.sock"
test "$(stat -c %a "$work/fpm.sock")" = 600
cat > "$work/probe.php" <<'PHP'
<?php
$pdo=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME'),getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
echo 'RUNTIME_PROBE_OK:'.$pdo->query('SELECT VERSION()')->fetchColumn();
PHP
python3 - "$work" <<'PY'
# Minimal FastCGI request over the private UNIX socket, no Nginx or HTTP listener required.
import socket, struct, sys, pathlib
root=pathlib.Path(sys.argv[1])
def rec(t,b):
    return struct.pack('!BBHHBB',1,t,1,len(b),0,0)+b
def pair(k,v):
    k,v=k.encode(),v.encode()
    assert len(k)<128 and len(v)<128
    return bytes([len(k),len(v)])+k+v
params=b''.join(pair(k,v) for k,v in {
 'SCRIPT_FILENAME':str(root/'probe.php'),'SCRIPT_NAME':'/probe.php',
 'REQUEST_METHOD':'GET','SERVER_PROTOCOL':'HTTP/1.1','REDIRECT_STATUS':'200'
}.items())
with socket.socket(socket.AF_UNIX) as s:
    s.settimeout(10);s.connect(str(root/'fpm.sock'))
    s.sendall(rec(1,b'\0\1'+b'\0'*6)+rec(4,params)+rec(4,b'')+rec(5,b''))
    f=s.makefile('rb');out=b''
    while True:
        head=f.read(8)
        assert len(head)==8
        version,t,rid,length,pad,_=struct.unpack('!BBHHBB',head)
        body=f.read(length);f.read(pad)
        assert version==1 and rid==1 and len(body)==length
        if t==6:out+=body
        if t==3:
            assert body[:5]==b'\0'*5
            break
    assert b'RUNTIME_PROBE_OK:5.7.44' in out
print('Extracted PHP-FPM private FastCGI socket and PDO probe passed')
PY
echo 'User-level runtime feasibility passed on disposable hosted runner; project origin unchanged'
