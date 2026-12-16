# C04 交易服务候选交付契约（R1-03D-3A）

基线 A 61874a0cbf03b1f6b54b7ca5ca98ac5c85feca0f，Run 49760860973 / Job 153295136717，107 项交易、18 项独立交易并发通过。新增策略包装本批待 CI。C 线只读核对基线 ed77b6b；未合并、未部署。

## 复用与门禁
从最终受测 A SHA 精确复用 ConsumerOrderCheckout.php、ConsumerCheckoutSession.php、ConsumerCatalogRead.php、OrderDraftService.php、OrderStockService.php 及其依赖、V2迁移和测试；先核对 C 已有迁移及同名服务差异，不覆盖 C 自有实现。使用同一 PDO，服务自行开启事务。C 从已认证服务端会话取得 buyer，不从请求体信任 buyer；ConsumerCheckoutSession::authenticator($bearer) 在事务内重新核验哈希、portal、有效期、撤销及账户。integrationPolicy($trustedPolicy) 限制动作，不替代真实业务授权；无策略拒绝，禁止生产使用全允许策略。CONSUMER_AUTH_ENABLED 默认关闭；正式授权与隐私规则未核准前写 HTTP 保持503。

## 调用
- quote(db,merchant,buyer,store,items,auth,policy,address?)：服务器报价，items 为 sku_id/quantity，地址仅本人地址ID；不写订单。
- createConfirmed(db,merchant,buyer,store,key,items,quoteFingerprint,auth,policy,address?)：确认报价，返回 public_id/status/total_amount/replayed 等服务结果；同键同请求重放，变化拒绝。不得使用 create() 旧未确认入口。
- snapshot(db,merchant,buyer,public,auth,policy)：本人历史快照，金额十进制字符串，ID字符串；delivery_snapshot 单独资源授权，否则无 delivery_address 字段。
- transition(db,merchant,buyer,public,action,key,expiresAt?,auth,policy)：仅 reserve/cancel；返回 public_id/status/event_status/replayed；expiresAt 为可选 Unix 秒，仅 reserve。无确认的预占时限政策不得擅自决定默认期限。
- policy scope 包含 merchant_id/buyer_id/action，报价及创建包含 store_id/items，创建包含 idempotency_key/quote_fingerprint，地址可选；读取包含 order_public_id，变更另含 idempotency_key/expires_at。必须检查动作与资源范围。

## 错误与测试
CHECKOUT_DISABLED 保持503；FORBIDDEN、ORDER_NOT_FOUND 不泄露他人资源；QUOTE_CHANGED、PRICE_CHANGED、IDEMPOTENCY_CONFLICT、INVALID_STATE、库存/金额不一致必须失败且不可显示成功。C 需按现有错误信封确认具体 HTTP 映射，不公开 SQL/PII。独立 HTTP 测试覆盖默认关闭、本人/他人、错会话、报价变化、同键重放、预占并发、取消及异常回滚、地址授权。A 已有测试不能代替 C HTTP 测试。未定义支付、优惠、配送费、退款或生产权限；不得将 reserved 视为已付款。
