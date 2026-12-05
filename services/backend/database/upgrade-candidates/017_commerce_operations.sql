-- DB-V2-02 additive candidate. MySQL 5.7 isolated CI only.
-- No funds movement, provider callbacks, membership grants, stock mutation or automatic state transitions.
-- Existing prices, balances, quantity and authoritative order status remain unchanged.
ALTER TABLE orders ADD UNIQUE KEY uq_v202_order_buyer(merchant_id,id,buyer_id);
ALTER TABLE order_items ADD UNIQUE KEY uq_v202_order_item(merchant_id,order_id,id), ADD UNIQUE KEY uq_v202_item_sku(merchant_id,order_id,id,sku_id);

CREATE TABLE customer_labels (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 label_code VARCHAR(64) NOT NULL,
 label_name VARCHAR(100) NOT NULL,
 description VARCHAR(500) NULL,
 color_token VARCHAR(32) NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 status VARCHAR(24) NOT NULL DEFAULT 'draft',
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_customer_label(label_code),
 CONSTRAINT fk_v202_label_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_label_links (
 user_id BIGINT UNSIGNED NOT NULL,
 label_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,label_id),
 CONSTRAINT fk_v202_label_link_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v202_label_link_label FOREIGN KEY(label_id) REFERENCES customer_labels(id),
 CONSTRAINT fk_v202_label_link_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE membership_tiers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tier_code VARCHAR(64) NOT NULL,
 tier_name VARCHAR(100) NOT NULL,
 description VARCHAR(500) NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 status VARCHAR(24) NOT NULL DEFAULT 'draft',
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_tier_code(tier_code),
 CONSTRAINT fk_v202_tier_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE membership_records (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 tier_id BIGINT UNSIGNED NOT NULL,
 record_key VARCHAR(80) NOT NULL,
 source_kind VARCHAR(32) NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft',
 starts_at DATETIME NULL,
 ends_at DATETIME NULL,
 reviewed_at DATETIME NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_member_record(user_id,record_key),
 CONSTRAINT fk_v202_member_tier FOREIGN KEY(tier_id) REFERENCES membership_tiers(id),
 CONSTRAINT fk_v202_member_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v202_member_actor FOREIGN KEY(actor_user_id) REFERENCES users(id),
 KEY ix_v202_member_status(user_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE account_security_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 outcome VARCHAR(24) NOT NULL,
 channel VARCHAR(32) NULL,
 reason_code VARCHAR(64) NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_security_event(user_id,event_key),
 CONSTRAINT fk_v202_security_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v202_security_actor FOREIGN KEY(actor_user_id) REFERENCES users(id),
 KEY ix_v202_security_recent(user_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE catalog_brands (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 brand_code VARCHAR(64) NOT NULL,
 brand_name VARCHAR(160) NOT NULL,
 logo_key VARCHAR(255) NULL,
 description TEXT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft',
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_brand_tenant(merchant_id,id),
 UNIQUE KEY uq_v202_brand_code(merchant_id,brand_code),
 CONSTRAINT fk_v202_brand_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE platform_catalog_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 parent_id BIGINT UNSIGNED NULL,
 category_code VARCHAR(64) NOT NULL,
 category_name VARCHAR(120) NOT NULL,
 icon_key VARCHAR(255) NULL,
 banner_key VARCHAR(255) NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 status VARCHAR(24) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_platform_category_code(category_code),
 CONSTRAINT fk_v202_platform_category_parent FOREIGN KEY(parent_id) REFERENCES platform_catalog_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_catalog_links (
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 brand_id BIGINT UNSIGNED NULL,
 platform_category_id BIGINT UNSIGNED NULL,
 updated_at DATETIME NULL,
 PRIMARY KEY(merchant_id,product_id),
 CONSTRAINT fk_v202_catalog_link_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id),
 CONSTRAINT fk_v202_catalog_link_brand FOREIGN KEY(merchant_id,brand_id) REFERENCES catalog_brands(merchant_id,id),
 CONSTRAINT fk_v202_catalog_link_platform FOREIGN KEY(platform_category_id) REFERENCES platform_catalog_categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_favorites (
 user_id BIGINT UNSIGNED NOT NULL,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,merchant_id,product_id),
 CONSTRAINT fk_v202_favorite_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v202_favorite_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_reviews (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 order_item_id BIGINT UNSIGNED NOT NULL,
 buyer_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 sku_id BIGINT UNSIGNED NOT NULL,
 product_rating TINYINT UNSIGNED NOT NULL,
 service_rating TINYINT UNSIGNED NULL,
 review_text TEXT NULL,
 anonymous_flag TINYINT UNSIGNED NOT NULL DEFAULT 0,
 moderation_status VARCHAR(24) NOT NULL DEFAULT 'pending',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 published_at DATETIME NULL,
 archived_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_review_tenant(merchant_id,id),
 UNIQUE KEY uq_v202_review_once(merchant_id,order_id,order_item_id),
 CONSTRAINT fk_v202_review_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id),
 CONSTRAINT fk_v202_review_item_sku FOREIGN KEY(merchant_id,order_id,order_item_id,sku_id) REFERENCES order_items(merchant_id,order_id,id,sku_id),
 CONSTRAINT fk_v202_review_product_sku FOREIGN KEY(merchant_id,product_id,sku_id) REFERENCES product_skus(merchant_id,product_id,id),
 KEY ix_v202_review_product(merchant_id,product_id,moderation_status,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_review_media (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 review_id BIGINT UNSIGNED NOT NULL,
 object_key VARCHAR(255) NOT NULL,
 media_kind VARCHAR(24) NOT NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 CONSTRAINT fk_v202_review_media FOREIGN KEY(merchant_id,review_id) REFERENCES product_reviews(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_review_replies (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 review_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 reply_text TEXT NOT NULL,
 moderation_status VARCHAR(24) NOT NULL DEFAULT 'pending',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 CONSTRAINT fk_v202_review_reply FOREIGN KEY(merchant_id,review_id) REFERENCES product_reviews(merchant_id,id),
 CONSTRAINT fk_v202_review_reply_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_review_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 from_status VARCHAR(24) NULL,
 to_status VARCHAR(24) NULL,
 reason_code VARCHAR(64) NULL,
 note VARCHAR(500) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_product_event(merchant_id,product_id,event_key),
 CONSTRAINT fk_v202_product_event_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id),
 CONSTRAINT fk_v202_product_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouses (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 warehouse_code VARCHAR(64) NOT NULL,
 warehouse_name VARCHAR(160) NOT NULL,
 region_id BIGINT UNSIGNED NULL,
 street_address VARCHAR(500) NULL,
 contact_name VARCHAR(100) NULL,
 contact_phone VARCHAR(32) NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_warehouse_store(merchant_id,store_id,id),
 UNIQUE KEY uq_v202_warehouse_code(merchant_id,warehouse_code),
 CONSTRAINT fk_v202_warehouse_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id),
 CONSTRAINT fk_v202_warehouse_region FOREIGN KEY(region_id) REFERENCES regions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warehouse_locations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 warehouse_id BIGINT UNSIGNED NOT NULL,
 location_code VARCHAR(64) NOT NULL,
 location_name VARCHAR(120) NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_location_scope(merchant_id,store_id,warehouse_id,id),
 UNIQUE KEY uq_v202_location_code(merchant_id,store_id,warehouse_id,location_code),
 CONSTRAINT fk_v202_location_warehouse FOREIGN KEY(merchant_id,store_id,warehouse_id) REFERENCES warehouses(merchant_id,store_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_movement_records (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 sku_id BIGINT UNSIGNED NOT NULL,
 warehouse_id BIGINT UNSIGNED NULL,
 location_id BIGINT UNSIGNED NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) NOT NULL,
 movement_kind VARCHAR(32) NOT NULL,
 delta_quantity BIGINT NOT NULL,
 before_quantity INT UNSIGNED NULL,
 after_quantity INT UNSIGNED NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'draft',
 reason_code VARCHAR(64) NULL,
 note VARCHAR(500) NULL,
 recorded_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_movement_key(merchant_id,store_id,sku_id,event_key),
 CONSTRAINT fk_v202_movement_inventory FOREIGN KEY(merchant_id,store_id,sku_id) REFERENCES inventory(merchant_id,store_id,sku_id),
 CONSTRAINT fk_v202_movement_warehouse FOREIGN KEY(merchant_id,store_id,warehouse_id) REFERENCES warehouses(merchant_id,store_id,id),
 CONSTRAINT fk_v202_movement_location FOREIGN KEY(merchant_id,store_id,warehouse_id,location_id) REFERENCES warehouse_locations(merchant_id,store_id,warehouse_id,id),
 CONSTRAINT fk_v202_movement_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shipping_templates (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 template_code VARCHAR(64) NOT NULL,
 revision INT UNSIGNED NOT NULL,
 template_name VARCHAR(160) NOT NULL,
 charge_basis VARCHAR(24) NOT NULL,
 currency_code CHAR(3) NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft',
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_shipping_template_scope(merchant_id,id),
 UNIQUE KEY uq_v202_shipping_template_rev(merchant_id,template_code,revision),
 CONSTRAINT fk_v202_shipping_template_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_v202_shipping_template_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shipping_template_rules (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 template_id BIGINT UNSIGNED NOT NULL,
 region_id BIGINT UNSIGNED NULL,
 rule_key VARCHAR(64) NOT NULL,
 delivery_allowed TINYINT UNSIGNED NOT NULL DEFAULT 1,
 base_units DECIMAL(14,3) UNSIGNED NULL,
 base_fee DECIMAL(14,2) UNSIGNED NULL,
 additional_units DECIMAL(14,3) UNSIGNED NULL,
 additional_fee DECIMAL(14,2) UNSIGNED NULL,
 free_threshold DECIMAL(14,2) UNSIGNED NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_shipping_rule_key(merchant_id,template_id,rule_key),
 CONSTRAINT fk_v202_shipping_rule_template FOREIGN KEY(merchant_id,template_id) REFERENCES shipping_templates(merchant_id,id),
 CONSTRAINT fk_v202_shipping_rule_region FOREIGN KEY(region_id) REFERENCES regions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_shipping_templates (
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 template_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,product_id),
 CONSTRAINT fk_v202_product_shipping_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id),
 CONSTRAINT fk_v202_product_shipping_template FOREIGN KEY(merchant_id,template_id) REFERENCES shipping_templates(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_shipments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 shipment_key VARCHAR(80) NOT NULL,
 delivery_method VARCHAR(24) NOT NULL,
 carrier_code VARCHAR(64) NULL,
 carrier_name VARCHAR(120) NULL,
 tracking_number VARCHAR(100) NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'draft',
 shipped_at DATETIME NULL,
 delivered_at DATETIME NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_shipment_scope(merchant_id,order_id,id),
 UNIQUE KEY uq_v202_shipment_key(merchant_id,order_id,shipment_key),
 CONSTRAINT fk_v202_shipment_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id),
 CONSTRAINT fk_v202_shipment_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_shipment_items (
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 shipment_id BIGINT UNSIGNED NOT NULL,
 order_item_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,order_id,shipment_id,order_item_id),
 CONSTRAINT fk_v202_shipment_line_shipment FOREIGN KEY(merchant_id,order_id,shipment_id) REFERENCES order_shipments(merchant_id,order_id,id),
 CONSTRAINT fk_v202_shipment_line_item FOREIGN KEY(merchant_id,order_id,order_item_id) REFERENCES order_items(merchant_id,order_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shipment_tracking_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 shipment_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 event_source VARCHAR(32) NOT NULL,
 location_summary VARCHAR(255) NULL,
 message VARCHAR(500) NULL,
 occurred_at DATETIME NULL,
 verified_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_tracking_event(merchant_id,order_id,shipment_id,event_key),
 CONSTRAINT fk_v202_tracking_shipment FOREIGN KEY(merchant_id,order_id,shipment_id) REFERENCES order_shipments(merchant_id,order_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_payment_intents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 payer_user_id BIGINT UNSIGNED NOT NULL,
 intent_key VARCHAR(80) NOT NULL,
 payment_channel VARCHAR(32) NULL,
 requested_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'draft',
 expires_at DATETIME NULL,
 provider_reference VARCHAR(128) NULL,
 verified_at DATETIME NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_payment_scope(merchant_id,order_id,id),
 UNIQUE KEY uq_v202_payment_key(merchant_id,order_id,intent_key),
 CONSTRAINT fk_v202_payment_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id),
 CONSTRAINT fk_v202_payment_payer FOREIGN KEY(payer_user_id) REFERENCES users(id),
 CONSTRAINT fk_v202_payment_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_observation_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 payment_intent_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) NOT NULL,
 source_kind VARCHAR(32) NOT NULL,
 reported_state VARCHAR(32) NOT NULL,
 reported_amount DECIMAL(14,2) UNSIGNED NULL,
 currency_code CHAR(3) NULL,
 evidence_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 observed_at DATETIME NULL,
 verified_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_payment_observation(merchant_id,order_id,payment_intent_id,event_key),
 CONSTRAINT fk_v202_payment_event_intent FOREIGN KEY(merchant_id,order_id,payment_intent_id) REFERENCES order_payment_intents(merchant_id,order_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_refund_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 buyer_id BIGINT UNSIGNED NOT NULL,
 payment_intent_id BIGINT UNSIGNED NULL,
 request_key VARCHAR(80) NOT NULL,
 request_kind VARCHAR(32) NOT NULL,
 reason_code VARCHAR(64) NULL,
 buyer_explanation VARCHAR(500) NULL,
 requested_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 currency_code CHAR(3) NOT NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'draft',
 reviewer_user_id BIGINT UNSIGNED NULL,
 review_note VARCHAR(500) NULL,
 submitted_at DATETIME NULL,
 reviewed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_refund_scope(merchant_id,order_id,id),
 UNIQUE KEY uq_v202_refund_key(merchant_id,order_id,request_key),
 CONSTRAINT fk_v202_refund_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id),
 CONSTRAINT fk_v202_refund_payment FOREIGN KEY(merchant_id,order_id,payment_intent_id) REFERENCES order_payment_intents(merchant_id,order_id,id),
 CONSTRAINT fk_v202_refund_reviewer FOREIGN KEY(reviewer_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_refund_items (
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 refund_request_id BIGINT UNSIGNED NOT NULL,
 order_item_id BIGINT UNSIGNED NOT NULL,
 requested_quantity INT UNSIGNED NOT NULL,
 requested_amount DECIMAL(14,2) UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,order_id,refund_request_id,order_item_id),
 CONSTRAINT fk_v202_refund_item_request FOREIGN KEY(merchant_id,order_id,refund_request_id) REFERENCES order_refund_requests(merchant_id,order_id,id),
 CONSTRAINT fk_v202_refund_item_order_line FOREIGN KEY(merchant_id,order_id,order_item_id) REFERENCES order_items(merchant_id,order_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refund_request_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 refund_request_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(80) NOT NULL,
 event_kind VARCHAR(32) NOT NULL,
 from_state VARCHAR(24) NULL,
 to_state VARCHAR(24) NULL,
 reason_code VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_refund_event_key(merchant_id,order_id,refund_request_id,event_key),
 CONSTRAINT fk_v202_refund_event_request FOREIGN KEY(merchant_id,order_id,refund_request_id) REFERENCES order_refund_requests(merchant_id,order_id,id),
 CONSTRAINT fk_v202_refund_event_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refund_request_media (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 refund_request_id BIGINT UNSIGNED NOT NULL,
 private_object_key VARCHAR(255) NOT NULL,
 media_kind VARCHAR(24) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 CONSTRAINT fk_v202_refund_media_request FOREIGN KEY(merchant_id,order_id,refund_request_id) REFERENCES order_refund_requests(merchant_id,order_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_invoice_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 buyer_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) NOT NULL,
 invoice_kind VARCHAR(24) NOT NULL,
 header_kind VARCHAR(24) NOT NULL,
 header_name VARCHAR(200) NOT NULL,
 tax_identifier VARCHAR(64) NULL,
 delivery_email VARCHAR(254) NULL,
 requested_amount DECIMAL(14,2) UNSIGNED NULL,
 currency_code CHAR(3) NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'draft',
 invoice_number VARCHAR(100) NULL,
 private_document_key VARCHAR(255) NULL,
 issued_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v202_invoice_request(merchant_id,order_id,request_key),
 CONSTRAINT fk_v202_invoice_buyer FOREIGN KEY(merchant_id,order_id,buyer_id) REFERENCES orders(merchant_id,id,buyer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
