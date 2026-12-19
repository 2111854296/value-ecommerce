# A 线依赖清单（C 实时核对，2026-12-19）

对照 A HEAD `9c8cbcb23e054374861c26396fd35b922ea758a9`（Foundation [Run 50279886990](https://github.com/2111854296/value-ecommerce/actions/runs/50279886990) success）。`012be12` 的 034 草稿资产表仍为前序基线。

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
| 商家视频上传 HTTP | `9c8cbcb` `POST /api/v1/merchant/video-assets/upload` | 仅商家草稿入库；`published/playback_available/reward_eligible=false`；**不**提供消费者 `signed_url` |

## 仍保留门禁 / 待客户确认

| 项 | 说明 |
|---|---|
| 真实支付 / 资金退款 | R1-06I 等 |
| 贡献值 / 代金券 / 任务奖励公式 | 未确认不开放 |
| 视频 CDN `signed_url` | 私有 object 可解析；签名联调未完成 |
| 本地生活距离 | `distance_m=null` |
| 多媒体证据采集（拍照/上传） | 仅开放已确认的 evidence_hash 提交；媒体采集 UI 仍关 |
| 商家草稿媒资绑定 HTTP | 属商家端；C 不挂消费者 API |

## 履约一致性

- `OrderFulfillmentService::receive`：C 副本 UUID+32-hex；事务内会话复核。
- `OrderRefundIntake::review` 写 `reviewed_at`；C 撤回 `submitted AND reviewed_at IS NULL`。
- 迁移顺序见 [MIGRATION_DEPLOY_CHECKLIST.md](MIGRATION_DEPLOY_CHECKLIST.md)。
