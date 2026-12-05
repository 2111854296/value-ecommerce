#!/usr/bin/env bash
set -euo pipefail
test "${RUNNER_ENVIRONMENT:-}" = github-hosted
: "${DB_CONTAINER:?}" "${VALUE_DB_PORT:?}"
test "$(docker inspect -f '{{.Config.Image}}' "$DB_CONTAINER")" = mysql:5.7.44
umask 077
work=$(mktemp -d)
pid=''
cleanup(){ if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; fi; rm -rf "$work"; }
trap cleanup EXIT
dbroot(){ docker exec -i "$DB_CONTAINER" mysql -uroot -N -B --default-character-set=utf8mb4 "$@"; }
db(){ dbroot value_ecommerce_ci "$@"; }
dump(){ docker exec "$DB_CONTAINER" mysqldump -uroot --single-transaction --quick --skip-lock-tables --skip-comments --skip-dump-date --hex-blob --order-by-primary --skip-extended-insert --set-gtid-purged=OFF "$1"; }
counts(){ dbroot "$1" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE();"; }
for file in services/backend/database/migrations/*.sql; do db < "$file"; done
pass=$(openssl rand -hex 32); admin_pass=$(openssl rand -hex 32); restore_pass=$(openssl rand -hex 32)
printf '::add-mask::%s\n' "$pass" "$admin_pass" "$restore_pass"
printf '%s' "$admin_pass" > "$work/admin-password"
admin_hash=$(php -r 'echo password_hash($argv[1],PASSWORD_BCRYPT);' "$admin_pass")
db <<SQL
CREATE USER 'preview_app'@'%' IDENTIFIED BY '$pass';
GRANT SELECT,INSERT,UPDATE ON value_ecommerce_ci.* TO 'preview_app'@'%';
INSERT INTO users(id,public_id) VALUES(1,'preview-admin');
INSERT INTO roles(id,code,scope) VALUES(1,'platform-admin','platform');
INSERT INTO user_roles(user_id,role_id) VALUES(1,1);
INSERT INTO auth_credentials(user_id,login_name,password_hash) VALUES(1,'admin','$admin_hash');
SQL
export VALUE_DB_HOST=127.0.0.1 VALUE_DB_NAME=value_ecommerce_ci VALUE_DB_USER=preview_app VALUE_DB_PASSWORD="$pass"
php deploy/admin-demo-data/seed.php --ci | tee "$work/seed.log"
grep -Fx 'total_rows=4755; tables=40' "$work/seed.log"
php deploy/admin-demo-data/seed.php --ci | grep -F 'Existing fixture verified; no rows inserted'
test "$(counts value_ecommerce_ci)" = "$(printf '48\n301\n89')"
db -e "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name" > "$work/tables"
snapshot(){
 local table cols pk suffix=$1 schema=$2
 while IFS= read -r table; do
   if [[ "$suffix" == before ]]; then
     dbroot "$schema" -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='$table'" > "$work/$table.cols"
     dbroot "$schema" -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='$table' AND constraint_name='PRIMARY'" > "$work/$table.pk"
   fi
   cols=$(cat "$work/$table.cols"); pk=$(cat "$work/$table.pk"); test "$pk" != NULL
   dbroot "$schema" -e "SELECT $cols FROM $table ORDER BY $pk" > "$work/$table.$suffix"
   if [[ "$suffix" != before ]]; then cmp -s "$work/$table.before" "$work/$table.$suffix" || { echo "Legacy data changed: $table" >&2; return 1; }; fi
 done < "$work/tables"
}
snapshot before value_ecommerce_ci
for target in value_ecommerce_v1_restore_ci value_ecommerce_v2_restore_ci; do
 test "$(dbroot -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$target'")" = 0
 dbroot -e "CREATE DATABASE $target CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
done
dump value_ecommerce_ci > "$work/v1.sql"
(cd "$work" && sha256sum v1.sql > v1.sha256 && sha256sum -c v1.sha256)
cp "$work/v1.sql" "$work/tampered.sql"; printf '\n-- tampered\n' >> "$work/tampered.sql"
if (cd "$work" && sed 's/  v1.sql$/  tampered.sql/' v1.sha256 | sha256sum -c - >/dev/null 2>&1); then exit 1; fi
dbroot value_ecommerce_v1_restore_ci < "$work/v1.sql"
dump value_ecommerce_v1_restore_ci > "$work/v1-restore.sql"
cmp "$work/v1.sql" "$work/v1-restore.sql"
test "$(counts value_ecommerce_v1_restore_ci)" = "$(printf '48\n301\n89')"
echo 'V1 backup restored exactly; tampered digest rejected'
bash services/backend/tests/apply_v2_candidates.sh
snapshot upgraded value_ecommerce_ci
test "$(db -e 'SELECT COUNT(*) FROM orders WHERE payment_status IS NOT NULL OR amount_due IS NOT NULL OR currency_code IS NOT NULL')" = 0
test "$(db -e 'SELECT COUNT(*) FROM users')" = 241
test "$(db -e 'SELECT COUNT(*) FROM auth_credentials')" = 1
test "$(db -e 'SELECT COUNT(*) FROM inventory')" = 480
test "$(db -e 'SELECT COUNT(*) FROM orders')" = 360
dump value_ecommerce_ci > "$work/v2.sql"
(cd "$work" && sha256sum v2.sql > v2.sha256 && sha256sum -c v2.sha256)
dbroot value_ecommerce_v2_restore_ci < "$work/v2.sql"
dump value_ecommerce_v2_restore_ci > "$work/v2-restore.sql"
cmp "$work/v2.sql" "$work/v2-restore.sql"
test "$(counts value_ecommerce_v2_restore_ci)" = "$(printf '143\n1407\n279')"
snapshot restored value_ecommerce_v2_restore_ci
echo 'V2 upgrade and restore: all 4755 synthetic rows and original administrator preserved across 48 legacy tables; 143-table dump byte-equivalent'
dbroot -e "CREATE USER 'v2_restore_app'@'%' IDENTIFIED BY '$restore_pass'; GRANT SELECT,INSERT,UPDATE ON value_ecommerce_v2_restore_ci.* TO 'v2_restore_app'@'%';"
VALUE_DB_USER=v2_restore_app VALUE_DB_PASSWORD="$restore_pass" VALUE_DB_NAME=value_ecommerce_v2_restore_ci php -r '$p=new PDO("mysql:host=127.0.0.1;port=".getenv("VALUE_DB_PORT").";dbname=".getenv("VALUE_DB_NAME"),getenv("VALUE_DB_USER"),getenv("VALUE_DB_PASSWORD"),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);try{$p->query("SELECT COUNT(*) FROM value_ecommerce_ci.users");exit(1);}catch(PDOException $e){if(!in_array($e->errorInfo[1]??0,[1044,1142],true))throw $e;}echo "Restored API account source access denied\n";'
(cd services/backend/src && export VALUE_DB_NAME=value_ecommerce_v2_restore_ci VALUE_DB_USER=v2_restore_app VALUE_DB_PASSWORD="$restore_pass" && exec php -S 127.0.0.1:8080 -t public ../tests/router.php) >"$work/api.log" 2>&1 &
pid=$!
for i in $(seq 1 20); do if curl -fsS http://127.0.0.1:8080/api/v1/health >/dev/null 2>&1; then break; fi; sleep 1; done
curl -fsS http://127.0.0.1:8080/api/v1/health >/dev/null
python3 deploy/admin-demo-data/verify.py "$work/admin-password"
kill "$pid"; wait "$pid" || true; pid=''
dump value_ecommerce_ci > "$work/source-after-api.sql"
cmp "$work/v2.sql" "$work/source-after-api.sql"
echo 'Restored API login, 30 lists and details passed; source snapshot unchanged'
# Presentation data enrichment happens AFTER preservation/restore proof, in source CI schema only.
: "${VALUE_DEMO_PHOTO_DIR:?}"
python3 services/backend/tests/fetch_demo_photos.py "$VALUE_DEMO_PHOTO_DIR"
php services/backend/tests/enrich_v2_demo.php "$VALUE_DEMO_PHOTO_DIR"
# Only whitelisted presentation changes and new categories/media; compare all other old projections.
while IFS= read -r table; do
 case "$table" in merchants|stores|products|product_categories) continue;; esac
 cols=$(cat "$work/$table.cols"); pk=$(cat "$work/$table.pk")
 db -e "SELECT $cols FROM $table ORDER BY $pk" > "$work/$table.enriched"
 cmp "$work/$table.before" "$work/$table.enriched"
done < "$work/tables"
echo 'Demo enrichment preserved all other legacy table projections, including orders, balances, stock and credentials'
