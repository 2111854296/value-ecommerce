# 数据库同步：A 基线全量 SQL、字段字典、功能依赖

同步版本：C 父基线 A 737ede27fed9fd70b77e67e37c73ef0f66aca66a；A 当前 HEAD e82f7f3df49821452fe36fabd018c0c72929a93f（Foundation Run 47633352419 成功）。本次上游仅增加商家图片候选 API 并给 CatalogImageUpload 增加可选商家租户参数/审计路径；A 的图片元数据/审计依赖 021/019 候选，不增加 SQL。C 消费者地址 API 不调用此功能；消费者公开图片源仍需 A 批准。C 直接继承父基线原始 SQL 及字段字典，不另存一份可能漂移的 DDL。以下索引逐份对应真实源码，表名来自 CREATE TABLE；ALTER、类型、缺省、索引、约束、外键、权限和顺序以链接中的完整 SQL 为准，不能仅凭名称推断业务权限。全部 27 份文件均是代码资产；仅 001–015 为既有迁移，016–027 是候选，必须区别生产状态。CI 已分别实测 001–019 的原有 schema 规模；C 地址测试在独立临时 MySQL 5.7.44 顺序执行 001–015 + 候选 016，不代表生产应用候选迁移。A 当前源站最后记录仍为 V1，不能假定生产已升级。未执行本次服务器 SQL。禁止导入真实客户数据。

## 实际字段字典与升级规范
[总设计](../DATABASE_DESIGN.md)；[016 主数据字段](../DB_V2_MASTER_DATA.md)；[017 商城运营字段](../DB_V2_COMMERCE_OPERATIONS.md)；[018 核心业务字段](../DB_V2_CORE_BUSINESS.md)；[019 平台运营字段](../DB_V2_PLATFORM_OPERATIONS.md)；[备份恢复证明](../DB_V2_UPGRADE_PROOF.md)；[服务器影子库](../DB_V2_ORIGIN_SHADOW.md)。020–027 的字段、约束、默认值、枚举全部以各自 SQL 为准。A 上游 [数据库目录](https://github.com/2111854296/value-ecommerce/tree/737ede27fed9fd70b77e67e37c73ef0f66aca66a/services/backend/database)。

## 27 份 SQL 文件与全部 CREATE TABLE 表名
| SQL 文件（完整字段点击） | 范围 | 创建表/说明 |
|---|---|---|
| [001_identity_tenant.sql](../../../services/backend/database/migrations/001_identity_tenant.sql) | 既有 | users, roles, user_roles, merchants, stores, merchant_members |
| [002_catalog_grid.sql](../../../services/backend/database/migrations/002_catalog_grid.sql) | 既有 | regions, service_providers, provider_regions, teams, team_members, product_categories, products, product_skus, inventory |
| [003_auth_orders.sql](../../../services/backend/database/migrations/003_auth_orders.sql) | 既有 | auth_credentials, auth_sessions, orders, order_items, order_status_events |
| [004_order_draft_hash.sql](../../../services/backend/database/migrations/004_order_draft_hash.sql) | 既有 | 无新表；订单草稿哈希字段 |
| [005_stock_reservation.sql](../../../services/backend/database/migrations/005_stock_reservation.sql) | 既有 | order_stock_reservations |
| [006_reservation_deadline.sql](../../../services/backend/database/migrations/006_reservation_deadline.sql) | 既有 | 无新表；预占期限 |
| [007_contribution_ledger.sql](../../../services/backend/database/migrations/007_contribution_ledger.sql) | 既有 | contribution_accounts, contribution_entries |
| [008_voucher_foundation.sql](../../../services/backend/database/migrations/008_voucher_foundation.sql) | 既有 | voucher_accounts, voucher_dispatch_batches, voucher_lifecycle_intents |
| [009_rank_review_drafts.sql](../../../services/backend/database/migrations/009_rank_review_drafts.sql) | 既有 | rank_config_versions, rank_definitions, rank_review_requests, merchant_concession_drafts, merchant_tip_intents |
| [010_task_ad_review.sql](../../../services/backend/database/migrations/010_task_ad_review.sql) | 既有 | task_definitions, task_submissions, ad_placements, ad_content_drafts, ad_review_requests, ad_view_reports |
| [011_video_review_drafts.sql](../../../services/backend/database/migrations/011_video_review_drafts.sql) | 既有 | video_content, video_versions, video_version_products, video_review_requests |
| [012_manual_review_audit.sql](../../../services/backend/database/migrations/012_manual_review_audit.sql) | 既有 | risk_review_cases, risk_case_events |
| [013_supply_chain_drafts.sql](../../../services/backend/database/migrations/013_supply_chain_drafts.sql) | 既有 | supply_suppliers, supply_sku_mappings, supply_sync_drafts |
| [014_supply_audit.sql](../../../services/backend/database/migrations/014_supply_audit.sql) | 既有 | supply_audit_events |
| [015_reconciliation_drafts.sql](../../../services/backend/database/migrations/015_reconciliation_drafts.sql) | 既有 | reconciliation_drafts |
| [016_commerce_master_data.sql](../../../services/backend/database/upgrade-candidates/016_commerce_master_data.sql) | V2 基础候选 | user_addresses, user_address_defaults, merchant_onboarding_requests, merchant_onboarding_documents, store_operating_hours, product_media, product_options, product_option_values, product_sku_option_values, product_parameters, order_delivery_snapshots, shopping_cart_items, product_tags, product_tag_links |
| [017_commerce_operations.sql](../../../services/backend/database/upgrade-candidates/017_commerce_operations.sql) | V2 基础候选 | customer_labels, customer_label_links, membership_tiers, membership_records, account_security_events, catalog_brands, platform_catalog_categories, product_catalog_links, product_favorites, product_reviews, product_review_media, product_review_replies, product_review_events, warehouses, warehouse_locations, inventory_movement_records, shipping_templates, shipping_template_rules, product_shipping_templates, order_shipments, order_shipment_items, shipment_tracking_events, order_payment_intents, payment_observation_events, order_refund_requests, order_refund_items, refund_request_events, refund_request_media, order_invoice_requests |
| [018_core_business_drafts.sql](../../../services/backend/database/upgrade-candidates/018_core_business_drafts.sql) | V2 基础候选 | contribution_policy_versions, contribution_review_drafts, contribution_review_evidence, voucher_policy_versions, voucher_batch_review_drafts, voucher_intent_review_events, rank_review_evidence, rank_review_events, referral_binding_requests, provider_onboarding_drafts, provider_onboarding_documents, provider_region_change_drafts, provider_merchant_assignment_drafts, team_membership_change_drafts, store_staff_assignment_drafts, store_staff_permission_drafts, supplier_contacts, supplier_qualification_drafts, supplier_offer_drafts, purchase_order_drafts, purchase_order_draft_items, promotion_campaign_drafts, promotion_product_links, commerce_coupon_template_drafts, reconciliation_review_events |
| [019_platform_operations_drafts.sql](../../../services/backend/database/upgrade-candidates/019_platform_operations_drafts.sql) | V2 基础候选 | merchant_settlement_batch_drafts, merchant_settlement_order_drafts, settlement_adjustment_drafts, settlement_review_events, merchant_payout_request_drafts, payout_review_events, finance_export_request_drafts, support_ticket_drafts, support_ticket_messages, support_message_attachments, support_assignment_drafts, support_ticket_events, notification_template_drafts, notification_delivery_drafts, notification_delivery_events, user_notification_preferences, permission_definition_drafts, role_permission_change_drafts, merchant_role_change_drafts, merchant_audit_event_records, platform_audit_event_records, system_config_version_drafts, return_shipment_drafts, return_shipment_item_drafts, order_pickup_review_drafts, commerce_coupon_claim_drafts, commerce_coupon_use_drafts |
| [020_catalog_product_drafts.sql](../../../services/backend/database/upgrade-candidates/020_catalog_product_drafts.sql) | 可选专项候选 | catalog_product_drafts, catalog_product_draft_revisions |
| [021_catalog_image_assets.sql](../../../services/backend/database/upgrade-candidates/021_catalog_image_assets.sql) | 可选专项候选 | catalog_image_assets |
| [022_catalog_media_roles.sql](../../../services/backend/database/upgrade-candidates/022_catalog_media_roles.sql) | 可选专项候选 | 无新表；product_media 图片角色列 |
| [023_catalog_media_role_operations.sql](../../../services/backend/database/upgrade-candidates/023_catalog_media_role_operations.sql) | 可选专项候选 | catalog_media_role_operations |
| [024_catalog_media_removal_approvals.sql](../../../services/backend/database/upgrade-candidates/024_catalog_media_removal_approvals.sql) | 可选专项候选 | catalog_media_removal_approvals |
| [025_catalog_publication_receipts.sql](../../../services/backend/database/upgrade-candidates/025_catalog_publication_receipts.sql) | 可选专项候选 | catalog_publication_receipts |
| [026_catalog_product_creation.sql](../../../services/backend/database/upgrade-candidates/026_catalog_product_creation.sql) | 可选专项候选 | catalog_product_creation_receipts, catalog_product_creation_links |
| [027_merchant_catalog_drafts.sql](../../../services/backend/database/upgrade-candidates/027_merchant_catalog_drafts.sql) | 可选专项候选 | merchant_catalog_drafts, merchant_catalog_draft_revisions |

## 消费者 API 数据使用边界
- 身份：users/auth_credentials/auth_sessions；消费者仅自己资料。auth_sessions.portal 为 VARCHAR(16)，A AuthApi 只允许 admin/merchant/provider。用户 2026-12-06 确认账号密码自助注册；C-01B 复用已有三表，不加字段/新表，注册不分配 role，session portal 固定 consumer，C/A 跨 portal 隔离真实 HTTP 通过。CONSUMER_AUTH_ENABLED 缺省关闭。密码重置、短信/邮箱验证、协议同意存证和多主机共享限流未实现。
- 商城：products、product_skus、inventory、merchant/store、product_categories 及 V2 平台分类、品牌、规格、参数、媒体；只读取已批准可售正式商品，不从 020/027 草稿表向公众投影。不自动把 status=1 等同所有已确认售卖规则，核对 A 正式状态与审批。图片只存路径元数据，不存二进制或 Base64；无已批准公共媒体投影时关闭对应功能。
- 个人：地址 API 已使用候选 016 的 user_addresses/defaults，以 session.user_id 强制所有者过滤；地址删除采用软归档，PII 保留策略待批准。favorites/cart/reviews/membership_records 仍未开放，须先确认正式模型、用户授权及 C-02 商品依赖；不得返回非必要身份信息、后台备注、内部成本或风险资料。
- 订单：orders、order_items、order_status_events、order_stock_reservations、order_delivery_snapshots、order_shipments 等，按买家与商家复合归属，金额快照、支付观察/退款是候选，并不代表真实支付/配送/退款。
- 价值账户：contribution_accounts/entries、voucher_accounts/lifecycle_intents、rank_*、membership_*、policy_versions；价值券与普通营销券分开，账本与草稿分开。不能直接改余额、发券、换算或升级。
- 内容/运营：task_definitions/submissions、ad_*、video_*、merchant_onboarding_*、support_*、notification_* 等，审核草稿不得直接当成已发布内容。
- 首页轮播/推荐、礼包、定位/点餐、真实通知收件箱、已发布视频流、真实券使用历史等没有完整已验证模型或接口契约；先登记需求与差距，由 A 确认是否复用现有字段或新增迁移，禁止 C 自造平行表。任何需要新表/字段/索引/公共权限的事项提交 A 评审，确认后同步 A commit。

## 同步/验收
测试库按现有 CI 迁移顺序独立创建；本次 C 地址 CI 使用 001–015 + 候选 016 验证接口与隔离。017–019、020–027 按 A 专项真实依赖加载，不把候选整体直接当正式链。缺表/缺列返回安全不可用（503），不得兜底为假数据或越权查旧表。真实生产升级须由 A 负责新鲜备份、停写/切换、最小权限、恢复校验及用户批准。
