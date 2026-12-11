#!/usr/bin/env bash
set -euo pipefail
test "$RUNNER_ENVIRONMENT" = github-hosted
test "$VALUE_CI_USE_V2" = 1
: "${DB_CONTAINER:?}"
test "$(docker inspect -f '{{.Config.Image}}' "$DB_CONTAINER")" = mysql:5.7.44
dbroot(){ docker exec -i "$DB_CONTAINER" mysql -uroot -N -B --default-character-set=utf8mb4 "$@"; }
source_db=value_ecommerce_ci
restore_db=value_ecommerce_msg_restore_ci
test "$(dbroot -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='$restore_db'")" = 0
test "$(dbroot "$source_db" -e 'SELECT VERSION()' | cut -d. -f1-2)" = 5.7
work=$(mktemp -d)
chmod 700 "$work"
trap 'rm -rf "$work"' EXIT
dump(){ docker exec "$DB_CONTAINER" mysqldump -uroot --single-transaction --quick --skip-lock-tables --skip-comments --skip-dump-date --hex-blob --order-by-primary --skip-extended-insert --set-gtid-purged=OFF "$1"; }
counts(){ dbroot "$1" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE();"; }
# Full synthetic V2 candidate database, after all previous API regressions and committed concurrency fixtures.
counts "$source_db" > "$work/source.counts"
test "$(dbroot "$source_db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('app_notifications','app_notification_inbox','app_private_conversations','app_private_members','app_private_messages','app_private_message_receipts')")" = 6
dump "$source_db" > "$work/source.sql"
(cd "$work" && sha256sum source.sql > source.sha256 && sha256sum -c source.sha256 >/dev/null)
dbroot -e "CREATE DATABASE $restore_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
dbroot "$restore_db" < "$work/source.sql"
dump "$restore_db" > "$work/restored.sql"
cmp "$work/source.sql" "$work/restored.sql"
counts "$restore_db" > "$work/restore.counts"
cmp "$work/source.counts" "$work/restore.counts"
for schema in "$source_db" "$restore_db"; do
  test "$(dbroot "$schema" -e 'SELECT COUNT(*) FROM app_private_messages')" = 1
  test "$(dbroot "$schema" -e 'SELECT COUNT(*) FROM app_notifications')" = 1
  test "$(dbroot "$schema" -e 'SELECT COUNT(*) FROM app_notification_inbox')" = 1
  test "$(dbroot "$schema" -e 'SELECT COUNT(*) FROM app_private_message_receipts')" = 1
  test "$(dbroot "$schema" -e 'SELECT COUNT(*) FROM app_private_members')" = 2
done
dump "$source_db" > "$work/source-after.sql"
cmp "$work/source.sql" "$work/source-after.sql"
printf 'A-MSG-03 combined V2 candidate backup/restore passed: tables/columns/foreign keys=%s; complete source and restore dumps byte-identical; source unchanged\n' "$(paste -sd/ "$work/source.counts")"
