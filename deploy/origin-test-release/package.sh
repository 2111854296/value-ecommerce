#!/usr/bin/env bash
set -euo pipefail
umask 077
test "$RUNNER_ENVIRONMENT" = github-hosted
accepted="$RUNNER_TEMP/accepted"
prior="$RUNNER_TEMP/backup-client"
d="$RUNNER_TEMP/existing-test-package"
mkdir -p "$d"/{backend,admin,migrations,gd-lib,gd-ext,mysql-lib}
python3 - "$accepted" <<'PY'
import importlib.util,pathlib,sys
spec=importlib.util.spec_from_file_location('proof','deploy/admin-preview/package-proof.py')
mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
mod.verify(pathlib.Path(sys.argv[1]),'8afb32c91815353134eaf11425e9f2140b1e18cb')
print('Accepted candidate verified')
PY
(cd "$prior" && sha256sum -c SHA256SUMS >/dev/null)
test "$(cat "$prior/APP_REVISION")" = 8afb32c91815353134eaf11425e9f2140b1e18cb
test "$(cat "$prior/REVISION")" = 5c71e5dda62935da19acbc26bd7fe94ca63de267
cp -a "$prior/mysqldump" "$d/"
cp -a "$prior/mysql-lib/." "$d/mysql-lib/"
chmod +x "$d/mysqldump"
for f in services/backend/database/upgrade-candidates/*.sql; do
 cmp "$f" "$prior/upgrade-candidates/$(basename "$f")"
 cp "$f" "$d/migrations/"
done
test "$(find "$d/migrations" -name '*.sql' | wc -l)" = 13
cp -a "$accepted/services/backend/src/." "$d/backend/"
cp -a "$accepted/admin/." "$d/admin/"
(cd "$d/backend" && composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts && composer check-platform-reqs --no-dev)
cmp "$d/backend/composer.lock" "$accepted/services/backend/src/composer.lock"
find "$d/backend/app" "$d/backend/config" "$d/backend/route" -type f -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
# Extract distro GD without system installation on the target.
sudo apt-get update -q
mkdir "$d/gd-download"
(cd "$d/gd-download" && apt-get download php8.3-gd && dpkg-deb -x php8.3-gd_*.deb extracted)
gd=$(find "$d/gd-download/extracted" -type f -name gd.so)
test -n "$gd" && test "$(basename "$(dirname "$gd")")" = 20230831
cp "$gd" "$d/gd-ext/gd.so"
# Ensure every non-core GD dependency is available on hosted Ubuntu and package it.
sudo apt-get install -y --no-install-recommends php8.3-gd >/dev/null
ldd "$gd" > "$d/gd-download/ldd.txt"
! grep -q 'not found' "$d/gd-download/ldd.txt"
awk '$2=="=>" && substr($3,1,1)=="/" {print $1,$3}' "$d/gd-download/ldd.txt" | while read -r n f; do
 case "$n" in libc.so.*|libm.so.*|libpthread.so.*|libdl.so.*|librt.so.*|libresolv.so.*|libnss_*|ld-linux*) continue;; esac
 cp -L "$f" "$d/gd-lib/$n"
done
rm -rf "$d/gd-download"
# Verify every migration in order on MySQL 5.7.44; no new schema on origin.
cid=$(docker run -d -e MYSQL_ALLOW_EMPTY_PASSWORD=yes mysql:5.7.44)
trap 'docker rm -f "$cid" >/dev/null' EXIT
# Entrypoint's temporary bootstrap server uses a Unix socket with networking disabled.
# Require the final TCP listener and two successful probes before running migrations.
ready=0
for i in $(seq 1 90); do
 test "$(docker inspect -f '{{.State.Running}}' "$cid")" = true || { echo 'Migration container stopped before readiness'; exit 1; }
 if docker exec "$cid" mysql --protocol=TCP -h127.0.0.1 -uroot -e 'SELECT 1' >/dev/null 2>&1; then
   sleep 1
   if docker exec "$cid" mysql --protocol=TCP -h127.0.0.1 -uroot -e 'SELECT 1' >/dev/null 2>&1; then ready=1; break; fi
 fi
 sleep 1
done
test "$ready" = 1 || { echo 'Final MySQL TCP listener did not become ready'; exit 1; }
echo 'Final MySQL 5.7 TCP listener ready (bootstrap socket excluded)'
docker exec "$cid" mysql --protocol=TCP -h127.0.0.1 -uroot -e 'CREATE DATABASE verify_release CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
for f in services/backend/database/migrations/*.sql "$d"/migrations/*.sql; do
 docker exec -i "$cid" mysql --protocol=TCP -h127.0.0.1 -uroot verify_release < "$f"
done
docker exec "$cid" mysql --protocol=TCP -h127.0.0.1 -uroot -NB verify_release -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE'; SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE();" > "$d/EXPECTED_COUNTS"
test "$(head -n1 "$d/EXPECTED_COUNTS")" = 154
echo 'Verified complete migration counts (tables/columns/FK):'
cat "$d/EXPECTED_COUNTS"
docker exec "$cid" mysql --protocol=TCP -h127.0.0.1 -uroot -NB verify_release -e "SELECT table_name,column_name,column_type,is_nullable,COALESCE(column_default,'<NULL>'),extra FROM information_schema.columns WHERE table_schema=DATABASE() ORDER BY table_name,ordinal_position" > "$d/EXPECTED_COLUMNS"
docker exec "$cid" mysql --protocol=TCP -h127.0.0.1 -uroot -NB verify_release -e "SELECT table_name,index_name,non_unique,seq_in_index,column_name,COALESCE(sub_part,0) FROM information_schema.statistics WHERE table_schema=DATABASE() ORDER BY table_name,index_name,seq_in_index" > "$d/EXPECTED_INDEXES"
cp deploy/admin-preview/nginx.ci.conf.in "$d/nginx.template"
cp deploy/admin-preview/php-fpm.ci.conf.in "$d/fpm.template"
cp deploy/origin-test-release/{update.sh,check.py} "$d/"
# Exact API list: existing auth and admin reads, plus already CI-tested draft save and image upload only.
python3 - "$d" <<'PY'
import pathlib,re,sys
d=pathlib.Path(sys.argv[1])
source=(d/'backend/route/app.php').read_text()
allowed={'health','auth/login','auth/logout','auth/me'}
for method,path in re.findall(r"Route::(get|post)\('api/v1/([^']+)'",source):
    if method=='get' and path.startswith('admin/'): allowed.add(path)
    if method=='post' and path in ('admin/products/v2/drafts/save','admin/products/v2/images/upload'): allowed.add(path)
assert 'admin/products/v2/expanded/image' in allowed and 'admin/products/v2/publication/execute' not in allowed
assert all(re.fullmatch(r'[a-z0-9/-]+',p) for p in allowed)
p=d/'nginx.template'
s=p.read_text()
s,n=re.subn(r'location ~ \^/api/v1/[^\n]+ \{','location ~ ^/api/v1/('+'|'.join(sorted(allowed))+')$ {',s)
assert n==1
s=s.replace('client_max_body_size 16k;','client_max_body_size 2m;')
p.write_text(s)
print('Exact admin route allowlist:',len(allowed),'routes; publication execution excluded')
PY
bash -n "$d/update.sh"
python3 -m py_compile "$d/check.py"
rm -rf "$d/__pycache__"
printf '%s\n' "$GITHUB_SHA" > "$d/REVISION"
printf '%s\n' 8afb32c91815353134eaf11425e9f2140b1e18cb > "$d/APP_REVISION"
(cd "$d" && find . -type f ! -name SHA256SUMS -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS)
tar -czf "$RUNNER_TEMP/existing-test-release.tar.gz" -C "$d" .
