#!/usr/bin/env bash
set -euo pipefail
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci "$@"; }
db < services/backend/database/migrations/003_auth_orders.sql
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='value_ecommerce_ci'")" = 20
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema='value_ecommerce_ci'")" = 30
db <<'SQL'
INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,total_amount) VALUES (100,1,1,1,'ci-order-a','ci-key',25.00);
INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price) VALUES (1,100,1,'CI item',2,12.50);
INSERT INTO order_status_events(merchant_id,order_id,event_key,to_status) VALUES (1,100,'created','draft');
SQL
reject() { local result; if result=$(db -e "$1" 2>&1); then echo 'Invalid order accepted'; exit 1; fi; grep -q "ERROR $2" <<< "$result"; }
reject "INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,total_amount) VALUES (1,2,1,'invalid-store','other',1)" 1452
reject "INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price) VALUES (1,100,2,'invalid',1,1)" 1452
reject "INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,total_amount) VALUES (1,1,1,'duplicate-key','ci-key',1)" 1062
reject "INSERT INTO order_status_events(merchant_id,order_id,event_key,to_status) VALUES (1,100,'created','draft')" 1062
test "$(db -e "SELECT total_amount FROM orders WHERE id=100")" = 25.00
echo 'Auth/orders migration: 20 tables, 30 foreign keys; cross-tenant and idempotency constraints passed'
