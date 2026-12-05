# DB-V2-01 商城主数据扩充（候选，待CI）
用户确认参考CRMEB业务范围、自主英文snake_case命名，不照搬其密码、虚拟销量、佣金和资产规则。参考官方SQL https://github.com/crmeb/CRMEB/blob/master/crmeb/public/install/crmeb.sql （blob 4728c0ee2e2e8bde82a4fc663c98d3f5127f71bb）。
基线15份迁移，48表/301字段（源码统计）/89外键；新增旧表160列、新表14张共110列，目标62表/571列（源码估算）/113外键，待真实MySQL核对。可执行候选 services/backend/database/upgrade-candidates/016_commerce_master_data.sql，不进入现有15份正式迁移和部署包。Foundation CI 在既有数据库迁移测试后执行候选；对比48表所有旧列数据、验证新增字段/外键和合成样例。DDL隐式提交，失败只弃用临时CI库。正式升级前须验证4755条合成数据、备份恢复、现有API及浏览器回归。

## users (+15)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| nickname | VARCHAR(80) | 昵称 |
| avatar_key | VARCHAR(255) | 头像资源键 |
| display_name | VARCHAR(120) | 展示姓名 |
| phone_e164 | VARCHAR(20) | 手机号（受限） |
| email | VARCHAR(254) | 邮箱（受限） |
| birth_date | DATE | 生日（可选受限） |
| locale | VARCHAR(16) | 语言地区 |
| timezone_name | VARCHAR(64) | 时区 |
| registration_channel | VARCHAR(32) | 注册渠道 |
| last_login_at | DATETIME | 最近登录时间 |
| phone_verified_at | DATETIME | 手机核验时间 |
| email_verified_at | DATETIME | 邮箱核验时间 |
| admin_note | VARCHAR(500) | 后台备注（受限） |
| updated_at | DATETIME | 资料更新时间 |
| closed_at | DATETIME | 注销时间 |

## merchants (+16)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| merchant_code | VARCHAR(64) | 商家编号 |
| legal_name | VARCHAR(200) | 登记主体 |
| merchant_kind | VARCHAR(32) | 商家类型 |
| brand_name | VARCHAR(160) | 品牌 |
| logo_key | VARCHAR(255) | 标志资源 |
| cover_key | VARCHAR(255) | 封面资源 |
| description | TEXT | 简介 |
| contact_name | VARCHAR(100) | 联系人（受限） |
| contact_phone | VARCHAR(32) | 电话（受限） |
| contact_email | VARCHAR(254) | 邮箱（受限） |
| region_id | BIGINT UNSIGNED | 区域 |
| business_address | VARCHAR(500) | 经营地址 |
| review_status | VARCHAR(24) | 审核状态 |
| approved_at | DATETIME | 批准时间 |
| updated_at | DATETIME | 更新时间 |
| closed_at | DATETIME | 停业时间 |

## stores (+17)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| store_code | VARCHAR(64) | 门店编号 |
| store_kind | VARCHAR(32) | 门店类型 |
| description | TEXT | 简介 |
| logo_key | VARCHAR(255) | 标志资源 |
| cover_key | VARCHAR(255) | 封面资源 |
| contact_phone | VARCHAR(32) | 营业电话 |
| region_id | BIGINT UNSIGNED | 区域 |
| street_address | VARCHAR(500) | 详细地址 |
| postal_code | VARCHAR(20) | 邮编 |
| longitude | DECIMAL(10,7) | 经度 |
| latitude | DECIMAL(9,7) | 纬度 |
| timezone_name | VARCHAR(64) | 营业时区 |
| pickup_enabled | TINYINT UNSIGNED | 支持自提 |
| delivery_enabled | TINYINT UNSIGNED | 支持配送 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |
| closed_at | DATETIME | 停业时间 |

## product_categories (+7)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| category_code | VARCHAR(64) | 分类编号 |
| image_key | VARCHAR(255) | 分类图 |
| banner_key | VARCHAR(255) | 分类大图 |
| sort_order | INT UNSIGNED | 排序 |
| visibility | TINYINT UNSIGNED | 展示状态 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

## products (+31)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| spu_code | VARCHAR(64) | SPU编码 |
| subtitle | VARCHAR(200) | 副标题 |
| summary | VARCHAR(500) | 简介 |
| description | MEDIUMTEXT | 商品详情（输出须清洗） |
| search_keywords | VARCHAR(500) | 搜索关键词 |
| brand_name | VARCHAR(120) | 品牌 |
| unit_name | VARCHAR(32) | 单位 |
| product_kind | VARCHAR(32) | 商品类型 |
| cover_key | VARCHAR(255) | 主图资源 |
| video_key | VARCHAR(255) | 视频资源 |
| barcode | VARCHAR(64) | 条码 |
| sort_order | INT UNSIGNED | 排序 |
| review_status | VARCHAR(24) | 审核状态 |
| spec_mode | VARCHAR(24) | 规格模式 |
| min_purchase_qty | INT UNSIGNED | 起购量 |
| max_purchase_qty | INT UNSIGNED | 限购量 |
| presale_starts_at | DATETIME | 预售开始 |
| presale_ends_at | DATETIME | 预售结束 |
| expected_ship_at | DATETIME | 预计发货 |
| shipping_mode | VARCHAR(32) | 配送模式 |
| free_shipping | TINYINT UNSIGNED | 包邮标记 |
| is_featured | TINYINT UNSIGNED | 推荐标记 |
| is_new_arrival | TINYINT UNSIGNED | 新品标记 |
| is_hot_sale | TINYINT UNSIGNED | 热卖推荐（非销量） |
| origin_country_code | CHAR(2) | 产地国家 |
| manufacturer_name | VARCHAR(160) | 生产商 |
| warranty_summary | VARCHAR(500) | 售后保障摘要 |
| published_at | DATETIME | 上架时间 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |
| archived_at | DATETIME | 归档时间 |

## product_skus (+15)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| spec_label | VARCHAR(255) | 规格展示名 |
| barcode | VARCHAR(64) | 条码 |
| image_key | VARCHAR(255) | 规格图 |
| list_price | DECIMAL(14,2) UNSIGNED | 标价 |
| cost_price | DECIMAL(14,2) UNSIGNED | 成本价（受限） |
| member_price | DECIMAL(14,2) UNSIGNED | 会员参考价（不自动结算） |
| weight_grams | INT UNSIGNED | 重量克 |
| length_mm | INT UNSIGNED | 长度毫米 |
| width_mm | INT UNSIGNED | 宽度毫米 |
| height_mm | INT UNSIGNED | 高度毫米 |
| sale_status | TINYINT UNSIGNED | 销售状态 |
| sort_order | INT UNSIGNED | 排序 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |
| archived_at | DATETIME | 归档时间 |

## inventory (+4)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| safety_stock | INT UNSIGNED | 预警阈值 |
| bin_code | VARCHAR(64) | 货位 |
| last_counted_at | DATETIME | 最后盘点 |
| updated_at | DATETIME | 更新时间 |

## orders (+22)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| order_number | VARCHAR(64) | 订单编号 |
| source_channel | VARCHAR(32) | 下单来源 |
| currency_code | CHAR(3) | 币种（未知留空） |
| goods_subtotal | DECIMAL(14,2) UNSIGNED | 商品金额快照 |
| shipping_fee | DECIMAL(14,2) UNSIGNED | 运费快照 |
| discount_amount | DECIMAL(14,2) UNSIGNED | 优惠快照 |
| amount_due | DECIMAL(14,2) UNSIGNED | 应付金额快照 |
| payment_status | VARCHAR(24) | 支付状态（未核验留空） |
| fulfillment_status | VARCHAR(24) | 履约状态 |
| after_sale_status | VARCHAR(24) | 售后状态 |
| delivery_method | VARCHAR(24) | 配送方式 |
| buyer_note | VARCHAR(500) | 买家备注（受限） |
| merchant_note | VARCHAR(500) | 商家备注（受限） |
| placed_at | DATETIME | 下单时间 |
| paid_at | DATETIME | 支付确认时间 |
| shipped_at | DATETIME | 发货时间 |
| received_at | DATETIME | 签收时间 |
| completed_at | DATETIME | 完成时间 |
| cancelled_at | DATETIME | 取消时间 |
| cancel_reason_code | VARCHAR(64) | 取消原因 |
| updated_at | DATETIME | 更新时间 |
| archived_at | DATETIME | 归档时间 |

## order_items (+10)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| product_name_snapshot | VARCHAR(200) | 商品名称快照 |
| sku_code_snapshot | VARCHAR(64) | 规格编码快照 |
| spec_label_snapshot | VARCHAR(255) | 规格组合快照 |
| image_key_snapshot | VARCHAR(255) | 图片快照 |
| unit_name_snapshot | VARCHAR(32) | 单位快照 |
| list_price_snapshot | DECIMAL(14,2) UNSIGNED | 标价快照 |
| discount_amount | DECIMAL(14,2) UNSIGNED | 行优惠 |
| line_amount | DECIMAL(14,2) UNSIGNED | 行金额快照 |
| currency_code | CHAR(3) | 币种 |
| created_at | DATETIME | 创建时间 |

## service_providers (+11)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| provider_code | VARCHAR(64) | 服务商编号 |
| display_name | VARCHAR(160) | 服务商名称 |
| organization_name | VARCHAR(200) | 组织名称 |
| provider_kind | VARCHAR(32) | 服务商类型 |
| contact_name | VARCHAR(100) | 联系人（受限） |
| contact_phone | VARCHAR(32) | 联系电话（受限） |
| contact_email | VARCHAR(254) | 邮箱（受限） |
| review_status | VARCHAR(24) | 审核状态 |
| approved_at | DATETIME | 批准时间 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

## teams (+4)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| team_code | VARCHAR(64) | 团队编号 |
| description | VARCHAR(500) | 团队简介 |
| created_at | DATETIME | 创建时间 |
| updated_at | DATETIME | 更新时间 |

## supply_suppliers (+8)
| 字段 | 类型（可空） | 含义 |
|---|---|---|
| legal_name | VARCHAR(200) | 供应商主体 |
| supplier_kind | VARCHAR(32) | 供应商类型 |
| contact_name | VARCHAR(100) | 联系人（受限） |
| contact_phone | VARCHAR(32) | 联系电话（受限） |
| contact_email | VARCHAR(254) | 邮箱（受限） |
| business_address | VARCHAR(500) | 经营地址 |
| review_status | VARCHAR(24) | 审核状态 |
| updated_at | DATETIME | 更新时间 |

## user_addresses (17列)
用户多收货地址（受限）。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- user_id BIGINT UNSIGNED NOT NULL
- recipient_name VARCHAR(100) NOT NULL
- recipient_phone VARCHAR(32) NOT NULL
- country_code CHAR(2) NULL
- region_id BIGINT UNSIGNED NULL
- province_name VARCHAR(100) NULL
- city_name VARCHAR(100) NULL
- district_name VARCHAR(100) NULL
- street_address VARCHAR(500) NOT NULL
- postal_code VARCHAR(20) NULL
- address_label VARCHAR(32) NULL
- longitude DECIMAL(10,7) NULL
- latitude DECIMAL(9,7) NULL
- created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
- updated_at DATETIME NULL
- archived_at DATETIME NULL
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v2_address_user(user_id,id)
- CONSTRAINT fk_v2_addr_user FOREIGN KEY(user_id) REFERENCES users(id)
- CONSTRAINT fk_v2_addr_region FOREIGN KEY(region_id) REFERENCES regions(id)

## user_address_defaults (2列)
每用户唯一默认地址。
- user_id BIGINT UNSIGNED NOT NULL
- address_id BIGINT UNSIGNED NOT NULL
约束：
- PRIMARY KEY(user_id)
- CONSTRAINT fk_v2_default_addr FOREIGN KEY(user_id,address_id) REFERENCES user_addresses(user_id,id)

## merchant_onboarding_requests (16列)
商家入驻申请及审核。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- merchant_id BIGINT UNSIGNED NOT NULL
- applicant_user_id BIGINT UNSIGNED NOT NULL
- request_key VARCHAR(80) NOT NULL
- legal_name VARCHAR(200) NOT NULL
- merchant_kind VARCHAR(32) NULL
- contact_name VARCHAR(100) NULL
- contact_phone VARCHAR(32) NULL
- business_address VARCHAR(500) NULL
- region_id BIGINT UNSIGNED NULL
- review_status VARCHAR(24) NOT NULL DEFAULT 'draft'
- reviewer_user_id BIGINT UNSIGNED NULL
- review_reason VARCHAR(500) NULL
- submitted_at DATETIME NULL
- reviewed_at DATETIME NULL
- created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v2_onboarding_key(merchant_id,request_key)
- UNIQUE KEY uq_v2_onboarding_tenant(merchant_id,id)
- CONSTRAINT fk_v2_onboard_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)
- CONSTRAINT fk_v2_onboard_applicant FOREIGN KEY(applicant_user_id) REFERENCES users(id)
- CONSTRAINT fk_v2_onboard_reviewer FOREIGN KEY(reviewer_user_id) REFERENCES users(id)
- CONSTRAINT fk_v2_onboard_region FOREIGN KEY(region_id) REFERENCES regions(id)

## merchant_onboarding_documents (9列)
私有商家资质资源引用。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- merchant_id BIGINT UNSIGNED NOT NULL
- request_id BIGINT UNSIGNED NOT NULL
- document_kind VARCHAR(32) NOT NULL
- private_object_key VARCHAR(255) NOT NULL
- content_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL
- valid_until DATE NULL
- review_status VARCHAR(24) NOT NULL DEFAULT 'pending'
- created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
约束：
- PRIMARY KEY(id)
- CONSTRAINT fk_v2_onboard_doc FOREIGN KEY(merchant_id,request_id) REFERENCES merchant_onboarding_requests(merchant_id,id)

## store_operating_hours (7列)
门店每周多时段营业时间。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- merchant_id BIGINT UNSIGNED NOT NULL
- store_id BIGINT UNSIGNED NOT NULL
- weekday_number TINYINT UNSIGNED NOT NULL
- opens_at TIME NOT NULL
- closes_at TIME NOT NULL
- crosses_midnight TINYINT UNSIGNED NOT NULL DEFAULT 0
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v2_store_hours(merchant_id,store_id,weekday_number,opens_at)
- CONSTRAINT fk_v2_store_hours FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id)

## product_media (8列)
商品图文视频资源。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- merchant_id BIGINT UNSIGNED NOT NULL
- product_id BIGINT UNSIGNED NOT NULL
- media_kind VARCHAR(24) NOT NULL
- object_key VARCHAR(255) NOT NULL
- alt_text VARCHAR(255) NULL
- sort_order INT UNSIGNED NOT NULL DEFAULT 0
- created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
约束：
- PRIMARY KEY(id)
- KEY ix_v2_media(merchant_id,product_id,sort_order)
- CONSTRAINT fk_v2_media_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)

## product_options (5列)
商品规格维度。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- merchant_id BIGINT UNSIGNED NOT NULL
- product_id BIGINT UNSIGNED NOT NULL
- option_name VARCHAR(100) NOT NULL
- sort_order INT UNSIGNED NOT NULL DEFAULT 0
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v2_option_tenant(merchant_id,product_id,id)
- UNIQUE KEY uq_v2_option_name(merchant_id,product_id,option_name)
- CONSTRAINT fk_v2_option_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)

## product_option_values (7列)
规格选项值。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- merchant_id BIGINT UNSIGNED NOT NULL
- product_id BIGINT UNSIGNED NOT NULL
- option_id BIGINT UNSIGNED NOT NULL
- value_label VARCHAR(120) NOT NULL
- image_key VARCHAR(255) NULL
- sort_order INT UNSIGNED NOT NULL DEFAULT 0
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v2_value_tenant(merchant_id,product_id,option_id,id)
- UNIQUE KEY uq_v2_value_label(merchant_id,product_id,option_id,value_label)
- CONSTRAINT fk_v2_option_value FOREIGN KEY(merchant_id,product_id,option_id) REFERENCES product_options(merchant_id,product_id,id)

## product_sku_option_values (5列)
SKU规格关联（同商家同商品）。
- merchant_id BIGINT UNSIGNED NOT NULL
- product_id BIGINT UNSIGNED NOT NULL
- sku_id BIGINT UNSIGNED NOT NULL
- option_id BIGINT UNSIGNED NOT NULL
- option_value_id BIGINT UNSIGNED NOT NULL
约束：
- PRIMARY KEY(merchant_id,product_id,sku_id,option_id)
- CONSTRAINT fk_v2_sku_opt_sku FOREIGN KEY(merchant_id,product_id,sku_id) REFERENCES product_skus(merchant_id,product_id,id)
- CONSTRAINT fk_v2_sku_opt_value FOREIGN KEY(merchant_id,product_id,option_id,option_value_id) REFERENCES product_option_values(merchant_id,product_id,option_id,id)

## product_parameters (6列)
商品参数。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- merchant_id BIGINT UNSIGNED NOT NULL
- product_id BIGINT UNSIGNED NOT NULL
- parameter_name VARCHAR(120) NOT NULL
- parameter_value VARCHAR(500) NOT NULL
- sort_order INT UNSIGNED NOT NULL DEFAULT 0
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v2_param_name(merchant_id,product_id,parameter_name)
- CONSTRAINT fk_v2_param_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)

## order_delivery_snapshots (11列)
订单收货地址业务快照（受限）。
- merchant_id BIGINT UNSIGNED NOT NULL
- order_id BIGINT UNSIGNED NOT NULL
- recipient_name VARCHAR(100) NOT NULL
- recipient_phone VARCHAR(32) NOT NULL
- country_code CHAR(2) NULL
- province_name VARCHAR(100) NULL
- city_name VARCHAR(100) NULL
- district_name VARCHAR(100) NULL
- street_address VARCHAR(500) NOT NULL
- postal_code VARCHAR(20) NULL
- created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
约束：
- PRIMARY KEY(merchant_id,order_id)
- CONSTRAINT fk_v2_delivery_order FOREIGN KEY(merchant_id,order_id) REFERENCES orders(merchant_id,id)

## shopping_cart_items (9列)
用户门店SKU购物车。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- user_id BIGINT UNSIGNED NOT NULL
- merchant_id BIGINT UNSIGNED NOT NULL
- store_id BIGINT UNSIGNED NOT NULL
- sku_id BIGINT UNSIGNED NOT NULL
- quantity INT UNSIGNED NOT NULL
- selected TINYINT UNSIGNED NOT NULL DEFAULT 1
- created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
- updated_at DATETIME NULL
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v2_cart_sku(user_id,merchant_id,store_id,sku_id)
- CONSTRAINT fk_v2_cart_user FOREIGN KEY(user_id) REFERENCES users(id)
- CONSTRAINT fk_v2_cart_store FOREIGN KEY(merchant_id,store_id) REFERENCES stores(merchant_id,id)
- CONSTRAINT fk_v2_cart_sku FOREIGN KEY(merchant_id,sku_id) REFERENCES product_skus(merchant_id,id)

## product_tags (5列)
商家商品标签。
- id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
- merchant_id BIGINT UNSIGNED NOT NULL
- tag_name VARCHAR(100) NOT NULL
- sort_order INT UNSIGNED NOT NULL DEFAULT 0
- created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
约束：
- PRIMARY KEY(id)
- UNIQUE KEY uq_v2_tag_tenant(merchant_id,id)
- UNIQUE KEY uq_v2_tag_name(merchant_id,tag_name)
- CONSTRAINT fk_v2_tag_merchant FOREIGN KEY(merchant_id) REFERENCES merchants(id)

## product_tag_links (3列)
商品标签关联。
- merchant_id BIGINT UNSIGNED NOT NULL
- product_id BIGINT UNSIGNED NOT NULL
- tag_id BIGINT UNSIGNED NOT NULL
约束：
- PRIMARY KEY(merchant_id,product_id,tag_id)
- CONSTRAINT fk_v2_tag_product FOREIGN KEY(merchant_id,product_id) REFERENCES products(merchant_id,id)
- CONSTRAINT fk_v2_tag_link FOREIGN KEY(merchant_id,tag_id) REFERENCES product_tags(merchant_id,id)

## 边界和后续批次
历史未知均NULL，不伪造支付、币种、价格、审核、收益或销售统计。保留auth_credentials及独立资产账本、现有price/total_amount/quantity语义。电话、邮箱、生日、地址、成本、备注、私有资源默认不公开；后续API做字段投影、权限和隐私/加密/保留策略。MySQL5.7不执行CHECK；正数量、星期、经纬度、时间、布尔、状态、完整SKU组合唯一性、订单对账和访问权限由服务端严格校验。禁止未批准支付/奖励/结算规则。
后续DB-V2-02：品牌、平台分类、评价、收藏、用户会员标签、账户事件、商品审核历史、仓储库存流水、运费模板、履约拆单、支付退款和发票；再补贡献值/代金券、职级/团队、服务商、供应链、财务、客服通知、RBAC。按业务实际需要和逐批测试设计，不为数量而复制字段。正式增量迁移和后台API/页面联调尚待执行。消费者APP最后。

DB-V2-01 已真实验收：Commit 8ae5a43c5ea11c078a3c2b2139b6def007b99e0e，Foundation CI [47489589694](https://github.com/2111854296/value-ecommerce/actions/runs/47489589694) completed/success 6/6。database-migration 145579027672 日志 2026-12-05T06:34:36.1320067Z：301→571字段、62表113外键、原48表投影完全一致、10项非法约束拒绝及合成写入通过。backend-api 145579027729：449项认证HTTP、174项服务商HTTP、144项契约检查、原订单库存/账本/审计专项通过；browser-integration 145579027378：94+68项真实Chromium通过；三端构建成功。注意API与浏览器仍使用原15份正式迁移，不是扩展结构联调，未修改源站。

后续候选见 [DB-V2-02](DB_V2_COMMERCE_OPERATIONS.md)。
