-- DB-V2-01 candidate: isolated MySQL 5.7 only; no automatic payment, backfill or benefit rules.
-- Keep historical unknowns NULL; do not put into active migrations until full compatibility and restore proof.

ALTER TABLE users
 ADD COLUMN nickname VARCHAR(80) NULL COMMENT '昵称',
 ADD COLUMN avatar_key VARCHAR(255) NULL COMMENT '头像资源键',
 ADD COLUMN display_name VARCHAR(120) NULL COMMENT '展示姓名',
 ADD COLUMN phone_e164 VARCHAR(20) NULL COMMENT '手机号（受限）',
 ADD COLUMN email VARCHAR(254) NULL COMMENT '邮箱（受限）',
 ADD COLUMN birth_date DATE NULL COMMENT '生日（可选受限）',
 ADD COLUMN locale VARCHAR(16) NULL COMMENT '语言地区',
 ADD COLUMN timezone_name VARCHAR(64) NULL COMMENT '时区',
 ADD COLUMN registration_channel VARCHAR(32) NULL COMMENT '注册渠道',
 ADD COLUMN last_login_at DATETIME NULL COMMENT '最近登录时间',
 ADD COLUMN phone_verified_at DATETIME NULL COMMENT '手机核验时间',
 ADD COLUMN email_verified_at DATETIME NULL COMMENT '邮箱核验时间',
 ADD COLUMN admin_note VARCHAR(500) NULL COMMENT '后台备注（受限）',
 ADD COLUMN updated_at DATETIME NULL COMMENT '资料更新时间',
 ADD COLUMN closed_at DATETIME NULL COMMENT '注销时间';

ALTER TABLE merchants
 ADD COLUMN merchant_code VARCHAR(64) NULL COMMENT '商家编号',
 ADD COLUMN legal_name VARCHAR(200) NULL COMMENT '登记主体',
 ADD COLUMN merchant_kind VARCHAR(32) NULL COMMENT '商家类型',
 ADD COLUMN brand_name VARCHAR(160) NULL COMMENT '品牌',
 ADD COLUMN logo_key VARCHAR(255) NULL COMMENT '标志资源',
 ADD COLUMN cover_key VARCHAR(255) NULL COMMENT '封面资源',
 ADD COLUMN description TEXT NULL COMMENT '简介',
 ADD COLUMN contact_name VARCHAR(100) NULL COMMENT '联系人（受限）',
 ADD COLUMN contact_phone VARCHAR(32) NULL COMMENT '电话（受限）',
 ADD COLUMN contact_email VARCHAR(254) NULL COMMENT '邮箱（受限）',
 ADD COLUMN region_id BIGINT UNSIGNED NULL COMMENT '区域',
 ADD COLUMN business_address VARCHAR(500) NULL COMMENT '经营地址',
 ADD COLUMN review_status VARCHAR(24) NULL COMMENT '审核状态',
 ADD COLUMN approved_at DATETIME NULL COMMENT '批准时间',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间',
 ADD COLUMN closed_at DATETIME NULL COMMENT '停业时间',
 ADD UNIQUE KEY uq_v2_merchant_code (merchant_code),
 ADD CONSTRAINT fk_v2_merchant_region FOREIGN KEY (region_id) REFERENCES regions(id);

ALTER TABLE stores
 ADD COLUMN store_code VARCHAR(64) NULL COMMENT '门店编号',
 ADD COLUMN store_kind VARCHAR(32) NULL COMMENT '门店类型',
 ADD COLUMN description TEXT NULL COMMENT '简介',
 ADD COLUMN logo_key VARCHAR(255) NULL COMMENT '标志资源',
 ADD COLUMN cover_key VARCHAR(255) NULL COMMENT '封面资源',
 ADD COLUMN contact_phone VARCHAR(32) NULL COMMENT '营业电话',
 ADD COLUMN region_id BIGINT UNSIGNED NULL COMMENT '区域',
 ADD COLUMN street_address VARCHAR(500) NULL COMMENT '详细地址',
 ADD COLUMN postal_code VARCHAR(20) NULL COMMENT '邮编',
 ADD COLUMN longitude DECIMAL(10,7) NULL COMMENT '经度',
 ADD COLUMN latitude DECIMAL(9,7) NULL COMMENT '纬度',
 ADD COLUMN timezone_name VARCHAR(64) NULL COMMENT '营业时区',
 ADD COLUMN pickup_enabled TINYINT UNSIGNED NULL COMMENT '支持自提',
 ADD COLUMN delivery_enabled TINYINT UNSIGNED NULL COMMENT '支持配送',
 ADD COLUMN created_at DATETIME NULL COMMENT '创建时间',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间',
 ADD COLUMN closed_at DATETIME NULL COMMENT '停业时间',
 ADD UNIQUE KEY uq_v2_store_code (merchant_id,store_code),
 ADD CONSTRAINT fk_v2_store_region FOREIGN KEY (region_id) REFERENCES regions(id);

ALTER TABLE product_categories
 ADD COLUMN category_code VARCHAR(64) NULL COMMENT '分类编号',
 ADD COLUMN image_key VARCHAR(255) NULL COMMENT '分类图',
 ADD COLUMN banner_key VARCHAR(255) NULL COMMENT '分类大图',
 ADD COLUMN sort_order INT UNSIGNED NULL COMMENT '排序',
 ADD COLUMN visibility TINYINT UNSIGNED NULL COMMENT '展示状态',
 ADD COLUMN created_at DATETIME NULL COMMENT '创建时间',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间',
 ADD UNIQUE KEY uq_v2_category_code (merchant_id,category_code);

ALTER TABLE products
 ADD COLUMN spu_code VARCHAR(64) NULL COMMENT 'SPU编码',
 ADD COLUMN subtitle VARCHAR(200) NULL COMMENT '副标题',
 ADD COLUMN summary VARCHAR(500) NULL COMMENT '简介',
 ADD COLUMN description MEDIUMTEXT NULL COMMENT '商品详情（输出须清洗）',
 ADD COLUMN search_keywords VARCHAR(500) NULL COMMENT '搜索关键词',
 ADD COLUMN brand_name VARCHAR(120) NULL COMMENT '品牌',
 ADD COLUMN unit_name VARCHAR(32) NULL COMMENT '单位',
 ADD COLUMN product_kind VARCHAR(32) NULL COMMENT '商品类型',
 ADD COLUMN cover_key VARCHAR(255) NULL COMMENT '主图资源',
 ADD COLUMN video_key VARCHAR(255) NULL COMMENT '视频资源',
 ADD COLUMN barcode VARCHAR(64) NULL COMMENT '条码',
 ADD COLUMN sort_order INT UNSIGNED NULL COMMENT '排序',
 ADD COLUMN review_status VARCHAR(24) NULL COMMENT '审核状态',
 ADD COLUMN spec_mode VARCHAR(24) NULL COMMENT '规格模式',
 ADD COLUMN min_purchase_qty INT UNSIGNED NULL COMMENT '起购量',
 ADD COLUMN max_purchase_qty INT UNSIGNED NULL COMMENT '限购量',
 ADD COLUMN presale_starts_at DATETIME NULL COMMENT '预售开始',
 ADD COLUMN presale_ends_at DATETIME NULL COMMENT '预售结束',
 ADD COLUMN expected_ship_at DATETIME NULL COMMENT '预计发货',
 ADD COLUMN shipping_mode VARCHAR(32) NULL COMMENT '配送模式',
 ADD COLUMN free_shipping TINYINT UNSIGNED NULL COMMENT '包邮标记',
 ADD COLUMN is_featured TINYINT UNSIGNED NULL COMMENT '推荐标记',
 ADD COLUMN is_new_arrival TINYINT UNSIGNED NULL COMMENT '新品标记',
 ADD COLUMN is_hot_sale TINYINT UNSIGNED NULL COMMENT '热卖推荐（非销量）',
 ADD COLUMN origin_country_code CHAR(2) NULL COMMENT '产地国家',
 ADD COLUMN manufacturer_name VARCHAR(160) NULL COMMENT '生产商',
 ADD COLUMN warranty_summary VARCHAR(500) NULL COMMENT '售后保障摘要',
 ADD COLUMN published_at DATETIME NULL COMMENT '上架时间',
 ADD COLUMN created_at DATETIME NULL COMMENT '创建时间',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间',
 ADD COLUMN archived_at DATETIME NULL COMMENT '归档时间',
 ADD UNIQUE KEY uq_v2_spu_code (merchant_id,spu_code),
 ADD KEY ix_v2_product_catalog (merchant_id,category_id,status,sort_order);

ALTER TABLE product_skus
 ADD COLUMN spec_label VARCHAR(255) NULL COMMENT '规格展示名',
 ADD COLUMN barcode VARCHAR(64) NULL COMMENT '条码',
 ADD COLUMN image_key VARCHAR(255) NULL COMMENT '规格图',
 ADD COLUMN list_price DECIMAL(14,2) UNSIGNED NULL COMMENT '标价',
 ADD COLUMN cost_price DECIMAL(14,2) UNSIGNED NULL COMMENT '成本价（受限）',
 ADD COLUMN member_price DECIMAL(14,2) UNSIGNED NULL COMMENT '会员参考价（不自动结算）',
 ADD COLUMN weight_grams INT UNSIGNED NULL COMMENT '重量克',
 ADD COLUMN length_mm INT UNSIGNED NULL COMMENT '长度毫米',
 ADD COLUMN width_mm INT UNSIGNED NULL COMMENT '宽度毫米',
 ADD COLUMN height_mm INT UNSIGNED NULL COMMENT '高度毫米',
 ADD COLUMN sale_status TINYINT UNSIGNED NULL COMMENT '销售状态',
 ADD COLUMN sort_order INT UNSIGNED NULL COMMENT '排序',
 ADD COLUMN created_at DATETIME NULL COMMENT '创建时间',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间',
 ADD COLUMN archived_at DATETIME NULL COMMENT '归档时间',
 ADD UNIQUE KEY uq_v2_sku_product (merchant_id,product_id,id);

ALTER TABLE inventory
 ADD COLUMN safety_stock INT UNSIGNED NULL COMMENT '预警阈值',
 ADD COLUMN bin_code VARCHAR(64) NULL COMMENT '货位',
 ADD COLUMN last_counted_at DATETIME NULL COMMENT '最后盘点',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间';

ALTER TABLE orders
 ADD COLUMN order_number VARCHAR(64) NULL COMMENT '订单编号',
 ADD COLUMN source_channel VARCHAR(32) NULL COMMENT '下单来源',
 ADD COLUMN currency_code CHAR(3) NULL COMMENT '币种（未知留空）',
 ADD COLUMN goods_subtotal DECIMAL(14,2) UNSIGNED NULL COMMENT '商品金额快照',
 ADD COLUMN shipping_fee DECIMAL(14,2) UNSIGNED NULL COMMENT '运费快照',
 ADD COLUMN discount_amount DECIMAL(14,2) UNSIGNED NULL COMMENT '优惠快照',
 ADD COLUMN amount_due DECIMAL(14,2) UNSIGNED NULL COMMENT '应付金额快照',
 ADD COLUMN payment_status VARCHAR(24) NULL COMMENT '支付状态（未核验留空）',
 ADD COLUMN fulfillment_status VARCHAR(24) NULL COMMENT '履约状态',
 ADD COLUMN after_sale_status VARCHAR(24) NULL COMMENT '售后状态',
 ADD COLUMN delivery_method VARCHAR(24) NULL COMMENT '配送方式',
 ADD COLUMN buyer_note VARCHAR(500) NULL COMMENT '买家备注（受限）',
 ADD COLUMN merchant_note VARCHAR(500) NULL COMMENT '商家备注（受限）',
 ADD COLUMN placed_at DATETIME NULL COMMENT '下单时间',
 ADD COLUMN paid_at DATETIME NULL COMMENT '支付确认时间',
 ADD COLUMN shipped_at DATETIME NULL COMMENT '发货时间',
 ADD COLUMN received_at DATETIME NULL COMMENT '签收时间',
 ADD COLUMN completed_at DATETIME NULL COMMENT '完成时间',
 ADD COLUMN cancelled_at DATETIME NULL COMMENT '取消时间',
 ADD COLUMN cancel_reason_code VARCHAR(64) NULL COMMENT '取消原因',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间',
 ADD COLUMN archived_at DATETIME NULL COMMENT '归档时间',
 ADD UNIQUE KEY uq_v2_order_number (order_number),
 ADD KEY ix_v2_order_buyer (buyer_id,created_at,id);

ALTER TABLE order_items
 ADD COLUMN product_name_snapshot VARCHAR(200) NULL COMMENT '商品名称快照',
 ADD COLUMN sku_code_snapshot VARCHAR(64) NULL COMMENT '规格编码快照',
 ADD COLUMN spec_label_snapshot VARCHAR(255) NULL COMMENT '规格组合快照',
 ADD COLUMN image_key_snapshot VARCHAR(255) NULL COMMENT '图片快照',
 ADD COLUMN unit_name_snapshot VARCHAR(32) NULL COMMENT '单位快照',
 ADD COLUMN list_price_snapshot DECIMAL(14,2) UNSIGNED NULL COMMENT '标价快照',
 ADD COLUMN discount_amount DECIMAL(14,2) UNSIGNED NULL COMMENT '行优惠',
 ADD COLUMN line_amount DECIMAL(14,2) UNSIGNED NULL COMMENT '行金额快照',
 ADD COLUMN currency_code CHAR(3) NULL COMMENT '币种',
 ADD COLUMN created_at DATETIME NULL COMMENT '创建时间';

ALTER TABLE service_providers
 ADD COLUMN provider_code VARCHAR(64) NULL COMMENT '服务商编号',
 ADD COLUMN display_name VARCHAR(160) NULL COMMENT '服务商名称',
 ADD COLUMN organization_name VARCHAR(200) NULL COMMENT '组织名称',
 ADD COLUMN provider_kind VARCHAR(32) NULL COMMENT '服务商类型',
 ADD COLUMN contact_name VARCHAR(100) NULL COMMENT '联系人（受限）',
 ADD COLUMN contact_phone VARCHAR(32) NULL COMMENT '联系电话（受限）',
 ADD COLUMN contact_email VARCHAR(254) NULL COMMENT '邮箱（受限）',
 ADD COLUMN review_status VARCHAR(24) NULL COMMENT '审核状态',
 ADD COLUMN approved_at DATETIME NULL COMMENT '批准时间',
 ADD COLUMN created_at DATETIME NULL COMMENT '创建时间',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间',
 ADD UNIQUE KEY uq_v2_provider_code (provider_code);

ALTER TABLE teams
 ADD COLUMN team_code VARCHAR(64) NULL COMMENT '团队编号',
 ADD COLUMN description VARCHAR(500) NULL COMMENT '团队简介',
 ADD COLUMN created_at DATETIME NULL COMMENT '创建时间',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间',
 ADD UNIQUE KEY uq_v2_team_code (provider_id,team_code);

ALTER TABLE supply_suppliers
 ADD COLUMN legal_name VARCHAR(200) NULL COMMENT '供应商主体',
 ADD COLUMN supplier_kind VARCHAR(32) NULL COMMENT '供应商类型',
 ADD COLUMN contact_name VARCHAR(100) NULL COMMENT '联系人（受限）',
 ADD COLUMN contact_phone VARCHAR(32) NULL COMMENT '联系电话（受限）',
 ADD COLUMN contact_email VARCHAR(254) NULL COMMENT '邮箱（受限）',
 ADD COLUMN business_address VARCHAR(500) NULL COMMENT '经营地址',
 ADD COLUMN review_status VARCHAR(24) NULL COMMENT '审核状态',
 ADD COLUMN updated_at DATETIME NULL COMMENT '更新时间';

CREATE TABLE user_addresses (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 recipient_name VARCHAR(100) NOT NULL,
 recipient_phone VARCHAR(32) NOT NULL,
 country_code CHAR(2) NULL,
 region_id BIGINT UNSIGNED NULL,
 province_name VARCHAR(100) NULL,
 city_name VARCHAR(100) NULL,
 district_name VARCHAR(100) NULL,
 street_address VARCHAR(500) NOT NULL,
 postal_code VARCHAR(20) NULL,
 address_label VARCHAR(32) NULL,
 longitude DECIMAL(10,7) NULL,
 latitude DECIMAL(9,7) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 archived_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v2_address_user(user_id,id),
 CONSTRAINT fk_v2_addr_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v2_addr_region FOREIGN KEY(region_id) REFERENCES regions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_address_defaults (
 user_id BIGINT UNSIGNED NOT NULL,
 address_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(user_id),
 CONSTRAINT fk_v2_default_addr FOREIGN KEY(user_id,address_id) REFERENCES user_addresses(user_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE merchant_onboarding_requests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 applicant_user_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(80) NOT NULL,
 legal_name VARCHAR(200) NOT NULL,
 merchant_kind VARCHAR(32) NULL,
 contact_name VARCHAR(100) NULL,
 contact_phone VARCHAR(32) NULL,
 business_address VARCHAR(500) NULL,
 region_id BIGINT UNSIGNED NULL,
 review_status VARCHAR(24) NOT NULL DEFAULT 'draft',
 reviewer_user_id BIGINT UNSIGNED NULL,
 review_reason VARCHAR(500) NULL,
 submitted_at DATETIME NULL,
 reviewed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v2_onboarding_key(merchant_id,request_key),
 UNIQUE KEY uq_v2_onboarding_tenant(merchant_id,id),
 CONSTRAINT fk_v2_onboard_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id),
 CONSTRAINT fk_v2_onboard_applicant FOREIGN KEY(applicant_user_id) REFERENCES users(id),
 CONSTRAINT fk_v2_onboard_reviewer FOREIGN KEY(reviewer_user_id) REFERENCES users(id),
 CONSTRAINT fk_v2_onboard_region FOREIGN KEY(region_id) REFERENCES regions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE merchant_onboarding_documents (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 document_kind VARCHAR(32) NOT NULL,
 private_object_key VARCHAR(255) NOT NULL,
 content_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 valid_until DATE NULL,
 review_status VARCHAR(24) NOT NULL DEFAULT 'pending',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 CONSTRAINT fk_v2_onboard_doc FOREIGN KEY(merchant_id,request_id) REFERENCES merchant_onboarding_requests(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE store_operating_hours (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 weekday_number TINYINT UNSIGNED NOT NULL,
 opens_at TIME NOT NULL,
 closes_at TIME NOT NULL,
 crosses_midnight TINYINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v2_store_hours(merchant_id,store_id,weekday_number,opens_at),
 CONSTRAINT fk_v2_store_hours FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_media (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 media_kind VARCHAR(24) NOT NULL,
 object_key VARCHAR(255) NOT NULL,
 alt_text VARCHAR(255) NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 KEY ix_v2_media(merchant_id,product_id,sort_order),
 CONSTRAINT fk_v2_media_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_options (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 option_name VARCHAR(100) NOT NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v2_option_tenant(merchant_id,product_id,id),
 UNIQUE KEY uq_v2_option_name(merchant_id,product_id,option_name),
 CONSTRAINT fk_v2_option_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_option_values (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 option_id BIGINT UNSIGNED NOT NULL,
 value_label VARCHAR(120) NOT NULL,
 image_key VARCHAR(255) NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v2_value_tenant(merchant_id,product_id,option_id,id),
 UNIQUE KEY uq_v2_value_label(merchant_id,product_id,option_id,value_label),
 CONSTRAINT fk_v2_option_value FOREIGN KEY(merchant_id,product_id,option_id) REFERENCES product_options(merchant_id,product_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_sku_option_values (
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 sku_id BIGINT UNSIGNED NOT NULL,
 option_id BIGINT UNSIGNED NOT NULL,
 option_value_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(merchant_id,product_id,sku_id,option_id),
 CONSTRAINT fk_v2_sku_opt_sku FOREIGN KEY(merchant_id,product_id,sku_id) REFERENCES product_skus(merchant_id,product_id,id),
 CONSTRAINT fk_v2_sku_opt_value FOREIGN KEY(merchant_id,product_id,option_id,option_value_id) REFERENCES product_option_values(merchant_id,product_id,option_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_parameters (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 parameter_name VARCHAR(120) NOT NULL,
 parameter_value VARCHAR(500) NOT NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v2_param_name(merchant_id,product_id,parameter_name),
 CONSTRAINT fk_v2_param_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_delivery_snapshots (
 merchant_id BIGINT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 recipient_name VARCHAR(100) NOT NULL,
 recipient_phone VARCHAR(32) NOT NULL,
 country_code CHAR(2) NULL,
 province_name VARCHAR(100) NULL,
 city_name VARCHAR(100) NULL,
 district_name VARCHAR(100) NULL,
 street_address VARCHAR(500) NOT NULL,
 postal_code VARCHAR(20) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(merchant_id,order_id),
 CONSTRAINT fk_v2_delivery_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shopping_cart_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 user_id BIGINT UNSIGNED NOT NULL,
 merchant_id BIGINT UNSIGNED NOT NULL,
 store_id BIGINT UNSIGNED NOT NULL,
 sku_id BIGINT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 selected TINYINT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v2_cart_sku(user_id,merchant_id,store_id,sku_id),
 CONSTRAINT fk_v2_cart_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_v2_cart_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id),
 CONSTRAINT fk_v2_cart_sku FOREIGN KEY(merchant_id,sku_id) REFERENCES product_skus(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_tags (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 merchant_id BIGINT UNSIGNED NOT NULL,
 tag_name VARCHAR(100) NOT NULL,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_v2_tag_tenant(merchant_id,id),
 UNIQUE KEY uq_v2_tag_name(merchant_id,tag_name),
 CONSTRAINT fk_v2_tag_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_tag_links (
 merchant_id BIGINT UNSIGNED NOT NULL,
 product_id BIGINT UNSIGNED NOT NULL,
 tag_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(merchant_id,product_id,tag_id),
 CONSTRAINT fk_v2_tag_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id),
 CONSTRAINT fk_v2_tag_link FOREIGN KEY(merchant_id,tag_id) REFERENCES product_tags(merchant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
