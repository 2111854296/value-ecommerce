#!/usr/bin/env bash
set -euo pipefail
: "${DB_CONTAINER:?CI container ID required}"
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci "$@"; }
db < services/backend/database/migrations/013_supply_chain_drafts.sql
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='value_ecommerce_ci'")" = 46
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema='value_ecommerce_ci'")" = 85
before=$(db -e "SELECT * FROM inventory ORDER BY merchant_id,store_id,sku_id; SELECT * FROM orders ORDER BY id; SELECT * FROM product_skus ORDER BY id")
db <<'SQL'
INSERT INTO supply_suppliers(id,merchant_id,actor_user_id,supplier_key,name) VALUES (1,1,1,'ci-supplier','Synthetic A'),(2,2,2,'ci-supplier','Synthetic B'),(3,1,1,'ci-second','Synthetic C');
INSERT INTO supply_sku_mappings(merchant_id,supplier_id,sku_id,actor_user_id,external_sku_key) VALUES (1,1,1,1,'external-1'),(2,2,2,2,'external-1'),(1,3,1,1,'external-1');
INSERT INTO supply_sync_drafts(merchant_id,supplier_id,actor_user_id,request_key,input_hash) VALUES (1,1,1,'request-1',REPEAT('a',64)),(2,2,2,'request-1',REPEAT('b',64)),(1,3,1,'request-1',REPEAT('c',64));
SQL
reject() { local result; if result=$(db -e "$1" 2>&1); then echo 'Invalid supply reference accepted'; exit 1; fi; grep -q "ERROR $2" <<< "$result"; }
reject "INSERT INTO supply_suppliers(merchant_id,actor_user_id,supplier_key,name) VALUES (999999,1,'invalid','CI')" 1452
reject "INSERT INTO supply_suppliers(merchant_id,actor_user_id,supplier_key,name) VALUES (1,999999,'invalid','CI')" 1452
reject "INSERT INTO supply_suppliers(merchant_id,actor_user_id,supplier_key,name) VALUES (1,1,'ci-supplier','duplicate')" 1062
reject "INSERT INTO supply_sku_mappings(merchant_id,supplier_id,sku_id,actor_user_id,external_sku_key) VALUES (2,1,2,2,'cross-supplier')" 1452
reject "INSERT INTO supply_sku_mappings(merchant_id,supplier_id,sku_id,actor_user_id,external_sku_key) VALUES (1,1,2,1,'cross-sku')" 1452
reject "INSERT INTO supply_sku_mappings(merchant_id,supplier_id,sku_id,actor_user_id,external_sku_key) VALUES (1,1,1,999999,'unknown-actor')" 1452
reject "INSERT INTO supply_sku_mappings(merchant_id,supplier_id,sku_id,actor_user_id,external_sku_key) VALUES (1,1,1,1,'external-1')" 1062
reject "INSERT INTO supply_sync_drafts(merchant_id,supplier_id,actor_user_id,request_key,input_hash) VALUES (2,1,2,'cross',REPEAT('a',64))" 1452
reject "INSERT INTO supply_sync_drafts(merchant_id,supplier_id,actor_user_id,request_key,input_hash) VALUES (1,1,999999,'unknown',REPEAT('a',64))" 1452
reject "INSERT INTO supply_sync_drafts(merchant_id,supplier_id,actor_user_id,request_key,input_hash) VALUES (1,1,1,'request-1',REPEAT('d',64))" 1062
test "$(db -e "SELECT COUNT(*) FROM supply_sku_mappings")" = 3
test "$(db -e "SELECT COUNT(*) FROM supply_sync_drafts WHERE state='draft'")" = 3
db -e "START TRANSACTION; INSERT INTO supply_suppliers(id,merchant_id,actor_user_id,supplier_key,name) VALUES (4,1,1,'rollback','CI'); INSERT INTO supply_sku_mappings(merchant_id,supplier_id,sku_id,actor_user_id,external_sku_key) VALUES (1,4,1,1,'rollback'); INSERT INTO supply_sync_drafts(merchant_id,supplier_id,actor_user_id,request_key,input_hash) VALUES (1,4,1,'rollback',REPEAT('e',64)); ROLLBACK;"
test "$(db -e "SELECT COUNT(*) FROM supply_suppliers WHERE id=4")" = 0
test "$(db -e "SELECT COUNT(*) FROM supply_sku_mappings WHERE supplier_id=4")" = 0
test "$(db -e "SELECT COUNT(*) FROM supply_sync_drafts WHERE supplier_id=4")" = 0
after=$(db -e "SELECT * FROM inventory ORDER BY merchant_id,store_id,sku_id; SELECT * FROM orders ORDER BY id; SELECT * FROM product_skus ORDER BY id")
test "$before" = "$after"
echo 'Supply chain draft migration: 46 tables, 85 foreign keys; ten invalid insert rejections, scoped keys, rollback and unchanged order/catalog/inventory passed'
