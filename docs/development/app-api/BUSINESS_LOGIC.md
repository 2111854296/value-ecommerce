# 业务逻辑怎样写、怎样调用 A

## 1. 现有服务是源码事实（不是新 APP API）
以 [A app 源码](https://github.com/2111854296/value-ecommerce/tree/737ede27fed9fd70b77e67e37c73ef0f66aca66a/services/backend/src/app) 为准。下列现有方法多数自行拥有事务、要求可信调用者预先授权；不得在外层盲目 beginTransaction 再调用，也不能把内部方法直接开放给 APP。所有用户/商家/对象作用域必须由消费者鉴权和 DB 查询推导；新服务需要公共事务边界调整时先请 A 统一实现。

| 现有服务 | 实际方法或语义 | C 接法及禁止项 |
|---|---|---|
| [AuthApi.php](../../../services/backend/src/app/AuthApi.php) | A 当前只接受 admin/merchant/provider portal；每请求复核权限，token hash 存储 | C-01B 经用户确认账号密码自助注册后，以独立 ConsumerAuthService 写入 A 已有 users/auth_credentials/auth_sessions 表；无迁移、不调用后台 API、不赋角色。C 每次仅接受 portal=consumer；A 对 C token 无权限。注册/会话默认关闭，需 CONSUMER_AUTH_ENABLED=1。 |
| [OrderDraftService.php](../../../services/backend/src/app/OrderDraftService.php) | create(PDO,merchant,buyer,actor,store,key,items)，验证活动商家/用户/门店，最多50 SKU、每项1–1000且不重复，服务端从 SKU 价格及库存可用量计算分并写入 draft/快照、事件，幂等键与请求哈希，自有事务；不预占不扣减不支付 | C 从用户会话确定 buyer/actor，公开 ID 查内部归属，确认单商家/门店且不接受客户端总价，检查可售权限、用户同意及现有配送/优惠边界后调用。未批准的金额规则、跨店拆单不实现；若需地址快照同事务，由 A 扩展服务而非 C 事后拼接 |
| [OrderStockService.php](../../../services/backend/src/app/OrderStockService.php) | transition(PDO,merchant,actor,public,action,key,expiresAt)，技术候选 draft→reserved→cancelled，不支付/发货，调用方需核验买家同意/商家与操作者 | 先读源码实际允许 action 与状态；按 buyer_id+merchant_id 验证；不能允许任意 action 或把预占称为已付款 |
| [ContributionLedger.php](../../../services/backend/src/app/ContributionLedger.php) | post(PDO,ownerType,ownerId,actor,eventKey,delta)，锁账户、检查有效状态/上笔余额、revision、精确整数、幂等及非负余额；计量单位未批准 | C 第一阶段只读 user 账户和 entries，不开放 post。变动仅 A 可信批准事件，不能从观看次数/消费金额自行算 delta |
| [VoucherPlanningService.php](../../../services/backend/src/app/VoucherPlanningService.php) | createBatch / plan，仅生命周期意向，不修改余额、派发、核销、销毁、兑换、转赠或上链 | C 只读真实已授权数据；不得将意向显示成已到账券或实际抵扣；缺真实券模型则明确不可用 |
| [ReviewDraftService.php](../../../services/backend/src/app/ReviewDraftService.php) | rankVersion、promotion、concession、tip；审核准备非职级/财务执行 | C 不调用生成商家优惠或平台审核；会员/职级只读，正式规则由 A 确认 |
| [EngagementDraftService.php](../../../services/backend/src/app/EngagementDraftService.php) | task、submission、placement、content、review、report；证据 hash 不代表已验证完成/观看/审批/付款；无外部投放 | C 可在授权及正式任务发布状态明确后接入本人提交候选；绝不允许客户端指定奖励，证据未核验不得发放 |
| [VideoDraftService.php](../../../services/backend/src/app/VideoDraftService.php) | content、version、review；版本元数据/关联商品，无上传、播放、发布、分佣 | 仅已批准正式发布数据；当前服务不能直接变成公开播放列表，缺播放地址与版权模型阻塞 |
| [CatalogDraftRead.php](../../../services/backend/src/app/CatalogDraftRead.php)、[CatalogDraftService.php](../../../services/backend/src/app/CatalogDraftService.php)、CatalogPublication* | 管理/商家草稿、审批回执及隔离执行候选；正式审批政策未确认 | APP 不调用草稿详情、图片私有管理接口、审批/execute；只通过经批准正式商品读投影 |
| [RiskReviewService.php](../../../services/backend/src/app/RiskReviewService.php)、[SupplyDraftService.php](../../../services/backend/src/app/SupplyDraftService.php)、[ReconciliationDraftService.php](../../../services/backend/src/app/ReconciliationDraftService.php) | 内部审核/供应链/对账草稿 | APP 不暴露风险、供应商内部键、未验证到账或财务内部数据；需要真实交易以 A 已批准服务为准 |

## 2. 请求处理模板（设计，不是已运行代码）
APP → HTTPS 网关 /api/app/v1 → 独立路由 → 请求大小/限流/JSON schema → consumer session（匿名仅白名单） → 当前用户、资源归属与状态查询 → C adapter → A 已批准服务或 C 自有只读/自有资源操作 → 统一响应。异常必须回滚、返回稳定错误码及适当 HTTP；日志只留必要追踪信息，不含凭据、个人信息、支付数据、图片原字节。

- 公开浏览：显式字段 SELECT，稳定分页排序；核验活动商家/门店、正式商品与可售发布状态、资源访问权限；不输出成本、采购价、内部备注、非必要内部 ID。价格使用 DECIMAL 对应字符串，库存只投影允许的可用信息；图片由安全媒体服务生成批准 URL，不泄露磁盘路径、私有键或后台 token。
- 自有资源：按 session.user_id 约束每个读写，不接受 user_id/role/actor/merchant 权限覆盖。地址默认、购物车数量/去重、收藏须核对现有唯一键，事务锁顺序明确；跨用户统一拒绝，不允许批量更新越权。请求幂等对照实际约束；写入成功后真实读回。
- C-03 地址子项：独立 ConsumerAddressService 仅按 session 推导 user_id，使用候选迁移 016 的 user_addresses/user_address_defaults；默认地址切换与归档在锁定 users 行的事务内执行。DELETE 仅软归档并清默认指针，数据实际保留；PII 物理删除/保留周期政策未确认。见 API_CONTRACT_AND_TEST 与 Run 47633131992。
- 订单报价与创建：客户端仅选 SKU、数量、门店及合法配送/优惠选项；服务器逐条查询、精确计算。报价不锁库存、不承诺最终价格，创建时重验；未确认运费、券抵扣、税费或支付规则时只给明确草稿或拒绝，不能声称最终应付。草稿创建成功不等于已预占、支付、发货；同一幂等键同一内容重放，变更冲突。实际服务当前自有事务，涉及配送快照或新业务步骤需 A 接口扩展。
- 支付/退款：没有已批准渠道与可信回调不发起。由 A 统一支付服务核验签名、金额币种、订单/商家归属、外部流水唯一及回调重放；客户端“支付成功”不改变订单；退款申请和资金执行分离；不能将 payment_observation_events 或 refund draft 当真实资金结果。
- 贡献值/代金券/会员：严格区分整数贡献值、券单位、法币金额及营销券；仅读自身真实账本。未确认规则无默认比例、阈值或收益，正式发放/兑换/核销/升职须 A 统一事务与审批/来源事件；不可在 C 直接 UPDATE 余额或自动执行。
- 任务/内容：只发布已批准条目；用户提交是待验证证据，去重、防重放、状态及审核结果分离；不生成虚假观看，不在客户端判奖。媒体上传/播放/版权/第三方 SDK 待批准。
- 点餐/扫码/入驻/礼包/客服：先真实只读及能力门禁；外部支付、定位、渠道跳转、资格核验和附件均待对应政策及授权。任何申请不得自动获得角色/收益；公开仓库只存脱敏字段清单，不存保密运营细则。

## 3. 尚缺规则如何办
写 BLOCKED 记录：页面/接口、需要的表或公共服务、缺少的规则、风险、可先完成的安全技术部分、A/用户待决定项。不能自创公式、字段和状态。A 确认后以实际 commit/文档为准更新本文件与契约；涉及生产操作另行授权。
