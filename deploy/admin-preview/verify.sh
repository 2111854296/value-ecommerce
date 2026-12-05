#!/usr/bin/env bash
set -euo pipefail
# Refuse execution on a self-hosted server. This script creates synthetic fixtures only.
test "${RUNNER_ENVIRONMENT:-}" = github-hosted
: "${DB_CONTAINER:?}" "${VALUE_DB_PORT:?}" "${VALUE_PREVIEW_EVIDENCE:?}"
test "$(id -u)" != 0
umask 077
work=$(mktemp -d)
pids=()
cleanup(){ for p in "${pids[@]}"; do kill "$p" 2>/dev/null || true; done; for p in "${pids[@]}"; do wait "$p" 2>/dev/null || true; done; rm -rf "$work"; }
trap cleanup EXIT
mkdir -p "$work/site/admin" "$work/client" "$work/fastcgi" "$work/proxy" "$work/uwsgi" "$work/scgi" "$VALUE_PREVIEW_EVIDENCE"
cp site/index.html "$work/site/index.html"
stage="${VALUE_PREVIEW_STAGE:?verified candidate stage required}"
test "$(cat "$stage/REVISION")" = "$GITHUB_SHA"
cp -a "$stage/admin/." "$work/site/admin/"
backend="$(realpath "$stage/services/backend/src")"
sed -e "s|@WORK@|$work|g" -e "s|@BACKEND@|$backend|g" deploy/admin-preview/nginx.ci.conf.in > "$work/nginx.conf"
sed -e "s|@WORK@|$work|g" deploy/admin-preview/php-fpm.ci.conf.in > "$work/fpm.conf"
for f in "$stage"/services/backend/database/migrations/*.sql; do docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < "$f"; done
export VALUE_DB_HOST=127.0.0.1 VALUE_DB_NAME=value_ecommerce_ci VALUE_DB_USER=ci_app
export VALUE_DB_PASSWORD="$(openssl rand -hex 24)" VALUE_CI_PASSWORD="$(openssl rand -hex 24)"
docker exec -i "$DB_CONTAINER" mysql -uroot -e "CREATE USER 'ci_app'@'%' IDENTIFIED BY '$VALUE_DB_PASSWORD'; GRANT SELECT,INSERT,UPDATE ON value_ecommerce_ci.* TO 'ci_app'@'%';"
php services/backend/tests/seed_auth.php
php services/backend/tests/seed_finance_reads.php
php services/backend/tests/seed_review_reads.php
php services/backend/tests/seed_engagement_reads.php
php services/backend/tests/seed_video_reads.php
php services/backend/tests/seed_risk_reads.php
php services/backend/tests/seed_supply_reads.php
php services/backend/tests/seed_reconciliation_reads.php
source deploy/admin-preview/restore-proof.sh
/usr/sbin/php-fpm8.3 -y "$work/fpm.conf" -t
/usr/sbin/nginx -p "$work/" -c "$work/nginx.conf" -t
/usr/sbin/php-fpm8.3 -y "$work/fpm.conf" -F >"$work/fpm-start.log" 2>&1 & pids+=("$!")
for i in $(seq 1 20); do test ! -S "$work/fpm.sock" || break; sleep 1; done
test -S "$work/fpm.sock"
/usr/sbin/nginx -p "$work/" -c "$work/nginx.conf" -g 'daemon off;' >"$work/nginx-start.log" 2>&1 & pids+=("$!")
for i in $(seq 1 20); do if curl -fsS --max-time 3 http://127.0.0.1:18765/api/v1/health >/dev/null 2>&1; then break; fi; sleep 1; done
curl -fsS --max-time 5 http://127.0.0.1:18765/ -o "$work/home.html"
cmp "$work/home.html" site/index.html
echo 'Existing homepage bytes unchanged in acceptance instance'
python3 - <<'PY'
import os, urllib.request, urllib.error, json
request=urllib.request.Request('http://127.0.0.1:18765/api/v1/admin/users',headers={'Authorization':'Bearer '+os.environ['VALUE_RESTORE_OLD_TOKEN']})
try:
    with urllib.request.urlopen(request,timeout=5) as response:
        raise AssertionError('Restored historical token was accepted')
except urllib.error.HTTPError as error:
    assert error.code==401
    assert json.load(error)['code']=='UNAUTHENTICATED'
print('Restored historical valid-at-backup token rejected by real API: 401')
PY
unset VALUE_RESTORE_OLD_TOKEN
node deploy/admin-preview/browser.mjs
bash deploy/admin-preview/verify-gate.sh "$work"
echo 'Isolated Nginx/FPM/MySQL admin subpath acceptance finished'
