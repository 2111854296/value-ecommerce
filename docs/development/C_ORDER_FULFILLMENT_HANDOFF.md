# C 线订单 / 履约 / 售后交接契约（A-ORDER-OPS-01）

基线 A 履约 `58551f8e73564360eb037de0a8ba5786b410d443`（Run 50230372311）与订单运营 `462e3475ed2448a97bfce4fe9815e80c562c4fb3`（Run 50232307277）已绿；后续 SHA 以 STATUS 为准。未合并、未部署生产。A 不直接修改 C 分支。权益/对账另见 [C_LEDGER_SETTLEMENT_HANDOFF.md](C_LEDGER_SETTLEMENT_HANDOFF.md)。

## 复用与门禁

从最终受测 A SHA 精确复用：

- `OrderFulfillmentService.php`：`ship` / `tracking` / `receive`
- `OrderRefundIntake.php`：售后申请 / 商家审核 / 资金门禁相关内部方法（执行仍受独立授权）
- OpenAPI：`services/backend/contracts/fulfillment-ops-read.openapi.json`、`refund-ops-read.openapi.json`、`order-ops-read.openapi.json`
- V2 表：`order_shipments`、`order_shipment_items`、`shipment_tracking_events`、`order_refund_*`（017/019 候选链）

先核对 C 已有迁移与同名服务差异，不覆盖 C 自有实现。服务自行开启事务。买家身份必须来自已认证服务端会话，不从请求体信任 buyer。

## 履约调用（内部，供 C `/api/app/v1` 包装）

- `ship(db, merchant, actor, order_public_id, shipment_key, carrier_code, tracking_number, auth, authorize)`  
  - scope：`action=ship`，含 merchant/actor/order_public_id/shipment_key/carrier_code/tracking_number  
  - 前置：活跃商家 owner、已核验支付、配送快照、订单 `paid`（幂等重放允许同键同运单）  
  - 结果：`shipment_id` / `order_status=shipped` / `replayed`  
  - **不**调用承运商、**不**伪造签收、**不**二次扣库存

- `tracking(db, merchant, buyer, order_public_id, auth, authorize)`  
  - scope：`action=tracking`  
  - 返回订单状态与 shipments/events；无内部 actor_id；`verified_at`/`delivered_at` 可为 null

- `receive(db, merchant, buyer, order_public_id, auth, authorize)`  
  - scope：`action=receive`  
  - 买家确认收货 → `received` + `buyer_received` 事件；**不是**承运商核验、结算或权益触发

错误：`FULFILLMENT_DISABLED`→503；`FORBIDDEN`/`ORDER_NOT_FOUND` 不泄露他人资源；`PAYMENT_NOT_VERIFIED`/`DELIVERY_REQUIRED`/`SHIPMENT_CONFLICT`/`INVALID_STATE` 等须失败且不可显示成功。

## 后台已开放（A 运营，非消费者）

- 商家：`POST /api/v1/merchant/shipments/ship`（Bearer 商家会话）
- 平台/商家：`GET …/shipments`、`/shipments/detail`、`/shipment-events`
- 平台/商家：`GET …/orders/detail` 可含 `shipments[]`，`carrier_verified` 恒 `false`
- 售后：`refund-ops-read` 列表/详情/审核（R1-06I 库存/订单冲正仍隔离）

## C 线职责边界

- 买家物流查询与确认收货 HTTP 落在 `/api/app/v1`，由 C 包装 `tracking`/`receive`，默认关闭正式授权。
- 不得将 `shipped`/`received` 冒充承运商签收或资金到账。
- R1-06I（库存回补、订单 refunded、支付/权益冲正、真实微信退款 I/O）规则未确认前双方均不实现。
- 结算、权益授予、服务商分佣：仅在 V1.1 规则与正式授权确认后另批；当前 A 对账/贡献值仍为草稿或只读。

## 测试要求

A 内部 MySQL 专项与后台 Chromium 不能代替 C 的消费者鉴权 HTTP 测试。C 须覆盖：默认关闭、本人/他人、错会话、幂等重放、异常回滚、无承运商伪造。
