#!/usr/bin/env bash
set -euo pipefail
# GitHub-hosted isolated CI service only.
php -l services/backend/src/app/AdminCatalogRead.php
php -l services/backend/src/app/RefundOpsRead.php
php -l services/backend/src/app/FulfillmentOpsRead.php
php -l services/backend/src/route/app.php
: "${DB_CONTAINER:?}" "${VALUE_DB_PORT:?}"
for f in services/backend/database/migrations/*.sql; do docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < "$f"; done
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then bash services/backend/tests/apply_v2_candidates.sh; fi
export VALUE_DB_HOST=127.0.0.1 VALUE_DB_NAME=value_ecommerce_ci VALUE_DB_USER=ci_app
export VALUE_DB_PASSWORD="$(openssl rand -hex 24)" VALUE_CI_PASSWORD="$(openssl rand -hex 24)"
docker exec -i "$DB_CONTAINER" mysql -uroot -e "CREATE USER 'ci_app'@'%' IDENTIFIED BY '$VALUE_DB_PASSWORD'; GRANT SELECT,INSERT,UPDATE ON value_ecommerce_ci.* TO 'ci_app'@'%';"
php services/backend/tests/seed_auth.php
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
UPDATE users SET display_name='Synthetic Name',nickname='Synthetic Nick',phone_e164='+0000000000',admin_note='private-note' WHERE id=101;
UPDATE products SET summary='Synthetic summary',cover_key='demo-products/apple.jpg' WHERE id=101;
UPDATE products SET cover_key='../private/secret.jpg' WHERE id=102;
UPDATE product_skus SET image_key='demo-products/apple.jpg',cost_price=1.23,spec_label='Synthetic spec' WHERE id=201;
INSERT INTO platform_catalog_categories(id,parent_id,category_code,category_name) VALUES (701,NULL,'CI-V2-ROOT','Root'),(702,701,'CI-V2-PARENT','Parent'),(703,702,'CI-V2-LEAF','Leaf');
INSERT INTO product_catalog_links(merchant_id,product_id,platform_category_id) VALUES(101,101,703);
INSERT INTO product_media(merchant_id,product_id,media_kind,object_key,alt_text) VALUES(101,101,'image','demo-products/apple.jpg','Synthetic image'),(101,101,'image','../private/secret.jpg','private');
SQL
fi
php services/backend/tests/seed_finance_reads.php
php services/backend/tests/seed_review_reads.php
php services/backend/tests/seed_engagement_reads.php
php services/backend/tests/seed_video_reads.php
php services/backend/tests/seed_risk_reads.php
php services/backend/tests/seed_supply_reads.php
php services/backend/tests/seed_reconciliation_reads.php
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
cd services/backend/src
work=$(mktemp -d)
export VALUE_CATALOG_IMAGE_ROOT="$work/catalog-images"
mkdir -m 0700 "$VALUE_CATALOG_IMAGE_ROOT"
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  export VALUE_CATALOG_LEGACY_IMAGE_ROOT="$work/legacy-images"
  mkdir -m 0700 "$VALUE_CATALOG_LEGACY_IMAGE_ROOT"
  cp ../tests/fixtures/ai-demo-products/{SOURCES.json,apple.jpg,orange.jpg,banana.jpg} "$VALUE_CATALOG_LEGACY_IMAGE_ROOT/"
fi
php -S 127.0.0.1:18761 -t public ../tests/router.php >"$work/server.log" 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true; rm -rf "$work"' EXIT
for i in $(seq 1 15); do if curl -fsS -H 'Accept: application/json' http://127.0.0.1:18761/api/v1/health >/dev/null 2>&1; then break; fi; sleep 1; done
python3 ../tests/auth_http.py || { cat "$work/server.log"; exit 1; }
# Verify persisted tokens are hashes, not plaintext, and expiry/revocation behavior.
test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM auth_sessions WHERE LENGTH(token_hash)=64 AND revoked_at IS NOT NULL")" = 1
test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM auth_credentials WHERE locked_until>UTC_TIMESTAMP()")" = 1
echo 'Persisted revocation and account lock verified'
php ../tests/order_draft.php

php ../tests/order_stock.php

# Remove only the dedicated read fixtures in this isolated CI database.
docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
DELETE FROM voucher_lifecycle_intents WHERE account_id IN (301,302,303,304);
DELETE FROM voucher_dispatch_batches WHERE batch_key='ci-read-batch';
DELETE FROM voucher_accounts WHERE id IN (301,302,303,304);
DELETE FROM contribution_entries WHERE account_id IN (301,302,303,304);
DELETE FROM contribution_accounts WHERE id IN (301,302,303,304);
SQL
php ../tests/contribution_ledger.php

php ../tests/voucher_planning.php

# Clear dedicated read fixtures before the isolated review service assertions.
docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
DELETE FROM merchant_tip_intents WHERE event_key IN ('ci-read-tip-a','ci-read-tip-b');
DELETE FROM merchant_concession_drafts WHERE version_key IN ('ci-concession-a','ci-concession-b');
DELETE FROM rank_review_requests WHERE request_key='ci-read-promotion';
DELETE r FROM rank_definitions r JOIN rank_config_versions v ON v.id=r.version_id WHERE v.version_key='ci-read-rank';
DELETE FROM rank_config_versions WHERE version_key='ci-read-rank';
SQL
php ../tests/review_drafts.php

# Clear synthetic read fixtures before isolated service tests.
docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
DELETE FROM ad_view_reports WHERE event_key IN ('ci-read-view-a','ci-read-view-b');
DELETE FROM ad_review_requests WHERE request_key='ci-read-ad-review-a';
DELETE FROM ad_content_drafts WHERE version_key IN ('ci-read-ad-a','ci-read-ad-b');
DELETE FROM ad_placements WHERE placement_key='ci-read-placement';
DELETE FROM task_submissions WHERE event_key='ci-read-submission';
DELETE FROM task_definitions WHERE task_key='ci-read-task';
SQL
php ../tests/engagement_drafts.php

# Clear synthetic video read fixtures before isolated service tests.
docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
DELETE FROM video_review_requests WHERE request_key IN ('ci-read-video-review-a','ci-read-video-review-b');
DELETE l FROM video_version_products l JOIN video_versions v ON v.merchant_id=l.merchant_id AND v.id=l.version_id JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id WHERE c.content_key IN ('ci-read-video-a','ci-read-video-b');
DELETE v FROM video_versions v JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id WHERE c.content_key IN ('ci-read-video-a','ci-read-video-b');
DELETE FROM video_content WHERE content_key IN ('ci-read-video-a','ci-read-video-b');
SQL
php ../tests/video_drafts.php

# Isolated CI read fixture cleanup before risk service assertions.
docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
DELETE e FROM risk_case_events e JOIN risk_review_cases c ON c.merchant_id=e.merchant_id AND c.id=e.case_id WHERE c.case_key IN ('ci-risk-read-a','ci-risk-read-b');
DELETE FROM risk_review_cases WHERE case_key IN ('ci-risk-read-a','ci-risk-read-b');
SQL
php ../tests/risk_review.php

# Clear only dedicated supply fixtures in the isolated CI database.
docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
DELETE x FROM supply_audit_events x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id WHERE s.supplier_key IN ('ci-supply-read-a','ci-supply-read-b');
DELETE x FROM supply_sync_drafts x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id WHERE s.supplier_key IN ('ci-supply-read-a','ci-supply-read-b');
DELETE x FROM supply_sku_mappings x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id WHERE s.supplier_key IN ('ci-supply-read-a','ci-supply-read-b');
DELETE FROM supply_suppliers WHERE supplier_key IN ('ci-supply-read-a','ci-supply-read-b');
SQL
php ../tests/supply_drafts.php

# Remove dedicated synthetic reconciliation read fixtures in CI only.
docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci -e "DELETE FROM reconciliation_drafts WHERE request_key IN ('ci-recon-read-a','ci-recon-read-zero','ci-recon-read-b')"
php ../tests/reconciliation_drafts.php

# Separate provider fixtures run after all existing regression assertions.
php ../tests/seed_provider_auth.php
python3 ../tests/provider_auth.py || { cat "$work/server.log"; exit 1; }

# Separate candidate draft validation, after the original V1/V2 and provider regression.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  test "${RUNNER_ENVIRONMENT:-}" = github-hosted
  test "$(docker inspect -f '{{.Config.Image}}' "$DB_CONTAINER")" = mysql:5.7.44
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/020_catalog_product_drafts.sql
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/021_catalog_image_assets.sql
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci -e "INSERT INTO catalog_brands(id,merchant_id,brand_code,brand_name) VALUES(801,101,'ci-brand-a','Brand A'),(802,102,'ci-brand-b','Brand B')"
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
UPDATE products SET spu_code='CI-LIVE-SPU',barcode='00012345',manufacturer_name='Synthetic manufacturer',origin_country_code='CN',search_keywords='Synthetic keywords',warranty_summary='Synthetic warranty' WHERE merchant_id=101 AND id=101;
UPDATE product_skus SET barcode='000201',weight_grams=0,length_mm=4294967295,width_mm=12 WHERE merchant_id=101 AND id=201;
INSERT INTO product_parameters(merchant_id,product_id,parameter_name,parameter_value,sort_order) VALUES(101,101,'Capacity','500g',2),(101,101,'Storage','Cool',1),(102,102,'Other tenant','Not A',1);
INSERT INTO product_options(id,merchant_id,product_id,option_name,sort_order) VALUES(901,101,101,'Size',1),(902,102,102,'Incomplete option',1);
INSERT INTO product_option_values(id,merchant_id,product_id,option_id,value_label,sort_order) VALUES(911,101,101,901,'Small',4),(912,101,101,901,'Medium',3),(913,101,101,901,'Large',2),(914,101,101,901,'Extra',1);
INSERT INTO product_sku_option_values(merchant_id,product_id,sku_id,option_id,option_value_id) VALUES(101,101,101,901,911),(101,101,102,901,912),(101,101,104,901,913),(101,101,201,901,914);
INSERT INTO product_media(merchant_id,product_id,media_kind,object_key,alt_text,sort_order) VALUES(101,101,'image','demo-products/orange.jpg','Second synthetic image',2),(102,102,'image','demo-products/banana.jpg','Other tenant image',1);
SQL
fi
catalog_snapshot() {
  docker exec -i "$DB_CONTAINER" mysqldump -uroot --compact --skip-lock-tables --no-create-info value_ecommerce_ci products product_skus inventory orders order_items $(if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then printf '%s' 'product_parameters product_options product_option_values product_sku_option_values product_media'; fi) | sha256sum
}
# Keep the original malicious fixture through all original read regressions.
# Verify draft preparation fails closed before removing only that synthetic row.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  VALUE_CI_PREFILL_INVALID_PROBE=1 python3 ../tests/catalog_draft_http.py
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci -e "DELETE FROM product_media WHERE merchant_id=101 AND product_id=101 AND media_kind='image' AND object_key='../private/secret.jpg' AND alt_text='private'"
fi
# 022 is opt-in and only exercised after the existing 021 compatibility probe.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/022_catalog_media_roles.sql
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e 'SELECT COUNT(*) FROM product_media WHERE image_role IS NOT NULL')" = 0
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci -e "UPDATE product_media SET image_role='detail' WHERE merchant_id=101 AND product_id=101 AND object_key='demo-products/orange.jpg'"
  VALUE_CI_MEDIA_ROLE_PROBE=1 python3 ../tests/catalog_draft_http.py
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci -e "UPDATE product_media SET image_role=NULL WHERE merchant_id=101 AND product_id=101 AND object_key='demo-products/orange.jpg'"
fi
catalog_before="$(catalog_snapshot)"
python3 ../tests/catalog_draft_http.py
python3 ../tests/catalog_image_http.py
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  # Synthetic legacy revision only, after original API and persistence regression.
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci -e "UPDATE catalog_product_draft_revisions r JOIN catalog_product_drafts d ON d.merchant_id=r.merchant_id AND d.id=r.draft_id AND d.revision=r.revision SET r.payload=JSON_REMOVE(r.payload,'$.media') WHERE d.merchant_id=101 AND d.product_id=101 AND d.revision=2"
  VALUE_CI_LEGACY_MEDIA_PROBE=1 python3 ../tests/catalog_draft_http.py
  VALUE_CI_MEDIA_WRITE_PROBE=1 python3 ../tests/catalog_draft_http.py
fi
test "$(catalog_snapshot)" = "$catalog_before"
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e 'SELECT COUNT(*) FROM catalog_product_drafts')" = 3
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e 'SELECT COUNT(*) FROM catalog_product_draft_revisions')" = 7
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_product_draft' AND action_code='save_draft'")" = 7
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM catalog_product_draft_revisions WHERE JSON_UNQUOTE(JSON_EXTRACT(payload,'$.skus[0].price'))='12.50'")" = 2
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e 'SELECT COUNT(*) FROM catalog_image_assets')" = 2
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='value_ecommerce_ci' AND TABLE_NAME='catalog_image_assets' AND DATA_TYPE IN ('blob','tinyblob','mediumblob','longblob','binary','varbinary')")" = 0
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_image_asset' AND action_code='upload_image'")" = 2
  echo 'Catalog upload persistence: 2 tenant-scoped path/metadata records, 2 audit events, zero binary DB columns'
  echo 'Catalog draft persistence: 3 drafts, 7 revision records, 7 audit events; original product, SKU, inventory, order and media dumps unchanged'
  php ../tests/catalog_media_role_candidate.php
  test "$(catalog_snapshot)" = "$catalog_before"
  # 023 commit proof follows all original rollback-only snapshot assertions.
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/023_catalog_media_role_operations.sql
  php ../tests/catalog_media_role_operation.php
  # 024 remains optional; DELETE on one synthetic table only for this proof.
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/024_catalog_media_removal_approvals.sql
  (
    docker exec -i "$DB_CONTAINER" mysql -uroot -e "GRANT DELETE ON value_ecommerce_ci.product_media TO 'ci_app'@'%'"
    trap 'docker exec -i "$DB_CONTAINER" mysql -uroot -e "REVOKE DELETE ON value_ecommerce_ci.product_media FROM '\''ci_app'\''@'\''%'\''"' EXIT
    php ../tests/catalog_media_removal_operation.php
  )
  php ../tests/catalog_publication_scope.php
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/025_catalog_publication_receipts.sql
  php ../tests/catalog_publication_operation.php
  VALUE_CI_PUBLICATION_OLD_SCHEMA=1 python3 ../tests/catalog_publication_http.py
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/026_catalog_product_creation.sql
  php ../tests/catalog_product_creation.php
  python3 ../tests/catalog_publication_http.py
  python3 ../tests/catalog_publication_execute_http.py
  python3 ../tests/merchant_catalog_draft_http.py
  python3 ../tests/merchant_catalog_image_http.py
  python3 ../tests/merchant_catalog_review_http.py
  kill "$pid"
  wait "$pid" || true
  export VALUE_CI_CATALOG_EXECUTE=1 VALUE_CI_MERCHANT_DRAFTS=1 VALUE_CI_MERCHANT_IMAGES=1 VALUE_CI_MERCHANT_REVIEWS=1
  php -S 127.0.0.1:18761 -t public ../tests/router.php >"$work/server.log" 2>&1 &
  pid=$!
  for i in {1..40}; do
    if curl -fsS http://127.0.0.1:18761/api/v1/health >/dev/null 2>&1; then break; fi
    sleep 0.25
  done
  python3 ../tests/catalog_publication_execute_http.py
  # Restore earlier synthetic revocation fixtures only after their regression.
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/027_merchant_catalog_drafts.sql
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci -e "UPDATE users SET status=1 WHERE id=103; UPDATE merchant_members SET role_id=103 WHERE merchant_id=101 AND user_id=105 AND role_id=101"
  merchant_formal_before="$(catalog_snapshot)"
  python3 ../tests/merchant_catalog_draft_http.py
  test "$(catalog_snapshot)" = "$merchant_formal_before"
  # After the prior regression, exercise independent tenant image upload and draft association.
  image_platform_before="$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_image_asset' AND action_code='upload_image'")"
  image_assets_before="$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM catalog_image_assets")"
  python3 ../tests/merchant_catalog_image_http.py
  test "$(catalog_snapshot)" = "$merchant_formal_before"
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM catalog_image_assets")" = "$((image_assets_before+2))"
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_image_asset' AND action_code='upload_image'")" = "$image_platform_before"
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM merchant_audit_event_records WHERE resource_kind='catalog_image_asset' AND action_code='upload_image'")" = 2
  echo 'Merchant image persistence: two tenant-scoped metadata records and two merchant audits; formal catalog unchanged'
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/028_merchant_catalog_review_candidates.sql
  python3 ../tests/merchant_catalog_review_http.py
  test "$(catalog_snapshot)" = "$merchant_formal_before"
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e 'SELECT COUNT(*) FROM merchant_catalog_review_candidates')" = 1
  test "$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM merchant_audit_event_records WHERE resource_kind='merchant_catalog_review_candidate' AND action_code='submit_candidate'")" = 1
  echo 'Merchant review intake persistence: one immutable revision reference and one merchant audit; formal catalog unchanged'
  unset VALUE_CI_CATALOG_EXECUTE VALUE_CI_MERCHANT_DRAFTS VALUE_CI_MERCHANT_IMAGES VALUE_CI_MERCHANT_REVIEWS
fi

# Admin expanded projection follows original regressions; synthetic only.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
UPDATE users SET nickname='CI User %_ Nick',display_name='CI Display User',phone_e164='+10000000123',email='secret@example.invalid',avatar_key='private/avatar.png',registration_channel='synthetic',last_login_at='2026-01-01 00:00:00',admin_note='private-note' WHERE id=104;
INSERT INTO membership_tiers(tier_code,tier_name,actor_user_id,status) VALUES('CI-OLD-TIER','CI Old Tier',101,'draft'),('CI-DRAFT-TIER','CI Draft Tier',101,'draft');
INSERT INTO membership_records(user_id,tier_id,record_key,source_kind,status,actor_user_id) SELECT 104,id,CONCAT('test-',tier_code),'synthetic','draft',101 FROM membership_tiers WHERE tier_code IN ('CI-OLD-TIER','CI-DRAFT-TIER') ORDER BY FIELD(tier_code,'CI-OLD-TIER','CI-DRAFT-TIER');
INSERT INTO customer_labels(label_code,label_name,actor_user_id) VALUES('CI-LABEL','CI Label',101);
INSERT INTO customer_label_links(user_id,label_id,actor_user_id) SELECT 104,id,101 FROM customer_labels WHERE label_code='CI-LABEL';
INSERT INTO account_security_events(user_id,event_key,event_kind,outcome,channel,reason_code,created_at) VALUES(104,'private-event-key','synthetic_login','success','synthetic','private-security-reason','2026-01-02 03:04:05');
SQL
  export VALUE_CI_ADMIN_USER_ORDER_COUNT="$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.buyer_id WHERE u.public_id='ci-no-role'")"
  test "$VALUE_CI_ADMIN_USER_ORDER_COUNT" -gt 2
fi
python3 ../tests/admin_user_read_http.py
unset VALUE_CI_ADMIN_USER_ORDER_COUNT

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
python3 ../tests/admin_user_business_http.py

# Expanded admin catalog projection; isolated fixture after all legacy regressions.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
INSERT INTO products(merchant_id,category_id,name,spu_code,status,review_status,cover_key) VALUES
(101,101,'CI Expanded %_ A','CI-EXPANDED-A',1,'draft','private/not-served.jpg'),
(101,101,'CI Expanded B','CI-EXPANDED-B',0,'draft',NULL),
(102,102,'CI Expanded C','CI-EXPANDED-C',1,'draft',NULL);
SET @a=(SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-A');
SET @b=(SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-B');
SET @c=(SELECT id FROM products WHERE merchant_id=102 AND spu_code='CI-EXPANDED-C');
INSERT INTO catalog_brands(merchant_id,brand_code,brand_name) VALUES(101,'CI-EXPANDED-BRAND','CI Expanded Brand');
SET @brand=LAST_INSERT_ID();
INSERT INTO product_catalog_links(merchant_id,product_id,platform_category_id,brand_id) VALUES(101,@a,703,@brand);
INSERT INTO product_skus(merchant_id,product_id,sku_code,price,cost_price) VALUES
(101,@a,'CI-EXPANDED-SKU-1',0.01,0.00),(101,@a,'CI-EXPANDED-SKU-2',999999999999.99,123.45),
(102,@c,'CI-EXPANDED-SKU-3',1.20,NULL);
SET @s=(SELECT id FROM product_skus WHERE merchant_id=101 AND sku_code='CI-EXPANDED-SKU-1');
SET @t=(SELECT id FROM product_skus WHERE merchant_id=102 AND sku_code='CI-EXPANDED-SKU-3');
INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) VALUES(101,101,@s,0,0),(102,102,@t,8,2);
SQL
fi
python3 ../tests/admin_catalog_read_http.py
# Extended product detail: reuse only the dedicated catalog fixtures.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
SET @a=(SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-A');
SET @s=(SELECT id FROM product_skus WHERE merchant_id=101 AND sku_code='CI-EXPANDED-SKU-1');
UPDATE products SET barcode='0000123',manufacturer_name='Synthetic Maker',shipping_mode='draft' WHERE id=@a;
UPDATE product_skus SET barcode='0000456',weight_grams=0,length_mm=4294967295 WHERE id=@s;
INSERT INTO product_parameters(merchant_id,product_id,parameter_name,parameter_value) VALUES(101,@a,'CI Material','Synthetic cotton');
INSERT INTO product_options(merchant_id,product_id,option_name) VALUES(101,@a,'CI Colour');
SET @opt=LAST_INSERT_ID();
INSERT INTO product_option_values(merchant_id,product_id,option_id,value_label) VALUES(101,@a,@opt,'Blue');
SET @val=LAST_INSERT_ID();
INSERT INTO product_sku_option_values(merchant_id,product_id,sku_id,option_id,option_value_id) VALUES(101,@a,@s,@opt,@val);
INSERT INTO product_media(merchant_id,product_id,media_kind,object_key,alt_text) VALUES(101,@a,'image','private/detail-hidden.jpg','Synthetic detail');
INSERT INTO shipping_templates(merchant_id,template_code,revision,template_name,charge_basis,currency_code,actor_user_id) VALUES(101,'CI-DETAIL-SHIP',1,'Synthetic Template','weight','CNY',101);
SET @template=LAST_INSERT_ID();
INSERT INTO product_shipping_templates(merchant_id,product_id,template_id) VALUES(101,@a,@template);
SQL
fi
python3 ../tests/admin_catalog_detail_http.py
# Formal linked-image read; only synthetic fixtures, after previous assertions.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
SET @a=(SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-A');
SET @b=(SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-B');
SET @c=(SELECT id FROM products WHERE merchant_id=102 AND spu_code='CI-EXPANDED-C');
SET @key=(SELECT object_key FROM catalog_image_assets WHERE merchant_id=101 ORDER BY id DESC LIMIT 1);
SET @foreign=(SELECT object_key FROM catalog_image_assets WHERE merchant_id=102 ORDER BY id DESC LIMIT 1);
UPDATE products SET cover_key='demo-products/apple.jpg' WHERE id=@a;
UPDATE products SET cover_key=@foreign WHERE id=@b;
UPDATE product_skus SET image_key=@key WHERE merchant_id=101 AND sku_code='CI-EXPANDED-SKU-1';
INSERT INTO product_media(merchant_id,product_id,media_kind,object_key,alt_text) VALUES
(101,@a,'image','demo-products/apple.jpg','Linked legacy'),
(101,@a,'video','demo-products/apple.jpg','Not an image'),
(102,@c,'image','demo-products/banana.jpg','Other product');
SQL
fi
python3 ../tests/admin_catalog_linked_image_http.py

# A-MSG-02A: after all earlier V2 regressions, isolated CI only.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/029_app_messaging.sql
  php ../tests/app_messaging_service.php
  php ../tests/app_messaging_write.php
  php ../tests/app_messaging_concurrency.php
  bash ../tests/app_messaging_restore.sh
fi

# A-MSG-05A: run after the prior full candidate restore proof.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
INSERT INTO app_notifications(public_id,publisher_user_id,publish_key,title,body_text,published_at) VALUES
('admin-notice-literal',992001,'admin-literal','CI %_! notice','Synthetic literal body','2090-01-01 00:00:00'),
('admin-notice-zero',992001,'admin-zero','CI Zero','Synthetic zero body','2090-01-01 00:00:00');
INSERT INTO app_notification_inbox(user_id,notification_id,read_at)
SELECT 992002,id,'2026-01-01 00:00:00' FROM app_notifications WHERE public_id='admin-notice-literal';
INSERT INTO app_notification_inbox(user_id,notification_id)
SELECT 992003,id FROM app_notifications WHERE public_id='admin-notice-literal';
SQL
fi
python3 ../tests/admin_notification_http.py

# A-CATALOG-01A isolated real MySQL candidate; no production switch.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  php ../tests/consumer_catalog_read.php
fi

# A-CATALOG-01B isolated HTTP, first verify default closed.
python3 ../tests/consumer_catalog_http.py disabled
python3 ../tests/consumer_directory_http.py disabled
kill "$pid"
wait "$pid" 2>/dev/null || true
export VALUE_PUBLIC_CATALOG_ENABLED=1
php -S 127.0.0.1:18761 -t public ../tests/router.php >"$work/server-catalog.log" 2>&1 &
pid=$!
for i in $(seq 1 15); do if curl -fsS -H 'Accept: application/json' http://127.0.0.1:18761/api/v1/health >/dev/null 2>&1; then break; fi; sleep 1; done
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci <<'SQL'
UPDATE merchants SET status=1,review_status='approved',approved_at='2020-01-01',closed_at=NULL WHERE id=101;
UPDATE product_categories c JOIN products p ON p.merchant_id=c.merchant_id AND p.category_id=c.id SET c.visibility=1 WHERE p.merchant_id=101 AND p.spu_code='CI-EXPANDED-A';
SET @a=(SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-A');
SET @b=(SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-B');
SET @s=(SELECT id FROM product_skus WHERE merchant_id=101 AND sku_code='CI-EXPANDED-SKU-1');
SET @key=(SELECT image_key FROM product_skus WHERE id=@s);
UPDATE products SET status=1,review_status='approved',published_at='2020-01-01',cover_key=@key WHERE id=@a;
UPDATE products SET status=0,review_status='approved',published_at='2020-01-01',cover_key=@key WHERE id=@b;
UPDATE product_skus SET sale_status=1 WHERE id=@s;
UPDATE stores SET status=1,closed_at=NULL WHERE merchant_id=101 AND id=101;
UPDATE inventory SET quantity=8,reserved_quantity=2 WHERE merchant_id=101 AND store_id=101 AND sku_id=@s;
SQL
  export VALUE_CI_PUBLIC_PRODUCT="$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-A'")"
  export VALUE_CI_HIDDEN_PRODUCT="$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT id FROM products WHERE merchant_id=101 AND spu_code='CI-EXPANDED-B'")"
  export VALUE_CI_PUBLIC_SHA="$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT a.content_sha256 FROM catalog_image_assets a JOIN products p ON p.merchant_id=a.merchant_id AND BINARY p.cover_key=a.object_key WHERE p.id=$VALUE_CI_PUBLIC_PRODUCT")"
fi
python3 ../tests/consumer_catalog_http.py enabled
python3 ../tests/consumer_directory_http.py enabled
# A-CATALOG-STATUS-01: formal approve/publish/unpublish HTTP while public product is on shelf.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  python3 ../tests/catalog_product_status_http.py
fi
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci -e "UPDATE products SET status=0 WHERE id=$VALUE_CI_PUBLIC_PRODUCT"
  python3 ../tests/consumer_catalog_http.py revoked
  python3 ../tests/consumer_directory_http.py revoked
fi
unset VALUE_PUBLIC_CATALOG_ENABLED

# A-CATALOG-03A isolated real MySQL, no public write routes.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  (
    docker exec -i "$DB_CONTAINER" mysql -uroot -e "GRANT DELETE ON value_ecommerce_ci.shopping_cart_items TO 'ci_app'@'%'"
    trap 'docker exec -i "$DB_CONTAINER" mysql -uroot -e "REVOKE DELETE ON value_ecommerce_ci.shopping_cart_items FROM '\''ci_app'\''@'\''%'\''"' EXIT
    php ../tests/consumer_cart.php
  )
fi

# R1-02A isolated stock maintenance candidate.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  php ../tests/inventory_maintenance.php
fi

# R1-02B audited stock adjustment; isolated candidate only.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  php ../tests/inventory_adjustment.php
  php ../tests/inventory_adjustment_concurrency.php
  # Install the opt-in payment constraint using the isolated migration account, not ci_app.
  test "${RUNNER_ENVIRONMENT:-}" = github-hosted
  test "$(docker inspect -f '{{.Config.Image}}' "$DB_CONTAINER")" = mysql:5.7.44
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/payment-gates/001_global_provider_reference.sql
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/refund-gates/001_global_out_refund_no.sql
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/refund-gates/002_global_provider_refund_id.sql
  php ../tests/consumer_order_checkout.php
  php ../tests/consumer_checkout_concurrency.php
fi

# A-C-DEP-01..04: invoice issue lock + support/browse/store favorites for C sync.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/032_c_dep_support_browse_store.sql
  php ../tests/order_invoice_service.php
  php ../tests/order_invoice_concurrency.php
  (
    docker exec -i "$DB_CONTAINER" mysql -uroot -e "GRANT DELETE ON value_ecommerce_ci.browsing_history TO 'ci_app'@'%'; GRANT DELETE ON value_ecommerce_ci.store_favorites TO 'ci_app'@'%'"
    trap 'docker exec -i "$DB_CONTAINER" mysql -uroot -e "REVOKE DELETE ON value_ecommerce_ci.browsing_history FROM '\''ci_app'\''@'\''%'\''; REVOKE DELETE ON value_ecommerce_ci.store_favorites FROM '\''ci_app'\''@'\''%'\''"' EXIT
    php ../tests/c_dep_support_browse_store.php
  )
fi

# A-C-DEP-05/06 + task evidence / product review moderation for C sync.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/033_c_dep_video_local_life_review.sql
  # Private video HTTP acceptance, disposable CI storage.
  if ! command -v ffmpeg >/dev/null; then
    sudo apt-get update -qq
    sudo apt-get install -y ffmpeg
  fi
  export VALUE_VIDEO_STORAGE_ROOT="$work/private-video"
  mkdir -p "$VALUE_VIDEO_STORAGE_ROOT/videos"
  export VALUE_CI_VIDEO_FIXTURE="$VALUE_VIDEO_STORAGE_ROOT/videos/ci-cdep2.mp4"
  ffmpeg -hide_banner -loglevel error -y \
    -f lavfi -i "testsrc2=size=640x360:rate=25" \
    -t 30 -c:v mpeg4 -q:v 1 -pix_fmt yuv420p \
    -movflags +faststart "$VALUE_CI_VIDEO_FIXTURE"
  php ../tests/c_dep_video_local_life_review.php
  (
    php -S 127.0.0.1:18762 -t public ../tests/router.php \
      >"$work/video-http.log" 2>&1 &
    video_pid=$!
    trap 'kill "$video_pid" 2>/dev/null || true' EXIT
    ready=0
    for attempt in $(seq 1 30); do
      if curl -fsS http://127.0.0.1:18762/api/v1/health >/dev/null; then
        ready=1
        break
      fi
      sleep 1
    done
    test "$ready" = 1
    python3 ../tests/video_playback_http.py
    # Verify that unpublishing prevents subsequent media requests.
    docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci \
      -e "UPDATE video_content SET state='draft' WHERE id=997401"
    VIDEO_EXPECT_UNPUBLISHED=1 python3 ../tests/video_playback_http.py
    docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci \
      -e "UPDATE video_content SET state='published' WHERE id=997401"
    VIDEO_EXPECT_RESTORED=1 python3 ../tests/video_playback_http.py
  )
  php ../tests/video_private_storage.php
  php ../tests/video_stream_response.php
  php ../tests/video_private_writer.php
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/034_video_draft_assets.sql
  php ../tests/video_draft_assets.php
  php ../tests/video_review_submission.php
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/035_video_review_decisions.sql
  php ../tests/video_review_decision.php
  docker exec -i "$DB_CONTAINER" mysql -uroot value_ecommerce_ci < ../database/upgrade-candidates/036_video_publication_events.sql
  export VALUE_VIDEO_FFPROBE_BIN="$(command -v ffprobe)"
  test -x "$VALUE_VIDEO_FFPROBE_BIN"
  php ../tests/video_media_inspection.php
  php ../tests/video_publication.php
  read -r VALUE_CI_VIDEO_UPLOAD_VERSION VALUE_CI_VIDEO_REJECT_VERSION VALUE_CI_VIDEO_RESUBMIT_VERSION <<< "$(php ../tests/seed_video_upload_http.php)"
  export VALUE_CI_VIDEO_UPLOAD_VERSION VALUE_CI_VIDEO_REJECT_VERSION VALUE_CI_VIDEO_RESUBMIT_VERSION
  export VALUE_CI_OTHER_VIDEO_VERSION="$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT id FROM video_versions WHERE merchant_id=997401 AND version_key='asset-v2' LIMIT 1")"
  test -n "$VALUE_CI_VIDEO_UPLOAD_VERSION"
  test -n "$VALUE_CI_VIDEO_REJECT_VERSION"
  test -n "$VALUE_CI_VIDEO_RESUBMIT_VERSION"
  test -n "$VALUE_CI_OTHER_VIDEO_VERSION"
  export VALUE_VIDEO_MAX_UPLOAD_BYTES="$(( $(stat -c%s "$VALUE_CI_VIDEO_FIXTURE") + 1024 ))"
  (
    run_upload_server() {
      php -d upload_max_filesize=64M -d post_max_size=65M \
        -S 127.0.0.1:18763 -t public ../tests/router.php \
        >"$work/video-upload-http.log" 2>&1 &
      upload_pid=$!
      ready=0
      for attempt in $(seq 1 30); do
        if curl -fsS http://127.0.0.1:18763/api/v1/health >/dev/null; then
          ready=1
          break
        fi
        sleep 1
      done
      test "$ready" = 1
    }
    trap 'if [[ -n "${upload_pid:-}" ]]; then kill "$upload_pid" 2>/dev/null || true; fi' EXIT
    export VALUE_VIDEO_UPLOAD_ENABLED=0
    run_upload_server
    VIDEO_UPLOAD_TEST_DISABLED=1 python3 ../tests/video_upload_http.py
    kill "$upload_pid"
    wait "$upload_pid" 2>/dev/null || true
    export VALUE_VIDEO_UPLOAD_ENABLED=1
    export VALUE_VIDEO_REVIEW_SUBMIT_ENABLED=1
    export VALUE_VIDEO_REVIEW_DECIDE_ENABLED=1
    export VALUE_VIDEO_PUBLICATION_ENABLED=1
    run_upload_server
    python3 ../tests/video_upload_http.py
    python3 ../tests/video_lifecycle_http.py
    export VALUE_CI_VIDEO_LIFECYCLE_REVIEW="$(docker exec -i "$DB_CONTAINER" mysql -uroot -N -B value_ecommerce_ci -e "SELECT CAST(id AS CHAR) FROM video_review_requests WHERE request_key='ci-lifecycle-http-review' LIMIT 1")"
    test -n "$VALUE_CI_VIDEO_LIFECYCLE_REVIEW"
    python3 ../tests/video_reject_concurrency_http.py
  )
  unset VALUE_VIDEO_MAX_UPLOAD_BYTES
fi

# R1-02C review decision evidence, no publication grant.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  php ../tests/merchant_catalog_review_decision.php
fi

# R1-02D transfer approved candidate into isolated platform draft only.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  php ../tests/merchant_catalog_draft_transfer.php
fi

# R1-02E3 last isolated CI fixture, commits synthetic rows only in disposable DB.
if [[ "${VALUE_CI_USE_V2:-0}" == 1 ]]; then
  php ../tests/merchant_catalog_creation_e2e.php
fi
