#!/usr/bin/env bash
set -euo pipefail
: "${DB_CONTAINER:?isolated CI container required}"
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B --default-character-set=utf8mb4 value_ecommerce_ci "$@"; }
db -e 'SELECT VERSION()' | grep '^5[.]7[.]'
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 48
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 89
legacy_columns=$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
db -e "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name" > "$tmp/tables"
while IFS= read -r table; do
  db -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='$table'" > "$tmp/$table.cols"
  db -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='$table' AND constraint_name='PRIMARY'" > "$tmp/$table.pk"
  cols=$(cat "$tmp/$table.cols"); pk=$(cat "$tmp/$table.pk")
  test "$pk" != NULL
  db -e "SELECT $cols FROM $table ORDER BY $pk" > "$tmp/$table.before"
done < "$tmp/tables"
db < services/backend/database/upgrade-candidates/016_commerce_master_data.sql
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 62
test "$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")" = "$((legacy_columns+270))"
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 113
while IFS= read -r table; do
  cols=$(cat "$tmp/$table.cols"); pk=$(cat "$tmp/$table.pk")
  db -e "SELECT $cols FROM $table ORDER BY $pk" > "$tmp/$table.after"
  cmp "$tmp/$table.before" "$tmp/$table.after"
done < "$tmp/tables"
test "$(db -e "SELECT COUNT(*) FROM orders WHERE payment_status IS NOT NULL OR currency_code IS NOT NULL OR amount_due IS NOT NULL")" = 0
db <<'SQL'
UPDATE users SET nickname='CI synthetic' WHERE id=1;
UPDATE products SET spu_code='CI-SPU-A',summary='Synthetic product' WHERE id=1;
UPDATE product_skus SET cost_price=7.50,weight_grams=400 WHERE id=1;
INSERT INTO user_addresses(id,user_id,recipient_name,recipient_phone,street_address) VALUES (100,1,'Synthetic','00000000000','CI only'),(101,2,'Synthetic B','00000000000','CI only');
INSERT INTO user_address_defaults(user_id,address_id) VALUES(1,100);
INSERT INTO merchant_onboarding_requests(id,merchant_id,applicant_user_id,request_key,legal_name) VALUES(100,1,1,'ci-v2','Synthetic merchant');
INSERT INTO merchant_onboarding_documents(merchant_id,request_id,document_kind,private_object_key) VALUES(1,100,'license','ci-only');
INSERT INTO store_operating_hours(merchant_id,store_id,weekday_number,opens_at,closes_at) VALUES(1,1,1,'09:00:00','18:00:00');
INSERT INTO product_media(merchant_id,product_id,media_kind,object_key) VALUES(1,1,'image','ci-image');
INSERT INTO product_options(id,merchant_id,product_id,option_name) VALUES(100,1,1,'Size'),(101,2,2,'Color');
INSERT INTO product_option_values(id,merchant_id,product_id,option_id,value_label) VALUES(100,1,1,100,'Large'),(101,2,2,101,'Blue');
INSERT INTO product_sku_option_values(merchant_id,product_id,sku_id,option_id,option_value_id) VALUES(1,1,1,100,100);
INSERT INTO product_parameters(merchant_id,product_id,parameter_name,parameter_value) VALUES(1,1,'Material','Synthetic');
INSERT INTO product_tags(id,merchant_id,tag_name) VALUES(100,1,'Featured'),(101,2,'Other');
INSERT INTO product_tag_links(merchant_id,product_id,tag_id) VALUES(1,1,100);
INSERT INTO order_delivery_snapshots(merchant_id,order_id,recipient_name,recipient_phone,street_address) VALUES(1,100,'Synthetic','00000000000','CI only');
INSERT INTO shopping_cart_items(user_id,merchant_id,store_id,sku_id,quantity) VALUES(1,1,1,1,2);
SQL
reject() { local result; if result=$(db -e "$1" 2>&1); then echo 'Unexpected accepted relationship' >&2; exit 1; fi; grep -q "ERROR $2" <<< "$result"; }
reject "INSERT INTO user_address_defaults(user_id,address_id) VALUES(2,100)" 1452
reject "INSERT INTO merchant_onboarding_documents(merchant_id,request_id,document_kind,private_object_key) VALUES(2,100,'license','bad')" 1452
reject "INSERT INTO store_operating_hours(merchant_id,store_id,weekday_number,opens_at,closes_at) VALUES(2,1,1,'09:00:00','18:00:00')" 1452
reject "INSERT INTO product_media(merchant_id,product_id,media_kind,object_key) VALUES(2,1,'image','bad')" 1452
reject "INSERT INTO product_sku_option_values(merchant_id,product_id,sku_id,option_id,option_value_id) VALUES(1,1,2,100,100)" 1452
reject "INSERT INTO product_sku_option_values(merchant_id,product_id,sku_id,option_id,option_value_id) VALUES(1,1,1,101,101)" 1452
reject "INSERT INTO product_tag_links(merchant_id,product_id,tag_id) VALUES(1,1,101)" 1452
reject "INSERT INTO order_delivery_snapshots(merchant_id,order_id,recipient_name,recipient_phone,street_address) VALUES(2,100,'x','x','x')" 1452
reject "INSERT INTO shopping_cart_items(user_id,merchant_id,store_id,sku_id,quantity) VALUES(1,2,2,1,2)" 1452
reject "INSERT INTO shopping_cart_items(user_id,merchant_id,store_id,sku_id,quantity) VALUES(1,1,1,1,2)" 1062
echo "DB-V2-01: legacy $legacy_columns columns, new $((legacy_columns+270)) columns; 62 tables, 113 foreign keys; all 48 legacy table projections preserved; 10 negative constraints rejected; synthetic writes passed"
