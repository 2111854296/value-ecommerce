#!/usr/bin/env bash
set -euo pipefail
test "$RUNNER_ENVIRONMENT" = github-hosted
test "$(uname -m)" = x86_64
umask 077
work=$(mktemp -d)
cid=
trap 'if test -n "$cid"; then docker rm "$cid" >/dev/null 2>&1 || true; fi; rm -rf "$work"' EXIT
release="$work/release"
mkdir -p "$release"/{bin,ext,php-lib,site/admin,backend,migrations}
mkdir -p "$work/debs" "$work/php" "$work/mysql/bin" "$work/mysql/lib"
# apt downloads are authenticated by the hosted runner's signed package indexes.
# Extract the selected packages without dpkg installation, postinstall scripts, or system config edits.
(
 cd "$work/debs"
 apt-get download php8.3-cli php8.3-fpm php8.3-common php8.3-mysql php8.3-mbstring libonig5 nginx
 for p in *.deb; do
  dpkg-deb -f "$p" Package Version Architecture
  dpkg-deb -x "$p" "$work/php"
 done
)
php="$work/php/usr/bin/php8.3"
fpm="$work/php/usr/sbin/php-fpm8.3"
ext=$(find "$work/php/usr/lib/php" -type f -name pdo_mysql.so -printf '%h\n')
test -n "$ext" && test -f "$ext/pdo.so" && test -f "$ext/mysqlnd.so"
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

cp "$php" "$release/bin/php"
cp "$fpm" "$release/bin/php-fpm"
cp "$work/php/usr/sbin/nginx" "$release/bin/nginx"
cp "$ext"/*.so "$release/ext/"
cp -a "$work/php/usr/lib/x86_64-linux-gnu"/libonig.so* "$release/php-lib/"
cp -a "$work/mysql" "$release/mysql"
(cd apps/admin-console && npm install --ignore-scripts --no-audit --no-fund && npm test && npm run build -- --base=/admin/)
(cd services/backend/src && composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts && composer check-platform-reqs --no-dev)
cp -a apps/admin-console/dist/. "$release/site/admin/"
cp site/index.html "$release/site/"
for entry in app config public route composer.json composer.lock vendor; do cp -a "services/backend/src/$entry" "$release/backend/"; done
cp services/backend/database/migrations/*.sql "$release/migrations/"
cp deploy/origin-admin/{deploy.sh,serve.sh,check.py} "$release/"
cp deploy/admin-preview/php-fpm.ci.conf.in "$release/fpm.conf.in"
cp deploy/admin-preview/nginx.ci.conf.in "$release/nginx.conf.in"
printf '%s\n' "$GITHUB_SHA" > "$release/REVISION"
tar -czf "$RUNNER_TEMP/origin-admin.tar.gz" -C "$release" .
digest=$(sha256sum "$RUNNER_TEMP/origin-admin.tar.gz" | cut -d' ' -f1)
printf 'digest=%s\n' "$digest" >> "$GITHUB_OUTPUT"
echo 'Runtime and application package built; no credentials or data included'
