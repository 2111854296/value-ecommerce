#!/usr/bin/env bash
set -euo pipefail
: "${DB_CONTAINER:?CI container ID required}"
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci "$@"; }
db < services/backend/database/migrations/002_catalog_grid.sql
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='value_ecommerce_ci'")" = 15
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema='value_ecommerce_ci'")" = 21
db <<'SQL'
INSERT INTO users(id,public_id) VALUES (2,'ci-user-b');
INSERT INTO merchants(id,public_id,name) VALUES (2,'ci-merchant-b','CI merchant B');
INSERT INTO stores(id,merchant_id,name) VALUES (2,2,'CI store B');
INSERT INTO regions(code,name,level) VALUES ('CI-P','CI province',1);
INSERT INTO regions(parent_id,code,name,level) VALUES (1,'CI-C','CI city',2);
INSERT INTO regions(parent_id,code,name,level) VALUES (2,'CI-D','CI district',3);
INSERT INTO service_providers(user_id) VALUES (1),(2);
INSERT INTO provider_regions(provider_id,region_id) VALUES (1,3),(2,2);
INSERT INTO teams(provider_id,name) VALUES (1,'A'),(2,'B');
INSERT INTO teams(provider_id,parent_id,name) VALUES (1,1,'A child');
INSERT INTO team_members(provider_id,team_id,user_id) VALUES (1,1,1),(2,2,2);
INSERT INTO product_categories(merchant_id,name) VALUES (1,'Category A'),(2,'Category B');
INSERT INTO products(merchant_id,category_id,name) VALUES (1,1,'Product A'),(2,2,'Product B');
INSERT INTO product_skus(merchant_id,product_id,sku_code,price) VALUES (1,1,'sku-a',12.50),(2,2,'sku-b',15.20);
INSERT INTO inventory(merchant_id,store_id,sku_id,quantity) VALUES (1,1,1,10),(2,2,2,20);
SQL
expect_fk() {
  local result
  if result=$(db -e "$1" 2>&1); then echo "Invalid relationship accepted"; exit 1; fi
  grep -q 'ERROR 1452' <<< "$result"
}
expect_fk "INSERT INTO products(merchant_id,category_id,name) VALUES (2,1,'cross tenant')"
expect_fk "INSERT INTO product_categories(merchant_id,parent_id,name) VALUES (2,1,'cross tenant')"
expect_fk "INSERT INTO product_skus(merchant_id,product_id,sku_code,price) VALUES (2,1,'invalid',1.00)"
expect_fk "INSERT INTO inventory(merchant_id,store_id,sku_id,quantity) VALUES (2,2,1,1)"
expect_fk "INSERT INTO teams(provider_id,parent_id,name) VALUES (2,1,'cross provider')"
expect_fk "INSERT INTO team_members(provider_id,team_id,user_id) VALUES (2,1,2)"
test "$(db -e "START TRANSACTION; UPDATE inventory SET quantity=quantity-3 WHERE merchant_id=1 AND store_id=1 AND sku_id=1; ROLLBACK; SELECT quantity FROM inventory WHERE merchant_id=1 AND store_id=1 AND sku_id=1")" = 10
test "$(db -e "SELECT SUM(quantity) FROM inventory WHERE merchant_id=2")" = 20
echo 'Catalog/grid migration: 15 tables, 21 foreign keys, six cross-scope rejections, stock rollback passed'
