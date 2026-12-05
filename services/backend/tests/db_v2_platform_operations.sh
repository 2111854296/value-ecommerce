#!/usr/bin/env bash
set -euo pipefail
: "${DB_CONTAINER:?isolated CI container required}"
db() { docker exec -i "$DB_CONTAINER" mysql -uroot -N -B --default-character-set=utf8mb4 value_ecommerce_ci "$@"; }
db -e 'SELECT VERSION()' | grep '^5[.]7[.]'
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 116
test "$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")" = 1139
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 227
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
db -e "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name" > "$tmp/tables"
snapshot() {
  local table cols pk suffix=$1
  while IFS= read -r table; do
    if [[ "$suffix" == before ]]; then
      cols=$(db -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='$table'")
      printf '%s' "$cols" > "$tmp/$table.cols"
    else cols=$(cat "$tmp/$table.cols"); fi
    pk=$(db -e "SELECT GROUP_CONCAT(CONCAT(CHAR(96),column_name,CHAR(96)) ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='$table' AND constraint_name='PRIMARY'")
    test "$pk" != NULL
    db -e "SELECT $cols FROM $table ORDER BY $pk" > "$tmp/$table.$suffix"
    if [[ "$suffix" != before ]]; then cmp "$tmp/$table.before" "$tmp/$table.$suffix"; fi
  done < "$tmp/tables"
}
snapshot before
db < services/backend/database/upgrade-candidates/019_platform_operations_drafts.sql
test "$(db -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")" = 143
test "$(db -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE()")" = 1407
test "$(db -e "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE()")" = 279
snapshot migrated
db <<'SQL'
INSERT INTO merchant_settlement_batch_drafts(id,merchant_id,actor_user_id,batch_key,currency_code,period_start,period_end) VALUES(300,1,1,'ci-settlement','CNY','2026-01-01','2026-02-01');
INSERT INTO merchant_settlement_order_drafts(id,merchant_id,batch_id,order_id,reconciliation_id,order_amount_snapshot,reported_amount_snapshot,currency_code,actor_user_id) SELECT 300,merchant_id,300,order_id,id,order_amount_snapshot,reported_amount,'CNY',1 FROM reconciliation_drafts WHERE merchant_id=1 AND request_key='ci-recon';
INSERT INTO settlement_adjustment_drafts(merchant_id,batch_id,settlement_order_id,actor_user_id,request_key,adjustment_kind,direction,proposed_amount,currency_code) VALUES(1,300,300,1,'ci-adjust','manual_review','decrease',1.25,'CNY');
INSERT INTO settlement_review_events(merchant_id,batch_id,actor_user_id,event_key,event_kind,evidence_hash) VALUES(1,300,1,'ci-event','review_draft',REPEAT('a',64));
INSERT INTO merchant_payout_request_drafts(id,merchant_id,batch_id,actor_user_id,request_key,requested_amount,currency_code) VALUES(300,1,300,1,'ci-payout',10,'CNY');
INSERT INTO payout_review_events(merchant_id,payout_request_id,actor_user_id,event_key,event_kind,evidence_hash) VALUES(1,300,1,'ci-review','review_draft',REPEAT('b',64));
INSERT INTO finance_export_request_drafts(merchant_id,actor_user_id,request_key,report_kind,filter_hash) VALUES(1,1,'ci-report','reconciliation',REPEAT('c',64));
INSERT INTO support_ticket_drafts(id,merchant_id,order_id,buyer_id,ticket_key,category_code,subject) VALUES(300,1,100,1,'ci-ticket','delivery','Synthetic ticket');
INSERT INTO support_ticket_messages(id,merchant_id,ticket_id,sender_user_id,message_key,message_kind,body_text) VALUES(300,1,300,1,'ci-message','text','Synthetic message');
INSERT INTO support_message_attachments(merchant_id,ticket_id,message_id,private_object_key,media_kind,content_hash) VALUES(1,300,300,'ci-only','image',REPEAT('d',64));
INSERT INTO support_assignment_drafts(merchant_id,ticket_id,assignee_user_id,role_id,actor_user_id,request_key) SELECT merchant_id,300,user_id,role_id,1,'ci-assign' FROM merchant_members WHERE merchant_id=1 ORDER BY user_id,role_id LIMIT 1;
INSERT INTO support_ticket_events(merchant_id,ticket_id,actor_user_id,event_key,event_kind) VALUES(1,300,1,'ci-event','review_draft');
INSERT INTO notification_template_drafts(id,template_key,revision,channel_kind,title_template,body_template,actor_user_id) VALUES(300,'ci-notice',1,'in_app','Synthetic','Synthetic body',1);
INSERT INTO notification_delivery_drafts(id,user_id,template_id,actor_user_id,delivery_key,channel_kind,payload_hash) VALUES(300,1,300,1,'ci-notice','in_app',REPEAT('e',64));
INSERT INTO notification_delivery_events(user_id,delivery_id,event_key,event_kind,source_kind) VALUES(1,300,'ci-event','draft_observed','synthetic');
INSERT INTO user_notification_preferences(user_id,channel_kind,topic_code,enabled_preference) VALUES(1,'in_app','order',1);
INSERT INTO permission_definition_drafts(id,scope,permission_code,permission_name,resource_code,action_code,actor_user_id) VALUES(300,'merchant','catalog.review','Synthetic permission','catalog','review',1);
INSERT INTO role_permission_change_drafts(scope,role_id,permission_id,actor_user_id,request_key,operation_kind) SELECT scope,id,300,1,'ci-role','grant' FROM roles WHERE scope='merchant' ORDER BY id LIMIT 1;
INSERT INTO merchant_role_change_drafts(merchant_id,user_id,scope,role_id,actor_user_id,request_key,operation_kind) SELECT 1,1,scope,id,1,'ci-member-role','assign' FROM roles WHERE scope='merchant' ORDER BY id LIMIT 1;
INSERT INTO merchant_audit_event_records(merchant_id,actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES(1,1,'ci-audit','catalog','1','review','draft',REPEAT('f',64));
INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES(1,'ci-platform-audit','role','1','review','draft',REPEAT('a',64));
INSERT INTO system_config_version_drafts(config_key,revision,config_hash,actor_user_id) VALUES('ci-config',1,REPEAT('b',64),1);
INSERT INTO return_shipment_drafts(id,merchant_id,order_id,refund_request_id,actor_user_id,return_key) VALUES(300,1,100,100,1,'ci-return');
INSERT INTO return_shipment_item_drafts(merchant_id,order_id,refund_request_id,return_shipment_id,order_item_id,quantity) SELECT merchant_id,order_id,refund_request_id,300,order_item_id,1 FROM order_refund_items WHERE merchant_id=1 AND order_id=100 AND refund_request_id=100 LIMIT 1;
INSERT INTO order_pickup_review_drafts(merchant_id,order_id,store_id,actor_user_id,request_key) VALUES(1,100,1,1,'ci-pickup');
INSERT INTO commerce_coupon_claim_drafts(id,merchant_id,template_id,user_id,request_key) SELECT 300,merchant_id,id,1,'ci-claim' FROM commerce_coupon_template_drafts WHERE merchant_id=1 AND template_key='ci-coupon';
INSERT INTO commerce_coupon_use_drafts(merchant_id,order_id,buyer_id,claim_id,request_key) VALUES(1,100,1,300,'ci-use');
SQL
reject() { local result; if result=$(db -e "$1" 2>&1); then echo 'Unexpected accepted relationship' >&2; exit 1; fi; grep -q "ERROR $2" <<< "$result"; }
reject "INSERT INTO merchant_settlement_batch_drafts(merchant_id,actor_user_id,batch_key,currency_code,period_start,period_end) VALUES(999999,1,'bad','CNY','2026-01-01','2026-02-01')" 1452
reject "INSERT INTO merchant_settlement_order_drafts(merchant_id,batch_id,order_id,reconciliation_id,order_amount_snapshot,reported_amount_snapshot,currency_code,actor_user_id) VALUES(2,300,100,999999,25,0,'CNY',1)" 1452
reject "INSERT INTO settlement_adjustment_drafts(merchant_id,batch_id,settlement_order_id,actor_user_id,request_key,adjustment_kind,direction,proposed_amount,currency_code) VALUES(2,300,300,1,'bad','manual_review','decrease',1,'CNY')" 1452
reject "INSERT INTO settlement_review_events(merchant_id,batch_id,actor_user_id,event_key,event_kind,evidence_hash) VALUES(2,300,1,'bad','review_draft',REPEAT('a',64))" 1452
reject "INSERT INTO merchant_payout_request_drafts(merchant_id,batch_id,actor_user_id,request_key,requested_amount,currency_code) VALUES(2,300,1,'bad',10,'CNY')" 1452
reject "INSERT INTO payout_review_events(merchant_id,payout_request_id,actor_user_id,event_key,event_kind,evidence_hash) VALUES(2,300,1,'bad','review_draft',REPEAT('b',64))" 1452
reject "INSERT INTO finance_export_request_drafts(merchant_id,actor_user_id,request_key,report_kind,filter_hash) VALUES(1,999999,'bad','reconciliation',REPEAT('c',64))" 1452
reject "INSERT INTO support_ticket_drafts(merchant_id,order_id,buyer_id,ticket_key,category_code,subject) VALUES(1,100,2,'bad','delivery','Bad buyer')" 1452
reject "INSERT INTO support_ticket_messages(merchant_id,ticket_id,sender_user_id,message_key,message_kind) VALUES(2,300,1,'bad','text')" 1452
reject "INSERT INTO support_message_attachments(merchant_id,ticket_id,message_id,private_object_key,media_kind,content_hash) VALUES(2,300,300,'bad','image',REPEAT('d',64))" 1452
reject "INSERT INTO support_assignment_drafts(merchant_id,ticket_id,assignee_user_id,role_id,actor_user_id,request_key) VALUES(1,300,999999,1,1,'bad')" 1452
reject "INSERT INTO support_ticket_events(merchant_id,ticket_id,actor_user_id,event_key,event_kind) VALUES(2,300,1,'bad','review_draft')" 1452
reject "INSERT INTO notification_template_drafts(template_key,revision,channel_kind,title_template,body_template,actor_user_id) VALUES('ci-notice',1,'in_app','Duplicate','Duplicate',1)" 1062
reject "INSERT INTO notification_delivery_drafts(user_id,template_id,actor_user_id,delivery_key,channel_kind,payload_hash) VALUES(999999,300,1,'bad','in_app',REPEAT('e',64))" 1452
reject "INSERT INTO notification_delivery_events(user_id,delivery_id,event_key,event_kind,source_kind) VALUES(2,300,'bad','draft_observed','synthetic')" 1452
reject "INSERT INTO user_notification_preferences(user_id,channel_kind,topic_code,enabled_preference) VALUES(999999,'in_app','order',1)" 1452
reject "INSERT INTO permission_definition_drafts(scope,permission_code,permission_name,resource_code,action_code,actor_user_id) VALUES('merchant','catalog.review','Duplicate','catalog','review',1)" 1062
reject "INSERT INTO role_permission_change_drafts(scope,role_id,permission_id,actor_user_id,request_key,operation_kind) VALUES('platform',1,300,1,'bad','grant')" 1452
reject "INSERT INTO merchant_role_change_drafts(merchant_id,user_id,scope,role_id,actor_user_id,request_key,operation_kind) VALUES(1,1,'merchant',999999,1,'bad','assign')" 1452
reject "INSERT INTO merchant_audit_event_records(merchant_id,actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES(999999,1,'bad','catalog','1','review','draft',REPEAT('f',64))" 1452
reject "INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES(999999,'bad','role','1','review','draft',REPEAT('a',64))" 1452
reject "INSERT INTO system_config_version_drafts(config_key,revision,config_hash,actor_user_id) VALUES('ci-config',1,REPEAT('c',64),1)" 1062
reject "INSERT INTO return_shipment_drafts(merchant_id,order_id,refund_request_id,actor_user_id,return_key) VALUES(2,100,100,1,'bad')" 1452
reject "INSERT INTO return_shipment_item_drafts(merchant_id,order_id,refund_request_id,return_shipment_id,order_item_id,quantity) VALUES(1,100,100,300,999999,1)" 1452
reject "INSERT INTO order_pickup_review_drafts(merchant_id,order_id,store_id,actor_user_id,request_key) VALUES(1,100,2,1,'bad')" 1452
reject "INSERT INTO commerce_coupon_claim_drafts(merchant_id,template_id,user_id,request_key) VALUES(2,999999,1,'bad')" 1452
reject "INSERT INTO commerce_coupon_use_drafts(merchant_id,order_id,buyer_id,claim_id,request_key) VALUES(1,100,2,300,'bad')" 1452
test "$(db -e 'SELECT COUNT(*) FROM merchant_settlement_batch_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM merchant_settlement_order_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM settlement_adjustment_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM settlement_review_events')" = 1
test "$(db -e 'SELECT COUNT(*) FROM merchant_payout_request_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM payout_review_events')" = 1
test "$(db -e 'SELECT COUNT(*) FROM finance_export_request_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM support_ticket_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM support_ticket_messages')" = 1
test "$(db -e 'SELECT COUNT(*) FROM support_message_attachments')" = 1
test "$(db -e 'SELECT COUNT(*) FROM support_assignment_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM support_ticket_events')" = 1
test "$(db -e 'SELECT COUNT(*) FROM notification_template_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM notification_delivery_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM notification_delivery_events')" = 1
test "$(db -e 'SELECT COUNT(*) FROM user_notification_preferences')" = 1
test "$(db -e 'SELECT COUNT(*) FROM permission_definition_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM role_permission_change_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM merchant_role_change_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM merchant_audit_event_records')" = 1
test "$(db -e 'SELECT COUNT(*) FROM platform_audit_event_records')" = 1
test "$(db -e 'SELECT COUNT(*) FROM system_config_version_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM return_shipment_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM return_shipment_item_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM order_pickup_review_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM commerce_coupon_claim_drafts')" = 1
test "$(db -e 'SELECT COUNT(*) FROM commerce_coupon_use_drafts')" = 1
test "$(db -e "SELECT COUNT(*) FROM merchant_settlement_batch_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM merchant_settlement_order_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM settlement_adjustment_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM merchant_payout_request_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM finance_export_request_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM support_ticket_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM support_assignment_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM notification_template_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM notification_delivery_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM user_notification_preferences WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM permission_definition_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM role_permission_change_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM merchant_role_change_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM system_config_version_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM return_shipment_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM order_pickup_review_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM commerce_coupon_claim_drafts WHERE state='draft'")" = 1
test "$(db -e "SELECT COUNT(*) FROM commerce_coupon_use_drafts WHERE state='draft'")" = 1
test "$(db -e 'SELECT proposed_amount FROM settlement_adjustment_drafts')" = 1.25
snapshot after
echo 'DB-V2-04: 143 tables, 1407 columns, 279 foreign keys; 116 prior table projections unchanged; 27 negative constraints rejected and 27 candidate table synthetic writes passed'
