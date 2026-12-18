# C 线商家入驻 / 商品提审决策交接（A-MERCHANT-OPS-01）

基线 A 以 STATUS 受测 SHA 为准（前置账本 `2f1d755` / Run 50233777722 已绿）。A 不直接修改 C 分支。未部署生产。

## 已实现（A 平台 / 商家 API）

- 入驻：`GET …/admin/merchant-onboarding-requests`（可选 `review_status`）、`…/detail?request_id=`
- 审核：`POST …/admin/merchant-onboarding-requests/review`（`approved|rejected`）
- 商家提交：`GET|POST …/merchant/onboarding-requests` / `…/submit`
- 商品提审决策：`POST …/admin/products/v2/review-candidates/decide`（既有 CI 门禁；`publication_allowed=false`）
- OpenAPI：`services/backend/contracts/merchant-onboarding-ops.openapi.json`
- 恒为否：`settlement_ready` / `funds_moved` / `private_documents_readable`

## 明确未开放

- 私有资质文件字节下载、结算开户、自动创建门店/收款账户
- 商品正式发布 / 上架（提审决策≠发布）
- 服务商入驻审核（`provider_onboarding_drafts.state` 仅 draft，待确认状态机）
- 会员权益写入、贡献值/券执行、商家结算打款、R1-06I

## 待确认规则总表

见 [V1.1_PENDING_RULES_CHECKLIST.md](V1.1_PENDING_RULES_CHECKLIST.md)。

## 测试要求

A 后台 Chromium / HTTP 不能代替 C 消费者鉴权。C 不得将入驻通过展示为结算已开通。
