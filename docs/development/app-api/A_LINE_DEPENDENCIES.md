# A 线依赖清单（C 实时核对，2026-12-19）

对照 A HEAD `41cb9143cb0935afb2e0d62d159612792c733f81`（Foundation [Run 50461908394](https://github.com/2111854296/value-ecommerce/actions/runs/50461908394) success）。未合并整个 A 分支。`9c8cbcb` 商家草稿上传与 `012be12` 的 034 仍为前序基线。

## 已解除并已接入 C

| 原依赖 | A 交付 | C 接入 |
|---|---|---|
| A-C-DEP-02 客服工单 | `SupportTicketService` + 032 | `/support/tickets*` + FE 列表/创建 |
| A-C-DEP-03 浏览记录 | `BrowsingHistoryService` | `/browsing-history*` |
| A-C-DEP-04 店铺收藏 | `StoreFavoriteService` | `/store-favorites*` |
| 通知偏好 | `setNotificationPreference` | `/account/notification-preferences` |
| 发票取消互斥 | `OrderInvoiceService::cancel` | `POST /invoices/{id}/cancel` |
| A-C-DEP-05 视频播放 | `VideoPlaybackService::resolve` + 033 | `/videos/{id}/playback` |
| A-C-DEP-06 本地生活 | `LocalLifePublicRead` + 033 | `/local-life/*` + FE 服务详情 |
| 视频草稿资产表 | `034` + `VideoDraftAssetService` | CI schema 同步；**无**消费者路由 |
| 商家视频上传 HTTP | `9c8cbcb` `POST /api/v1/merchant/video-assets/upload` | 仅商家草稿入库；**不**提供消费者 `signed_url` |
| 视频审核提交/决定/正式发布 | `41cb914`：`035`/`036` + `VideoReviewSubmission` / `VideoReviewDecision` / `VideoPublication` | C 同步 schema 与服务副本；隔离联合验证发布后消费者可读。A 尚无对应 HTTP。播放签名仍关闭 |

## 仍保留门禁 / 待客户确认

| 项 | 说明 |
|---|---|
| 真实支付 / 资金退款 | R1-06I 等 |
| 贡献值 / 代金券 / 任务奖励公式 | 未确认不开放 |
| 视频 CDN `signed_url` | 私有 object 可解析；签名联调未完成。正式发布会绑定 `video_playback_assets`，仍不签发播放地址 |
| 本地生活距离 | `distance_m=null` |
| 多媒体证据采集（拍照/上传） | 仅开放已确认的 evidence_hash 提交；媒体采集 UI 仍关 |
| 商家草稿媒资绑定 HTTP / 审核发布 HTTP | 属商家/后台端；C 不挂消费者 API |
| 视频频道筛选 | 消费者列表契约仅 `page`/`page_size` |

## 提请 A：明细级售后审核不兼容

C 已验证完整链路：消费者申请成功 → 调用 A 审核 → 消费者再查询。资金未动。

| 项 | 事实 |
|---|---|
| 文件 / 方法 | A 与 C 副本 `services/backend/src/app/OrderRefundIntake.php`，`review()` 约第 82 行（后续 `claimDispatch` 等同样要求 `full_order`） |
| C 申请写入 | `ConsumerOrderHistoryController` `POST /orders/{id}/refund-requests`：`request_kind='refund'`，`order_refund_items` 明细快照，`payment_intent_id` 为空（插入未绑定支付意向），`state=submitted`，`reviewed_at=null` |
| 失败请求 | 隔离订单 public_id `a1b2c3d4e5f60718293a4b5c6d7e8f90`，商家 995601，订单 `shipped`，总额 `12.34`，申请金额 `12.34`，单行明细数量 1。调用 `OrderRefundIntake::review(..., 'approved', 'ci-review', ...)` |
| 失败条件 | 第 82 行：`$r['request_kind']!=='full_order'` 即抛 `INVALID_STATE`。即便改为 `full_order` 且金额等于订单总额，第 83–84 行仍要求 `payment_intent_id` 对应 `verified_paid` 意向，否则 `PAYMENT_NOT_VERIFIED`。C 申请在支付门禁关闭时不绑定意向 |
| 消费者查询 | 审核失败后 C `GET .../after-sales/{id}` 仍为 `submitted` / `refund` |
| 建议 A 修复 | 在共享 `review()` 增加已确认的明细级 `refund` 审核分支：校验明细快照与订单行，写 `reviewed_at`，**不**进入资金派发。`claimDispatch` 继续要求支付核验与客户授权。不要要求 C 把已交付明细申请改成 `full_order` 或在支付未确认时伪造 `verified_paid` |
| C 结论 | 非 C 适配缺陷。C 不改 A 分支，不把申请改写成整单退款 |

## 履约一致性

- `OrderFulfillmentService::receive`：C 副本 UUID+32-hex；事务内会话复核。
- `OrderRefundIntake::review` 写 `reviewed_at`；C 撤回 `submitted AND reviewed_at IS NULL`。当前 A 审核进不了 C 明细申请，撤回联调仍只覆盖 C 自有路径。
- 迁移顺序见 [MIGRATION_DEPLOY_CHECKLIST.md](MIGRATION_DEPLOY_CHECKLIST.md)。
