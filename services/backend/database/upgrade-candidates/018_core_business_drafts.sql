-- DB-V2-03: isolated MySQL 5.7 candidate; no effective authorizations, payments, rewards, assignments or external actions.
ALTER TABLE voucher_lifecycle_intents ADD UNIQUE KEY uq_v203_voucher_intent_account(account_id,id);
ALTER TABLE rank_review_requests ADD UNIQUE KEY uq_v203_rank_request_user(user_id,id);
ALTER TABLE reconciliation_drafts ADD UNIQUE KEY uq_v203_recon_scope(merchant_id,order_id,id);

-- 贡献值政策版本元数据；仅草稿，规则正文待授权确认
CREATE TABLE contribution_policy_versions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 version_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 policy_name VARCHAR(160) NOT NULL,
 config_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 effective_from DATETIME NULL,
 effective_until DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_contribution_policy(version_key),
 CONSTRAINT fk_v203_contrib_policy_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 贡献值变动候选审核，不写入账本
CREATE TABLE contribution_review_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 account_id BIGINT UNSIGNED NOT NULL,
 policy_version_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 proposed_delta_units BIGINT NULL,
 reason_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_contrib_review(account_id,request_key),
 UNIQUE KEY uq_v203_contrib_review_scope(account_id,id),
 CONSTRAINT fk_v203_contrib_review_account FOREIGN KEY(account_id) REFERENCES contribution_accounts(id),
 CONSTRAINT fk_v203_contrib_review_policy FOREIGN KEY(policy_version_id) REFERENCES contribution_policy_versions(id),
 CONSTRAINT fk_v203_contrib_review_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 贡献值审核的受控证据引用
CREATE TABLE contribution_review_evidence (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 account_id BIGINT UNSIGNED NOT NULL,
 review_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 evidence_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_kind VARCHAR(32) NOT NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 private_object_key VARCHAR(255) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_contrib_evidence(account_id,review_id,evidence_key),
 CONSTRAINT fk_v203_contrib_evidence_review FOREIGN KEY(account_id,review_id) REFERENCES contribution_review_drafts(account_id,id),
 CONSTRAINT fk_v203_contrib_evidence_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 价值代金券政策版本，区别于普通商城优惠券
CREATE TABLE voucher_policy_versions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 version_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 policy_name VARCHAR(160) NOT NULL,
 config_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 effective_from DATETIME NULL,
 effective_until DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_voucher_policy(version_key),
 CONSTRAINT fk_v203_voucher_policy_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 发放计划审核，不改变已分配量和账户余额
CREATE TABLE voucher_batch_review_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 batch_id BIGINT UNSIGNED NOT NULL,
 policy_version_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 reason_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_voucher_batch_review(batch_id,request_key),
 CONSTRAINT fk_v203_voucher_batch_review_batch FOREIGN KEY(batch_id) REFERENCES voucher_dispatch_batches(id),
 CONSTRAINT fk_v203_voucher_batch_review_policy FOREIGN KEY(policy_version_id) REFERENCES voucher_policy_versions(id),
 CONSTRAINT fk_v203_voucher_batch_review_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 生命周期意向核验证据与草稿事件，不执行释放或兑换
CREATE TABLE voucher_intent_review_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 account_id BIGINT UNSIGNED NOT NULL,
 intent_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 reason_code VARCHAR(64) NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_voucher_intent_event(account_id,intent_id,event_key),
 CONSTRAINT fk_v203_voucher_intent_scope FOREIGN KEY(account_id,intent_id) REFERENCES voucher_lifecycle_intents(account_id,id),
 CONSTRAINT fk_v203_voucher_intent_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 职级审核关联证据，不授予职级
CREATE TABLE rank_review_evidence (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 evidence_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 evidence_kind VARCHAR(32) NOT NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 private_object_key VARCHAR(255) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_rank_evidence(user_id,request_id,evidence_key),
 CONSTRAINT fk_v203_rank_evidence_request FOREIGN KEY(user_id,request_id) REFERENCES rank_review_requests(user_id,id),
 CONSTRAINT fk_v203_rank_evidence_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 职级审核操作记录，不修改现有请求状态
CREATE TABLE rank_review_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 reason_code VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_rank_event(user_id,request_id,event_key),
 CONSTRAINT fk_v203_rank_event_request FOREIGN KEY(user_id,request_id) REFERENCES rank_review_requests(user_id,id),
 CONSTRAINT fk_v203_rank_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 推荐关系变更申请，不建立实际关系或返佣
CREATE TABLE referral_binding_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 referrer_user_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_channel VARCHAR(32) NULL,
 reason_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_referral_request(user_id,request_key),
 CONSTRAINT fk_v203_referral_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v203_referral_referrer FOREIGN KEY(referrer_user_id) REFERENCES users(id),
 CONSTRAINT fk_v203_referral_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 服务商入驻及主体审核申请
CREATE TABLE provider_onboarding_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 provider_id BIGINT UNSIGNED NOT NULL,
 applicant_user_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 organization_name VARCHAR(200) NOT NULL,
 contact_name VARCHAR(100) NULL,
 contact_phone VARCHAR(32) NULL,
 business_address VARCHAR(500) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 submitted_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_provider_onboard(provider_id,request_key),
 UNIQUE KEY uq_v203_provider_onboard_scope(provider_id,id),
 CONSTRAINT fk_v203_provider_onboard_provider FOREIGN KEY(provider_id) REFERENCES service_providers(id),
 CONSTRAINT fk_v203_provider_onboard_applicant FOREIGN KEY(applicant_user_id) REFERENCES users(id),
 CONSTRAINT fk_v203_provider_onboard_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 服务商申请私有资质文件引用
CREATE TABLE provider_onboarding_documents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 provider_id BIGINT UNSIGNED NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 document_kind VARCHAR(32) NOT NULL,
 private_object_key VARCHAR(255) NOT NULL,
 content_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 valid_until DATE NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 CONSTRAINT fk_v203_provider_doc_request FOREIGN KEY(provider_id,request_id) REFERENCES provider_onboarding_drafts(provider_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 区域授权新增或撤销申请，不更改当前授权
CREATE TABLE provider_region_change_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 provider_id BIGINT UNSIGNED NOT NULL,
 region_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 operation_kind ENUM('assign','remove') NOT NULL,
 reason_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_provider_region_change(provider_id,request_key),
 CONSTRAINT fk_v203_provider_region_change_provider FOREIGN KEY(provider_id) REFERENCES service_providers(id),
 CONSTRAINT fk_v203_provider_region_ref FOREIGN KEY(region_id) REFERENCES regions(id),
 CONSTRAINT fk_v203_provider_region_change_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 服务商与商家服务关系候选；已存在区域归属但不授予新权限
CREATE TABLE provider_merchant_assignment_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 provider_id BIGINT UNSIGNED NOT NULL,
 region_id BIGINT UNSIGNED NOT NULL,
 merchant_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 assignment_kind VARCHAR(32) NOT NULL,
 starts_at DATETIME NULL,
 ends_at DATETIME NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_provider_assignment(provider_id,request_key),
 CONSTRAINT fk_v203_provider_assignment_region FOREIGN KEY(provider_id,region_id) REFERENCES provider_regions(provider_id,region_id),
 CONSTRAINT fk_v203_provider_assignment_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_v203_provider_assignment_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 团队人员变更草稿，不变更原团队关系
CREATE TABLE team_membership_change_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 provider_id BIGINT UNSIGNED NOT NULL,
 team_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 operation_kind ENUM('join','leave') NOT NULL,
 reason_code VARCHAR(64) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_team_change(provider_id,request_key),
 CONSTRAINT fk_v203_team_change_team FOREIGN KEY(provider_id,team_id) REFERENCES teams(provider_id,id),
 CONSTRAINT fk_v203_team_change_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v203_team_change_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 门店员工岗位变更草稿，必须属于已有商家成员角色
CREATE TABLE store_staff_assignment_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 role_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 job_title VARCHAR(100) NULL,
 operation_kind ENUM('assign','remove') NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_store_staff_change(merchant_id,request_key),
 CONSTRAINT fk_v203_staff_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id),
 CONSTRAINT fk_v203_staff_member FOREIGN KEY(merchant_id,user_id,role_id) REFERENCES merchant_members(merchant_id,user_id,role_id),
 CONSTRAINT fk_v203_staff_change_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 门店具体岗位能力申请，不参与权限判定
CREATE TABLE store_staff_permission_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 role_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 permission_code VARCHAR(80) NOT NULL,
 operation_kind ENUM('grant','revoke') NOT NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_staff_permission(merchant_id,request_key),
 CONSTRAINT fk_v203_staff_perm_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id),
 CONSTRAINT fk_v203_staff_perm_member FOREIGN KEY(merchant_id,user_id,role_id) REFERENCES merchant_members(merchant_id,user_id,role_id),
 CONSTRAINT fk_v203_staff_perm_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 供应商联系人资料（受限）
CREATE TABLE supplier_contacts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 contact_name VARCHAR(100) NOT NULL,
 contact_role VARCHAR(100) NULL,
 contact_phone VARCHAR(32) NULL,
 contact_email VARCHAR(254) NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 CONSTRAINT fk_v203_supplier_contact_supplier FOREIGN KEY(merchant_id,supplier_id) REFERENCES supply_suppliers(merchant_id,id),
 CONSTRAINT fk_v203_supplier_contact_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 供应商资质候选与审核资料
CREATE TABLE supplier_qualification_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 document_kind VARCHAR(32) NOT NULL,
 private_object_key VARCHAR(255) NOT NULL,
 content_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 valid_until DATE NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_supplier_qualification(merchant_id,supplier_id,request_key),
 CONSTRAINT fk_v203_supplier_qual_supplier FOREIGN KEY(merchant_id,supplier_id) REFERENCES supply_suppliers(merchant_id,id),
 CONSTRAINT fk_v203_supplier_qual_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 供应商SKU报价草稿，非结算价
CREATE TABLE supplier_offer_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 sku_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 offer_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 quoted_unit_cost DECIMAL(14,2) UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 min_quantity INT UNSIGNED NULL,
 lead_time_days INT UNSIGNED NULL,
 valid_from DATETIME NULL,
 valid_until DATETIME NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_supplier_offer(merchant_id,supplier_id,offer_key),
 UNIQUE KEY uq_v203_supplier_offer_scope(merchant_id,supplier_id,sku_id,id),
 CONSTRAINT fk_v203_supplier_offer_supplier FOREIGN KEY(merchant_id,supplier_id) REFERENCES supply_suppliers(merchant_id,id),
 CONSTRAINT fk_v203_supplier_offer_sku FOREIGN KEY(merchant_id,sku_id) REFERENCES product_skus(merchant_id,id),
 CONSTRAINT fk_v203_supplier_offer_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 采购单草稿，不下单、不扣款、不入库
CREATE TABLE purchase_order_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 currency_code CHAR(3) NOT NULL,
 expected_delivery_at DATETIME NULL,
 buyer_note VARCHAR(500) NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_purchase_order(merchant_id,supplier_id,request_key),
 UNIQUE KEY uq_v203_purchase_order_scope(merchant_id,supplier_id,id),
 CONSTRAINT fk_v203_purchase_order_supplier FOREIGN KEY(merchant_id,supplier_id) REFERENCES supply_suppliers(merchant_id,id),
 CONSTRAINT fk_v203_purchase_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id),
 CONSTRAINT fk_v203_purchase_order_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 采购草稿明细，报价与供应商、SKU、采购单归属一致
CREATE TABLE purchase_order_draft_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 supplier_id BIGINT UNSIGNED NOT NULL,
 purchase_order_id BIGINT UNSIGNED NOT NULL,
 sku_id BIGINT UNSIGNED NOT NULL,
 offer_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 unit_cost_snapshot DECIMAL(14,2) UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_purchase_item(merchant_id,supplier_id,purchase_order_id,sku_id),
 CONSTRAINT fk_v203_purchase_item_order FOREIGN KEY(merchant_id,supplier_id,purchase_order_id) REFERENCES purchase_order_drafts(merchant_id,supplier_id,id),
 CONSTRAINT fk_v203_purchase_item_offer FOREIGN KEY(merchant_id,supplier_id,sku_id,offer_id) REFERENCES supplier_offer_drafts(merchant_id,supplier_id,sku_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 普通商城促销活动配置候选，不执行折扣或奖励
CREATE TABLE promotion_campaign_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 campaign_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 campaign_name VARCHAR(160) NOT NULL,
 campaign_kind VARCHAR(32) NOT NULL,
 config_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 starts_at DATETIME NULL,
 ends_at DATETIME NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_promotion_campaign(merchant_id,campaign_key),
 UNIQUE KEY uq_v203_promotion_scope(merchant_id,id),
 CONSTRAINT fk_v203_promotion_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_v203_promotion_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 普通促销商品范围，不使用价值代金券余额
CREATE TABLE promotion_product_links (
 merchant_id BIGINT UNSIGNED NOT NULL,
 campaign_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,campaign_id,product_id),
 CONSTRAINT fk_v203_promo_link_campaign FOREIGN KEY(merchant_id,campaign_id) REFERENCES promotion_campaign_drafts(merchant_id,id),
 CONSTRAINT fk_v203_promo_link_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 普通优惠券模板草稿，与贡献值及价值券账户完全分离
CREATE TABLE commerce_coupon_template_drafts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 campaign_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 template_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 title VARCHAR(160) NOT NULL,
 coupon_kind VARCHAR(32) NOT NULL,
 face_amount DECIMAL(14,2) UNSIGNED NULL,
 min_order_amount DECIMAL(14,2) UNSIGNED NULL,
 currency_code CHAR(3) NULL,
 issue_limit INT UNSIGNED NULL,
 per_user_limit INT UNSIGNED NULL,
 claim_starts_at DATETIME NULL,
 claim_ends_at DATETIME NULL,
 use_starts_at DATETIME NULL,
 use_ends_at DATETIME NULL,
 state ENUM('draft') NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_coupon_template(merchant_id,template_key),
 CONSTRAINT fk_v203_coupon_campaign FOREIGN KEY(merchant_id,campaign_id) REFERENCES promotion_campaign_drafts(merchant_id,id),
 CONSTRAINT fk_v203_coupon_template_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 财务对账草稿审核证据，不确认实收或结算
CREATE TABLE reconciliation_review_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 reconciliation_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 reason_code VARCHAR(64) NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v203_recon_review_event(merchant_id,order_id,reconciliation_id,event_key),
 CONSTRAINT fk_v203_recon_review_scope FOREIGN KEY(merchant_id,order_id,reconciliation_id) REFERENCES reconciliation_drafts(merchant_id,order_id,id),
 CONSTRAINT fk_v203_recon_review_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
