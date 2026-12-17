#!/usr/bin/env bash
# Enable /api/app/v1 on the existing admin PHP stack without replacing the DB or /api/v1.
set -euo pipefail

: "${PACKAGE_DIR:?PACKAGE_DIR is required}"
: "${GITHUB_SHA:?GITHUB_SHA is required}"
: "${GITHUB_RUN_ID:?GITHUB_RUN_ID is required}"
: "${GITHUB_RUN_ATTEMPT:?GITHUB_RUN_ATTEMPT is required}"
: "${GITHUB_OUTPUT:?GITHUB_OUTPUT is required}"
test "${RUNNER_NAME:-}" = value-ecommerce-linux
test "$(id -u)" != 0
[[ "$GITHUB_SHA" =~ ^[a-f0-9]{40}$ ]]
ip -o -4 addr show | python3 -c 'import sys,hashlib; assert any(hashlib.sha256(l.split()[3].split("/")[0].encode()).hexdigest()=="ffaf87b7622c5638e482c1d4d5b9daa34260728f4739584258d6c0bbe4a63c36" for l in sys.stdin if len(l.split())>3), "Target host address not confirmed"'

package_dir=$(realpath -e "$PACKAGE_DIR")
test -f "$package_dir/REVISION"
test "$(cat "$package_dir/REVISION")" = "$GITHUB_SHA"
(cd "$package_dir" && sha256sum --check SHA256SUMS)
test -f "$package_dir/route/consumer.php"
test -d "$package_dir/app/consumer"
test -f "$package_dir/app/ConsumerCatalogRead.php"
test -f "$package_dir/app/CatalogImageUpload.php"
test -f "$package_dir/app/ConsumerCart.php"
test -f "$package_dir/app/ConsumerCheckoutSession.php"
test -f "$package_dir/app/OrderDraftService.php"
test -f "$package_dir/app/OrderStockService.php"
test -f "$package_dir/app/ConsumerOrderCheckout.php"
test -f "$package_dir/app/AppMessagingService.php"
test -f "$package_dir/publish-consumer-api.sh"
(cd "$package_dir" && sha256sum --check publish-consumer-api.sh.sha256)

outer="$HOME/.local/share/value-ecommerce-nginx"
outerbin="$outer/nginx-1.30.8/sbin/nginx"
outerconf="$outer/conf/nginx.conf"
admin="$HOME/.local/share/value-ecommerce-admin-preview"
backend="$admin/release/backend"
admin_run="$admin/run"
innerconf="$admin_run/nginx.conf"
innerbin="$admin/release/bin/nginx"
service=value-ecommerce-admin-preview.service
nginx_service=value-ecommerce-nginx.service

test -f "$outer/.value-ecommerce-managed"
test -f "$outerconf" && test ! -L "$outerconf"
test -x "$outerbin"
test -f "$admin/.value-ecommerce-managed"
test -d "$backend" && test ! -L "$backend"
test -d "$backend/route" && test -d "$backend/app"
test -f "$innerconf" && test ! -L "$innerconf"
test -x "$innerbin"
test "$(stat -c %u "$outer")" = "$(id -u)"
test "$(stat -c %u "$admin")" = "$(id -u)"

export XDG_RUNTIME_DIR="/run/user/$(id -u)"
test -d "$XDG_RUNTIME_DIR" && test -O "$XDG_RUNTIME_DIR"
test -S "$XDG_RUNTIME_DIR/bus"
export DBUS_SESSION_BUS_ADDRESS="unix:path=$XDG_RUNTIME_DIR/bus"
systemctl --user is-active --quiet "$nginx_service"
systemctl --user is-active --quiet "$service"
test -n "$(ss -H -ltn 'sport = :8080')"
test -n "$(ss -H -ltn 'sport = :18765')"

grep -Fq 'location ^~ /api/v1/ { proxy_pass http://127.0.0.1:18765; }' "$outerconf"
grep -Fq 'location = /admin/ { proxy_pass http://127.0.0.1:18765; }' "$outerconf"

lock="$outer/.publish.lock"
test ! -L "$lock"
if test -e "$lock"; then
  test -f "$lock"
  test "$(stat -c %u "$lock")" = "$(id -u)"
  test $(( 8#$(stat -c %a "$lock") & 8#022 )) -eq 0
fi
exec 9>"$lock"
flock -x -w 60 9

work=$(mktemp -d "$RUNNER_TEMP/consumer-api-deploy.XXXXXX")
route_changed=0
inner_changed=0
files_changed=0
backup_nginx=""
backup_inner=""
backup_code=""
switched=0

http_code() {
  local url=$1
  curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 \
    -H 'Host: b.aikissgo.com' -o /dev/null -w '%{http_code}' "$url"
}

cleanup() {
  rc=$?
  trap - EXIT
  if test "$rc" -ne 0 && test "$switched" -eq 1; then
    echo "Consumer API publish failed (exit $rc); attempting rollback"
    if test -n "$backup_nginx" && test -f "$backup_nginx"; then
      install -m 0644 "$backup_nginx" "$outerconf.rollback"
      mv -f "$outerconf.rollback" "$outerconf"
      "$outerbin" -p "$outer/" -c conf/nginx.conf -t
      "$outerbin" -p "$outer/" -c conf/nginx.conf -s reload || true
    fi
    if test -n "$backup_inner" && test -f "$backup_inner"; then
      install -m 0644 "$backup_inner" "$innerconf.rollback"
      mv -f "$innerconf.rollback" "$innerconf"
      "$innerbin" -e "$admin_run/nginx-bootstrap.log" -p "$admin_run/" -c "$innerconf" -t || true
      "$innerbin" -e "$admin_run/nginx-bootstrap.log" -p "$admin_run/" -c "$innerconf" -s reload || true
    fi
    if test -n "$backup_code" && test -d "$backup_code"; then
      mkdir -p "$backend/app/consumer" "$backend/route"
      rm -rf -- "$backend/app/consumer"
      if test -d "$backup_code/app/consumer"; then
        cp -a "$backup_code/app/consumer" "$backend/app/consumer"
      fi
      if test -f "$backup_code/route/consumer.php"; then
        install -m 0644 "$backup_code/route/consumer.php" "$backend/route/consumer.php"
      else
        rm -f -- "$backend/route/consumer.php"
      fi
      if test -d "$backup_code/app/shared"; then
        while IFS= read -r -d '' shared; do
          install -m 0644 "$shared" "$backend/app/$(basename "$shared")"
        done < <(find "$backup_code/app/shared" -maxdepth 1 -type f -name '*.php' -print0)
      fi
      if test -d "$backend/runtime/cache"; then
        find "$backend/runtime/cache" -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +
      fi
    fi
  fi
  rm -rf -- "$work"
  exit "$rc"
}
trap cleanup EXIT

# Preflight: keep existing surfaces healthy.
admin_status=$(http_code 'http://127.0.0.1:8080/admin/')
health_status=$(http_code 'http://127.0.0.1:8080/api/v1/health')
anonymous_status=$(http_code 'http://127.0.0.1:8080/api/v1/admin/users')
direct_health=$(http_code 'http://127.0.0.1:18765/api/v1/health')
test "$admin_status" = 200
test "$health_status" = 200
test "$anonymous_status" = 401
test "$direct_health" = 200

backup_root="$admin/private/consumer-api-backups"
if test -e "$backup_root"; then
  test -d "$backup_root" && test ! -L "$backup_root"
  test "$(stat -c %a "$backup_root")" = 700
else
  install -d -m 0700 "$backup_root"
fi
stamp="${GITHUB_RUN_ID}-${GITHUB_RUN_ATTEMPT}-${GITHUB_SHA}"
backup_nginx="$backup_root/${stamp}.nginx.conf"
backup_inner="$backup_root/${stamp}.inner-nginx.conf"
backup_code="$backup_root/${stamp}.backend"
install -m 0600 "$outerconf" "$backup_nginx"
install -m 0600 "$innerconf" "$backup_inner"
mkdir -p "$backup_code/app" "$backup_code/route"
if test -d "$backend/app/consumer"; then
  cp -a "$backend/app/consumer" "$backup_code/app/consumer"
fi
if test -f "$backend/route/consumer.php"; then
  install -m 0644 "$backend/route/consumer.php" "$backup_code/route/consumer.php"
fi
# Backup shared app helpers that consumer routes boot-load (restore on failed publish).
mkdir -p "$backup_code/app/shared"
while IFS= read -r -d '' shared; do
  base=$(basename "$shared")
  [[ "$base" == *.php ]] || continue
  if test -f "$backend/app/$base"; then
    install -m 0644 "$backend/app/$base" "$backup_code/app/shared/$base"
  fi
done < <(find "$package_dir/app" -maxdepth 1 -type f -name '*.php' -print0)

# Sync consumer PHP into the live ThinkPHP app (additive; does not replace admin app code).
mkdir -p "$backend/app/consumer"
rm -rf -- "$backend/app/consumer"
cp -a "$package_dir/app/consumer" "$backend/app/consumer"
install -m 0644 "$package_dir/route/consumer.php" "$backend/route/consumer.php"
# Install shared helpers required by consumer.php (same basename under app/).
while IFS= read -r -d '' shared; do
  base=$(basename "$shared")
  install -m 0644 "$shared" "$backend/app/$base"
done < <(find "$package_dir/app" -maxdepth 1 -type f -name '*.php' -print0)
if test -d "$backend/runtime/cache"; then
  find "$backend/runtime/cache" -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +
fi
files_changed=1
switched=1

# Inner admin nginx currently allowlists only /api/v1/*; add /api/app/v1/ before the catch-all 404.
if ! grep -Fq 'location ^~ /api/app/v1/' "$innerconf"; then
  python3 - "$innerconf" "$work/new-inner-nginx.conf" <<'PY'
import pathlib, re, sys
src, dest = map(pathlib.Path, sys.argv[1:])
text = src.read_text(encoding='utf-8')
assert 'location ^~ /api/app/v1/' not in text
m = re.search(r'location ~ \^/api/v1/.*?\{(.*?)\n        \}', text, re.S)
assert m, 'expected existing /api/v1/ fastcgi location'
body = m.group(1)
block = (
    "        location ^~ /api/app/v1/ {"
    + body
    + "\n        }\n"
)
needle = '        location / { return 404; }'
assert text.count(needle) == 1, 'expected catch-all 404 location'
dest.write_text(text.replace(needle, block + needle), encoding='utf-8')
PY
  "$innerbin" -e "$admin_run/nginx-bootstrap.log" -p "$admin_run/" -c "$work/new-inner-nginx.conf" -t
  install -m 0644 "$work/new-inner-nginx.conf" "$innerconf.new"
  mv -f "$innerconf.new" "$innerconf"
  inner_changed=1
  "$innerbin" -e "$admin_run/nginx-bootstrap.log" -p "$admin_run/" -c "$innerconf" -s reload
fi

# Direct private check before touching public nginx.
for i in $(seq 1 20); do
  code=$(http_code 'http://127.0.0.1:18765/api/app/v1/health' || true)
  if test "$code" = 200; then break; fi
  sleep 1
done
body="$work/direct-consumer-health.json"
curl --noproxy '*' --fail --silent --show-error --connect-timeout 5 --max-time 15 \
  -H 'Host: b.aikissgo.com' -o "$body" 'http://127.0.0.1:18765/api/app/v1/health'
python3 - "$body" <<'PY'
import json,sys
data=json.load(open(sys.argv[1],encoding='utf-8'))
assert data.get('data',{}).get('status')=='ok'
assert data.get('data',{}).get('service')=='consumer-api'
PY

# Patch origin nginx only if the consumer location is missing.
if ! grep -Fq 'location ^~ /api/app/v1/ { proxy_pass http://127.0.0.1:18765; }' "$outerconf"; then
  python3 - "$outerconf" "$work/new-nginx.conf" <<'PY'
import pathlib,sys
src,dest=map(pathlib.Path,sys.argv[1:])
text=src.read_text(encoding='utf-8')
needle='location ^~ /api/v1/ { proxy_pass http://127.0.0.1:18765; }'
assert text.count(needle)==1, 'expected exactly one /api/v1/ proxy location'
assert 'location ^~ /api/app/v1/' not in text, 'consumer location unexpectedly present'
insert=needle+'\n      location ^~ /api/app/v1/ { proxy_pass http://127.0.0.1:18765; }'
dest.write_text(text.replace(needle, insert), encoding='utf-8')
PY
  "$outerbin" -p "$outer/" -c "$work/new-nginx.conf" -t
  install -m 0644 "$work/new-nginx.conf" "$outerconf.new"
  mv -f "$outerconf.new" "$outerconf"
  route_changed=1
  "$outerbin" -p "$outer/" -c conf/nginx.conf -s reload
fi

# Public checks through origin 8080.
for i in $(seq 1 20); do
  code=$(http_code 'http://127.0.0.1:8080/api/app/v1/health' || true)
  if test "$code" = 200; then break; fi
  sleep 1
done
public_body="$work/public-consumer-health.json"
curl --noproxy '*' --fail --silent --show-error --connect-timeout 5 --max-time 15 \
  -H 'Host: b.aikissgo.com' -o "$public_body" 'http://127.0.0.1:8080/api/app/v1/health'
python3 - "$public_body" <<'PY'
import json,sys
data=json.load(open(sys.argv[1],encoding='utf-8'))
assert data.get('data',{}).get('status')=='ok'
assert data.get('data',{}).get('service')=='consumer-api'
PY

test "$(http_code 'http://127.0.0.1:8080/admin/')" = "$admin_status"
test "$(http_code 'http://127.0.0.1:8080/api/v1/health')" = "$health_status"
test "$(http_code 'http://127.0.0.1:8080/api/v1/admin/users')" = "$anonymous_status"
# Auth remains disabled by default.
auth_status=$(http_code 'http://127.0.0.1:8080/api/app/v1/auth/me')
test "$auth_status" = 503 -o "$auth_status" = 401

printf 'backup_nginx=%s\n' "$(basename "$backup_nginx")" >> "$GITHUB_OUTPUT"
printf 'backup_inner=%s\n' "$(basename "$backup_inner")" >> "$GITHUB_OUTPUT"
printf 'backup_code=%s\n' "$(basename "$backup_code")" >> "$GITHUB_OUTPUT"
printf 'route_changed=%s\n' "$route_changed" >> "$GITHUB_OUTPUT"
printf 'inner_changed=%s\n' "$inner_changed" >> "$GITHUB_OUTPUT"
printf 'files_changed=%s\n' "$files_changed" >> "$GITHUB_OUTPUT"
echo "Published consumer API routes for $GITHUB_SHA; preserved /admin/ HTTP $admin_status, /api/v1/health HTTP $health_status, anonymous admin API HTTP $anonymous_status; auth remains closed (HTTP $auth_status)."
