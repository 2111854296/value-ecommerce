# DB-V2-04 平台运营与财务草稿候选（待CI）
DB-V2-03 真实验收：Commit 3ff52fc80260efeb9486dacd212b14a7835ede6f，Foundation CI [47491228983](https://github.com/2111854296/value-ecommerce/actions/runs/47491228983) completed/success 6/6，database-migration 145584192451 日志 2026-12-05T06:53:57.0154603Z：116表1139列227外键、原91表投影不变、25项负向及25表合成写入通过；backend-api 145584192277：449项认证HTTP、174项服务商HTTP、144项契约通过；browser-integration 145584192441：94+68项真实Chromium通过；三端构建成功。API/浏览器仍使用原15份正式迁移。
新增27表/268列/52外键，累计预计143表/1407列/279外键。可执行SQL services/backend/database/upgrade-candidates/019_platform_operations_drafts.sql，仅隔离库，不进入现有正式迁移。三处复合唯一索引加强角色范围、订单门店及普通券模板归属。

## merchant_settlement_batch_drafts（11列）
商家结算批次候选，不确认实收或形成应付。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| batch_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| currency_code CHAR(3) NOT NULL |
| period_start DATETIME NOT NULL |
| period_end DATETIME NOT NULL |
| description VARCHAR(500) NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_settle_batch_key(merchant_id,batch_key)
- UNIQUE KEY uq_v204_settle_batch_scope(merchant_id,id)
- CONSTRAINT fk_v204_settle_batch_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
- CONSTRAINT fk_v204_settle_batch_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## merchant_settlement_order_drafts（11列）
结算批次订单和原对账依据，金额只作候选快照。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| batch_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| reconciliation_id BIGINT UNSIGNED NOT NULL |
| order_amount_snapshot DECIMAL(14,2) UNSIGNED NOT NULL |
| reported_amount_snapshot DECIMAL(14,2) UNSIGNED NOT NULL |
| currency_code CHAR(3) NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_settle_order_key(merchant_id,batch_id,order_id)
- UNIQUE KEY uq_v204_settle_order_scope(merchant_id,batch_id,id)
- CONSTRAINT fk_v204_settle_order_batch FOREIGN KEY(merchant_id,batch_id) REFERENCES merchant_settlement_batch_drafts(merchant_id,id)
- CONSTRAINT fk_v204_settle_order_recon FOREIGN KEY(merchant_id,order_id,reconciliation_id) REFERENCES reconciliation_drafts(merchant_id,order_id,id)
- CONSTRAINT fk_v204_settle_order_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## settlement_adjustment_drafts（13列）
结算调整申请，不写入余额。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| batch_id BIGINT UNSIGNED NOT NULL |
| settlement_order_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| adjustment_kind VARCHAR(32) NOT NULL |
| direction ENUM('increase','decrease') NOT NULL |
| proposed_amount DECIMAL(14,2) UNSIGNED NOT NULL |
| currency_code CHAR(3) NOT NULL |
| reason_code VARCHAR(64) NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_settle_adjust(merchant_id,batch_id,request_key)
- CONSTRAINT fk_v204_settle_adjust_order FOREIGN KEY(merchant_id,batch_id,settlement_order_id) REFERENCES merchant_settlement_order_drafts(merchant_id,batch_id,id)
- CONSTRAINT fk_v204_settle_adjust_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## settlement_review_events（9列）
结算审核事件，不改变结算草稿。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| batch_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| event_kind VARCHAR(32) NOT NULL |
| reason_code VARCHAR(64) NULL |
| evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_settle_event(merchant_id,batch_id,event_key)
- CONSTRAINT fk_v204_settle_event_batch FOREIGN KEY(merchant_id,batch_id) REFERENCES merchant_settlement_batch_drafts(merchant_id,id)
- CONSTRAINT fk_v204_settle_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## merchant_payout_request_drafts（11列）
付款申请占位，仅草稿，不保存银行卡号、不调用渠道。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| batch_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| requested_amount DECIMAL(14,2) UNSIGNED NOT NULL |
| currency_code CHAR(3) NOT NULL |
| purpose_code VARCHAR(64) NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_payout_request(merchant_id,request_key)
- UNIQUE KEY uq_v204_payout_scope(merchant_id,id)
- CONSTRAINT fk_v204_payout_batch FOREIGN KEY(merchant_id,batch_id) REFERENCES merchant_settlement_batch_drafts(merchant_id,id)
- CONSTRAINT fk_v204_payout_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## payout_review_events（9列）
付款申请审核证据，不记录渠道凭据。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| payout_request_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| event_kind VARCHAR(32) NOT NULL |
| evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| reason_code VARCHAR(64) NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_payout_event(merchant_id,payout_request_id,event_key)
- CONSTRAINT fk_v204_payout_event_request FOREIGN KEY(merchant_id,payout_request_id) REFERENCES merchant_payout_request_drafts(merchant_id,id)
- CONSTRAINT fk_v204_payout_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## finance_export_request_drafts（11列）
财务导出请求，仅元数据，不导出文件。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| report_kind VARCHAR(48) NOT NULL |
| period_start DATETIME NULL |
| period_end DATETIME NULL |
| filter_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_finance_export(merchant_id,request_key)
- CONSTRAINT fk_v204_finance_export_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
- CONSTRAINT fk_v204_finance_export_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## support_ticket_drafts（11列）
订单售后客服工单；订单买家归属约束。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| buyer_id BIGINT UNSIGNED NOT NULL |
| ticket_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| category_code VARCHAR(64) NOT NULL |
| subject VARCHAR(200) NOT NULL |
| priority_code VARCHAR(24) NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_support_ticket(merchant_id,ticket_key)
- UNIQUE KEY uq_v204_support_ticket_scope(merchant_id,id)
- CONSTRAINT fk_v204_support_ticket_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id)

## support_ticket_messages（8列）
客服消息记录，仅受控内容，不发送外部消息。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| ticket_id BIGINT UNSIGNED NOT NULL |
| sender_user_id BIGINT UNSIGNED NOT NULL |
| message_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| message_kind VARCHAR(24) NOT NULL |
| body_text TEXT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_support_message(merchant_id,ticket_id,message_key)
- UNIQUE KEY uq_v204_support_message_scope(merchant_id,ticket_id,id)
- CONSTRAINT fk_v204_support_msg_ticket FOREIGN KEY(merchant_id,ticket_id) REFERENCES support_ticket_drafts(merchant_id,id)
- CONSTRAINT fk_v204_support_msg_sender FOREIGN KEY(sender_user_id) REFERENCES users(id)

## support_message_attachments（8列）
客服附件私有资源引用。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| ticket_id BIGINT UNSIGNED NOT NULL |
| message_id BIGINT UNSIGNED NOT NULL |
| private_object_key VARCHAR(255) NOT NULL |
| media_kind VARCHAR(24) NOT NULL |
| content_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- CONSTRAINT fk_v204_support_attach_msg FOREIGN KEY(merchant_id,ticket_id,message_id) REFERENCES support_ticket_messages(merchant_id,ticket_id,id)

## support_assignment_drafts（9列）
客服工单分配申请，处理人必须是已有商家成员角色。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| ticket_id BIGINT UNSIGNED NOT NULL |
| assignee_user_id BIGINT UNSIGNED NOT NULL |
| role_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_support_assign(merchant_id,ticket_id,request_key)
- CONSTRAINT fk_v204_support_assign_ticket FOREIGN KEY(merchant_id,ticket_id) REFERENCES support_ticket_drafts(merchant_id,id)
- CONSTRAINT fk_v204_support_assign_member FOREIGN KEY(merchant_id,assignee_user_id,role_id) REFERENCES merchant_members(merchant_id,user_id,role_id)
- CONSTRAINT fk_v204_support_assign_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## support_ticket_events（8列）
客服处理轨迹，不更新订单或退款。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| ticket_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| event_kind VARCHAR(32) NOT NULL |
| reason_code VARCHAR(64) NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_support_event(merchant_id,ticket_id,event_key)
- CONSTRAINT fk_v204_support_event_ticket FOREIGN KEY(merchant_id,ticket_id) REFERENCES support_ticket_drafts(merchant_id,id)
- CONSTRAINT fk_v204_support_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## notification_template_drafts（11列）
通知模板版本，不自动发送。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| template_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| revision INT UNSIGNED NOT NULL |
| channel_kind VARCHAR(24) NOT NULL |
| title_template VARCHAR(200) NOT NULL |
| body_template TEXT NOT NULL |
| locale VARCHAR(16) NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_notice_template(template_key,revision)
- CONSTRAINT fk_v204_notice_template_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## notification_delivery_drafts（10列）
面向指定用户的通知意向，不发送短信邮件或推送。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| user_id BIGINT UNSIGNED NOT NULL |
| template_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| delivery_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| channel_kind VARCHAR(24) NOT NULL |
| payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| scheduled_at DATETIME NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_notice_delivery(user_id,delivery_key)
- UNIQUE KEY uq_v204_notice_delivery_scope(user_id,id)
- CONSTRAINT fk_v204_notice_delivery_user FOREIGN KEY(user_id) REFERENCES users(id)
- CONSTRAINT fk_v204_notice_delivery_template FOREIGN KEY(template_id) REFERENCES notification_template_drafts(id)
- CONSTRAINT fk_v204_notice_delivery_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## notification_delivery_events（8列）
通知投递观察记录，不声称送达。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| user_id BIGINT UNSIGNED NOT NULL |
| delivery_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| event_kind VARCHAR(32) NOT NULL |
| source_kind VARCHAR(24) NOT NULL |
| reason_code VARCHAR(64) NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_notice_event(user_id,delivery_id,event_key)
- CONSTRAINT fk_v204_notice_event_delivery FOREIGN KEY(user_id,delivery_id) REFERENCES notification_delivery_drafts(user_id,id)

## user_notification_preferences（8列）
用户通知偏好草稿，不改变渠道发送权限。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| user_id BIGINT UNSIGNED NOT NULL |
| channel_kind VARCHAR(24) NOT NULL |
| topic_code VARCHAR(64) NOT NULL |
| enabled_preference TINYINT UNSIGNED NOT NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_notice_pref(user_id,channel_kind,topic_code)
- CONSTRAINT fk_v204_notice_pref_user FOREIGN KEY(user_id) REFERENCES users(id)

## permission_definition_drafts（11列）
细粒度权限目录候选，不参与现有授权。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| scope VARCHAR(16) NOT NULL |
| permission_code VARCHAR(100) NOT NULL |
| permission_name VARCHAR(160) NOT NULL |
| resource_code VARCHAR(80) NOT NULL |
| action_code VARCHAR(64) NOT NULL |
| description VARCHAR(500) NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_permission_code(scope,permission_code)
- UNIQUE KEY uq_v204_permission_scope(scope,id)
- CONSTRAINT fk_v204_permission_def_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## role_permission_change_drafts（10列）
角色权限变更申请，角色范围与权限范围强制一致。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| scope VARCHAR(16) NOT NULL |
| role_id BIGINT UNSIGNED NOT NULL |
| permission_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| operation_kind ENUM('grant','revoke') NOT NULL |
| reason_code VARCHAR(64) NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_role_permission_change(role_id,request_key)
- CONSTRAINT fk_v204_role_permission_role FOREIGN KEY(scope,role_id) REFERENCES roles(scope,id)
- CONSTRAINT fk_v204_role_permission_definition FOREIGN KEY(scope,permission_id) REFERENCES permission_definition_drafts(scope,id)
- CONSTRAINT fk_v204_role_permission_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## merchant_role_change_drafts（11列）
商家成员角色调整申请，不变更当前授权。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| user_id BIGINT UNSIGNED NOT NULL |
| scope VARCHAR(16) NOT NULL |
| role_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| operation_kind ENUM('assign','remove') NOT NULL |
| reason_code VARCHAR(64) NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_merchant_role_change(merchant_id,request_key)
- CONSTRAINT fk_v204_merchant_role_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
- CONSTRAINT fk_v204_merchant_role_user FOREIGN KEY(user_id) REFERENCES users(id)
- CONSTRAINT fk_v204_merchant_role_scope FOREIGN KEY(scope,role_id) REFERENCES roles(scope,id)
- CONSTRAINT fk_v204_merchant_role_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## merchant_audit_event_records（11列）
商家操作审计元数据，避免记录敏感原始请求。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| resource_kind VARCHAR(64) NOT NULL |
| resource_reference VARCHAR(100) NOT NULL |
| action_code VARCHAR(64) NOT NULL |
| outcome_code VARCHAR(32) NOT NULL |
| detail_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| correlation_key VARCHAR(80) NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_merchant_audit_key(merchant_id,event_key)
- CONSTRAINT fk_v204_merchant_audit_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
- CONSTRAINT fk_v204_merchant_audit_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## platform_audit_event_records（10列）
平台操作审计元数据，不宣称不可篡改。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| resource_kind VARCHAR(64) NOT NULL |
| resource_reference VARCHAR(100) NOT NULL |
| action_code VARCHAR(64) NOT NULL |
| outcome_code VARCHAR(32) NOT NULL |
| detail_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| correlation_key VARCHAR(80) NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_platform_audit_key(event_key)
- CONSTRAINT fk_v204_platform_audit_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## system_config_version_drafts（9列）
平台配置版本元数据，不储存密钥或生效参数。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| config_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| revision INT UNSIGNED NOT NULL |
| description VARCHAR(500) NULL |
| config_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_system_config_rev(config_key,revision)
- CONSTRAINT fk_v204_system_config_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## return_shipment_drafts（13列）
售后退货物流草稿，限制同订单退款申请。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| refund_request_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| return_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| carrier_code VARCHAR(64) NULL |
| tracking_number VARCHAR(100) NULL |
| shipped_at DATETIME NULL |
| received_at DATETIME NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_return_shipment(merchant_id,order_id,refund_request_id,return_key)
- UNIQUE KEY uq_v204_return_scope(merchant_id,order_id,refund_request_id,id)
- CONSTRAINT fk_v204_return_refund FOREIGN KEY(merchant_id,order_id,refund_request_id) REFERENCES order_refund_requests(merchant_id,order_id,id)
- CONSTRAINT fk_v204_return_shipment_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## return_shipment_item_drafts（7列）
退货包裹明细，必须属于原退款明细。
| 字段定义 |
|---|
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| refund_request_id BIGINT UNSIGNED NOT NULL |
| return_shipment_id BIGINT UNSIGNED NOT NULL |
| order_item_id BIGINT UNSIGNED NOT NULL |
| quantity INT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(merchant_id,order_id,refund_request_id,return_shipment_id,order_item_id)
- CONSTRAINT fk_v204_return_item_shipment FOREIGN KEY(merchant_id,order_id,refund_request_id,return_shipment_id) REFERENCES return_shipment_drafts(merchant_id,order_id,refund_request_id,id)
- CONSTRAINT fk_v204_return_item_refund FOREIGN KEY(merchant_id,order_id,refund_request_id,order_item_id) REFERENCES order_refund_items(merchant_id,order_id,refund_request_id,order_item_id)

## order_pickup_review_drafts（10列）
自提核验申请，未发放核销码、不改变订单状态。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| store_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_pickup_request(merchant_id,order_id,request_key)
- CONSTRAINT fk_v204_pickup_order_store FOREIGN KEY(merchant_id,order_id,store_id) REFERENCES orders(merchant_id,id,store_id)
- CONSTRAINT fk_v204_pickup_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

## commerce_coupon_claim_drafts（9列）
普通商城券领取意向，不发行券或改变资产。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| template_id BIGINT UNSIGNED NOT NULL |
| user_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| source_channel VARCHAR(24) NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_coupon_claim(merchant_id,user_id,request_key)
- UNIQUE KEY uq_v204_coupon_claim_scope(merchant_id,user_id,id)
- CONSTRAINT fk_v204_coupon_claim_template FOREIGN KEY(merchant_id,template_id) REFERENCES commerce_coupon_template_drafts(merchant_id,id)
- CONSTRAINT fk_v204_coupon_claim_user FOREIGN KEY(user_id) REFERENCES users(id)

## commerce_coupon_use_drafts（11列）
普通商城券使用意向，同一用户及订单归属，未实际抵扣。
| 字段定义 |
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| buyer_id BIGINT UNSIGNED NOT NULL |
| claim_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL |
| proposed_discount DECIMAL(14,2) UNSIGNED NULL |
| currency_code CHAR(3) NULL |
| state ENUM('draft') NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v204_coupon_use(merchant_id,buyer_id,request_key)
- CONSTRAINT fk_v204_coupon_use_order FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id)
- CONSTRAINT fk_v204_coupon_use_claim FOREIGN KEY(merchant_id,buyer_id,claim_id) REFERENCES commerce_coupon_claim_drafts(merchant_id,user_id,id)

## 约束边界与后续
- 结算、付款与导出仅草稿，不确认收入或可提现额，不自动支付、不保存银行账户、密钥、真实回调。对账记录不是收款凭证。金额对账、币种一致、会计规则和状态机须后端审批及事务验证。
- 客服、通知、审计仅受控记录，消息发送人/工单关系、角色与数据归属、内容清洗、敏感字段投影、保留期限及真正投递须服务端实现；通知偏好不代表已授予外部渠道权限。审计元数据未证明不可篡改，不保存原始密码、token、IP或完整请求。
- 角色权限变更不进入现有授权逻辑。角色范围和权限定义通过复合外键关联，但商家申请是否仅允许merchant范围、申请人权限、最小权限、复核和实际撤销须由服务层强制验证，不允许候选角色获得权限。
- 退货、自提、普通券均不执行库存/退款/核销/优惠，不发放真实券；数量上限、价格、币种、时段、领取规则和订单归属之外的业务授权后端校验，MySQL5.7不执行CHECK。普通券与价值代金券账户保持分离。
- CI 仅隔离数据库候选迁移，原116表所有旧字段投影不变；新增逐表测试不等价于业务完整验收。DB-V2-05 优先验证原4755条合成数据升级、独立备份恢复及旧API/浏览器在V2 schema兼容性，再审查业务缺项；正式迁移、页面联调、源站升级另行验收。UI-12独立路由；APP最后。

DB-V2-04 已真实验收：Commit 4693459fa9dfdb8beea593ad90a0a268905f49fb，Foundation CI [47491989039](https://github.com/2111854296/value-ecommerce/actions/runs/47491989039) completed/success 6/6；database-migration 145586584782 日志 2026-12-05T07:03:15.0525652Z：143表1407列279外键、原116表投影不变、27项负向及27张表合成写入通过；backend-api 145586584817：449项认证HTTP、174项服务商HTTP、144项契约；browser-integration 145586584650：94+68项Chromium。此前API/浏览器仍旧15份迁移。

后续见 [DB-V2-05](DB_V2_UPGRADE_PROOF.md)。
