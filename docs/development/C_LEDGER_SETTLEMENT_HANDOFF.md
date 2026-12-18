# C 线权益账本 / 对账交接（A-LEDGER-OPS-01）

基线 A 以 STATUS 受测 SHA 为准（前置履约 `58551f8` / 订单运营 `462e347` 已绿）。A 不直接修改 C 分支。未部署生产。

## 已实现（A 后台运营，非消费者公开 API）

- 贡献值：`GET …/contribution-accounts`（平台可选 `owner_type`）、`…/detail?account_id=`
- 代金券：`GET …/voucher-accounts`（平台可选 `owner_type`）、`…/detail?account_id=`（含 draft 意图）
- 对账草稿：`GET …/reconciliation-drafts`（可选 `state=draft`）、`…/detail?draft_id=`
- OpenAPI：`services/backend/contracts/ledger-ops-read.openapi.json`
- 恒为否：`funds_executable` / `cash_convertible` / `redeemable` / `settlement_ready` / `funds_moved` / `channel_verified`

## 明确未开放（双方均不得假定）

- 奖励比例、计算公式、分账与冲正
- 贡献值 / 代金券正式入账、兑换、核销、销毁执行
- 商家结算打款、提现、渠道到账确认
- R1-06I 库存回补、订单 `refunded`、支付/权益冲正、真实微信退款 I/O
- 消费者 `/api/app/v1` 权益读写（须另批规则确认 + C 包装）

## 订单 / 履约 / 售后（同步提醒）

见 [C_ORDER_FULFILLMENT_HANDOFF.md](C_ORDER_FULFILLMENT_HANDOFF.md)。买家 `tracking` / `receive` HTTP 仍归 C；承运商核验未接入。

## 测试要求

A 后台 Chromium / HTTP 不能代替 C 消费者鉴权测试。C 不得将内部单位余额展示为现金或已到账。
