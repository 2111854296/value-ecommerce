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
SQL
fi
php services/backend/tests/seed_finance_reads.php
php services/backend/tests/seed_review_reads.php
php services/backend/tests/seed_engagement_reads.php
php services/backend/tests/seed_video_reads.php
php services/backend/tests/seed_risk_reads.php
php services/backend/tests/seed_supply_reads.php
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
