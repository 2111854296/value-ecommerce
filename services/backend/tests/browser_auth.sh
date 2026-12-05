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
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
UPDATE products SET summary='Browser V2 summary',cover_key='demo-products/apple.jpg' WHERE id=101;
UPDATE product_skus SET image_key='demo-products/apple.jpg' WHERE id=201;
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
