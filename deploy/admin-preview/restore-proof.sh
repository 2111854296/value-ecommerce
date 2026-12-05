#!/usr/bin/env bash
# Sourced only by the isolated hosted acceptance script after synthetic fixture creation.
test "${RUNNER_ENVIRONMENT:-}" = github-hosted
test "${VALUE_DB_NAME:-}" = value_ecommerce_ci
test "${VALUE_DB_HOST:-}" = 127.0.0.1
test "${VALUE_DB_USER:-}" = ci_app
test -n "${DB_CONTAINER:-}"
test "$(docker inspect -f '{{.Config.Image}}' "$DB_CONTAINER")" = mysql:5.7.44
umask 077
backup="$work/restore-proof"
mkdir "$backup"
source_db=value_ecommerce_ci
restore_db=value_ecommerce_restore_ci
dbroot(){ docker exec -i "$DB_CONTAINER" mysql -uroot --batch --skip-column-names "$@"; }
snapshot(){ docker exec "$DB_CONTAINER" mysqldump -uroot --single-transaction --quick --skip-lock-tables --skip-comments --skip-dump-date --hex-blob --order-by-primary --skip-extended-insert --set-gtid-purged=OFF "$1"; }
schema_count(){ dbroot -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$1' AND table_type='BASE TABLE'; SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema='$1';"; }
expected=$(printf '48\n89')
test "$(schema_count "$source_db")" = "$expected"
test "$(dbroot -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$restore_db'")" = 0
export VALUE_RESTORE_OLD_TOKEN="$(openssl rand -hex 32)"
old_hash=$(printf '%s' "$VALUE_RESTORE_OLD_TOKEN" | sha256sum | cut -d' ' -f1)
dbroot "$source_db" <<SQL
INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at)
VALUES ('$old_hash',101,'admin',NULL,UTC_TIMESTAMP()+INTERVAL 1 HOUR);
SQL
snapshot "$source_db" > "$backup/source.sql"
(cd "$backup" && sha256sum source.sql > source.sha256 && sha256sum -c source.sha256 >/dev/null)
cp "$backup/source.sql" "$backup/tampered.sql"
printf '\n-- tampered\n' >> "$backup/tampered.sql"
if (cd "$backup" && sed 's/  source.sql$/  tampered.sql/' source.sha256 | sha256sum -c - >/dev/null 2>&1); then
  echo 'Tampered backup incorrectly accepted' >&2; return 1
fi
echo 'Backup digest verified; tampered copy rejected'
dbroot -e "CREATE DATABASE $restore_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
dbroot "$restore_db" < "$backup/source.sql"
test "$(schema_count "$restore_db")" = "$expected"
snapshot "$restore_db" > "$backup/restored.sql"
# No source/target DB names in this single-schema dump; rows are primary-key ordered.
cmp -s "$backup/source.sql" "$backup/restored.sql" || { echo 'Restored schema or data differs from snapshot' >&2; return 1; }
echo 'Restored MySQL snapshot byte-equivalent: 48 tables, 89 foreign keys'
test "$(dbroot "$restore_db" -e "SELECT COUNT(*) FROM auth_sessions WHERE token_hash='$old_hash' AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()")" = 1
dbroot "$restore_db" -e 'UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE revoked_at IS NULL;'
test "$(dbroot "$restore_db" -e 'SELECT COUNT(*) FROM auth_sessions WHERE revoked_at IS NULL')" = 0
test "$(dbroot "$source_db" -e "SELECT COUNT(*) FROM auth_sessions WHERE token_hash='$old_hash' AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()")" = 1
snapshot "$source_db" > "$backup/source-after.sql"
cmp -s "$backup/source.sql" "$backup/source-after.sql" || { echo 'Source snapshot changed during restore' >&2; return 1; }
echo 'Restored sessions revoked; source session and all source schema/data unchanged'
export VALUE_DB_NAME="$restore_db" VALUE_DB_USER=ci_restore_app VALUE_DB_PASSWORD="$(openssl rand -hex 24)"
dbroot <<SQL
CREATE USER 'ci_restore_app'@'%' IDENTIFIED BY '$VALUE_DB_PASSWORD';
GRANT SELECT,INSERT,UPDATE ON $restore_db.* TO 'ci_restore_app'@'%';
SQL
php -r '$pdo=new PDO("mysql:host=".getenv("VALUE_DB_HOST").";port=".getenv("VALUE_DB_PORT").";dbname=".getenv("VALUE_DB_NAME"),getenv("VALUE_DB_USER"),getenv("VALUE_DB_PASSWORD"),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if($pdo->query("SELECT DATABASE()")->fetchColumn()!=="value_ecommerce_restore_ci")exit(1);try{$pdo->query("SELECT COUNT(*) FROM value_ecommerce_ci.users");exit(2);}catch(PDOException $e){if(!in_array($e->errorInfo[1]??0,[1044,1142],true))throw $e;}echo "Restored application database scope verified; source read denied\n";'
rm -f "$backup"/{source.sql,source.sha256,tampered.sql,restored.sql,source-after.sql}
echo 'Synthetic snapshot removed; isolated application will use restored database'
