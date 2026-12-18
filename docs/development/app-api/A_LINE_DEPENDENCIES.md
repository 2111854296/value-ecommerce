# A 线依赖清单（C 实时核对，2026-12-18）

对照 A HEAD `9ae8a54c18fed1cce761ba2250bfc194a8d67602`（Foundation CI [Run 50270948503](https://github.com/2111854296/value-ecommerce/actions/runs/50270948503) success）。

## 已解除并已接入 C

| 原依赖 | A 交付 | C 接入 |
|---|---|---|
| A-C-DEP-02 客服工单 | `SupportTicketService` + 032 | `/support/tickets*` |
| A-C-DEP-03 浏览记录 | `BrowsingHistoryService` | `/browsing-history*` |
| A-C-DEP-04 店铺收藏 | `StoreFavoriteService` | `/store-favorites*` |
| 通知偏好 | `setNotificationPreference` | `/account/notification-preferences` |
| 发票取消互斥 | `OrderInvoiceService::cancel` | `POST /invoices/{id}/cancel` |
| A-C-DEP-05 视频播放 | `VideoPlaybackService::resolve` + 033 | `/videos/{id}/playback`（无 CDN 签名） |
| A-C-DEP-06 本地生活 | `LocalLifePublicRead` + 033 | `/local-life/*` 只读 |

## 仍保留门禁 / 待客户确认

| 项 | 说明 |
|---|---|
| 真实支付 / 资金退款 | R1-06I 等 |
| 贡献值 / 代金券 / 任务 / 激励视频奖励公式 | 未确认规则不开放 |
| 视频真实 CDN / signed_url | 接口可解析私有 object；环境未完成不伪造成功 |
| 本地生活距离计算 | `distance_m` 保持 null |
| 任务证据采集 UI / 多提交策略 | `TaskEvidenceReviewService` 已同步；采集 UI 待确认 |
| 评价审核后台包装 | `ProductReviewModerationService` 已同步；消费者提交链路已有 |

## 履约一致性

- `OrderFulfillmentService::receive`：C 副本仅 UUID+32-hex；事务内会话复核。
- `OrderRefundIntake::review` 写 `reviewed_at`，C 撤回 `submitted AND reviewed_at IS NULL`。
