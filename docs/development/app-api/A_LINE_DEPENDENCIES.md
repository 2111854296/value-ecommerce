# A 线依赖清单（C 实时核对，2026-12-18）

对照 A HEAD `9ae8a54c18fed1cce761ba2250bfc194a8d67602`（Foundation CI [Run 50270948503](https://github.com/2111854296/value-ecommerce/actions/runs/50270948503) success）。

## 已解除并已接入 C（Batch1）

| 原依赖 | A 交付 | C 接入 |
|---|---|---|
| A-C-DEP-02 客服工单 | `SupportTicketService` + 032 正式表 | `/support/tickets*`（`CONSUMER_SUPPORT_ENABLED`） |
| A-C-DEP-03 浏览记录 | `BrowsingHistoryService` + `browsing_history` | `/browsing-history*` |
| A-C-DEP-04 店铺收藏 | `StoreFavoriteService` + `store_favorites` | `/store-favorites*` |
| 通知偏好 | `consumer_notification_preferences` + `setNotificationPreference` | `/account/notification-preferences` |

**不再使用** 019 draft 工单表作为消费者正式模型。

## 已可接入、下一批（Batch2）

| 模块 | A 文件 | C 计划 |
|---|---|---|
| 发票开具互斥 | `OrderInvoiceService::issue/cancel` | 后台开票与 C cancel 互斥验证；buyer 申请/取消已有 |
| 视频播放 | `VideoPlaybackService` / `VideoPlaybackResponse` + 033 | `/videos/{id}/playback` 解除固定 503 |
| 本地生活只读 | `LocalLifePublicRead` + 033 | `/local-life/*` 解除固定 503 |

## 仍保留门禁 / 待客户确认

| 项 | 说明 |
|---|---|
| 真实支付 / 资金退款 | R1-06I 等 |
| 贡献值 / 代金券 / 任务 / 激励视频奖励公式 | 未确认规则不开放 |
| 视频真实 CDN 联调 | 可开发接口；环境未完成时不伪造成功 |
| 本地生活距离计算 | `distance_m` 保持 null 直至规则确认 |
| 任务证据采集 UI / 哈希产品规则 | 部分服务已有；UI 待确认 |

## 履约一致性

- `OrderFulfillmentService::receive`：C 副本仅 UUID+32-hex；事务内会话复核。
- `OrderRefundIntake::review` 写 `reviewed_at`，C 撤回 `submitted AND reviewed_at IS NULL`。
