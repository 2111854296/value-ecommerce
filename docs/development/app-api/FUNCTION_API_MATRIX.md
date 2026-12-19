# APP 页面—API—数据—交付边界

## 2026-12-19 视频发布可见性

- 视频 Tab 只展示 A 正式发布且审核通过的元数据；`duration_ms` 来自播放资产，可空。
- 频道筛选、封面 URL、CDN `signed_url`、激励奖励仍未交付。能力分层见 [CAPABILITY_MATRIX.md](CAPABILITY_MATRIX.md)。

## 2026-12-18 C 收尾（A `012be12`）

- 契约 **111**；`794f9c0` [Run 50279536049](https://github.com/2111854296/value-ecommerce/actions/runs/50279536049) success；batch1 17 + batch2 14 + wrapup 5。
- 034 schema 同步；本地生活服务详情 FE；任务 evidence_hash 提交；工单创建；发票申请动作。
- 能力分层见 [CAPABILITY_MATRIX.md](CAPABILITY_MATRIX.md)。

## 2026-12-18 C-DEP batch1/batch2（A `9ae8a54`）

- Batch1 工单/浏览/店铺收藏/通知偏好；Batch2 发票取消互斥、视频播放 resolve、本地生活只读。
- 受测 `f4d3a494` [Run 50277282980](https://github.com/2111854296/value-ecommerce/actions/runs/50277282980)。

## 2026-12-17 C-05 取消订单与支付派发互斥

56d070e 的 Run 49974268537 后端 Job 154039740703 成功，库存覆盖 8 项通过，前端布局失败。消费者取消在订单锁内先鉴权，再检查支付意向。未关闭意向、渠道凭据或观测记录阻止释放库存，返回 PAYMENT_REQUIRES_RECONCILIATION。已内部关闭且无渠道记录的意向允许按原规则取消。派发前复核共享库存，失败不创建绑定。无新增 HTTP 接口。MySQL 回归待本批 CI。

C 线不改公共库存服务。系统过期释放也需同等保护，提请 A 线在公共事务内核对支付状态。应付规则、渠道授权确认前不开放真实支付或生产发布。

## 2026-12-17 C-05 支付确认前库存覆盖检查

36ef8bc 的 Run 49970487321 后端 Job 154027255762 成功，确认前置核验 11 项通过，前端布局失败。内部 inspectWechatConfirmation 按 SKU 顺序锁定本商家门店库存，检查实存能否覆盖预留，以及预留能否覆盖该店该 SKU 所有未释放订单。允许其他来源的预留。库存缺失或不足返回 INVENTORY_REQUIRES_RECONCILIATION，不自动补库存、释放预留或确认到账。HTTP 契约不变。本批 MySQL 回归待 CI 核验。

下一步仍须确认正式应付口径及渠道授权，在结算写事务内重新核验。真实支付与生产发布保持关闭。

## 2026-12-17 C-05 微信支付确认前置核对

基线 eabb351 的 Run 49957278274 后端 Job 153983511790 成功，前端布局失败。新增内部方法 OrderPaymentIntentService::inspectWechatConfirmation，分别授权订单范围与渠道绑定，在同一事务锁定订单、意向、明细、预留、派发绑定和回调证据，核对买家、金额、币种及有效期。缺少证据或金额不一致时拒绝，成功仅返回 intent_id、evidence_consistent=true、payment_state=not_confirmed。结果不能用作后续扣库存或入账凭证。无新增 HTTP 路径。MySQL 回归随本提交运行，结果待核验。

下一步在正式应付口径及渠道授权确认后，在写事务内重新校验并处理库存与订单状态。真实支付、生产发布保持关闭。

## 2026-12-17 C-05 回调证据已验 / 并发回调候选
- 实际受测 40ef90f2653b600fdb09bf23e316e7f4dfa0ff6c，Run 49860119864 / Job 153642339495 后端成功：回调证据12、绑定8、微信离线8、派发7、意向10、交易HTTP35、结算118、交易94、不变量12；独立前端失败。
- 新增两个独立PHP进程/数据库连接的同步启动回调并发回归，验证唯一写入、精确重放、保持未确认；7项断言待CI。A线新绑定提交8a7938358e79470664278a42a4dd5a5398a30611的Run 49956968747仍运行，不提前合并。下一批核验并发CI及A契约，推进支付确认事务前置；正式应付及渠道授权未确认，不开真实支付，不修改其他线路/生产。

## 2026-12-17 C-05 派发绑定已验 / 回调证据事务候选
- 实际受测 7020cb447b8034453d3a08d40735fc02d9ee97d4，Run 49858332387 / Job 153635990079 后端成功：派发绑定8、微信离线8、派发安全7、支付生命周期10、交易HTTP35、结算118、核心交易94、库内不变量12；独立前端布局失败。
- 新增031隔离迁移及WechatPaymentEvidenceService，真实验签解密、以持久绑定为准、服务端独立授权、订单/意向锁、精确金额、渠道交易与事件唯一约束、原文摘要精确重放、冲突拒绝；12项合成MySQL断言及lint，待新CI。证据独立保存，不认定到账，不更新订单/库存/支付，不开放回调HTTP或调用真实渠道。下一批核验CI、并发回调及支付确认事务，正式应付与渠道契约待确认。未改A/B/生产。

## 2026-12-17 C-05 微信派发绑定候选
- 实际受测 d6f57d3cb8a676f954d0afd58af2200134928850，Run 49830813588 / Job 153537981215 后端成功：微信离线8、派发安全7、支付生命周期10、交易HTTP35、结算118、核心交易94、库内不变量12；独立前端布局失败。
- 本批新增隔离升级候选030及复合外键、渠道商户订单号唯一约束；微信派发标记与身份/金额绑定在同一事务写入，额外服务端授权，缺绑定拒绝，禁止重复派发；新增8项合成MySQL检查，CI待验。未调用渠道、未开放HTTP、未确认到账。正式应付与商户授权尚待确认；下一批基于持久绑定的回调验签/证据幂等存储及事务一致性。不部署生产，不修改A/B。

## 2026-12-16 C-05 支付预览已验 / 微信离线协议接入候选
- C实际受测 175063a52e146094a4a528ed5e654ce8a6b943b3，Run 49826850586 / Job 153524039808 后端成功；交易支付HTTP35、结算118、内部交易94、支付生命周期10、派发安全7、库内不变量12项通过。独立前端布局失败。
- 原样同步A已验 808b6e1dd283342e8510fc01acfdc6f1c3b06028（Run 49795840739）四项微信v3离线签名、验签、AES-GCM解密、商户/订单/精确金额匹配共享服务。新增8项离线合成回归和lint，待新CI。无真实密钥、无网络调用、无支付写入或成功回调路由。下一批持久化派发绑定、渠道授权与回调事务依正式契约；最终应付仍未确认。未改其他线路及生产。

## 2026-12-16 C-05 本人支付结果已验 / 支付预览候选
- 实际受测 1af754b6a7af8055de6c10f556c1f404a9fae9ec，Run 49825059633 / Job 153517638491 后端成功；独立前端布局失败。
- 新增默认关闭 GET /api/app/v1/payments/preview：本人原始交易订单、真实会话事务重验、历史明细金额一致性、无渠道授权/无最终应付时保持空支付方式及null费用。新增4项HTTP回归及OpenAPI，待CI。预览非支付授权，不改生产及其他线路；下一批正式应付与渠道契约、已受测支付执行桥。

## 2026-12-16 C-05 本人支付状态HTTP候选
- 实际受测 e85538e12e88f7a546f49ed8e7513ac9a5f17126，Run 49812806346 / Job 153474051158 后端成功，支付生命周期10、派发安全7、核心交易94、交易HTTP27、库内不变量12项通过；独立前端布局失败。
- 新增默认关闭的 GET /api/app/v1/payments/result 真实本人订单本地意向查询；会话事务重验、买家及商家复合归属、跨用户404、无意向和未核验状态不推断到账；禁止回传渠道证据、应付金额或可支付承诺。新增4项HTTP回归及OpenAPI；新CI待验。发起真实支付、预占期限及最终应付契约仍未开放。

## 2026-12-16 C-05 支付意向已验 / 内部派发安全回归候选
- 实际受测 495422431bb131782f7458a2a401b9ade5260dcf，Run 49786617676 / Job 153383215211 后端成功，支付生命周期10项、核心交易94项、交易HTTP27项、数据库不变量12项通过。独立前端布局失败。
- 新增内部支付派发授权、拒绝重复派发、未核验状态保持和未发送关闭限制7项真实MySQL断言；仅合成ci_test，未调用渠道或确认到账。新CI待验。下一批消费者支付HTTP与正式金额授权桥，当前公开支付仍关闭，不擅自采用商品小计作为应付。未改其他线路。

## 2026-12-16 C-05 支付共享服务接入候选
- C实际受测 b63a3a21fab2751f603470ea33d8f63caff5a279，Run 49782113324 / Job 153367717009 后端成功：交易HTTP 27项、数据库不变量12项、内部MySQL 94项。独立前端布局失败。
- 原样同步A已验版本 72133c7d9b3789dc517434462afe816efb3e459a（Run 49779478415）OrderPaymentIntentService；新增隔离MySQL合成支付意向生命周期10项断言及PHP lint。测试金额仅商品小计、渠道ci_test、期限仅测试夹具，不代表客户支付规则；不开放HTTP或真实渠道，不将草稿视为可支付。下一批核验C CI、对接正式应付/预占及渠道授权，验证dispatch与对账保护。

## 2026-12-16 C-04 并发已验 / 报价会话绑定候选
- 实际受测 c2d45fa2992154453c919017b9bc52718f17ce99，[Run 49779122904 / Job 153357437215](https://github.com/2111854296/value-ecommerce/actions/runs/49779122904/job/153357437215) 后端成功，交易HTTP 25项、数据库不变量12项、内部MySQL 94项；独立前端布局失败。
- 本批报价增加会话绑定确认token，确认草稿需同时提交原指纹及token；跨会话、篡改拒绝，保留事务内重新报价与幂等校验。此token是会话绑定变更检测，不替代授权，不是服务端签发凭证；调用者掌握自身bearer，仍须依赖事务重验。新增HTTP回归及OpenAPI待CI。预占期限及支付授权未开放，下一批对接受测共享支付服务。

## 2026-12-16 C-04 交易HTTP成功验收 / 双进程并发及数据库不变量候选
- 实际受测 590f0d15ec6d696108e67fb494d9e3e6cfa23f30，[Run 49776075339 / Job 153346904211](https://github.com/2111854296/value-ecommerce/actions/runs/49776075339/job/153346904211) 后端成功，交易HTTP 21项、94项MySQL、321项个人HTTP、118项结算HTTP；独立前端布局失败。
- 新增两个独立PHP服务间确认草稿和取消并发幂等测试、12项数据库不变量（订单唯一、状态、明细、审计、无预占、配送快照）。新CI待验。新增库存预占须依据正式授权及期限策略，不能将无应付草稿误作可支付订单；下一批对接已受测支付/预占契约。未改A/B/前端/生产。

## 2026-12-16 C-04 真实交易HTTP成功路径验收候选
- 已验 c8e462dfe26accfc2f4cd670f8ba8b6196e5e3e7，[Run 49775471632 / Job 153344863277](https://github.com/2111854296/value-ecommerce/actions/runs/49775471632/job/153344863277) 后端通过，交易HTTP关闭3/开启6请求、94项MySQL交易、321项个人HTTP、118项结算HTTP；独立前端布局失败。
- 本批增加真实HTTP本人地址报价、他人地址拒绝、确认指纹失效、草稿创建、幂等重放与冲突、他人取消拒绝、本人取消及重复取消验证；保留无应付、不可支付限制。新CI待验。下一批补数据库不变量及并发HTTP、已授权预占；支付依正式契约，不改其他线路或生产。

## 2026-12-16 C-04 HTTP修复1：显式装载交易依赖
- 实际受测 993cb2f0b42a23735915f7ec7d8faf1c4a6ba882，Run 49773710311 / Job 153338718540 在交易HTTP关闭态首批请求解析JSON失败；源码检查发现新控制器及共享交易服务未按现有路由显式require。修复装载链并增加HTTP状态与Content-Type诊断（不输出响应敏感内容）。新CI待验；独立前端布局失败未修改。下一批成功交易HTTP与并发测试，新增预占、支付仍未开放。

## 2026-12-16 C-04 交易HTTP接入候选
- 已验 ed77b6b35dfb069e3e82219ab2e3a84aced2382f，Run 49758245052 / Job 153286358948 后端成功，94项真实MySQL交易、321项个人HTTP、118项结算HTTP；独立前端布局失败。
- 新增默认关闭 CONSUMER_ORDER_TRANSACTION_ENABLED 的报价、确认草稿、本人订单取消三个POST接口，真实会话事务重验、资源授权、严格字段校验、幂等与A服务复用；OpenAPI及HTTP负向测试同步。未知配送/优惠/应付仍null，不开放支付或新增预占。新CI待验；下一批补成功HTTP交易与并发专项、确认预占授权。未改A/B、前端、生产。

## 2026-12-16 R1-03C-修复2：补齐受测会话依赖
- 实际受测 `7ff2b30cb9046c0c8f48ef007e57806e53cd74f9`，[Run 49755359807 / Job 153276706034](https://github.com/2111854296/value-ecommerce/actions/runs/49755359807/job/153276706034) PHP lint已通过，交易集成测试第4行缺少ConsumerCheckoutSession.php而失败，未执行该专项断言；独立前端布局失败。
- 从已验A版本 `4777d3b165681b64dd1388c722ac63302bb48ff6` 原样同步缺失的ConsumerCheckoutSession，增加PHP lint。保留全部真实会话及交易测试，未开启HTTP写入或支付。新CI待验。

## 2026-12-16 R1-03C-修复1：会话桥PHP语法错误
- 实际受测 `a9997348613cde68fb4e468e86e1b1e09beed1b8`，[Run 49754424753 / Job 153273564197](https://github.com/2111854296/value-ecommerce/actions/runs/49754424753/job/153273564197) 在PHP lint失败：ConsumerAuthService.php第277行，DomainException命名空间误写为双反斜杠。后续交易测试未执行；独立前端布局Job 153273564684亦失败。
- 本批修正命名空间，并扩充共享交易服务与专项测试文件PHP lint；不删除测试、不修改前端，重测待验。会话授权桥及新交易服务仍不能标记已验，HTTP写接口未开放。下一批验证真实会话、资源授权及确认下单。

## 2026-12-16 R1-03C 共享交易服务升级与会话授权桥（候选）
- C 实际受测 `dce99e48db5b6e369431b079e7d0b03bdd708c7d`：[Run 49713882911 / Job 153140775034](https://github.com/2111854296/value-ecommerce/actions/runs/49713882911/job/153140775034) 后端通过，27项真实MySQL交易检查、321项个人HTTP、118项结算HTTP；独立前端布局Job失败。
- 同步A已通过CI的固定版本 `4777d3b165681b64dd1388c722ac63302bb48ff6`（[Run 49737525759](https://github.com/2111854296/value-ecommerce/actions/runs/49737525759)）三项共享服务及交易回归测试；包含确认报价、历史商品和配送快照、未预占草稿取消。新增C真实消费者会话授权回调，必须使用同一PDO事务重新校验身份，默认关闭。新CI待验，尚未开放交易HTTP写路由，不代表支付完成；A更新中的版本不引入。下一步验证真实会话桥、确认订单接口及资源级授权策略。

## 2026-12-16 R1-03 C订单ID已验 / A交易服务受测版本接入候选
- C实际受测 `8e6bed8127eaa3c74eeea53722c6fdbd8afb4f35`，[Run 49710352158 / Job 153129136126](https://github.com/2111854296/value-ecommerce/actions/runs/49710352158/job/153129136126) 后端成功，321项认证及个人业务HTTP、118项结算HTTP、OpenAPI通过；前端Job 153129135601布局失败。
- 精确引入A实际受测 `962bab4286bb5e3002bbe4f91508092bf9788dd8` 的ConsumerOrderCheckout、OrderDraftService、OrderStockService原件（现有ConsumerCatalogRead与A逐字一致），A [Run 49712007460 / Job 153134562873](https://github.com/2111854296/value-ecommerce/actions/runs/49712007460/job/153134562873) 真实MySQL 27项授权、可售、价格漂移、金额快照、预占/释放/重放检查通过。C隔离数据库复跑该测试，唯路径及环境守卫适配；新CI待验。未开放HTTP写路由或支付；下一步接消费者真实会话事务内授权桥及显式业务策略，配送与最终应付未确认不伪造。未改A/B分支、前端或生产。

## 2026-12-16 C-04 配送快照已验 / A订单ID兼容候选
- 实际受测 `5b6774136cfdb71f6eeea5d24d9d1084c703ff11`，[Run 49705348183 / Job 153112494736](https://github.com/2111854296/value-ecommerce/actions/runs/49705348183/job/153112494736) 后端成功；315项认证及个人业务HTTP、118项结算HTTP、OpenAPI通过；前端Job 153112495139布局失败。
- A受测33eee18741ad17d0f2da60eb4c8b2b9e33b047a7 OrderDraftService生成32位hex，而C详情/物流/售后/评价/快照原只接受UUID。本批兼容两种真实ID格式，保留本人及商家归属，更新OpenAPI与双格式HTTP测试；待CI。此为正式交易前置修复，不授权下单/库存/支付；A内部事务授权与配送应付契约仍待确认。未改A/B、前端或生产。

## 2026-12-16 C-06 普通会员已验 / C-04 历史配送区域快照只读候选
- 实际受测 `e187b77cec16ccc9daf7c01ac536a5048ad5010d`，[Run 49704113857 / Job 153108387180](https://github.com/2111854296/value-ecommerce/actions/runs/49704113857/job/153108387180) 后端成功；认证及个人业务309项HTTP、结算118项、OpenAPI通过；独立前端Job 153108387003布局失败。
- A HEAD 33eee18741ad17d0f2da60eb4c8b2b9e33b047a7 / Run 49694622840 成功，正式交易授权及应付契约仍待确认，写入关闭。
- 按016已有order_delivery_snapshots及C-04订单快照范围新增 GET /api/app/v1/orders/{id}/delivery-snapshot：严格本人订单及商家复合关联，仅历史国家、省、市、区及记录时间；不回传收件人、电话、街道、邮编，不从当前地址回填，不代表已发货或送达。缺失/他人统一404；合成HTTP回归及OpenAPI待CI。完整地址投影待PII政策确认。未修改A/B、前端、生产。

## 2026-12-16 C-05 支付观察已验 / C-06 普通会员记录只读候选
- 实际受测 `fccb3609b3b01279df810e4816378c43359ecb24`，[Run 49694488710 / Job 153076196208](https://github.com/2111854296/value-ecommerce/actions/runs/49694488710/job/153076196208) 后端成功；认证及个人业务302项HTTP、结算118项、OpenAPI通过；独立前端Job 153076196463布局失败。
- A HEAD 33eee18741ad17d0f2da60eb4c8b2b9e33b047a7 / Run 49694622840 成功，库存并发调整证明不等于消费者交易授权。正式交易写入仍关闭。
- 按017及DB_V2_COMMERCE_OPERATIONS普通会员与价值职级分离契约新增 GET /api/app/v1/membership：本人已记录审核时间且记录和层级非draft，原样状态及时间、分页，不推断当前资格、权益或返利；过滤谓词为保守候选，正式状态枚举待确认。双用户、空账户、未审核及草稿过滤HTTP测试和OpenAPI待CI。未改A/B、前端、生产。

## 2026-12-16 C-05 发票已验 / 本人支付观察记录只读候选
- 实际受测 `52a857feb9b5a6ff0fc1c28e51a7b8aeeb75887c`，[Run 49694162082 / Job 153075095624](https://github.com/2111854296/value-ecommerce/actions/runs/49694162082/job/153075095624) 后端成功；OpenAPI通过，认证/个人业务295项HTTP（含发票新增7项），结算专项118项通过。独立前端Job 153075095312布局失败。
- A HEAD 246e44bb5039ca1cf55b499aced76246f44873f0 / Run 49464891978 成功；OrderDraftService及OrderStockService源码仍为内部服务且自持事务，调用方须先授权，正式交易暂不开放。
- 新增 GET /api/app/v1/payment-observations：本人同时为订单buyer及intent payer，intent与观察事件均有verified_at才展示；原样reported_state/amount，不表示支付到账或结算，隐藏内部证据/渠道引用。双用户合成测试、未核验父子过滤、分页及OpenAPI待CI。支付执行及结果路由仍关闭。未改A/B、前端、生产或业务公式。

## 2026-12-16 B10-01 收藏已验 / C-05 本人发票申请只读候选
- 实际受测 `2a1fbad771f624d996b16cb13a7a87de18785234`，[Run 49460857960 / Job 152257269950](https://github.com/2111854296/value-ecommerce/actions/runs/49460857960/job/152257269950) 后端成功；结算/并发/收藏专项关闭3、开启115项真实HTTP及库内不变量通过。独立前端Job 152257270315失败。
- 新增 GET /api/app/v1/invoices：本人订单及buyer复合归属、分页及日期排序，原样返回申请状态与可空申请金额，不返回税号、邮箱、票号或私有文件键，不表示已开票；新增合成双用户HTTP回归及OpenAPI，待CI。沿用消费者认证默认关闭。支付核验及正式交易契约仍待核查，不开放写入，不改A/B或前端。

## 2026-12-15 C-04 并发已验 / B10-01 商品收藏新增候选
- 实际受测 `ad033a5f95271911ffdad8ed8ce582a10198f866`，[Run 49455137392 / Job 152238139892](https://github.com/2111854296/value-ecommerce/actions/runs/49455137392/job/152238139892) success；结算及并发86项真实HTTP（关闭2、开启84）及数据库不变量通过。独立前端Job 152238139557失败。
- 正式订单创建契约未解除，转入独立缺口B10-01（不改正式C任务编号）：POST /api/app/v1/favorites/{product_id}，双开关默认关闭，真实消费者会话及事务内可售校验、服务端解析商家、本人唯一键幂等保留首次时间；隐藏/不可售拒绝，原查询与取消收藏保留。新增OpenAPI及真实HTTP测试待CI。可售才允许收藏为保守候选，非已确认运营规则。未部署。
- 下一步先验本批CI，核查发票与已核验支付只读契约及A正式交易依赖；不修改其他分支或前端。

## 2026-12-15 C-04 快照安全已验 / 双进程并发回归候选
- 实际受测 `a0e21151f149f95bf5ef60f83745882b9600d602`，[Run 49454045219 / Job 152234437130](https://github.com/2111854296/value-ecommerce/actions/runs/49454045219/job/152234437130) success；结算及确认66项真实HTTP（关闭2、开启64）及数据库不变量通过。独立前端Job 152234436625失败。
- 本批增加独立PHP HTTP进程共享隔离MySQL，三轮并发修改数量/确认旧快照，接受两种合法串行顺序、拒绝混合快照，操作后验证旧快照失效、新快照有效及跨用户隔离和库内不变量。新增测试待CI，尚不宣称并发已验。不修改生产代码、门禁、A/B或前端。
- 正式订单创建仍依赖A确认买家授权、事务、配送及最终应付契约；下一批核验并发专项后优先推进有正式契约的真实交易或独立缺口。

## 2026-12-15 C-04 订单确认前置已验 / 快照隐私与地址完整性强化候选
- 实际受测 `a56c21593f68be45d3f97b62678611c61cb1b9c7`，[Run 49453358313 / Job 152232099876](https://github.com/2111854296/value-ecommerce/actions/runs/49453358313/job/152232099876) success；结算及确认58项真实HTTP（关闭2、开启56）及数据库不变量通过；前端独立Job 152232100267失败。
- 本批将快照变更检测绑定已复核的消费者会话（HMAC，不回传或记录会话密钥），补齐国家与邮编变更检测，旧快照需重新预览；增加地址变化、确认与数据库不变量HTTP测试。新CI待验。仍不授权下单、预占、支付，不修改生产。
- 正式订单创建仍依赖A确认的买家授权、事务、配送及应付契约；并发专项待验。

## 2026-12-15 C-04 批量异常回归已验 / 订单确认前置快照候选
- 实际受测 `308ca590f0d852b45fae9d9dfc51e2b76fb0103b`，[Run 49450189927 / Job 152221434692](https://github.com/2111854296/value-ecommerce/actions/runs/49450189927/job/152221434692) success；结算及批量异常46项HTTP（关闭1、开启45），购物车48、目录48项回归通过。独立前端Job 152221435110失败。
- 本批新增 POST /api/app/v1/cart/checkout-confirmation 与 preview.snapshot_token，沿用独立默认关闭门禁、本人会话/地址/选中商品及事务内实时可售核查；重新计算快照，变化返回409 CHECKOUT_CHANGED。token仅变更检测，不是授权凭据、价格保证或订单号。未知金额保持null，无订单、预占或资金写入。新增HTTP回归、OpenAPI待CI；未部署。地址内容参与哈希，不返回地址明细。
- A内部草稿/库存服务自行管理事务且正式配送、买家授权与最终应付契约未核准；正式创建与库存预占仍关闭，不伪造完成。下一步核验CI、确认A契约及补并发专项。

## 2026-12-15 C-04 结算预览后端已验 / 批量异常回归候选
- 实际受测 `7d39f54d3186aaa1c3812959441fde4624442ff0`，[Run 49449546537 / Job 152219290505](https://github.com/2111854296/value-ecommerce/actions/runs/49449546537/job/152219290505) success；结算预览37项真实HTTP（关闭1、启用36）及数据库不变量通过；目录48、购物车48、认证地址288项回归通过。前端Job 152219290884独立失败，未部署。
- 本批新增购物车批量选中库存不足/下架整批拒绝、取消勾选、跨用户隔离及全库快照不变量回归，新增断言待CI，不宣称并发已验；不修改共享A服务及生产门禁。
- 下一批：核对A正式订单创建、配送及金额授权契约，缺失规则保持关闭；并发回归仍待。Cursor联调待验。

## 2026-12-15 C-03 购物车批量操作已验 / C-04 结算预览候选
- 实际受测 `f8397992bf9378acc9139bddb8aa2bd0119b880d`，[Run 49266447130 / consumer-api Job 151573323967](https://github.com/2111854296/value-ecommerce/actions/runs/49266447130/job/151573323967) success；购物车48项（关闭7、开启41，较34项净增14）、目录48项、认证与地址288项真实HTTP；前端独立Job 151573324543 failure，整体failure不阻塞C后端。批量选中不可售项整批拒绝仍为待业务确认候选。额外并发及不可售批量回归仍待补。
- 本批 C-04 `POST /api/app/v1/cart/checkout-preview` 候选：独立默认关闭 `CONSUMER_CHECKOUT_PREVIEW_ENABLED`，还需购物车及认证开关；本人选中商品、本人有效完整地址、A已受测可售offer、事务重验、精确整数分、当前价格及库存。保守单商家/门店和50行技术上限；未知配送、优惠、代金券及应付均null，can_create_order=false，不预占、不下单、不支付、不写账。请求仅address_id，拒绝客户端金额。CI及Cursor联调待验，未部署。
- A HEAD `23f8df3b130d97e459be2bc8fcfebe47df646f24` / [Foundation 49302122157 backend-api-v2 151696885956](https://github.com/2111854296/value-ecommerce/actions/runs/49302122157/job/151696885956) success。A内部OrderDraftService/OrderStockService已有草稿及预占/释放基础，但正式配送、优惠、支付回调及买家授权契约尚需核准；不直接公开内部服务。下一步先核验本批consumer-api，补真实异常/并发回归，再推进订单确认与创建的授权契约；生产门禁不变。


## 2026-12-14 C02 真实商品目录后端已验 / 购物车接续
- 实际受测 `820d3f15532f2614f6efbe1ec4c184930f65586b`，[Run 49251728092 / consumer-api Job 151523218278](https://github.com/2111854296/value-ecommerce/actions/runs/49251728092/job/151523218278) success；MySQL 5.7.44、OpenAPI、原有鉴权及隔离回归、C02 48项真实HTTP（关闭8、开启34、撤销6）通过。前端独立Job不作为C后端阻塞。
- `/api/app/v1` 下 GET /products, /products/{id}, /products/{id}/cover, /categories, /merchants, /merchants/{merchant_public_id}, /stores, /stores/{id}；真实可售过滤、十进制价格字符串、注册图片字节校验，CONSUMER_CATALOG_ENABLED 默认关闭。品牌、首页配置、评价、配送、成交价及生产启用不在本批验收范围。Cursor 前端对接未验，不修改前端或生产。
- 下一批按V1.1及受测A-CATALOG-03A复用016购物车服务，真实消费者会话与所有权、最小权限、事务及HTTP回归；不预占库存、不生成订单、不推断业务公式。旧记录保留，以本节为最新状态。

## 2026-12-14 当前交付基准（仅文档调整）
以 [V1.1交付路线](../RELEASE_ROADMAP_V1.1.md) 为准。优先小程序商城真实交易API：实时检查CI，核对A-CATALOG-01B/02与03A实际受测契约，优先真实目录及购物车、结算下单、支付回调和履约退款；复用已有个人地址、订单、物流、售后等接口，缺失能力保持安全关闭。权益依正式规则与合规门禁；外部生态及非必要IM后置。Cursor负责消费者前端及授权发布。 历史记录保留；旧“APP最后开发”顺序不再适用。未改变实现或测试状态。

需求来源：[首页功能](../consumer-app/HOME_REQUIREMENTS.md)；B 线固定版本 [设计归档](https://github.com/2111854296/value-ecommerce/blob/8a4bb80c781f27b3dee273e4c2584a3489424223/docs/development/consumer-app/design/b-ui/README.md)、[pages.json](https://github.com/2111854296/value-ecommerce/blob/8a4bb80c781f27b3dee273e4c2584a3489424223/apps/consumer-app/src/pages.json)、[页面源码](https://github.com/2111854296/value-ecommerce/tree/8a4bb80c781f27b3dee273e4c2584a3489424223/apps/consumer-app/src/pages)。B 当前 pages.json 登记32页，另有 mine 等实际源码（以 JSON 与树为准）；预览 UI 不代表 API 已接通。前缀统一 /api/app/v1。C-01A/01B 的健康、注册、登录、退出、身份接口已实现并真实 CI 验证，认证默认关闭；其余矩阵仍为计划接口，不是生产承诺。G=GET，P=POST，PATCH/DELETE 仅用于授权消费者自身资源；公开读 PUBL，身份必需 AUTH，BLOCK 表示仅评审/关闭，不允许执行真实交易或奖励。

| 任务 | 页面/功能（B 路径简称） | 建议请求（相对前缀） | 数据/业务依据与交付边界 |
|---|---|---|---|
| C-01 | account 注册/登录，settings 退出 | P /auth/register, /auth/login, /auth/logout；G /auth/me | 已实现账号密码注册/登录、独立 portal 会话、本人身份、限流；用户确认账号密码自助注册。缺省关闭，无角色赋权；短信/邮箱验证和重置密码未实现 |
| C-02 | home 首页、轮播、十宫格、热门推荐 | G /home, /home/banners, /home/navigation, /home/recommendations | PUBL；商品正式可售查询；轮播/配置无完整发布模型，安全空态或不可用，不读任意系统草稿 |
| C-02 | mall / category / search | G /catalog/categories, /products, /search | PUBL；分类、品牌、商品和门店，分页稳定、搜索参数白名单；不混入草稿 |
| C-02 | detail 商品详情、轮播、SKU、参数、评价 | G /products/{id}, /products/{id}/reviews | PUBL；商品归属、SKU、参数/规格、媒体与已批准评价，精确价格；成本/内网路径/后台数据不得返回 |
| C-03 | mine / profile / settings 个人、资料、设置 | G /profile, /settings；PATCH /profile, /settings | AUTH；users 自身允许字段与通知偏好；实名、注销、手机号改绑按政策，不接受角色、余额、状态 |
| C-03 | 地址新增编辑默认地址 | 已实现：GET/POST /api/app/v1/addresses；PATCH/DELETE /api/app/v1/addresses/{id}；POST /api/app/v1/addresses/{id}/default | AUTH 默认关闭；候选 016 user_addresses/defaults；session 所有者过滤、事务锁与真实 HTTP 并发测试通过（Run 47633131992）；PII 保留政策待确认 |
| C-03 | 收藏 | G/P /favorites；DELETE /favorites/{id} | AUTH；product_favorites，唯一约束，商品失效处理 |
| C-03 | cart 购物车 | G/P /cart/items；PATCH/DELETE /cart/items/{id} | AUTH；shopping_cart_items，SKU 归属、数量、可用性；服务端价格，不锁库存 |
| C-04 | confirm 确认订单 | P /orders/quote, /orders/drafts | AUTH；只读报价/已授权单商家单门店草稿；库存与实际价格重验；配送、优惠、跨店拆单未批准不自行计算 |
| C-04 | orders / order 我的订单、详情、取消 | G /orders, /orders/{id}, /orders/{id}/shipments；P /orders/{id}/cancel | AUTH；buyer_id 与商家，快照、状态、物流；取消/预占状态转换经审批，不能取消他人订单 |
| C-05 | pay / result 支付、结果 | P /orders/{id}/payment-intents；G /orders/{id}/payment | BLOCK 写；仅经授权真实回调/服务端核验后显示状态，不能信任 APP 结果；没有渠道时不可发起 |
| C-05 | after 售后、退款、退货、开票 | G /orders/{id}/after-sales；P /orders/{id}/refund-requests（默认关闭）；P /orders/{id}/after-sales/{refund_id}/withdraw（默认关闭）；P /orders/{id}/invoice-requests（默认关闭）；P /invoices/{id}/cancel（默认关闭）；G /orders/{id}/after-sales/{refund_id}；G /invoices/{id}；P /orders/{id}/confirm-receipt（默认关闭，复用 A receive） | AUTH 真实查询已验；售后申请/撤回/评价/发票申请/发票取消有实现；order_refund_* 快照金额非到账；发票 draft≠已开票；确认收货 shipped→received；资金退款仍关闭 |
| C-06 | contribution / ledger / rules 贡献值总览、明细、规则 | G /contribution/account, /contribution/entries, /contribution/rules | AUTH（公开规则须批准）；仅自己账户与账本，单位原样整数；无批准规则时不显示虚构公式 |
| C-06 | coupons / coupon / usage 我的代金券、详情、使用记录 | G /vouchers/account, /vouchers/intents（默认关闭）；旧 list/detail/usage 仍无正式实例模型 | AUTH；技术账户+draft 意向已候选；balance_units 不代表可兑付；真实券实例/使用明细仍待 A |
| C-06 | mine 会员职级、推荐关系 | G /membership, /rank, /referrals | AUTH；普通会员与价值职级分开；无自动升级、分佣、奖励；绑定规则待确认 |
| C-07 | tasks 任务中心、每日任务 | G /tasks, /tasks/{id}, /tasks/submissions；P /tasks/{id}/submissions（默认关闭） | AUTH；只展示明确发布任务；提交存 unverified 证据哈希，不发贡献值/不标记完成 |
| C-07 | video 短视频、关联商品 | G /videos, /videos/{id}, /videos/{id}/products | PUBL 仅批准发布；现有 video 版本/审核服务无播放/上传/发布，不暴露未审视频 |
| C-07 | reward-video 激励视频 | G /reward-video/placements；P /reward-video/reports | BLOCK 外部投放与奖励；证据上报不等于有效观看，渠道和发放规则未确认 |
| C-08 | food 大牌点餐 | G /food/brands, /food/stores, /food/menu | BLOCK 渠道；合作、价格、履约、授权未确认；不模拟真实点餐 |
| C-08 | local-life 本地生活 | G /local-life/categories, /local-life/stores, /local-life/services | 只读已批准公开商家、门店与服务；定位授权、经纬度数据及服务交易模型待确认 |
| C-08 | scan-pay 扫码支付 | P /scan-pay/resolve, /scan-pay/intents | BLOCK 写；扫码内容不信任，禁止任意外部跳转或付款；支付和商家身份另行验证 |
| C-08 | merchant-join 入驻 | G /merchant-onboarding/requirements, /merchant-onboarding/me；P /merchant-onboarding/requests | AUTH；候选表，准入材料、隐私、审核、文件上传政策需确认；不自动开商家角色 |
| C-08 | gifts 礼包专区 | G /gifts, /gifts/{id}；P /gifts/{id}/claim | BLOCK 领取/购买；礼包模型及资格/库存/费用待批准；不把营销草稿当正式礼包 |
| C-08 | support 客服 | G /support/channels, /support/tickets, /support/tickets/{id}；P /support/tickets, /support/tickets/{id}/messages | AUTH 自己工单；support_* 候选；客服渠道、附件政策需确认；不假造在线客服回复 |
| C-08 | 首页铃铛/我的消息 | G /messages*、/chat/sessions*；PATCH 已读；P /chat/sessions/{id}/messages（默认关闭） | AUTH；029 通知/私信读已验；成员发送复用 AppMessagingWrite；建会话/附件/群聊仍关闭 |
| C-01/09 | unavailable 功能预览/错误/空态 | 无专用业务路由 | 由真实 API 返回的明确错误/能力标识驱动，不伪造 200 成功或余额 |

APP 首页五栏首页/商城/视频/任务/我的与十宫格顺序严格采用 HOME_REQUIREMENTS；其余功能如会员、收藏、地址、评价来自数据库范围及商城流程规划，属于待细化研发需求，不能标成用户已批准所有字段/规则。C 每批输出路径、请求体、响应体、错误码、依赖迁移、授权、状态、测试及可供 B/APP 联调的示例（全合成）。

## 2026-12-18 全量功能矩阵审计计数（口径修订）

**禁止**将固定 503 占位路由计入「正式可用」或「完整业务功能」。

| 分类 | 数量 | 说明 |
|---|---:|---|
| 契约路由总数 | 103 | OpenAPI ↔ route 双向审计 |
| 固定 503 占位路由 | 11 | food×3、local-life×2、browsing-history×2、store-favorites×3、videos/*/playback×1 |
| 实际业务路由（含门禁写闸） | 92 | 103−11；有控制器逻辑，非纯占位 |
| 已测试 | 363+128 | 认证隔离 363；专项业务 HTTP 128（含 confirm-receipt、chat、voucher、售后/评价/发票/任务等） |
| 已联调页面 | 28 | 订单列表/详情确认收货真接口、物流、售后、评价、发票/会员/支付观测、私信、贡献值/券账户、商品详情/收藏、结算 quote·draft 等 |
| 正式可用（门禁可开且有契约行为） | ~74 | 92 中去掉默认写闸但仍有实现的子集之可读+可开写；启用态以 env 为准 |
| 门禁关闭写能力 | 18 | chat send、voucher 读闸、confirm-receipt、售后写、评价写、任务提交、支付发起等 |
| 剩余阻塞（依赖 A/客户） | 8+5 | A：发票开具、019、浏览、店铺收藏、播放、本地生活、证据产品规则、支付退款奖励；客户：证据 UI、浏览保留、店铺规则、定位、播放策略 |

对照 A HEAD `99c35fcd`（非 `8a3147ad`）。售后撤回专项恢复为 **16** 请求（含已审核 409、跨用户 404、幂等重放、明细再申请、非可收货确认收货 422）。
