#!/usr/bin/env bash
set -euo pipefail
: "${DB_CONTAINER:?isolated CI container required}"
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B --default-character-set=utf8mb4 value_ecommerce_ci "$@"; }
db -e 'SELECT VERSION()' | grep '^5[.]7[.]'
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 91
test "$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")" = 873
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 169
# Add non-executing parent fixtures before the legacy projection snapshot.
db <<'SQL'
INSERT INTO voucher_dispatch_batches(batch_key,actor_user_id,planned_units) VALUES('ci-v203-parent',1,10);
INSERT INTO voucher_lifecycle_intents(account_id,batch_id,event_key,actor_user_id,event_kind,planned_units)
SELECT (SELECT MIN(id) FROM voucher_accounts),id,'ci-v203-parent',1,'release',1 FROM voucher_dispatch_batches WHERE batch_key='ci-v203-parent';
INSERT INTO rank_review_requests(user_id,actor_user_id,version_id,target_ordinal,request_key)
SELECT 1,1,version_id,ordinal,'ci-v203-parent' FROM rank_definitions ORDER BY version_id,ordinal LIMIT 1;
SQL
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
db -e "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name" > "$tmp/tables"
snapshot() {
  local table cols pk suffix=$1
  while IFS= read -r table; do
    cols=$(db -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='$table'")
    if [[ "$suffix" == before ]]; then printf '%s' "$cols" > "$tmp/$table.cols"; else cols=$(cat "$tmp/$table.cols"); fi
    pk=$(db -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='$table' AND constraint_name='PRIMARY'")
    test "$pk" != NULL
    db -e "SELECT $cols FROM $table ORDER BY $pk" > "$tmp/$table.$suffix"
    if [[ "$suffix" != before ]]; then cmp "$tmp/$table.before" "$tmp/$table.$suffix"; fi
  done < "$tmp/tables"
}
snapshot before
db < services/backend/database/upgrade-candidates/018_core_business_drafts.sql
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 116
test "$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")" = 1139
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 227
snapshot migrated
db <<'SQL'
INSERT INTO contribution_policy_versions(id,version_key,policy_name,config_hash,actor_user_id) VALUES(200,'ci-v203','Synthetic policy',REPEAT('a',64),1);
INSERT INTO contribution_review_drafts(id,account_id,policy_version_id,actor_user_id,request_key,event_kind) SELECT 200,MIN(id),200,1,'ci-review','manual_review' FROM contribution_accounts;
INSERT INTO contribution_review_evidence(account_id,review_id,actor_user_id,evidence_key,evidence_kind,evidence_hash) SELECT account_id,id,1,'ci-evidence','synthetic',REPEAT('a',64) FROM contribution_review_drafts WHERE id=200;
INSERT INTO voucher_policy_versions(id,version_key,policy_name,config_hash,actor_user_id) VALUES(200,'ci-v203','Synthetic voucher',REPEAT('b',64),1);
INSERT INTO voucher_batch_review_drafts(batch_id,policy_version_id,actor_user_id,request_key) SELECT MIN(id),200,1,'ci-review' FROM voucher_dispatch_batches;
INSERT INTO voucher_intent_review_events(account_id,intent_id,actor_user_id,event_key,event_kind,evidence_hash) SELECT account_id,id,1,'ci-evidence','review_draft',REPEAT('b',64) FROM voucher_lifecycle_intents WHERE event_key='ci-v203-parent';
INSERT INTO rank_review_evidence(user_id,request_id,actor_user_id,evidence_key,evidence_kind,evidence_hash) SELECT user_id,id,1,'ci-evidence','synthetic',REPEAT('c',64) FROM rank_review_requests WHERE request_key='ci-v203-parent';
INSERT INTO rank_review_events(user_id,request_id,actor_user_id,event_key,event_kind) SELECT user_id,id,1,'ci-event','review_draft' FROM rank_review_requests WHERE request_key='ci-v203-parent';
INSERT INTO referral_binding_requests(user_id,referrer_user_id,actor_user_id,request_key) VALUES(2,1,1,'ci-referral');
INSERT INTO provider_onboarding_drafts(id,provider_id,applicant_user_id,actor_user_id,request_key,organization_name) VALUES(200,1,1,1,'ci-provider','Synthetic org');
INSERT INTO provider_onboarding_documents(provider_id,request_id,document_kind,private_object_key,content_hash) VALUES(1,200,'license','ci-only',REPEAT('d',64));
INSERT INTO provider_region_change_drafts(provider_id,region_id,actor_user_id,request_key,operation_kind) VALUES(1,3,1,'ci-region','assign');
INSERT INTO provider_merchant_assignment_drafts(provider_id,region_id,merchant_id,actor_user_id,request_key,assignment_kind) VALUES(1,3,1,1,'ci-assignment','service');
INSERT INTO team_membership_change_drafts(provider_id,team_id,user_id,actor_user_id,request_key,operation_kind) VALUES(1,1,2,1,'ci-team','join');
INSERT INTO store_staff_assignment_drafts(merchant_id,store_id,user_id,role_id,actor_user_id,request_key,operation_kind) SELECT merchant_id,1,user_id,role_id,1,'ci-staff','assign' FROM merchant_members WHERE merchant_id=1 ORDER BY user_id,role_id LIMIT 1;
INSERT INTO store_staff_permission_drafts(merchant_id,store_id,user_id,role_id,actor_user_id,request_key,permission_code,operation_kind) SELECT merchant_id,1,user_id,role_id,1,'ci-permission','store.pickup.review','grant' FROM merchant_members WHERE merchant_id=1 ORDER BY user_id,role_id LIMIT 1;
INSERT INTO supplier_contacts(merchant_id,supplier_id,contact_name,actor_user_id) VALUES(1,1,'Synthetic contact',1);
INSERT INTO supplier_qualification_drafts(merchant_id,supplier_id,actor_user_id,request_key,document_kind,private_object_key,content_hash) VALUES(1,1,1,'ci-doc','license','ci-only',REPEAT('e',64));
INSERT INTO supplier_offer_drafts(id,merchant_id,supplier_id,sku_id,actor_user_id,offer_key,quoted_unit_cost,currency_code) VALUES(200,1,1,1,1,'ci-offer',7.50,'CNY');
INSERT INTO purchase_order_drafts(id,merchant_id,supplier_id,store_id,actor_user_id,request_key,currency_code) VALUES(200,1,1,1,1,'ci-purchase','CNY');
INSERT INTO purchase_order_draft_items(merchant_id,supplier_id,purchase_order_id,sku_id,offer_id,quantity,unit_cost_snapshot,currency_code) VALUES(1,1,200,1,200,2,7.50,'CNY');
INSERT INTO promotion_campaign_drafts(id,merchant_id,actor_user_id,campaign_key,campaign_name,campaign_kind,config_hash) VALUES(200,1,1,'ci-campaign','Synthetic campaign','coupon',REPEAT('f',64));
INSERT INTO promotion_product_links(merchant_id,campaign_id,product_id) VALUES(1,200,1);
INSERT INTO commerce_coupon_template_drafts(merchant_id,campaign_id,actor_user_id,template_key,title,coupon_kind) VALUES(1,200,1,'ci-coupon','Synthetic coupon','amount');
INSERT INTO reconciliation_review_events(merchant_id,order_id,reconciliation_id,actor_user_id,event_key,event_kind,evidence_hash) SELECT merchant_id,order_id,id,1,'ci-review','review_draft',REPEAT('a',64) FROM reconciliation_drafts WHERE request_key='ci-recon' AND merchant_id=1;
SQL
reject() { local result; if result=$(db -e "$1" 2>&1); then echo 'Unexpected accepted relationship' >&2; exit 1; fi; grep -q "ERROR $2" <<< "$result"; }
reject "INSERT INTO contribution_policy_versions(version_key,policy_name,config_hash,actor_user_id) VALUES('ci-invalid','Synthetic',REPEAT('a',64),999999)" 1452
reject "INSERT INTO contribution_review_drafts(account_id,policy_version_id,actor_user_id,request_key,event_kind) VALUES(999999,200,1,'bad','manual_review')" 1452
reject "INSERT INTO contribution_review_evidence(account_id,review_id,actor_user_id,evidence_key,evidence_kind,evidence_hash) VALUES(999999,200,1,'bad','synthetic',REPEAT('a',64))" 1452
reject "INSERT INTO voucher_policy_versions(version_key,policy_name,config_hash,actor_user_id) VALUES('ci-v203','duplicate',REPEAT('b',64),1)" 1062
reject "INSERT INTO voucher_batch_review_drafts(batch_id,policy_version_id,actor_user_id,request_key) VALUES(999999,200,1,'bad')" 1452
reject "INSERT INTO voucher_intent_review_events(account_id,intent_id,actor_user_id,event_key,event_kind,evidence_hash) VALUES(999999,999999,1,'bad','review_draft',REPEAT('b',64))" 1452
reject "INSERT INTO rank_review_evidence(user_id,request_id,actor_user_id,evidence_key,evidence_kind,evidence_hash) VALUES(2,999999,1,'bad','synthetic',REPEAT('c',64))" 1452
reject "INSERT INTO rank_review_events(user_id,request_id,actor_user_id,event_key,event_kind) VALUES(999999,999999,1,'bad','review_draft')" 1452
reject "INSERT INTO referral_binding_requests(user_id,referrer_user_id,actor_user_id,request_key) VALUES(2,999999,1,'bad')" 1452
reject "INSERT INTO provider_onboarding_drafts(provider_id,applicant_user_id,actor_user_id,request_key,organization_name) VALUES(999999,1,1,'bad','Synthetic')" 1452
reject "INSERT INTO provider_onboarding_documents(provider_id,request_id,document_kind,private_object_key,content_hash) VALUES(2,200,'license','bad',REPEAT('d',64))" 1452
reject "INSERT INTO provider_region_change_drafts(provider_id,region_id,actor_user_id,request_key,operation_kind) VALUES(1,999999,1,'bad','assign')" 1452
reject "INSERT INTO provider_merchant_assignment_drafts(provider_id,region_id,merchant_id,actor_user_id,request_key,assignment_kind) VALUES(2,3,1,1,'bad','service')" 1452
reject "INSERT INTO team_membership_change_drafts(provider_id,team_id,user_id,actor_user_id,request_key,operation_kind) VALUES(2,1,2,1,'bad','join')" 1452
reject "INSERT INTO store_staff_assignment_drafts(merchant_id,store_id,user_id,role_id,actor_user_id,request_key,operation_kind) VALUES(2,1,1,1,1,'bad','assign')" 1452
reject "INSERT INTO store_staff_permission_drafts(merchant_id,store_id,user_id,role_id,actor_user_id,request_key,permission_code,operation_kind) VALUES(2,1,1,1,1,'bad','store.pickup.review','grant')" 1452
reject "INSERT INTO supplier_contacts(merchant_id,supplier_id,contact_name,actor_user_id) VALUES(2,1,'bad',1)" 1452
reject "INSERT INTO supplier_qualification_drafts(merchant_id,supplier_id,actor_user_id,request_key,document_kind,private_object_key,content_hash) VALUES(2,1,1,'bad','license','bad',REPEAT('e',64))" 1452
reject "INSERT INTO supplier_offer_drafts(merchant_id,supplier_id,sku_id,actor_user_id,offer_key,quoted_unit_cost,currency_code) VALUES(1,1,2,1,'bad',1,'CNY')" 1452
reject "INSERT INTO purchase_order_drafts(merchant_id,supplier_id,store_id,actor_user_id,request_key,currency_code) VALUES(1,1,2,1,'bad','CNY')" 1452
reject "INSERT INTO purchase_order_draft_items(merchant_id,supplier_id,purchase_order_id,sku_id,offer_id,quantity,unit_cost_snapshot,currency_code) VALUES(1,3,200,1,200,2,7.50,'CNY')" 1452
reject "INSERT INTO promotion_campaign_drafts(merchant_id,actor_user_id,campaign_key,campaign_name,campaign_kind,config_hash) VALUES(1,1,'ci-campaign','duplicate','coupon',REPEAT('f',64))" 1062
reject "INSERT INTO promotion_product_links(merchant_id,campaign_id,product_id) VALUES(1,200,2)" 1452
reject "INSERT INTO commerce_coupon_template_drafts(merchant_id,campaign_id,actor_user_id,template_key,title,coupon_kind) VALUES(2,200,1,'bad','Synthetic','amount')" 1452
reject "INSERT INTO reconciliation_review_events(merchant_id,order_id,reconciliation_id,actor_user_id,event_key,event_kind,evidence_hash) VALUES(2,100,999999,1,'bad','review_draft',REPEAT('a',64))" 1452
test "$(db -e 'SELECT COUNT(*) FROM contribution_policy_versions')" = 1
test "$(db -e 'SELECT COUNT(*) FROM contribution_review_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM contribution_review_evidence')" = 1
test "$(db -e 'SELECT COUNT(*) FROM voucher_policy_versions')" = 1
test "$(db -e 'SELECT COUNT(*) FROM voucher_batch_review_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM voucher_intent_review_events')" = 1
test "$(db -e 'SELECT COUNT(*) FROM rank_review_evidence')" = 1
test "$(db -e 'SELECT COUNT(*) FROM rank_review_events')" = 1
test "$(db -e 'SELECT COUNT(*) FROM referral_binding_requests')" = 1
test "$(db -e 'SELECT COUNT(*) FROM provider_onboarding_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM provider_onboarding_documents')" = 1
test "$(db -e 'SELECT COUNT(*) FROM provider_region_change_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM provider_merchant_assignment_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM team_membership_change_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM store_staff_assignment_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM store_staff_permission_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM supplier_contacts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM supplier_qualification_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM supplier_offer_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM purchase_order_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM purchase_order_draft_items')" = 1
test "$(db -e 'SELECT COUNT(*) FROM promotion_campaign_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM promotion_product_links')" = 1
test "$(db -e 'SELECT COUNT(*) FROM commerce_coupon_template_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM reconciliation_review_events')" = 1
test "$(db -e "SELECT COUNT(*) FROM contribution_policy_versions WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM contribution_review_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM voucher_policy_versions WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM voucher_batch_review_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM referral_binding_requests WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM provider_onboarding_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM provider_region_change_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM provider_merchant_assignment_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM team_membership_change_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM store_staff_assignment_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM store_staff_permission_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM supplier_qualification_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM supplier_offer_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM purchase_order_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM promotion_campaign_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM commerce_coupon_template_drafts WHERE state='draft'")" = 1
test "$(db -e 'SELECT unit_cost_snapshot FROM purchase_order_draft_items')" = 7.50
snapshot after
echo 'DB-V2-03: 116 tables, 1139 columns, 227 foreign keys; 91 prior table projections unchanged; 25 negative constraints rejected and 25 candidate table synthetic writes passed'
