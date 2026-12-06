#!/usr/bin/env bash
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
test -f "$package_dir/release/REVISION"
test "$(cat "$package_dir/release/REVISION")" = "$GITHUB_SHA"
(cd "$package_dir" && sha256sum --check publish-homepage.sh.sha256)
(cd "$package_dir/release" && sha256sum --check SHA256SUMS)
python3 - "$package_dir/release" "$GITHUB_SHA" <<'PY'
import pathlib, re, sys
root = pathlib.Path(sys.argv[1])
revision = sys.argv[2]
prefix = f"/consumer-app/releases/{revision}/"
html = (root / "index.html").read_text(encoding="utf-8")
assert "价值电商" in html
refs = re.findall(r'(?:src|href)="([^"]+)"', html)
assets = [ref for ref in refs if ref.endswith((".js", ".css"))]
assert assets and all(ref.startswith(prefix) for ref in assets)
for ref in assets:
    path = root / ref[len(prefix):].split("?", 1)[0]
    assert path.is_file() and not path.is_symlink()
assert list((root / "static/icons").glob("*.svg"))
assert not any(path.is_symlink() for path in root.rglob("*"))
PY

base="$HOME/.local/share/value-ecommerce-nginx"
site="$base/site"
unit="$HOME/.config/systemd/user/value-ecommerce-nginx.service"
service=value-ecommerce-nginx.service
test -d "$base" && test ! -L "$base"
test -f "$base/.value-ecommerce-managed" && test ! -L "$base/.value-ecommerce-managed"
test -d "$site" && test ! -L "$site"
test -f "$base/conf/nginx.conf" && test ! -L "$base/conf/nginx.conf"
test -f "$unit" && test ! -L "$unit"
test "$(stat -c %u "$base")" = "$(id -u)"
test "$(stat -c %u "$site")" = "$(id -u)"
test "$(stat -c %u "$unit")" = "$(id -u)"
test $(( 8#$(stat -c %a "$base") & 8#022 )) -eq 0
test $(( 8#$(stat -c %a "$site") & 8#022 )) -eq 0
test $(( 8#$(stat -c %a "$unit") & 8#022 )) -eq 0
grep -Fxq '# value-ecommerce managed service' "$unit"
grep -Fq 'listen 8080;' "$base/conf/nginx.conf"
grep -Fq 'location = /admin/ { proxy_pass http://127.0.0.1:18765; }' "$base/conf/nginx.conf"
grep -Fq 'location ^~ /api/v1/ { proxy_pass http://127.0.0.1:18765; }' "$base/conf/nginx.conf"

export XDG_RUNTIME_DIR="/run/user/$(id -u)"
test -d "$XDG_RUNTIME_DIR" && test -O "$XDG_RUNTIME_DIR"
test -S "$XDG_RUNTIME_DIR/bus"
export DBUS_SESSION_BUS_ADDRESS="unix:path=$XDG_RUNTIME_DIR/bus"
systemctl --user is-active --quiet "$service"
test -n "$(ss -H -ltn 'sport = :8080')"

lock="$base/.publish.lock"
test ! -L "$lock"
if test -e "$lock"; then
  test -f "$lock"
  test "$(stat -c %u "$lock")" = "$(id -u)"
  test $(( 8#$(stat -c %a "$lock") & 8#022 )) -eq 0
fi
exec 9>"$lock"
flock -x -w 60 9

work=$(mktemp -d "$RUNNER_TEMP/consumer-app-homepage-deploy.XXXXXX")
stage=""
switched=0
backup=""
old_index_sha=""
new_index_sha=""
cleanup() {
  rc=$?
  trap - EXIT
  if test "$rc" -ne 0 && test "$switched" -eq 1; then
    current="$work/current-index.html"
    if curl --noproxy '*' --fail --silent --show-error --connect-timeout 5 --max-time 15 -H 'Host: b.aikissgo.com' http://127.0.0.1:8080/ -o "$current" \
      && test "$(sha256sum "$current" | cut -d' ' -f1)" = "$new_index_sha" \
      && test -f "$backup" \
      && test "$(sha256sum "$backup" | cut -d' ' -f1)" = "$old_index_sha"; then
      install -m 0644 "$backup" "$site/.index.rollback-$GITHUB_RUN_ID.tmp"
      mv -f "$site/.index.rollback-$GITHUB_RUN_ID.tmp" "$site/index.html"
      if curl --noproxy '*' --fail --silent --show-error --connect-timeout 5 --max-time 15 -H 'Host: b.aikissgo.com' http://127.0.0.1:8080/ -o "$current" \
        && test "$(sha256sum "$current" | cut -d' ' -f1)" = "$old_index_sha"; then
        echo 'Automatic rollback restored and verified the previous homepage.'
      else
        echo 'Automatic rollback was attempted; restored homepage verification failed.'
      fi
    else
      echo 'Automatic rollback skipped because the root page changed or the saved previous page could not be verified.'
    fi
  fi
  if test -n "$stage" && test -d "$stage" && [[ "$stage" == "$site/consumer-app/releases/"* ]]; then rm -rf -- "$stage"; fi
  rm -rf -- "$work"
  exit "$rc"
}
trap cleanup EXIT

root_index="$site/index.html"
test -f "$root_index" && test ! -L "$root_index"
before_root="$work/before-root.html"
root_status=$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 -H 'Host: b.aikissgo.com' -o "$before_root" -w '%{http_code}' http://127.0.0.1:8080/)
test "$root_status" = 200
cmp -s "$root_index" "$before_root"
old_index_sha=$(sha256sum "$root_index" | cut -d' ' -f1)

# Keep the established project routes healthy before changing only the root index.
admin_status=$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 -H 'Host: b.aikissgo.com' -o /dev/null -w '%{http_code}' http://127.0.0.1:8080/admin/)
health_status=$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 -H 'Host: b.aikissgo.com' -o /dev/null -w '%{http_code}' http://127.0.0.1:8080/api/v1/health)
anonymous_status=$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 -o /dev/null -w '%{http_code}' -H 'Host: b.aikissgo.com' http://127.0.0.1:8080/api/v1/admin/users)
test "$admin_status" = 200
test "$health_status" = 200
test "$anonymous_status" = 401

backup_dir="$base/private-homepage-backups"
if test -e "$backup_dir"; then
  test -d "$backup_dir" && test ! -L "$backup_dir"
  test "$(stat -c %a "$backup_dir")" = 700
  test "$(stat -c %u "$backup_dir")" = "$(id -u)"
else
  install -d -m 0700 "$backup_dir"
fi
backup="$backup_dir/${GITHUB_RUN_ID}-${GITHUB_RUN_ATTEMPT}-${GITHUB_SHA}.html"
if test -e "$backup"; then
  test -f "$backup" && test ! -L "$backup"
  test "$(sha256sum "$backup" | cut -d' ' -f1)" = "$old_index_sha"
else
  install -m 0600 "$root_index" "$backup"
fi

release_root="$site/consumer-app"
release_parent="$release_root/releases"
for d in "$release_root" "$release_parent"; do
  if test -e "$d"; then test -d "$d" && test ! -L "$d"; else install -d -m 0755 "$d"; fi
  test "$(stat -c %u "$d")" = "$(id -u)"
  test $(( 8#$(stat -c %a "$d") & 8#022 )) -eq 0
done
release_dir="$release_parent/$GITHUB_SHA"
if test -e "$release_dir"; then
  test -d "$release_dir" && test ! -L "$release_dir"
  test "$(cat "$release_dir/REVISION")" = "$GITHUB_SHA"
  (cd "$release_dir" && sha256sum --check SHA256SUMS)
else
  stage=$(mktemp -d "$release_parent/.$GITHUB_SHA.stage.XXXXXX")
  cp -a "$package_dir/release/." "$stage/"
  (cd "$stage" && sha256sum --check SHA256SUMS)
  mv -T "$stage" "$release_dir"
  stage=""
fi

new_index_sha=$(sha256sum "$release_dir/index.html" | cut -d' ' -f1)
install -m 0644 "$release_dir/index.html" "$site/.index-$GITHUB_RUN_ID.new"
switched=1
mv -f "$site/.index-$GITHUB_RUN_ID.new" "$root_index"

after_root="$work/after-root.html"
after_status=$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 -H 'Host: b.aikissgo.com' -o "$after_root" -w '%{http_code}' http://127.0.0.1:8080/)
test "$after_status" = 200
cmp -s "$release_dir/index.html" "$after_root"
test "$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 -o /dev/null -w '%{http_code}' -H 'Host: b.aikissgo.com' http://127.0.0.1:8080/admin/)" = "$admin_status"
test "$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 -o /dev/null -w '%{http_code}' -H 'Host: b.aikissgo.com' http://127.0.0.1:8080/api/v1/health)" = "$health_status"
test "$(curl --noproxy '*' --silent --show-error --connect-timeout 5 --max-time 15 -o /dev/null -w '%{http_code}' -H 'Host: b.aikissgo.com' http://127.0.0.1:8080/api/v1/admin/users)" = "$anonymous_status"

python3 - "$release_dir" "$GITHUB_SHA" <<'PY'
import pathlib, re, subprocess, sys, tempfile
root = pathlib.Path(sys.argv[1])
revision = sys.argv[2]
prefix = f"/consumer-app/releases/{revision}/"
html = (root / "index.html").read_text(encoding="utf-8")
refs = re.findall(r'(?:src|href)="([^"]+)"', html)
assets = [ref for ref in refs if ref.endswith((".js", ".css"))]
assert assets
for ref in assets:
    relative = ref[len(prefix):].split("?", 1)[0]
    assert ref.startswith(prefix)
    assert (root / relative).is_file()
    with tempfile.TemporaryDirectory() as temp:
        body = pathlib.Path(temp) / "asset"
        result = subprocess.run([
            "curl", "--noproxy", "*", "--fail", "--silent", "--show-error",
            "--connect-timeout", "5", "--max-time", "15", "-H", "Host: b.aikissgo.com",
            "-o", str(body), "-w", "%{http_code}|%{content_type}",
            "http://127.0.0.1:8080" + ref.split("?", 1)[0],
        ], check=True, text=True, capture_output=True)
        status, mime = result.stdout.split("|", 1)
        assert status == "200", (ref, status)
        if ref.endswith(".js"):
            assert "javascript" in mime.lower(), (ref, mime)
        if ref.endswith(".css"):
            assert "text/css" in mime.lower(), (ref, mime)
icon = "/consumer-app/releases/" + revision + "/static/icons/home.svg"
with tempfile.TemporaryDirectory() as temp:
    body = pathlib.Path(temp) / "icon.svg"
    result = subprocess.run([
        "curl", "--noproxy", "*", "--fail", "--silent", "--show-error",
        "--connect-timeout", "5", "--max-time", "15", "-H", "Host: b.aikissgo.com",
        "-o", str(body), "-w", "%{http_code}", "http://127.0.0.1:8080" + icon,
    ], check=True, text=True, capture_output=True)
    assert result.stdout == "200" and "<svg" in body.read_text(encoding="utf-8")
print(f"Origin homepage and {len(assets)} JS/CSS assets plus SVG icon passed HTTP checks")
PY

printf 'old_index_sha=%s\n' "$old_index_sha" >> "$GITHUB_OUTPUT"
printf 'new_index_sha=%s\n' "$new_index_sha" >> "$GITHUB_OUTPUT"
printf 'backup_name=%s\n' "$(basename "$backup")" >> "$GITHUB_OUTPUT"
echo "Published root homepage revision $GITHUB_SHA; preserved /admin/ HTTP $admin_status, API health HTTP $health_status, anonymous admin API HTTP $anonymous_status."
