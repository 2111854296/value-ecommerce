#!/usr/bin/env bash
set -euo pipefail
: "${DB_CONTAINER:?CI container required}"
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci "$@"; }
db < services/backend/database/migrations/015_reconciliation_drafts.sql
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='value_ecommerce_ci'")" = 48
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema='value_ecommerce_ci'")" = 89
before=$(db -e "SELECT * FROM orders ORDER BY id; SELECT * FROM inventory ORDER BY merchant_id,store_id,sku_id; SELECT * FROM contribution_accounts ORDER BY id; SELECT * FROM voucher_accounts ORDER BY id")
db -e "INSERT INTO reconciliation_drafts(merchant_id,order_id,actor_user_id,request_key,evidence_hash,order_amount_snapshot,reported_amount) SELECT merchant_id,id,1,'ci-recon',REPEAT('a',64),total_amount,0.00 FROM orders WHERE merchant_id=1 ORDER BY id LIMIT 1"
test "$(db -e "SELECT COUNT(*) FROM reconciliation_drafts WHERE state='draft'")" = 1
order=$(db -e "SELECT order_id FROM reconciliation_drafts WHERE request_key='ci-recon'")
reject() { local result; if result=$(db -e "$1" 2>&1); then echo 'Invalid reconciliation accepted'; exit 1; fi; grep -q "ERROR $2" <<< "$result"; }
reject "INSERT INTO reconciliation_drafts(merchant_id,order_id,actor_user_id,request_key,evidence_hash,order_amount_snapshot,reported_amount) VALUES (2,$order,1,'cross',REPEAT('a',64),0,0)" 1452
reject "INSERT INTO reconciliation_drafts(merchant_id,order_id,actor_user_id,request_key,evidence_hash,order_amount_snapshot,reported_amount) VALUES (1,$order,999999,'actor',REPEAT('a',64),0,0)" 1452
reject "INSERT INTO reconciliation_drafts(merchant_id,order_id,actor_user_id,request_key,evidence_hash,order_amount_snapshot,reported_amount) VALUES (1,$order,1,'ci-recon',REPEAT('a',64),0,0)" 1062
db -e "START TRANSACTION; INSERT INTO reconciliation_drafts(merchant_id,order_id,actor_user_id,request_key,evidence_hash,order_amount_snapshot,reported_amount) VALUES (1,$order,1,'rollback',REPEAT('b',64),0,0); ROLLBACK;"
test "$(db -e "SELECT COUNT(*) FROM reconciliation_drafts")" = 1
after=$(db -e "SELECT * FROM orders ORDER BY id; SELECT * FROM inventory ORDER BY merchant_id,store_id,sku_id; SELECT * FROM contribution_accounts ORDER BY id; SELECT * FROM voucher_accounts ORDER BY id")
test "$before" = "$after"
echo 'Reconciliation draft migration: 48 tables, 89 foreign keys; invalid references, unique key, rollback and unchanged orders/inventory/accounts passed'
