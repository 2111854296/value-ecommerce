# A 线依赖清单（C 实时核对，2026-12-18）

对照 A HEAD `99c35fcdc2562e821fbc1f6dbabc7c96a86a7551`（Foundation CI [Run 50245065552](https://github.com/2111854296/value-ecommerce/actions/runs/50245065552) 成功）。**不再**以 `8a3147ad` 为判断依据。

相对旧 HEAD：新增 A-CATALOG-STATUS-01（商家/平台商品发布 HTTP）及测试登录修复；**未**解除发票开具、019、浏览/店铺收藏、播放、本地生活阻塞。

## 已可复用（C 已接或保持兼容）

| 能力 | A 文件/方法 | 状态条件 | C 接入 |
|---|---|---|---|
| 买家确认收货 | `OrderFulfillmentService::receive` | 订单 `shipped`；唯一 shipment `state=shipped`；明细齐套；事件 `fulfillment-received` 幂等 | `POST /orders/{id}/confirm-receipt`（默认关）；会话复核在 receive 事务内；C 副本仅扩展 UUID+32-hex `public_id` |
| 售后审核互斥 | `OrderRefundIntake::review` 写 `reviewed_at` + `FOR UPDATE` | C 撤回：`state=submitted AND reviewed_at IS NULL` | 已兼容；A 必须继续写 `reviewed_at` |
| 物流只读 | shipment / tracking 表；A 另有 `::tracking` | `shipped_at` 投影；C 事件另要求 `verified_at` | C 已有 logistics 读 |
| 任务提交（窄） | `EngagementDraftService` 哈希规则；表在迁移 `010` | published 任务；64-hex；幂等 | C `POST /tasks/{id}/submissions`（默认关）；无奖励字段 |
| 商品发布纪律 | `CatalogProductStatus`（间接） | 已发布可售投影 | C 目录只读复用；无新消费者写口 |

### OrderFulfillmentService 与 A 一致性

- A `99c35fcd` 与 C 副本：**唯一差异**为 C `buyerOrder()` 接受 UUID 或 32-hex（CI 夹具）；`receive`/`ship`/`tracking` 事务、归属、并发锁、重复确认逻辑与 A 一致。
- C 包装：先按 buyer 查 merchant；`authenticate` 回调内 `recheckConsumerSession`（要求已在 receive 开启的事务中）。

## 仍待 A 交付（明确任务）

### A-C-DEP-01 发票开具写锁
- **文件**：商家/平台开票服务（A `src` 仍无 `issued_at` 写入）
- **字段**：`order_invoice_requests.issued_at`、`state`（列在 017）
- **条件**：开票事务 `FOR UPDATE`；成功写 `issued_at`；与 C cancel（`draft AND issued_at IS NULL`）互斥
- **验收**：并发取消/开票仅一方成功

### A-C-DEP-02 019 正式落地或消费者工单/通知偏好
- **文件**：`upgrade-candidates/019_platform_operations_drafts.sql`（`support_ticket_*`、`user_notification_preferences`）
- **现状**：Consumer API CI **未**应用 019（仅 migrations + 016/017/021/029/030/031）
- **所需**：正式迁移进 CI；买家可读工单；渠道/附件政策
- **验收**：隔离库可建表；本人隔离 HTTP；无假客服回复

### A-C-DEP-03 浏览记录模型
- **缺表**：无 `browsing_history`
- **验收**：OpenAPI + 真实 HTTP；删除≠删商品

### A-C-DEP-04 店铺收藏模型
- **缺表**：无 `store_favorites`（仅有 `product_favorites`）
- **验收**：toggle/list/remove；与商品收藏分离

### A-C-DEP-05 视频播放地址
- **现状**：元数据可读；无播放 URL
- **验收**：`GET /videos/{id}/playback` 非固定 503；无奖励字段

### A-C-DEP-06 本地生活公开投影
- **现状**：C 路由固定 503；A 无 LocalLife 服务
- **验收**：只读列表/详情；定位规则确认后距离计算

### A-C-DEP-07 任务证据采集产品规则
- **现状**：C 可存 `evidence_hash`；采集 UI/哈希算法/多提交策略未确认
- **验收**：采集页 + 提交联调；仍不发奖励

### A-C-DEP-08 真实支付/退款/奖励
- **保持门禁**：R1-06I、贡献值公式、分佣、激励视频奖励
- **验收**：独立授权批次

## 非阻塞说明
- C 不得修改 A/B 分支；履约复用拷贝服务 + 包装。
- 固定 503 路由≠正式可用功能；见 FUNCTION_API_MATRIX 统计口径。
