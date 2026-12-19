# C 线消费者库迁移与部署清单（2026-12-19）

对照 A HEAD `41cb9143cb0935afb2e0d62d159612792c733f81`（Foundation [Run 50461908394](https://github.com/2111854296/value-ecommerce/actions/runs/50461908394) success）。

## CI / 隔离库已应用顺序

1. `services/backend/database/migrations/*.sql`（含 011 视频草稿表）
2. `016_commerce_master_data.sql`
3. `017_commerce_operations.sql`
4. `021_catalog_image_assets.sql`
5. `029_app_messaging.sql`
6. `030_c_payment_dispatch_bindings.sql`
7. `031_c_wechat_callback_evidence.sql`
8. `032_c_dep_support_browse_store.sql`（工单/浏览/店铺收藏/通知偏好）
9. `033_c_dep_video_local_life_review.sql`（播放资产/本地生活/证据与评价审核事件）
10. `034_video_draft_assets.sql`（商家私有草稿媒资绑定；非消费者接口）
11. `035_video_review_decisions.sql`（平台视频审核决定审计）
12. `036_video_publication_events.sql`（视频正式发布/下架事件）

## 生产升级注意

- 032–036 均为 upgrade-candidates；生产须经 A/运维确认后按序执行，禁止跳号。
- `034` 仅商家草稿资产，不开放消费者写入，不产生奖励。
- `035`/`036` 供审核决定与正式发布审计；C 不挂商家/后台 HTTP。消费者只读已发布且审核通过的视频。
- 消费者 DELETE 授权：`browsing_history`、`store_favorites`（及既有 favorites/cart）仅 CI 用户临时授权。
- 门禁默认关：支付、真实退款、任务奖励、CDN `signed_url`、距离计算。

## A/C 共享服务副本

| 服务 | 用途 |
|---|---|
| `OrderInvoiceService` | 开票/取消互斥 |
| `VideoPlaybackService` | 消费者播放解析 |
| `VideoDraftAssetService` + `VideoPrivateWriter` | 商家草稿绑定（C 只同步 schema/服务，不挂消费者路由） |
| `VideoReviewSubmission` / `VideoReviewDecision` / `VideoPublication` | A `41cb914` 审核提交/决定/正式发布；C 仅隔离联合测试调用，不挂消费者路由 |
| `OrderRefundIntake` | A 整单售后审核副本；C 明细级申请与其 `full_order` 条件不兼容，见 A_LINE_DEPENDENCIES |
| `LocalLifePublicRead` | 本地生活只读 |
| `SupportTicketService` / `BrowsingHistoryService` / `StoreFavoriteService` | Batch1 |
| `TaskEvidenceReviewService` / `ProductReviewModerationService` | 后台审核；消费者只读结果态 |
