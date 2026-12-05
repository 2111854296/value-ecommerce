-- DB-V2-04: isolated MySQL 5.7 candidate; no payments, authorization, settlement, notification sending or fulfillment.
ALTER TABLE roles ADD UNIQUE KEY uq_v204_role_scope(scope,id);
ALTER TABLE orders ADD UNIQUE KEY uq_v204_order_store(merchant_id,id,store_id);
ALTER TABLE commerce_coupon_template_drafts ADD UNIQUE KEY uq_v204_coupon_scope(merchant_id,id);

-- 商家结算批次候选，不确认实收或形成应付
CREATE TABLE merchant_settlement_batch_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 batch_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 currency_code CHAR(3) NOT NULL,
 period_start DATETIME NOT NULL,
 period_end DATETIME NOT NULL,
 description VARCHAR(500) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_settle_batch_key(merchant_id,batch_key),
 UNIQUE KEY uq_v204_settle_batch_scope(merchant_id,id),
 CONSTRAINT fk_v204_settle_batch_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_v204_settle_batch_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 结算批次订单和原对账依据，金额只作候选快照
CREATE TABLE merchant_settlement_order_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 batch_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 reconciliation_id BIGINT UNSIGNED NOT NULL,
 order_amount_snapshot DECIMAL(14,2) UNSIGNED NOT NULL,
 reported_amount_snapshot DECIMAL(14,2) UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_settle_order_key(merchant_id,batch_id,order_id),
 UNIQUE KEY uq_v204_settle_order_scope(merchant_id,batch_id,id),
 CONSTRAINT fk_v204_settle_order_batch FOREIGN KEY(merchant_id,batch_id) REFERENCES merchant_settlement_batch_drafts(merchant_id,id),
 CONSTRAINT fk_v204_settle_order_recon FOREIGN KEY(merchant_id,order_id,reconciliation_id) REFERENCES reconciliation_drafts(merchant_id,order_id,id),
 CONSTRAINT fk_v204_settle_order_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 结算调整申请，不写入余额
CREATE TABLE settlement_adjustment_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 batch_id BIGINT UNSIGNED NOT NULL,
 settlement_order_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 adjustment_kind VARCHAR(32) NOT NULL,
 direction ENUM('increase','decrease') NOT NULL,
 proposed_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 reason_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_settle_adjust(merchant_id,batch_id,request_key),
 CONSTRAINT fk_v204_settle_adjust_order FOREIGN KEY(merchant_id,batch_id,settlement_order_id) REFERENCES merchant_settlement_order_drafts(merchant_id,batch_id,id),
 CONSTRAINT fk_v204_settle_adjust_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 结算审核事件，不改变结算草稿
CREATE TABLE settlement_review_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 batch_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 reason_code VARCHAR(64) NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_settle_event(merchant_id,batch_id,event_key),
 CONSTRAINT fk_v204_settle_event_batch FOREIGN KEY(merchant_id,batch_id) REFERENCES merchant_settlement_batch_drafts(merchant_id,id),
 CONSTRAINT fk_v204_settle_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 付款申请占位，仅草稿，不保存银行卡号、不调用渠道
CREATE TABLE merchant_payout_request_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 batch_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 requested_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 purpose_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_payout_request(merchant_id,request_key),
 UNIQUE KEY uq_v204_payout_scope(merchant_id,id),
 CONSTRAINT fk_v204_payout_batch FOREIGN KEY(merchant_id,batch_id) REFERENCES merchant_settlement_batch_drafts(merchant_id,id),
 CONSTRAINT fk_v204_payout_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 付款申请审核证据，不记录渠道凭据
CREATE TABLE payout_review_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 payout_request_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 reason_code VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_payout_event(merchant_id,payout_request_id,event_key),
 CONSTRAINT fk_v204_payout_event_request FOREIGN KEY(merchant_id,payout_request_id) REFERENCES merchant_payout_request_drafts(merchant_id,id),
 CONSTRAINT fk_v204_payout_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 财务导出请求，仅元数据，不导出文件
CREATE TABLE finance_export_request_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 report_kind VARCHAR(48) NOT NULL,
 period_start DATETIME NULL,
 period_end DATETIME NULL,
 filter_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_finance_export(merchant_id,request_key),
 CONSTRAINT fk_v204_finance_export_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_v204_finance_export_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 订单售后客服工单；订单买家归属约束
CREATE TABLE support_ticket_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 buyer_id BIGINT UNSIGNED NOT NULL,
 ticket_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 category_code VARCHAR(64) NOT NULL,
 subject VARCHAR(200) NOT NULL,
 priority_code VARCHAR(24) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_support_ticket(merchant_id,ticket_key),
 UNIQUE KEY uq_v204_support_ticket_scope(merchant_id,id),
 CONSTRAINT fk_v204_support_ticket_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 客服消息记录，仅受控内容，不发送外部消息
CREATE TABLE support_ticket_messages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 ticket_id BIGINT UNSIGNED NOT NULL,
 sender_user_id BIGINT UNSIGNED NOT NULL,
 message_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 message_kind VARCHAR(24) NOT NULL,
 body_text TEXT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_support_message(merchant_id,ticket_id,message_key),
 UNIQUE KEY uq_v204_support_message_scope(merchant_id,ticket_id,id),
 CONSTRAINT fk_v204_support_msg_ticket FOREIGN KEY(merchant_id,ticket_id) REFERENCES support_ticket_drafts(merchant_id,id),
 CONSTRAINT fk_v204_support_msg_sender FOREIGN KEY(sender_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 客服附件私有资源引用
CREATE TABLE support_message_attachments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 ticket_id BIGINT UNSIGNED NOT NULL,
 message_id BIGINT UNSIGNED NOT NULL,
 private_object_key VARCHAR(255) NOT NULL,
 media_kind VARCHAR(24) NOT NULL,
 content_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 CONSTRAINT fk_v204_support_attach_msg FOREIGN KEY(merchant_id,ticket_id,message_id) REFERENCES support_ticket_messages(merchant_id,ticket_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 客服工单分配申请，处理人必须是已有商家成员角色
CREATE TABLE support_assignment_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 ticket_id BIGINT UNSIGNED NOT NULL,
 assignee_user_id BIGINT UNSIGNED NOT NULL,
 role_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_support_assign(merchant_id,ticket_id,request_key),
 CONSTRAINT fk_v204_support_assign_ticket FOREIGN KEY(merchant_id,ticket_id) REFERENCES support_ticket_drafts(merchant_id,id),
 CONSTRAINT fk_v204_support_assign_member FOREIGN KEY(merchant_id,assignee_user_id,role_id) REFERENCES merchant_members(merchant_id,user_id,role_id),
 CONSTRAINT fk_v204_support_assign_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 客服处理轨迹，不更新订单或退款
CREATE TABLE support_ticket_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 ticket_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 reason_code VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_support_event(merchant_id,ticket_id,event_key),
 CONSTRAINT fk_v204_support_event_ticket FOREIGN KEY(merchant_id,ticket_id) REFERENCES support_ticket_drafts(merchant_id,id),
 CONSTRAINT fk_v204_support_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 通知模板版本，不自动发送
CREATE TABLE notification_template_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 template_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision INT UNSIGNED NOT NULL,
 channel_kind VARCHAR(24) NOT NULL,
 title_template VARCHAR(200) NOT NULL,
 body_template TEXT NOT NULL,
 locale VARCHAR(16) NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_notice_template(template_key,revision),
 CONSTRAINT fk_v204_notice_template_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 面向指定用户的通知意向，不发送短信邮件或推送
CREATE TABLE notification_delivery_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 template_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 delivery_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 channel_kind VARCHAR(24) NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 scheduled_at DATETIME NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_notice_delivery(user_id,delivery_key),
 UNIQUE KEY uq_v204_notice_delivery_scope(user_id,id),
 CONSTRAINT fk_v204_notice_delivery_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v204_notice_delivery_template FOREIGN KEY(template_id) REFERENCES notification_template_drafts(id),
 CONSTRAINT fk_v204_notice_delivery_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 通知投递观察记录，不声称送达
CREATE TABLE notification_delivery_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 delivery_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 source_kind VARCHAR(24) NOT NULL,
 reason_code VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_notice_event(user_id,delivery_id,event_key),
 CONSTRAINT fk_v204_notice_event_delivery FOREIGN KEY(user_id,delivery_id) REFERENCES notification_delivery_drafts(user_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 用户通知偏好草稿，不改变渠道发送权限
CREATE TABLE user_notification_preferences (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 channel_kind VARCHAR(24) NOT NULL,
 topic_code VARCHAR(64) NOT NULL,
 enabled_preference TINYINT UNSIGNED NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_notice_pref(user_id,channel_kind,topic_code),
 CONSTRAINT fk_v204_notice_pref_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 细粒度权限目录候选，不参与现有授权
CREATE TABLE permission_definition_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 scope VARCHAR(16) NOT NULL,
 permission_code VARCHAR(100) NOT NULL,
 permission_name VARCHAR(160) NOT NULL,
 resource_code VARCHAR(80) NOT NULL,
 action_code VARCHAR(64) NOT NULL,
 description VARCHAR(500) NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_permission_code(scope,permission_code),
 UNIQUE KEY uq_v204_permission_scope(scope,id),
 CONSTRAINT fk_v204_permission_def_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 角色权限变更申请，角色范围与权限范围强制一致
CREATE TABLE role_permission_change_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 scope VARCHAR(16) NOT NULL,
 role_id BIGINT UNSIGNED NOT NULL,
 permission_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 operation_kind ENUM('grant','revoke') NOT NULL,
 reason_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_role_permission_change(role_id,request_key),
 CONSTRAINT fk_v204_role_permission_role FOREIGN KEY(scope,role_id) REFERENCES roles(scope,id),
 CONSTRAINT fk_v204_role_permission_definition FOREIGN KEY(scope,permission_id) REFERENCES permission_definition_drafts(scope,id),
 CONSTRAINT fk_v204_role_permission_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 商家成员角色调整申请，不变更当前授权
CREATE TABLE merchant_role_change_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 scope VARCHAR(16) NOT NULL,
 role_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 operation_kind ENUM('assign','remove') NOT NULL,
 reason_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_merchant_role_change(merchant_id,request_key),
 CONSTRAINT fk_v204_merchant_role_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_v204_merchant_role_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v204_merchant_role_scope FOREIGN KEY(scope,role_id) REFERENCES roles(scope,id),
 CONSTRAINT fk_v204_merchant_role_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 商家操作审计元数据，避免记录敏感原始请求
CREATE TABLE merchant_audit_event_records (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 resource_kind VARCHAR(64) NOT NULL,
 resource_reference VARCHAR(100) NOT NULL,
 action_code VARCHAR(64) NOT NULL,
 outcome_code VARCHAR(32) NOT NULL,
 detail_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 correlation_key VARCHAR(80) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_merchant_audit_key(merchant_id,event_key),
 CONSTRAINT fk_v204_merchant_audit_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_v204_merchant_audit_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 平台操作审计元数据，不宣称不可篡改
CREATE TABLE platform_audit_event_records (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 resource_kind VARCHAR(64) NOT NULL,
 resource_reference VARCHAR(100) NOT NULL,
 action_code VARCHAR(64) NOT NULL,
 outcome_code VARCHAR(32) NOT NULL,
 detail_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 correlation_key VARCHAR(80) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_platform_audit_key(event_key),
 CONSTRAINT fk_v204_platform_audit_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 平台配置版本元数据，不储存密钥或生效参数
CREATE TABLE system_config_version_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 config_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 revision INT UNSIGNED NOT NULL,
 description VARCHAR(500) NULL,
 config_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_system_config_rev(config_key,revision),
 CONSTRAINT fk_v204_system_config_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 售后退货物流草稿，限制同订单退款申请
CREATE TABLE return_shipment_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 refund_request_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 return_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 carrier_code VARCHAR(64) NULL,
 tracking_number VARCHAR(100) NULL,
 shipped_at DATETIME NULL,
 received_at DATETIME NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_return_shipment(merchant_id,order_id,refund_request_id,return_key),
 UNIQUE KEY uq_v204_return_scope(merchant_id,order_id,refund_request_id,id),
 CONSTRAINT fk_v204_return_refund FOREIGN KEY(merchant_id,order_id,refund_request_id) REFERENCES order_refund_requests(merchant_id,order_id,id),
 CONSTRAINT fk_v204_return_shipment_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 退货包裹明细，必须属于原退款明细
CREATE TABLE return_shipment_item_drafts (
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 refund_request_id BIGINT UNSIGNED NOT NULL,
 return_shipment_id BIGINT UNSIGNED NOT NULL,
 order_item_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,order_id,refund_request_id,return_shipment_id,order_item_id),
 CONSTRAINT fk_v204_return_item_shipment FOREIGN KEY(merchant_id,order_id,refund_request_id,return_shipment_id) REFERENCES return_shipment_drafts(merchant_id,order_id,refund_request_id,id),
 CONSTRAINT fk_v204_return_item_refund FOREIGN KEY(merchant_id,order_id,refund_request_id,order_item_id) REFERENCES order_refund_items(merchant_id,order_id,refund_request_id,order_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 自提核验申请，未发放核销码、不改变订单状态
CREATE TABLE order_pickup_review_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_pickup_request(merchant_id,order_id,request_key),
 CONSTRAINT fk_v204_pickup_order_store FOREIGN KEY(merchant_id,order_id,store_id) REFERENCES orders(merchant_id,id,store_id),
 CONSTRAINT fk_v204_pickup_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 普通商城券领取意向，不发行券或改变资产
CREATE TABLE commerce_coupon_claim_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 template_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_channel VARCHAR(24) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_coupon_claim(merchant_id,user_id,request_key),
 UNIQUE KEY uq_v204_coupon_claim_scope(merchant_id,user_id,id),
 CONSTRAINT fk_v204_coupon_claim_template FOREIGN KEY(merchant_id,template_id) REFERENCES commerce_coupon_template_drafts(merchant_id,id),
 CONSTRAINT fk_v204_coupon_claim_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 普通商城券使用意向，同一用户及订单归属，未实际抵扣
CREATE TABLE commerce_coupon_use_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 buyer_id BIGINT UNSIGNED NOT NULL,
 claim_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 proposed_discount DECIMAL(14,2) UNSIGNED NULL,
 currency_code CHAR(3) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v204_coupon_use(merchant_id,buyer_id,request_key),
 CONSTRAINT fk_v204_coupon_use_order FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id),
 CONSTRAINT fk_v204_coupon_use_claim FOREIGN KEY(merchant_id,buyer_id,claim_id) REFERENCES commerce_coupon_claim_drafts(merchant_id,user_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
