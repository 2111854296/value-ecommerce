# DB-V2-02 商城运营、履约及交易候选（待真实CI）
DB-V2-01 已真实验收：Commit 8ae5a43c5ea11c078a3c2b2139b6def007b99e0e，Foundation CI [47489589694](https://github.com/2111854296/value-ecommerce/actions/runs/47489589694) completed/success 6/6。database-migration 145579027672 日志 2026-12-05T06:34:36.1320067Z：301→571字段、62表113外键、原48表投影完全一致、10项非法约束拒绝及合成写入通过。backend-api 145579027729：449项认证HTTP、174项服务商HTTP、144项契约检查、原订单库存/账本/审计专项通过；browser-integration 145579027378：94+68项真实Chromium通过；三端构建成功。注意API与浏览器仍使用原15份正式迁移，不是扩展结构联调，未修改源站。

本批在016候选之上新增29张表/302列/56外键，预计91表/873列/169外键。新增orders及order_items复合唯一索引保证评价、退款、开票及包裹明细归属。独立候选 `services/backend/database/upgrade-candidates/017_commerce_operations.sql`，不进入原15份正式迁移或部署包。
## 字段字典

### customer_labels（10列）
平台用户标签定义。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| label_code VARCHAR(64) NOT NULL |
| label_name VARCHAR(100) NOT NULL |
| description VARCHAR(500) NULL |
| color_token VARCHAR(32) NULL |
| sort_order INT UNSIGNED NOT NULL DEFAULT 0 |
| status VARCHAR(24) NOT NULL DEFAULT 'draft' |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_customer_label(label_code)
- CONSTRAINT fk_v202_label_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### customer_label_links（4列）
用户标签分配及操作人。
|字段及类型|
|---|
| user_id BIGINT UNSIGNED NOT NULL |
| label_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(user_id,label_id)
- CONSTRAINT fk_v202_label_link_user FOREIGN KEY(user_id) REFERENCES users(id)
- CONSTRAINT fk_v202_label_link_label FOREIGN KEY(label_id) REFERENCES customer_labels(id)
- CONSTRAINT fk_v202_label_link_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### membership_tiers（9列）
普通商城会员层级定义（与价值职级分离，无自动权益）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| tier_code VARCHAR(64) NOT NULL |
| tier_name VARCHAR(100) NOT NULL |
| description VARCHAR(500) NULL |
| sort_order INT UNSIGNED NOT NULL DEFAULT 0 |
| status VARCHAR(24) NOT NULL DEFAULT 'draft' |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_tier_code(tier_code)
- CONSTRAINT fk_v202_tier_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### membership_records（12列）
会员资格记录（不自动授予）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| user_id BIGINT UNSIGNED NOT NULL |
| tier_id BIGINT UNSIGNED NOT NULL |
| record_key VARCHAR(80) NOT NULL |
| source_kind VARCHAR(32) NOT NULL |
| status VARCHAR(24) NOT NULL DEFAULT 'draft' |
| starts_at DATETIME NULL |
| ends_at DATETIME NULL |
| reviewed_at DATETIME NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_member_record(user_id,record_key)
- CONSTRAINT fk_v202_member_tier FOREIGN KEY(tier_id) REFERENCES membership_tiers(id)
- CONSTRAINT fk_v202_member_user FOREIGN KEY(user_id) REFERENCES users(id)
- CONSTRAINT fk_v202_member_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
- KEY ix_v202_member_status(user_id,status)

### account_security_events（9列）
账号安全事件（不记录密码、令牌、原始IP）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) NOT NULL |
| event_kind VARCHAR(32) NOT NULL |
| outcome VARCHAR(24) NOT NULL |
| channel VARCHAR(32) NULL |
| reason_code VARCHAR(64) NULL |
| actor_user_id BIGINT UNSIGNED NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_security_event(user_id,event_key)
- CONSTRAINT fk_v202_security_user FOREIGN KEY(user_id) REFERENCES users(id)
- CONSTRAINT fk_v202_security_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
- KEY ix_v202_security_recent(user_id,created_at)

### catalog_brands（10列）
商家品牌主数据。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| brand_code VARCHAR(64) NOT NULL |
| brand_name VARCHAR(160) NOT NULL |
| logo_key VARCHAR(255) NULL |
| description TEXT NULL |
| status VARCHAR(24) NOT NULL DEFAULT 'draft' |
| sort_order INT UNSIGNED NOT NULL DEFAULT 0 |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_brand_tenant(merchant_id,id)
- UNIQUE KEY uq_v202_brand_code(merchant_id,brand_code)
- CONSTRAINT fk_v202_brand_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)

### platform_catalog_categories（10列）
平台分类树（不替代原商家分类）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| parent_id BIGINT UNSIGNED NULL |
| category_code VARCHAR(64) NOT NULL |
| category_name VARCHAR(120) NOT NULL |
| icon_key VARCHAR(255) NULL |
| banner_key VARCHAR(255) NULL |
| sort_order INT UNSIGNED NOT NULL DEFAULT 0 |
| status VARCHAR(24) NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_platform_category_code(category_code)
- CONSTRAINT fk_v202_platform_category_parent FOREIGN KEY(parent_id) REFERENCES platform_catalog_categories(id)

### product_catalog_links（5列）
商品品牌及平台分类映射。
|字段及类型|
|---|
| merchant_id BIGINT UNSIGNED NOT NULL |
| product_id BIGINT UNSIGNED NOT NULL |
| brand_id BIGINT UNSIGNED NULL |
| platform_category_id BIGINT UNSIGNED NULL |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(merchant_id,product_id)
- CONSTRAINT fk_v202_catalog_link_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
- CONSTRAINT fk_v202_catalog_link_brand FOREIGN KEY(merchant_id,brand_id) REFERENCES catalog_brands(merchant_id,id)
- CONSTRAINT fk_v202_catalog_link_platform FOREIGN KEY(platform_category_id) REFERENCES platform_catalog_categories(id)

### product_favorites（4列）
用户收藏商品。
|字段及类型|
|---|
| user_id BIGINT UNSIGNED NOT NULL |
| merchant_id BIGINT UNSIGNED NOT NULL |
| product_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(user_id,merchant_id,product_id)
- CONSTRAINT fk_v202_favorite_user FOREIGN KEY(user_id) REFERENCES users(id)
- CONSTRAINT fk_v202_favorite_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)

### product_reviews（16列）
购后评价候选（须验证订单完成，评价默认不公开）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| order_item_id BIGINT UNSIGNED NOT NULL |
| buyer_id BIGINT UNSIGNED NOT NULL |
| product_id BIGINT UNSIGNED NOT NULL |
| sku_id BIGINT UNSIGNED NOT NULL |
| product_rating TINYINT UNSIGNED NOT NULL |
| service_rating TINYINT UNSIGNED NULL |
| review_text TEXT NULL |
| anonymous_flag TINYINT UNSIGNED NOT NULL DEFAULT 0 |
| moderation_status VARCHAR(24) NOT NULL DEFAULT 'pending' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
| published_at DATETIME NULL |
| archived_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_review_tenant(merchant_id,id)
- UNIQUE KEY uq_v202_review_once(merchant_id,order_id,order_item_id)
- CONSTRAINT fk_v202_review_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id)
- CONSTRAINT fk_v202_review_item_sku FOREIGN KEY(merchant_id,order_id,order_item_id,sku_id) REFERENCES order_items(merchant_id,order_id,id,sku_id)
- CONSTRAINT fk_v202_review_product_sku FOREIGN KEY(merchant_id,product_id,sku_id) REFERENCES product_skus(merchant_id,product_id,id)
- KEY ix_v202_review_product(merchant_id,product_id,moderation_status,created_at)

### product_review_media（7列）
评价附件资源（审核前受限）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| review_id BIGINT UNSIGNED NOT NULL |
| object_key VARCHAR(255) NOT NULL |
| media_kind VARCHAR(24) NOT NULL |
| sort_order INT UNSIGNED NOT NULL DEFAULT 0 |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- CONSTRAINT fk_v202_review_media FOREIGN KEY(merchant_id,review_id) REFERENCES product_reviews(merchant_id,id)

### product_review_replies（8列）
评价商家回复。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| review_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| reply_text TEXT NOT NULL |
| moderation_status VARCHAR(24) NOT NULL DEFAULT 'pending' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- CONSTRAINT fk_v202_review_reply FOREIGN KEY(merchant_id,review_id) REFERENCES product_reviews(merchant_id,id)
- CONSTRAINT fk_v202_review_reply_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### product_review_events（11列）
商品发布与审核操作历史（只记事件，不改变商品状态）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| product_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) NOT NULL |
| event_kind VARCHAR(32) NOT NULL |
| from_status VARCHAR(24) NULL |
| to_status VARCHAR(24) NULL |
| reason_code VARCHAR(64) NULL |
| note VARCHAR(500) NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_product_event(merchant_id,product_id,event_key)
- CONSTRAINT fk_v202_product_event_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
- CONSTRAINT fk_v202_product_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### warehouses（12列）
商家门店仓储地点（不新增库存余额权威源）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| store_id BIGINT UNSIGNED NOT NULL |
| warehouse_code VARCHAR(64) NOT NULL |
| warehouse_name VARCHAR(160) NOT NULL |
| region_id BIGINT UNSIGNED NULL |
| street_address VARCHAR(500) NULL |
| contact_name VARCHAR(100) NULL |
| contact_phone VARCHAR(32) NULL |
| status VARCHAR(24) NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_warehouse_store(merchant_id,store_id,id)
- UNIQUE KEY uq_v202_warehouse_code(merchant_id,warehouse_code)
- CONSTRAINT fk_v202_warehouse_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id)
- CONSTRAINT fk_v202_warehouse_region FOREIGN KEY(region_id) REFERENCES regions(id)

### warehouse_locations（9列）
仓库货位。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| store_id BIGINT UNSIGNED NOT NULL |
| warehouse_id BIGINT UNSIGNED NOT NULL |
| location_code VARCHAR(64) NOT NULL |
| location_name VARCHAR(120) NULL |
| status VARCHAR(24) NOT NULL DEFAULT 'draft' |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_location_scope(merchant_id,store_id,warehouse_id,id)
- UNIQUE KEY uq_v202_location_code(merchant_id,store_id,warehouse_id,location_code)
- CONSTRAINT fk_v202_location_warehouse FOREIGN KEY(merchant_id,store_id,warehouse_id) REFERENCES warehouses(merchant_id,store_id,id)

### inventory_movement_records（17列）
库存变动候选记录（不自动扣减，实际流水须与库存事务同提交）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| store_id BIGINT UNSIGNED NOT NULL |
| sku_id BIGINT UNSIGNED NOT NULL |
| warehouse_id BIGINT UNSIGNED NULL |
| location_id BIGINT UNSIGNED NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) NOT NULL |
| movement_kind VARCHAR(32) NOT NULL |
| delta_quantity BIGINT NOT NULL |
| before_quantity INT UNSIGNED NULL |
| after_quantity INT UNSIGNED NULL |
| state VARCHAR(24) NOT NULL DEFAULT 'draft' |
| reason_code VARCHAR(64) NULL |
| note VARCHAR(500) NULL |
| recorded_at DATETIME NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_movement_key(merchant_id,store_id,sku_id,event_key)
- CONSTRAINT fk_v202_movement_inventory FOREIGN KEY(merchant_id,store_id,sku_id) REFERENCES inventory(merchant_id,store_id,sku_id)
- CONSTRAINT fk_v202_movement_warehouse FOREIGN KEY(merchant_id,store_id,warehouse_id) REFERENCES warehouses(merchant_id,store_id,id)
- CONSTRAINT fk_v202_movement_location FOREIGN KEY(merchant_id,store_id,warehouse_id,location_id) REFERENCES warehouse_locations(merchant_id,store_id,warehouse_id,id)
- CONSTRAINT fk_v202_movement_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### shipping_templates（11列）
运费模板（版本、币种明确，未启用不计费）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| template_code VARCHAR(64) NOT NULL |
| revision INT UNSIGNED NOT NULL |
| template_name VARCHAR(160) NOT NULL |
| charge_basis VARCHAR(24) NOT NULL |
| currency_code CHAR(3) NOT NULL |
| status VARCHAR(24) NOT NULL DEFAULT 'draft' |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_shipping_template_scope(merchant_id,id)
- UNIQUE KEY uq_v202_shipping_template_rev(merchant_id,template_code,revision)
- CONSTRAINT fk_v202_shipping_template_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
- CONSTRAINT fk_v202_shipping_template_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### shipping_template_rules（13列）
运费模板区域规则（计费公式待确认）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| template_id BIGINT UNSIGNED NOT NULL |
| region_id BIGINT UNSIGNED NULL |
| rule_key VARCHAR(64) NOT NULL |
| delivery_allowed TINYINT UNSIGNED NOT NULL DEFAULT 1 |
| base_units DECIMAL(14,3) UNSIGNED NULL |
| base_fee DECIMAL(14,2) UNSIGNED NULL |
| additional_units DECIMAL(14,3) UNSIGNED NULL |
| additional_fee DECIMAL(14,2) UNSIGNED NULL |
| free_threshold DECIMAL(14,2) UNSIGNED NULL |
| sort_order INT UNSIGNED NOT NULL DEFAULT 0 |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_shipping_rule_key(merchant_id,template_id,rule_key)
- CONSTRAINT fk_v202_shipping_rule_template FOREIGN KEY(merchant_id,template_id) REFERENCES shipping_templates(merchant_id,id)
- CONSTRAINT fk_v202_shipping_rule_region FOREIGN KEY(region_id) REFERENCES regions(id)

### product_shipping_templates（4列）
商品关联本商家的运费模板。
|字段及类型|
|---|
| merchant_id BIGINT UNSIGNED NOT NULL |
| product_id BIGINT UNSIGNED NOT NULL |
| template_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(merchant_id,product_id)
- CONSTRAINT fk_v202_product_shipping_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
- CONSTRAINT fk_v202_product_shipping_template FOREIGN KEY(merchant_id,template_id) REFERENCES shipping_templates(merchant_id,id)

### order_shipments（14列）
订单包裹及配送资料（可多包裹）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| shipment_key VARCHAR(80) NOT NULL |
| delivery_method VARCHAR(24) NOT NULL |
| carrier_code VARCHAR(64) NULL |
| carrier_name VARCHAR(120) NULL |
| tracking_number VARCHAR(100) NULL |
| state VARCHAR(24) NOT NULL DEFAULT 'draft' |
| shipped_at DATETIME NULL |
| delivered_at DATETIME NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_shipment_scope(merchant_id,order_id,id)
- UNIQUE KEY uq_v202_shipment_key(merchant_id,order_id,shipment_key)
- CONSTRAINT fk_v202_shipment_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id)
- CONSTRAINT fk_v202_shipment_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### order_shipment_items（6列）
包裹与同订单明细关联。
|字段及类型|
|---|
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| shipment_id BIGINT UNSIGNED NOT NULL |
| order_item_id BIGINT UNSIGNED NOT NULL |
| quantity INT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(merchant_id,order_id,shipment_id,order_item_id)
- CONSTRAINT fk_v202_shipment_line_shipment FOREIGN KEY(merchant_id,order_id,shipment_id) REFERENCES order_shipments(merchant_id,order_id,id)
- CONSTRAINT fk_v202_shipment_line_item FOREIGN KEY(merchant_id,order_id,order_item_id) REFERENCES order_items(merchant_id,order_id,id)

### shipment_tracking_events（12列）
包裹物流事件（来源待服务端核验）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| shipment_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) NOT NULL |
| event_kind VARCHAR(32) NOT NULL |
| event_source VARCHAR(32) NOT NULL |
| location_summary VARCHAR(255) NULL |
| message VARCHAR(500) NULL |
| occurred_at DATETIME NULL |
| verified_at DATETIME NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_tracking_event(merchant_id,order_id,shipment_id,event_key)
- CONSTRAINT fk_v202_tracking_shipment FOREIGN KEY(merchant_id,order_id,shipment_id) REFERENCES order_shipments(merchant_id,order_id,id)

### order_payment_intents（15列）
支付意向草稿（不执行支付，不表示实收）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| payer_user_id BIGINT UNSIGNED NOT NULL |
| intent_key VARCHAR(80) NOT NULL |
| payment_channel VARCHAR(32) NULL |
| requested_amount DECIMAL(14,2) UNSIGNED NOT NULL |
| currency_code CHAR(3) NOT NULL |
| state VARCHAR(24) NOT NULL DEFAULT 'draft' |
| expires_at DATETIME NULL |
| provider_reference VARCHAR(128) NULL |
| verified_at DATETIME NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_payment_scope(merchant_id,order_id,id)
- UNIQUE KEY uq_v202_payment_key(merchant_id,order_id,intent_key)
- CONSTRAINT fk_v202_payment_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id)
- CONSTRAINT fk_v202_payment_payer FOREIGN KEY(payer_user_id) REFERENCES users(id)
- CONSTRAINT fk_v202_payment_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### payment_observation_events（13列）
外部支付观察记录（不含密钥/原始回调，不等于账务入账）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| payment_intent_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) NOT NULL |
| source_kind VARCHAR(32) NOT NULL |
| reported_state VARCHAR(32) NOT NULL |
| reported_amount DECIMAL(14,2) UNSIGNED NULL |
| currency_code CHAR(3) NULL |
| evidence_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL |
| observed_at DATETIME NULL |
| verified_at DATETIME NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_payment_observation(merchant_id,order_id,payment_intent_id,event_key)
- CONSTRAINT fk_v202_payment_event_intent FOREIGN KEY(merchant_id,order_id,payment_intent_id) REFERENCES order_payment_intents(merchant_id,order_id,id)

### order_refund_requests（18列）
退款/退货申请草稿（不执行退款）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| buyer_id BIGINT UNSIGNED NOT NULL |
| payment_intent_id BIGINT UNSIGNED NULL |
| request_key VARCHAR(80) NOT NULL |
| request_kind VARCHAR(32) NOT NULL |
| reason_code VARCHAR(64) NULL |
| buyer_explanation VARCHAR(500) NULL |
| requested_amount DECIMAL(14,2) UNSIGNED NOT NULL |
| currency_code CHAR(3) NOT NULL |
| state VARCHAR(24) NOT NULL DEFAULT 'draft' |
| reviewer_user_id BIGINT UNSIGNED NULL |
| review_note VARCHAR(500) NULL |
| submitted_at DATETIME NULL |
| reviewed_at DATETIME NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_refund_scope(merchant_id,order_id,id)
- UNIQUE KEY uq_v202_refund_key(merchant_id,order_id,request_key)
- CONSTRAINT fk_v202_refund_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id)
- CONSTRAINT fk_v202_refund_payment FOREIGN KEY(merchant_id,order_id,payment_intent_id) REFERENCES order_payment_intents(merchant_id,order_id,id)
- CONSTRAINT fk_v202_refund_reviewer FOREIGN KEY(reviewer_user_id) REFERENCES users(id)

### order_refund_items（7列）
退款申请与原订单明细关联。
|字段及类型|
|---|
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| refund_request_id BIGINT UNSIGNED NOT NULL |
| order_item_id BIGINT UNSIGNED NOT NULL |
| requested_quantity INT UNSIGNED NOT NULL |
| requested_amount DECIMAL(14,2) UNSIGNED NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(merchant_id,order_id,refund_request_id,order_item_id)
- CONSTRAINT fk_v202_refund_item_request FOREIGN KEY(merchant_id,order_id,refund_request_id) REFERENCES order_refund_requests(merchant_id,order_id,id)
- CONSTRAINT fk_v202_refund_item_order_line FOREIGN KEY(merchant_id,order_id,order_item_id) REFERENCES order_items(merchant_id,order_id,id)

### refund_request_events（11列）
退款申请审核及操作事件（不改变余额）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| refund_request_id BIGINT UNSIGNED NOT NULL |
| actor_user_id BIGINT UNSIGNED NOT NULL |
| event_key VARCHAR(80) NOT NULL |
| event_kind VARCHAR(32) NOT NULL |
| from_state VARCHAR(24) NULL |
| to_state VARCHAR(24) NULL |
| reason_code VARCHAR(64) NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_refund_event_key(merchant_id,order_id,refund_request_id,event_key)
- CONSTRAINT fk_v202_refund_event_request FOREIGN KEY(merchant_id,order_id,refund_request_id) REFERENCES order_refund_requests(merchant_id,order_id,id)
- CONSTRAINT fk_v202_refund_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)

### refund_request_media（7列）
退款申请的受限附件引用。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| refund_request_id BIGINT UNSIGNED NOT NULL |
| private_object_key VARCHAR(255) NOT NULL |
| media_kind VARCHAR(24) NOT NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
约束：
- PRIMARY KEY(id)
- CONSTRAINT fk_v202_refund_media_request FOREIGN KEY(merchant_id,order_id,refund_request_id) REFERENCES order_refund_requests(merchant_id,order_id,id)

### order_invoice_requests（18列）
订单开票申请（个人/企业，受限，不自动开票）。
|字段及类型|
|---|
| id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT |
| merchant_id BIGINT UNSIGNED NOT NULL |
| order_id BIGINT UNSIGNED NOT NULL |
| buyer_id BIGINT UNSIGNED NOT NULL |
| request_key VARCHAR(80) NOT NULL |
| invoice_kind VARCHAR(24) NOT NULL |
| header_kind VARCHAR(24) NOT NULL |
| header_name VARCHAR(200) NOT NULL |
| tax_identifier VARCHAR(64) NULL |
| delivery_email VARCHAR(254) NULL |
| requested_amount DECIMAL(14,2) UNSIGNED NULL |
| currency_code CHAR(3) NULL |
| state VARCHAR(24) NOT NULL DEFAULT 'draft' |
| invoice_number VARCHAR(100) NULL |
| private_document_key VARCHAR(255) NULL |
| issued_at DATETIME NULL |
| created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP |
| updated_at DATETIME NULL |
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v202_invoice_request(merchant_id,order_id,request_key)
- CONSTRAINT fk_v202_invoice_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id)

## 研发边界及验收
- 数据库Job按016→017顺序，在真实MySQL5.7的隔离库执行；比对全部62张原表投影在迁移后及新草稿写入后完全一致；新增29张表合成写入、20个负向约束、金额精度及默认草稿/未发布状态。未完成业务API、正式迁移、全量合成数据升级恢复或页面；既有API/浏览器回归仍旧结构。
- 会员等级与价值职级分离，不授予权益或自动返利；商品评价须由后端验证订单完成及评价权、评分范围、审核公开；匿名展示不等于数据库匿名。安全事件不存密码、原始IP或token。
- 原inventory是唯一库存余额源，仓库货位不是独立库存余额；库存候选记录不自动更新余额。须服务端校验仓库/货位可空组合、正数量、前后量、并发、实际扣减/预占及事务。运费规则需确认计费口径、区域冲突、单位及币种；不自动算价。
- 履约包裹与明细用同订单复合外键，服务端另验发货数量和状态、物流真实性、部分发货。订单拆单、退货包裹、核销和自动履约后续设计。
- 支付意向、支付观察、退款申请、发票申请均为结构与草稿，不确认实收、不调用支付平台、不改变账本或触发返利。服务端后续强制签名/幂等/渠道权限、状态机、订单金额币种、退款累计限额及核验对账；不保存原始密钥、敏感回调、卡号。MySQL5.7不执行CHECK，业务不变量必须由服务验证。私有票据/附件、评价内容、联系方式需权限、清洗、最小化及保留期限评审。
- 下一阶段 DB-V2-03：补齐商家门店员工、区域服务商、团队与供应商采购、促销优惠券、贡献值/代金券及职级周边、财务结算、客服通知、系统RBAC及审计，按优先级分批，不自定业务公式。独立页面规范UI-12不变，APP最后。

DB-V2-02 真实验收：Commit 5da526ea1b28423db2290cafd76ab2539af16881，Foundation CI [47490433434](https://github.com/2111854296/value-ecommerce/actions/runs/47490433434) completed/success 6/6；database-migration 145581689536，06:44:29Z 62表571列113外键、48表原投影保留及10项拒绝，06:44:31.6539237Z 91表873列169外键、62表原投影不变、20项负向及29表合成写入通过；backend-api 145581689535：449项认证HTTP、174项服务商HTTP、144项契约、原10项事务专项通过；browser-integration 145581689577：94+68项真实Chromium通过；三端构建成功。API/浏览器仍原15份正式迁移。

后续见 [DB-V2-03](DB_V2_CORE_BUSINESS.md)。
