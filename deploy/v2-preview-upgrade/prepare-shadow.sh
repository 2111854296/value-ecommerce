#!/usr/bin/env bash
# Prepare a private independent schema. Never switch env, nginx or live application.
set -euo pipefail
umask 077
test "$RUNNER_NAME" = value-ecommerce-linux
test "$(id -u)" != 0
ip -o -4 addr show | python3 -c 'import sys,hashlib; assert any(hashlib.sha256(l.split()[3].split("/")[0].encode()).hexdigest()=="ffaf87b7622c5638e482c1d4d5b9daa34260728f4739584258d6c0bbe4a63c36" for l in sys.stdin if len(l.split())>3)'
base="$HOME/.local/share/value-ecommerce-admin-preview"
outer="$HOME/.local/share/value-ecommerce-nginx"
test -d "$base" && test ! -L "$base" && test -O "$base"
test -f "$base/.value-ecommerce-managed" && test -f "$outer/.value-ecommerce-managed"
test "$(cat "$base/release/REVISION")" = 2f8c532b2d8d82d502b2d9cb8e78329d250c81a8
test ! -L "$outer/.publish.lock"
exec 9>"$outer/.publish.lock"
flock -x -w 30 9
test -O "$base/private/env" && test ! -L "$base/private/env" && test "$(stat -c %a "$base/private/env")" = 600
env_digest=$(sha256sum "$base/private/env" | cut -d' ' -f1)
source "$base/private/env"
test "$VALUE_DB_NAME" = value_ecommerce_preview && test "$VALUE_DB_HOST" = 127.0.0.1 && test "$VALUE_DB_PORT" = 18766
test "$VALUE_DB_USER" = preview_app
export XDG_RUNTIME_DIR="/run/user/$(id -u)" DBUS_SESSION_BUS_ADDRESS="unix:path=/run/user/$(id -u)/bus"
systemctl --user is-active --quiet value-ecommerce-admin-preview.service
bundle=$(realpath "$1")
(cd "$bundle" && sha256sum -c SHA256SUMS >/dev/null)
test "$(cat "$bundle/REVISION")" = "$GITHUB_SHA"
media="$base/media-staging/a59fdfd90060f5ac7112f598eab5850c273efa15/demo-products"
test -d "$media" && test ! -L "$media"
python3 - "$bundle" "$media" <<'PY'
import pathlib,sys,json,hashlib
b,m=map(pathlib.Path,sys.argv[1:])
items=json.loads((b/'fixtures/demo_catalog_v2.json').read_text())['photos']
assert len(items)==10
for a in items:
    f=m/a['file']; assert f.is_file() and not f.is_symlink()
    assert hashlib.sha256(f.read_bytes()).hexdigest()==a['sha256']
print('Origin ten staged photos reverified')
PY
# Password supplied only through process environment; never print or export it to artifacts.
client(){ MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$base/release/mysql/lib" "$base/release/mysql/bin/mysql" --no-defaults --protocol=SOCKET --socket="$base/run/mysql.sock" -uroot --default-character-set=utf8mb4 "$@"; }
dump(){ MYSQL_PWD="$DB_ROOT_PASSWORD" LD_LIBRARY_PATH="$bundle/mysql-lib:$base/release/mysql/lib" "$bundle/mysqldump" --no-defaults --protocol=SOCKET --socket="$base/run/mysql.sock" -uroot --default-character-set=utf8mb4 --single-transaction --quick --skip-lock-tables --skip-comments --skip-dump-date --hex-blob --order-by-primary --skip-extended-insert --set-gtid-purged=OFF "$1"; }
counts(){ client -NB "$1" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE();"; }
test "$(client -NB -e 'SELECT VERSION()' | cut -d. -f1-2)" = 5.7
test "$(counts value_ecommerce_preview)" = "$(printf '48\n301\n89')"
test "$(client -NB value_ecommerce_preview -e "SELECT COUNT(*) FROM products WHERE id BETWEEN 600001 AND 600120")" = 120
# Fixed new schema only; existing candidate is never replaced.
target=value_ecommerce_preview_v2_candidate
test "$(client -NB -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$target'")" = 0
test -x "$bundle/mysqldump"
LD_LIBRARY_PATH="$bundle/mysql-lib:$base/release/mysql/lib" "$bundle/mysqldump" --version
parent="$base/private/v2-upgrade"
if test -e "$parent"; then test -d "$parent" && test ! -L "$parent" && test -O "$parent"; else mkdir -m 700 "$parent"; fi
work=$(mktemp -d "$parent/backup.XXXXXX")
created=0; success=0
cleanup(){
 rc=$?
 trap - EXIT
 if test "${seed_user_created:-0}" = 1; then client -e "DROP USER IF EXISTS ve_v2_candidate_seed@127.0.0.1" >/dev/null 2>&1 || true; fi
 if test "$success" != 1; then
   if test "$created" = 1; then client -e "DROP DATABASE value_ecommerce_preview_v2_candidate" >/dev/null 2>&1 || echo 'Candidate cleanup requires inspection'; fi
   echo 'Shadow preparation failed; live schema and routing not modified; private backup retained'
 fi
 exit "$rc"
}
trap cleanup EXIT
dump value_ecommerce_preview > "$work/v1.sql"
(cd "$work" && sha256sum v1.sql > v1.sha256 && sha256sum -c v1.sha256)
client -e "CREATE DATABASE value_ecommerce_preview_v2_candidate CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
created=1
client "$target" < "$work/v1.sql"
dump "$target" > "$work/restored.sql"
cmp "$work/v1.sql" "$work/restored.sql"
echo 'Actual origin backup restored byte-equivalent into independent schema'
client -NB "$target" -e "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name" > "$work/tables"
snapshot(){
 local t cols pk suffix=$1
 while IFS= read -r t; do
  if [[ "$suffix" == before ]]; then
   client -NB "$target" -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='$t'" > "$work/$t.cols"
   client -NB "$target" -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position) FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='$t' AND constraint_name='PRIMARY'" > "$work/$t.pk"
  fi
  cols=$(cat "$work/$t.cols"); pk=$(cat "$work/$t.pk"); test "$pk" != NULL
  client -NB "$target" -e "SELECT $cols FROM $t ORDER BY $pk" > "$work/$t.$suffix"
  if [[ "$suffix" != before ]]; then cmp "$work/$t.before" "$work/$t.$suffix"; fi
 done < "$work/tables"
}
snapshot before
for f in "$bundle"/migrations/*.sql; do client "$target" < "$f"; done
test "$(counts "$target")" = "$(printf '143\n1407\n279')"
snapshot after
# Root socket is used only for the candidate enrichment; original application credentials unchanged.
# Use a separate temporary loopback account scoped to the candidate, then remove it.
candidate_user=ve_v2_candidate_seed
test "$(client -NB -e "SELECT COUNT(*) FROM mysql.user WHERE User='$candidate_user'")" = 0
pass=$(openssl rand -hex 32)
printf '::add-mask::%s\n' "$pass"
client -e "CREATE USER '$candidate_user'@'127.0.0.1' IDENTIFIED BY '$pass'"
seed_user_created=1
client -e "GRANT SELECT,INSERT,UPDATE ON $target.* TO '$candidate_user'@'127.0.0.1'"
echo 'Temporary seed account scoped to independent candidate'
VALUE_DB_NAME="$target" VALUE_DB_USER="$candidate_user" VALUE_DB_PASSWORD="$pass" VALUE_DB_PORT=18766 PHP_INI_SCAN_DIR= LD_LIBRARY_PATH="$base/release/php-lib" "$base/release/bin/php" -c "$base/run/php.ini" -d display_errors=0 "$bundle/enrich_v2_shadow.php" "$media"
client -e "DROP USER '$candidate_user'@'127.0.0.1'"
seed_user_created=0
test "$(client -NB "$target" -e "SELECT COUNT(*) FROM products WHERE cover_key IS NOT NULL")" = 10
test "$(client -NB "$target" -e "SELECT COUNT(*) FROM product_skus WHERE image_key IS NOT NULL")" = 20
test "$(client -NB "$target" -e "SELECT COUNT(*) FROM product_media")" = 10
# Compare all unchanged original tables against the snapshot; presentation tables alone are permitted.
while IFS= read -r t; do
 case "$t" in merchants|stores|products|product_categories) continue;; esac
 cols=$(cat "$work/$t.cols"); pk=$(cat "$work/$t.pk")
 client -NB "$target" -e "SELECT $cols FROM $t ORDER BY $pk" > "$work/$t.enriched"
 cmp "$work/$t.before" "$work/$t.enriched"
done < "$work/tables"
test "$(counts value_ecommerce_preview)" = "$(printf '48\n301\n89')"
test "$(sha256sum "$base/private/env" | cut -d' ' -f1)" = "$env_digest"
echo "Origin V2 shadow prepared: 143 tables, 1407 columns, 279 FK; 10 product paths, 20 SKU paths, 10 media rows; live schema still V1"
echo 'Private V1 backup retained; candidate is not serving requests; no live DB cutover'
success=1
