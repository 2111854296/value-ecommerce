# A 线依赖清单（C 实时核对，2026-12-18）

对照 A HEAD `8a3147ad7ac569f445b4293bdc3c2b1d6f9cd746`（PROVIDER-OPS，非履约提交）与履约交接 `C_ORDER_FULFILLMENT_HANDOFF.md` / `OrderFulfillmentService.php`。

## 已可复用（C 本批已接或兼容）

| 能力 | A 文件/方法 | 状态条件 | C 接入 |
|---|---|---|---|
| 买家确认收货 | `OrderFulfillmentService::receive` | 订单 `shipped`；唯一 `order_shipments.state=shipped`；明细齐套；事件 `fulfillment-received` 幂等 | `POST /orders/{id}/confirm-receipt`（`CONSUMER_CONFIRM_RECEIPT_ENABLED` 默认关） |
| 售后审核互斥 | `OrderRefundIntake` 写 `reviewed_at` + `FOR UPDATE` | C 撤回条件 `state=submitted AND reviewed_at IS NULL` | 已兼容；A 必须继续写 `reviewed_at` |
| 物流只读 | `OrderFulfillmentService::tracking` / 既有 shipment 表 | shipped_at 投影 | C 已有 logistics 读 |

## 仍待 A 交付（明确任务）

### A-C-DEP-01 发票开具写锁
- **文件**：商家/平台开票服务（当前 A HEAD 未见对称 `issued_at` 写服务落 C）
- **字段**：`order_invoice_requests.issued_at`、`state`
- **条件**：开票事务 `FOR UPDATE` 同行，成功必须写 `issued_at`；与 C `cancel`（`draft AND issued_at IS NULL`）互斥
- **验收**：并发取消/开票仅一方成功；另一方 409/INVALID_STATE

### A-C-DEP-02 019 正式落地或消费者工单投影
- **文件**：`upgrade-candidates/019_platform_operations_drafts.sql`（`support_ticket_*`、`user_notification_preferences`）
- **现状**：Consumer API CI **未**应用 019（仅 016/017/021/029/030/031）
- **所需**：正式迁移进 CI；买家可读工单 scope（buyer_id）；渠道/附件政策
- **验收**：隔离库可建表；C HTTP 本人隔离；无假客服回复

### A-C-DEP-03 浏览记录模型
- **缺表**：无 `browsing_history` / 等价表
- **所需**：本人记录、保留策略、分页删除语义、与商品公开投影关系
- **验收**：OpenAPI + 真实 HTTP；删除≠删商品

### A-C-DEP-04 店铺收藏模型
- **缺表**：无 `store_favorites`（仅有 `product_favorites`）
- **所需**：店铺公开契约、唯一键、取消收藏语义
- **验收**：与 B10-02 UI 对齐的正式 API

### A-C-DEP-05 视频播放地址
- **现状**：发布元数据可读；无授权播放 URL / 观看核验
- **所需**：播放凭证、过期、防盗链；观看≠奖励
- **验收**：`GET /videos/{id}/playback` 非固定 503 且无奖励字段

### A-C-DEP-06 本地生活公开投影
- **现状**：C 路由固定 503；fixture 仅预览
- **所需**：公开商家/服务谓词、定位授权后距离规则
- **验收**：只读列表/详情；无虚构评分/交易

### A-C-DEP-07 任务证据采集契约
- **现状**：C 可存 `evidence_hash`（unverified）；前端采集 UI/哈希算法未确认
- **所需**：允许的证据类型、哈希算法、大小限制、是否允许多次提交
- **验收**：采集页 + 提交联调；仍不发奖励

### A-C-DEP-08 真实支付/退款/奖励
- **保持门禁**：R1-06I、贡献值公式、分佣、激励视频奖励
- **验收**：独立授权批次

## 非阻塞说明
- A 最新 HEAD 为服务商运营 UI，不改变上述履约/售后契约结论。
- C 不得修改 A/B 分支；复用以拷贝只读服务 + 包装为准。
