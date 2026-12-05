#!/usr/bin/env bash
set -euo pipefail
: "${DB_CONTAINER:?isolated CI container required}"
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B --default-character-set=utf8mb4 value_ecommerce_ci "$@"; }
db -e 'SELECT VERSION()' | grep '^5[.]7[.]'
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 62
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 113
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
test "$legacy_columns" = 571
db < services/backend/database/upgrade-candidates/017_commerce_operations.sql
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 91
test "$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")" = 873
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 169
while IFS= read -r table; do
  cols=$(cat "$tmp/$table.cols"); pk=$(cat "$tmp/$table.pk")
  db -e "SELECT $cols FROM $table ORDER BY $pk" > "$tmp/$table.after"
  cmp "$tmp/$table.before" "$tmp/$table.after"
done < "$tmp/tables"
# Use synthetic fixtures from the preceding database-migration steps; no real personal data.
db <<'SQL'
INSERT INTO customer_labels(id,label_code,label_name,actor_user_id) VALUES(100,'ci-label','Synthetic label',1);
INSERT INTO customer_label_links(user_id,label_id,actor_user_id) VALUES(1,100,1);
INSERT INTO membership_tiers(id,tier_code,tier_name,actor_user_id) VALUES(100,'ci-tier','Synthetic tier',1);
INSERT INTO membership_records(user_id,tier_id,record_key,source_kind,actor_user_id) VALUES(1,100,'ci-member','manual_draft',1);
INSERT INTO account_security_events(user_id,event_key,event_kind,outcome) VALUES(1,'ci-event','login','observed');
INSERT INTO catalog_brands(id,merchant_id,brand_code,brand_name) VALUES(100,1,'ci-brand','Synthetic A'),(101,2,'ci-brand','Synthetic B');
INSERT INTO platform_catalog_categories(id,category_code,category_name) VALUES(100,'ci-category','Synthetic');
INSERT INTO product_catalog_links(merchant_id,product_id,brand_id,platform_category_id) VALUES(1,1,100,100);
INSERT INTO product_favorites(user_id,merchant_id,product_id) VALUES(1,1,1);
SET @item=(SELECT MIN(id) FROM order_items WHERE merchant_id=1 AND order_id=100 AND sku_id=1);
INSERT INTO product_reviews(id,merchant_id,order_id,order_item_id,buyer_id,product_id,sku_id,product_rating) VALUES(100,1,100,@item,1,1,1,5);
INSERT INTO product_review_media(merchant_id,review_id,object_key,media_kind) VALUES(1,100,'ci-only','image');
INSERT INTO product_review_replies(merchant_id,review_id,actor_user_id,reply_text) VALUES(1,100,1,'Synthetic reply');
INSERT INTO product_review_events(merchant_id,product_id,actor_user_id,event_key,event_kind) VALUES(1,1,1,'ci-review','draft_created');
INSERT INTO warehouses(id,merchant_id,store_id,warehouse_code,warehouse_name) VALUES(100,1,1,'ci-wh','Synthetic'),(101,2,2,'ci-wh','Synthetic B');
INSERT INTO warehouse_locations(id,merchant_id,store_id,warehouse_id,location_code) VALUES(100,1,1,100,'ci-bin'),(101,2,2,101,'ci-bin');
INSERT INTO inventory_movement_records(merchant_id,store_id,sku_id,warehouse_id,location_id,actor_user_id,event_key,movement_kind,delta_quantity) VALUES(1,1,1,100,100,1,'ci-stock','adjustment_draft',2);
INSERT INTO shipping_templates(id,merchant_id,template_code,revision,template_name,charge_basis,currency_code,actor_user_id) VALUES(100,1,'ci-ship',1,'Synthetic A','weight','CNY',1),(101,2,'ci-ship',1,'Synthetic B','weight','CNY',1);
INSERT INTO shipping_template_rules(merchant_id,template_id,rule_key,base_units,base_fee) VALUES(1,100,'ci-rule',1.000,3.50);
INSERT INTO product_shipping_templates(merchant_id,product_id,template_id) VALUES(1,1,100);
INSERT INTO order_shipments(id,merchant_id,order_id,shipment_key,delivery_method,actor_user_id) VALUES(100,1,100,'ci-shipment','parcel',1);
INSERT INTO order_shipment_items(merchant_id,order_id,shipment_id,order_item_id,quantity) VALUES(1,100,100,@item,1);
INSERT INTO shipment_tracking_events(merchant_id,order_id,shipment_id,event_key,event_kind,event_source) VALUES(1,100,100,'ci-track','draft','synthetic');
INSERT INTO order_payment_intents(id,merchant_id,order_id,payer_user_id,intent_key,requested_amount,currency_code,actor_user_id) VALUES(100,1,100,1,'ci-pay',25.00,'CNY',1);
INSERT INTO payment_observation_events(merchant_id,order_id,payment_intent_id,event_key,source_kind,reported_state,reported_amount,currency_code) VALUES(1,100,100,'ci-observe','synthetic','unverified',25.00,'CNY');
INSERT INTO order_refund_requests(id,merchant_id,order_id,buyer_id,payment_intent_id,request_key,request_kind,requested_amount,currency_code) VALUES(100,1,100,1,100,'ci-refund','return_draft',12.50,'CNY');
INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) VALUES(1,100,100,@item,1,12.50);
INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind) VALUES(1,100,100,1,'ci-refund-event','draft_created');
INSERT INTO refund_request_media(merchant_id,order_id,refund_request_id,private_object_key,media_kind) VALUES(1,100,100,'ci-only','image');
INSERT INTO order_invoice_requests(merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code) VALUES(1,100,1,'ci-invoice','electronic','personal','Synthetic',25.00,'CNY');
SQL
reject() { local result; if result=$(db -e "$1" 2>&1); then echo 'Unexpected accepted relationship' >&2; exit 1; fi; grep -q "ERROR $2" <<< "$result"; }
reject "INSERT INTO customer_label_links(user_id,label_id,actor_user_id) VALUES(2,999999,1)" 1452
reject "INSERT INTO membership_records(user_id,tier_id,record_key,source_kind,actor_user_id) VALUES(1,999999,'bad','manual_draft',1)" 1452
reject "INSERT INTO product_catalog_links(merchant_id,product_id,brand_id) VALUES(2,2,100)" 1452
reject "INSERT INTO product_favorites(user_id,merchant_id,product_id) VALUES(2,2,1)" 1452
reject "UPDATE product_reviews SET buyer_id=2 WHERE id=100" 1452
reject "UPDATE product_reviews SET product_id=2 WHERE id=100" 1452
reject "INSERT INTO product_review_media(merchant_id,review_id,object_key,media_kind) VALUES(2,100,'bad','image')" 1452
reject "INSERT INTO warehouse_locations(merchant_id,store_id,warehouse_id,location_code) VALUES(2,2,100,'bad')" 1452
reject "UPDATE inventory_movement_records SET location_id=101 WHERE merchant_id=1 AND event_key='ci-stock'" 1452
reject "INSERT INTO product_shipping_templates(merchant_id,product_id,template_id) VALUES(2,2,100)" 1452
reject "INSERT INTO order_shipments(merchant_id,order_id,shipment_key,delivery_method,actor_user_id) VALUES(2,100,'bad','parcel',2)" 1452
reject "INSERT INTO order_shipment_items(merchant_id,order_id,shipment_id,order_item_id,quantity) VALUES(1,100,100,999999,1)" 1452
reject "INSERT INTO shipment_tracking_events(merchant_id,order_id,shipment_id,event_key,event_kind,event_source) VALUES(2,100,100,'bad','draft','synthetic')" 1452
reject "INSERT INTO order_payment_intents(merchant_id,order_id,payer_user_id,intent_key,requested_amount,currency_code,actor_user_id) VALUES(1,100,1,'ci-pay',25.00,'CNY',1)" 1062
reject "INSERT INTO payment_observation_events(merchant_id,order_id,payment_intent_id,event_key,source_kind,reported_state) VALUES(2,100,100,'bad','synthetic','unverified')" 1452
reject "UPDATE order_refund_requests SET buyer_id=2 WHERE id=100" 1452
reject "UPDATE order_refund_requests SET payment_intent_id=999999 WHERE id=100" 1452
reject "INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) VALUES(1,100,100,999999,1,1.00)" 1452
reject "INSERT INTO refund_request_media(merchant_id,order_id,refund_request_id,private_object_key,media_kind) VALUES(2,100,100,'bad','image')" 1452
reject "INSERT INTO order_invoice_requests(merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name) VALUES(1,100,2,'bad','electronic','personal','Synthetic')" 1452
# Neither migration nor draft writes may alter any of the 62 pre-existing table projections.
while IFS= read -r table; do
  cols=$(cat "$tmp/$table.cols"); pk=$(cat "$tmp/$table.pk")
  db -e "SELECT $cols FROM $table ORDER BY $pk" > "$tmp/$table.after"
  cmp "$tmp/$table.before" "$tmp/$table.after"
done < "$tmp/tables"
test "$(db -e "SELECT COUNT(*) FROM order_payment_intents WHERE state='draft' AND verified_at IS NULL AND requested_amount=25.00")" = 1
test "$(db -e "SELECT COUNT(*) FROM order_refund_requests WHERE state='draft' AND requested_amount=12.50")" = 1
test "$(db -e "SELECT COUNT(*) FROM product_reviews WHERE moderation_status='pending' AND published_at IS NULL")" = 1
echo 'DB-V2-02: 91 tables, 873 columns, 169 foreign keys; all 62 prior table projections preserved after migration and drafts; 20 negative constraints rejected; 29 new table synthetic writes passed'
