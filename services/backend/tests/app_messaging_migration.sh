#!/usr/bin/env bash
set -euo pipefail
test "${RUNNER_ENVIRONMENT:-}" = github-hosted
: "${DB_CONTAINER:?}"
test "$(docker inspect -f '{{.Config.Image}}' "$DB_CONTAINER")" = mysql:5.7.44
db(){ docker exec -i "$DB_CONTAINER" mysql -uroot -N -B --default-character-set=utf8mb4 value_ecommerce_ci "$@"; }
test "$(db -e 'SELECT VERSION()' | cut -d. -f1-2)" = 5.7
counts(){ db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE(); SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE();"; }
test "$(counts)" = "$(printf '143\n1407\n279')"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mapfile -t legacy < <(db -e 'SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name')
dump_legacy(){ docker exec "$DB_CONTAINER" mysqldump -uroot --single-transaction --skip-lock-tables --skip-comments --skip-dump-date --hex-blob --order-by-primary --set-gtid-purged=OFF value_ecommerce_ci "${legacy[@]}"; }
dump_legacy > "$tmp/before"
db < services/backend/database/upgrade-candidates/029_app_messaging.sql
test "$(counts)" = "$(printf '149\n1436\n288')"
dump_legacy > "$tmp/after"
cmp "$tmp/before" "$tmp/after"
db <<'SQL'
INSERT INTO users(id,public_id) VALUES(990001,'msg-ci-user-a'),(990002,'msg-ci-user-b'),(990003,'msg-ci-user-c');
INSERT INTO app_notifications(id,public_id,publisher_user_id,publish_key,title,body_text) VALUES(1,'notice-a',990001,'publish-a','CI notice','CI body');
INSERT INTO app_notification_inbox(user_id,notification_id) VALUES(990001,1),(990002,1);
INSERT INTO app_private_conversations(id,public_id,creator_user_id) VALUES(1,'conversation-a',990001),(2,'conversation-b',990003);
INSERT INTO app_private_members(conversation_id,user_id) VALUES(1,990001),(1,990002),(2,990003);
INSERT INTO app_private_messages(id,public_id,conversation_id,sender_user_id,request_key,body_text) VALUES(1,'message-a',1,990001,'send-a','CI body'),(2,'message-b',2,990003,'send-a','other conversation');
INSERT INTO app_private_message_receipts(conversation_id,message_id,user_id) VALUES(1,1,990002);
UPDATE app_notification_inbox SET read_at=UTC_TIMESTAMP() WHERE user_id=990001 AND notification_id=1 AND read_at IS NULL;
SQL
reject(){ local result; if result=$(db -e "$1" 2>&1); then echo 'Invalid messaging write accepted' >&2; exit 1; fi; grep -q "ERROR $2" <<< "$result"; }
reject "INSERT INTO app_notification_inbox(user_id,notification_id) VALUES(990001,1)" 1062
reject "INSERT INTO app_notification_inbox(user_id,notification_id) VALUES(990003,999999)" 1452
reject "INSERT INTO app_notification_inbox(user_id,notification_id) VALUES(999999,1)" 1452
reject "INSERT INTO app_notifications(public_id,publisher_user_id,publish_key,title,body_text) VALUES('notice-b',990001,'publish-a','CI','CI')" 1062
reject "INSERT INTO app_private_members(conversation_id,user_id) VALUES(1,990001)" 1062
reject "INSERT INTO app_private_members(conversation_id,user_id) VALUES(1,999999)" 1452
reject "INSERT INTO app_private_messages(public_id,conversation_id,sender_user_id,request_key,body_text) VALUES('bad',1,990003,'bad','CI')" 1452
reject "INSERT INTO app_private_messages(public_id,conversation_id,sender_user_id,request_key,body_text) VALUES('duplicate',1,990001,'send-a','CI')" 1062
reject "INSERT INTO app_private_message_receipts(conversation_id,message_id,user_id) VALUES(1,2,990001)" 1452
reject "INSERT INTO app_private_message_receipts(conversation_id,message_id,user_id) VALUES(1,1,990003)" 1452
reject "INSERT INTO app_private_message_receipts(conversation_id,message_id,user_id) VALUES(1,1,990002)" 1062
test "$(db -e 'SELECT COUNT(*) FROM app_notification_inbox WHERE user_id=990002 AND read_at IS NULL')" = 1
test "$(db -e 'SELECT COUNT(*) FROM app_notification_inbox WHERE user_id=990001 AND read_at IS NOT NULL')" = 1
test "$(db -e 'SELECT COUNT(*) FROM app_private_messages m JOIN app_private_members p ON p.conversation_id=m.conversation_id WHERE p.user_id=990002')" = 1
test "$(db -e 'SELECT COUNT(*) FROM app_private_message_receipts WHERE user_id=990002')" = 1
db -e "START TRANSACTION; INSERT INTO app_private_messages(public_id,conversation_id,sender_user_id,request_key,body_text) VALUES('rollback',1,990001,'rollback','CI'); ROLLBACK;"
test "$(db -e "SELECT COUNT(*) FROM app_private_messages WHERE public_id='rollback'")" = 0
echo 'A-MSG-01: 6 additive tables, 29 columns, 9 foreign keys; 143 legacy tables unchanged before synthetic writes; 11 invalid writes rejected; read scope and rollback passed'
