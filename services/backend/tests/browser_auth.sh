#!/usr/bin/env bash
set -euo pipefail
: "${DB_CONTAINER:?}" "${VALUE_DB_PORT:?}"
for f in services/backend/database/migrations/*.sql; do docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < "$f"; done
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then bash services/backend/tests/apply_v2_candidates.sh; fi
export VALUE_DB_HOST=127.0.0.1 VALUE_DB_NAME=value_ecommerce_ci VALUE_DB_USER=ci_app
export VALUE_DB_PASSWORD="$(openssl rand -hex 24)" VALUE_CI_PASSWORD="$(openssl rand -hex 24)"
docker exec -i "$DB_CONTAINER" mysql -uroot -e "CREATE USER 'ci_app'@'%' IDENTIFIED BY '$VALUE_DB_PASSWORD'; GRANT SELECT,INSERT,UPDATE ON value_ecommerce_ci.* TO 'ci_app'@'%';"
VALUE_CI_BROWSER_PAGING=1 php services/backend/tests/seed_auth.php
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < services/backend/database/upgrade-candidates/020_catalog_product_drafts.sql
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < services/backend/database/upgrade-candidates/021_catalog_image_assets.sql
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
UPDATE users SET nickname='Browser User Nick',display_name='Browser Display User',phone_e164='+10000000123',email='browser@example.invalid',registration_channel='synthetic' WHERE id=101;
INSERT INTO membership_tiers(tier_code,tier_name,actor_user_id,status) VALUES('BROWSER-TIER','Browser Draft Tier',101,'draft');
INSERT INTO membership_records(user_id,tier_id,record_key,source_kind,status,actor_user_id) SELECT 101,id,'browser-record','synthetic','draft',101 FROM membership_tiers WHERE tier_code='BROWSER-TIER';
INSERT INTO customer_labels(label_code,label_name,actor_user_id) VALUES('BROWSER-LABEL','Browser Label',101);
INSERT INTO customer_label_links(user_id,label_id,actor_user_id) SELECT 101,id,101 FROM customer_labels WHERE label_code='BROWSER-LABEL';
INSERT INTO account_security_events(user_id,event_key,event_kind,outcome) VALUES(101,'browser-security','synthetic_login','success');
UPDATE products SET summary='Browser V2 summary',cover_key='demo-products/apple.jpg' WHERE id=101;
UPDATE product_skus SET image_key='demo-products/apple.jpg',barcode='000201',weight_grams=0,length_mm=4294967295 WHERE merchant_id=101 AND id=201;
UPDATE products SET spu_code='BROWSER-LIVE-SPU',barcode='00012345',manufacturer_name='Browser manufacturer' WHERE merchant_id=101 AND id=101;
INSERT INTO product_parameters(merchant_id,product_id,parameter_name,parameter_value) VALUES(101,101,'Capacity','500g');
INSERT INTO product_options(id,merchant_id,product_id,option_name) VALUES(901,101,101,'Size'),(902,102,102,'Incomplete option');
INSERT INTO product_option_values(id,merchant_id,product_id,option_id,value_label) VALUES(911,101,101,901,'Small'),(912,101,101,901,'Large');
INSERT INTO product_sku_option_values(merchant_id,product_id,sku_id,option_id,option_value_id) VALUES(101,101,201,901,911);
INSERT INTO platform_catalog_categories(id,parent_id,category_code,category_name) VALUES (701,NULL,'BROWSER-ROOT','Browser Root'),(702,701,'BROWSER-PARENT','Browser Parent'),(703,702,'BROWSER-LEAF','Browser Leaf');
INSERT INTO catalog_brands(id,merchant_id,brand_code,brand_name) VALUES(801,101,'BROWSER-BRAND','Browser Brand');
INSERT INTO product_catalog_links(merchant_id,product_id,platform_category_id,brand_id) VALUES(101,101,703,801);
INSERT INTO product_media(merchant_id,product_id,media_kind,object_key,alt_text) VALUES(101,101,'image','demo-products/apple.jpg','Browser image');
INSERT INTO shipping_templates(merchant_id,template_code,revision,template_name,charge_basis,currency_code,actor_user_id) VALUES(101,'BROWSER-DETAIL-SHIP',1,'Browser Shipping Template','weight','CNY',101);
INSERT INTO product_shipping_templates(merchant_id,product_id,template_id) SELECT 101,101,id FROM shipping_templates WHERE merchant_id=101 AND template_code='BROWSER-DETAIL-SHIP';
SQL
fi
php services/backend/tests/seed_finance_reads.php
php services/backend/tests/seed_review_reads.php
php services/backend/tests/seed_engagement_reads.php
php services/backend/tests/seed_video_reads.php
php services/backend/tests/seed_risk_reads.php
php services/backend/tests/seed_supply_reads.php
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
DELETE e FROM refund_request_events e JOIN order_refund_requests r ON r.merchant_id=e.merchant_id AND r.order_id=e.order_id AND r.id=e.refund_request_id WHERE r.request_key IN ('ci-refund-read-a','ci-refund-read-b','ci-refund-review-a','ci-refund-line-a');
DELETE i FROM order_refund_items i JOIN order_refund_requests r ON r.merchant_id=i.merchant_id AND r.order_id=i.order_id AND r.id=i.refund_request_id WHERE r.request_key IN ('ci-refund-read-a','ci-refund-read-b','ci-refund-review-a','ci-refund-line-a');
DELETE s FROM return_shipment_drafts s JOIN order_refund_requests r ON r.merchant_id=s.merchant_id AND r.order_id=s.order_id AND r.id=s.refund_request_id WHERE r.request_key IN ('ci-refund-read-a','ci-refund-read-b','ci-refund-review-a','ci-refund-line-a');
DELETE FROM order_refund_requests WHERE request_key IN ('ci-refund-read-a','ci-refund-read-b','ci-refund-review-a','ci-refund-line-a');
DELETE FROM order_payment_intents WHERE merchant_id=101 AND order_id IN (201,202);
DELETE FROM order_items WHERE merchant_id=101 AND order_id IN (201,202);
DELETE FROM orders WHERE merchant_id=101 AND id IN (201,202);
DELETE e FROM shipment_tracking_events e JOIN order_shipments s ON s.merchant_id=e.merchant_id AND s.order_id=e.order_id AND s.id=e.shipment_id WHERE s.shipment_key IN ('ci-ship-read-a','ci-ship-read-b','ci-ship-write-a');
DELETE i FROM order_shipment_items i JOIN order_shipments s ON s.merchant_id=i.merchant_id AND s.order_id=i.order_id AND s.id=i.shipment_id WHERE s.shipment_key IN ('ci-ship-read-a','ci-ship-read-b','ci-ship-write-a');
DELETE FROM order_shipments WHERE shipment_key IN ('ci-ship-read-a','ci-ship-read-b','ci-ship-write-a');
DELETE FROM order_delivery_snapshots WHERE order_id IN (301,302,303);
DELETE FROM order_payment_intents WHERE order_id IN (301,302,303);
DELETE FROM order_items WHERE order_id IN (301,302,303);
DELETE FROM order_status_events WHERE order_id IN (301,302,303);
DELETE FROM orders WHERE id IN (301,302,303);
DELETE d FROM merchant_onboarding_documents d JOIN merchant_onboarding_requests r ON r.merchant_id=d.merchant_id AND r.id=d.request_id WHERE r.request_key IN ('ci-onboard-read-a','ci-onboard-read-b','ci-onboard-review-a','ci-onboard-draft-a');
DELETE a FROM platform_audit_event_records a JOIN merchant_onboarding_requests r ON a.resource_reference=CAST(r.id AS CHAR) WHERE r.request_key IN ('ci-onboard-read-a','ci-onboard-read-b','ci-onboard-review-a','ci-onboard-draft-a') AND a.resource_kind IN ('merchant_onboarding_review','merchant_onboarding_submit');
DELETE FROM merchant_onboarding_requests WHERE request_key IN ('ci-onboard-read-a','ci-onboard-read-b','ci-onboard-review-a','ci-onboard-draft-a');
SQL
  php services/backend/tests/seed_refund_reads.php
  php services/backend/tests/seed_fulfillment_reads.php
  php services/backend/tests/seed_onboarding_reads.php
fi
php services/backend/tests/seed_reconciliation_reads.php
work=$(mktemp -d)
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  export VALUE_CATALOG_IMAGE_ROOT="$work/catalog-images" VALUE_CI_IMAGE_FIXTURE_DIR="$work/fixtures"
  mkdir -m 0700 "$VALUE_CATALOG_IMAGE_ROOT" "$VALUE_CI_IMAGE_FIXTURE_DIR"
  export VALUE_CATALOG_LEGACY_IMAGE_ROOT="$work/legacy-images"
  mkdir -m 0700 "$VALUE_CATALOG_LEGACY_IMAGE_ROOT"
  cp services/backend/tests/fixtures/ai-demo-products/{SOURCES.json,apple.jpg} "$VALUE_CATALOG_LEGACY_IMAGE_ROOT/"
  php -r '$d=getenv("VALUE_CI_IMAGE_FIXTURE_DIR");$a=imagecreatetruecolor(32,24);imagefill($a,0,0,imagecolorallocate($a,64,128,192));imagepng($a,$d."/front.png");imagefill($a,0,0,imagecolorallocate($a,192,96,32));imagejpeg($a,$d."/side.jpg",90);imagedestroy($a);'
fi
pids=()
cleanup(){ for p in "${pids[@]}"; do kill "$p" 2>/dev/null || true; done; rm -rf "$work"; }
trap cleanup EXIT
(cd services/backend/src && exec php -S 127.0.0.1:18761 -t public ../tests/router.php) >"$work/api.log" 2>&1 & pids+=("$!")
(cd apps/admin-console && exec node node_modules/vite/bin/vite.js preview --port 18762 --strictPort) >"$work/admin.log" 2>&1 & pids+=("$!")
(cd apps/merchant-workbench && exec node node_modules/vite/bin/vite.js preview --port 18763 --strictPort) >"$work/merchant.log" 2>&1 & pids+=("$!")
(cd apps/provider-workbench && exec node node_modules/vite/bin/vite.js preview --port 18764 --strictPort) >"$work/provider.log" 2>&1 & pids+=("$!")
for url in http://127.0.0.1:18761/api/v1/health http://127.0.0.1:18762 http://127.0.0.1:18763 http://127.0.0.1:18764; do
 for i in $(seq 1 20); do if curl -fsS "$url" >/dev/null 2>&1; then break; fi; sleep 1; done
 curl -fsS "$url" >/dev/null
done
node services/backend/tests/browser_auth.mjs || { cat "$work/"*.log; exit 1; }

# Preserve original browser fixtures and counts, then add isolated provider fixtures.
php services/backend/tests/seed_provider_auth.php
node services/backend/tests/browser_provider.mjs || { cat "$work/"*.log; exit 1; }

# Publication acceptance follows original browser regression.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  for f in 022_catalog_media_roles 023_catalog_media_role_operations 024_catalog_media_removal_approvals 025_catalog_publication_receipts 026_catalog_product_creation; do
    docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < "services/backend/database/upgrade-candidates/$f.sql"
  done
  kill "${pids[0]}"
  wait "${pids[0]}" || true
  export VALUE_CI_CATALOG_EXECUTE=1
  (cd services/backend/src && exec php -S 127.0.0.1:18761 -t public ../tests/router.php) >"$work/api-publication.log" 2>&1 & pids+=("$!")
  for i in $(seq 1 20); do if curl -fsS http://127.0.0.1:18761/api/v1/health >/dev/null 2>&1; then break; fi; sleep 1; done
  curl -fsS http://127.0.0.1:18761/api/v1/health >/dev/null
  node services/backend/tests/browser_publication.mjs
  unset VALUE_CI_CATALOG_EXECUTE
  # Merchant candidate remains disabled in all earlier regression paths.
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < services/backend/database/upgrade-candidates/027_merchant_catalog_drafts.sql
  publication_pid="${pids[${#pids[@]}-1]}"
  kill "$publication_pid"
  wait "$publication_pid" || true
  export VALUE_CI_MERCHANT_DRAFTS=1 VALUE_CI_MERCHANT_IMAGES=1
  (cd services/backend/src && exec php -S 127.0.0.1:18761 -t public ../tests/router.php) >"$work/api-merchant-drafts.log" 2>&1 & pids+=("$!")
  for i in $(seq 1 20); do if curl -fsS http://127.0.0.1:18761/api/v1/health >/dev/null 2>&1; then break; fi; sleep 1; done
  curl -fsS http://127.0.0.1:18761/api/v1/health >/dev/null
  # Dedicated synthetic image differs from earlier platform uploads.
  php -r '$d=getenv("VALUE_CI_IMAGE_FIXTURE_DIR");$im=imagecreatetruecolor(37,29);imagefill($im,0,0,imagecolorallocate($im,41,139,79));imagepng($im,$d."/merchant-front.png");imagedestroy($im);'
  node services/backend/tests/browser_merchant_drafts.mjs
  unset VALUE_CI_MERCHANT_DRAFTS VALUE_CI_MERCHANT_IMAGES
fi

# Run expanded business UI after prior browser suites, preserving earlier fixture counts.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
# Dedicated synthetic subjects, after all previous regressions. No shared user assumptions.
docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
INSERT INTO users(public_id) VALUES ('ci-user-business-a'),('ci-user-business-b');
SQL
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
SET @a=(SELECT id FROM users WHERE public_id='ci-user-business-a');
SET @b=(SELECT id FROM users WHERE public_id='ci-user-business-b');
INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES(101,101,@a,'CI-BUSINESS-A1','business-a1','draft',12.34),(102,102,@a,'CI-BUSINESS-A2','business-a2','draft',31.50);
INSERT INTO contribution_accounts(user_id,balance_units,revision) VALUES(@a,9007199254740993,1);
SET @ca=LAST_INSERT_ID();
INSERT INTO contribution_entries(account_id,revision,event_key,actor_user_id,delta_units,before_units,after_units) VALUES(@ca,1,'synthetic-business',101,9007199254740993,0,9007199254740993);
INSERT INTO voucher_accounts(user_id,balance_units) VALUES(@a,0);
SET @va=LAST_INSERT_ID();
INSERT INTO voucher_lifecycle_intents(account_id,event_key,actor_user_id,event_kind,planned_units,state) VALUES(@va,'synthetic-business',101,'dispatch',7,'draft');
INSERT INTO referral_binding_requests(user_id,referrer_user_id,actor_user_id,request_key,state) VALUES(@a,@b,101,'synthetic-business','draft');
INSERT INTO service_providers(user_id,status) VALUES(@b,0);
SET @sp=LAST_INSERT_ID();
INSERT INTO teams(provider_id,name) VALUES(@sp,'CI Business Team');
SET @team=LAST_INSERT_ID();
INSERT INTO team_members(provider_id,team_id,user_id) VALUES(@sp,@team,@a);
SQL
fi

  node services/backend/tests/browser_user_business.mjs
fi
