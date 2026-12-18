# 价值电商｜C 线路：消费者 APP 独立 API（Codex 研发入口）

最新：C-DEP Batch1+2 已过 CI（`f4d3a494` / [Run 50277282980](https://github.com/2111854296/value-ecommerce/actions/runs/50277282980)）——工单/浏览/店铺收藏/通知偏好、发票取消互斥、视频播放 resolve、本地生活只读；对照 A `9ae8a54`。支付/奖励/CDN 签名仍关闭。状态见 [STATUS](docs/development/app-api/STATUS.md) / [NEXT_TASKS](docs/development/app-api/NEXT_TASKS.md) / [A_LINE_DEPENDENCIES](docs/development/app-api/A_LINE_DEPENDENCIES.md)。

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
## 2026-12-18 C 对照 A `99c35fcd` / 撤回覆盖 / 确认收货联调

- A 基准 `99c35fcd`（CI 50245065552）；`A_LINE_DEPENDENCIES` 已按新 HEAD 重写。C 履约副本仅 UUID+hex 扩展。
- 售后撤回恢复 16 项 HTTP（已审核互斥/跨用户/幂等/再申请 + 确认收货状态 422）。
- 前端订单确认收货接 `POST /confirm-receipt`；真实 API 禁用夹具成功回落。矩阵：103 路由中 11 固定 503 不计正式可用。未改 A/B 或生产。

## 2026-12-18 C-05 确认收货 CI 通过 / 前端结算联调

- 复用 A `OrderFulfillmentService::receive`：`POST /orders/{id}/confirm-receipt`（默认关闭；会话复核在 receive 事务内）。受测 `5d10d4e` [Run 50244225370](https://github.com/2111854296/value-ecommerce/actions/runs/50244225370) api Job 154963862503 / app Job 154963862800：契约 103、认证 363、confirm-receipt 10。前端商品详情/收藏与确认订单 quote→draft（不支付）。浏览/店铺收藏 503；draft 券≠余额。

## 2026-12-18 C-05 确认收货接入 / 联调续批

- 复用 A `OrderFulfillmentService::receive`：`POST /orders/{id}/confirm-receipt`（默认关闭）。任务列表/提交记录/售后撤回联调；浏览/店铺收藏正式 503；代金券 draft 禁止显示为可用余额。

## 2026-12-18 C-08/C-06 消息发送 / 代金券只读 / 前端联调

- 新增默认关闭 `POST /chat/sessions/{id}/messages`、`GET /vouchers/account`、`GET /vouchers/intents`；`GET /videos/{id}/playback` 固定关闭。任务详情投影 `own_submission`。前端售后/评价/私信/代金券规划意向/任务详情/发票取消接真实契约。受测 `26b6158` [Run 50236422592](https://github.com/2111854296/value-ecommerce/actions/runs/50236422592) api 154938433705 / app 154938433422（chat 14、voucher 11）；前端续接 `e77e8b2` [Run 50236945771](https://github.com/2111854296/value-ecommerce/actions/runs/50236945771) api 154940092647 / app 154940092919。浏览记录/support/settings/本地生活正式投影仍阻塞；支付/奖励关闭；未改 A/B 或生产。

## 2026-12-18 C-05/C-07 发票取消 / 任务提交 / 确认收货依赖

- 本批新增默认关闭 `POST /invoices/{id}/cancel`、`POST /tasks/{id}/submissions`；`POST /orders/{id}/confirm-receipt` 固定 `CAPABILITY_DISABLED`（A OrderStockService 无签收态）。售后撤回补充已审核 409 互斥。OpenAPI、HTTP 测试与 `consumer.js` 已同步。受测 `4144b57` [Run 50233248706](https://github.com/2111854296/value-ecommerce/actions/runs/50233248706) consumer-api Job 154928057618 / consumer-app Job 154928057324 成功。不开放真实支付/资金退款；未改 A/B 或生产。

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


## 2026-12-14 购物车基础已验 / 批量操作候选
实际受测 1872439b6138479db8f8af79268b5785e7b1c17b，[Run 49257654634 / Job 151543297521](https://github.com/2111854296/value-ecommerce/actions/runs/49257654634/job/151543297521) 后端成功，购物车34项、目录48项HTTP通过。本批门店勾选、全选及删除已选候选，事务内仅本人，选中不可售项整批拒绝，取消勾选不受可售限制。新CI待验。下一批补齐异常及并发回归、结算预览，生产默认关闭，不修改前端。

## 2026-12-14 C02 真实商品目录后端已验 / 购物车接续
- 实际受测 `820d3f15532f2614f6efbe1ec4c184930f65586b`，[Run 49251728092 / consumer-api Job 151523218278](https://github.com/2111854296/value-ecommerce/actions/runs/49251728092/job/151523218278) success；MySQL 5.7.44、OpenAPI、原有鉴权及隔离回归、C02 48项真实HTTP（关闭8、开启34、撤销6）通过。前端独立Job不作为C后端阻塞。
- `/api/app/v1` 下 GET /products, /products/{id}, /products/{id}/cover, /categories, /merchants, /merchants/{merchant_public_id}, /stores, /stores/{id}；真实可售过滤、十进制价格字符串、注册图片字节校验，CONSUMER_CATALOG_ENABLED 默认关闭。品牌、首页配置、评价、配送、成交价及生产启用不在本批验收范围。Cursor 前端对接未验，不修改前端或生产。
- 下一批按V1.1及受测A-CATALOG-03A复用016购物车服务，真实消费者会话与所有权、最小权限、事务及HTTP回归；不预占库存、不生成订单、不推断业务公式。旧记录保留，以本节为最新状态。

## 2026-12-14 当前交付基准（仅文档调整）
以 [V1.1交付路线](docs/development/RELEASE_ROADMAP_V1.1.md) 为准。优先小程序商城真实交易API：实时检查CI，核对A-CATALOG-01B/02与03A实际受测契约，优先真实目录及购物车、结算下单、支付回调和履约退款；复用已有个人地址、订单、物流、售后等接口，缺失能力保持安全关闭。权益依正式规则与合规门禁；外部生态及非必要IM后置。Cursor负责消费者前端及授权发布。 历史记录保留；旧“APP最后开发”顺序不再适用。未改变实现或测试状态。

## 2026-12-11 C20-1 本人商家入驻申请进度候选（正式 C-08）
- C04-2 实际受测 87f21a0d [Run 48761552636 / Job 149902502199](https://github.com/2111854296/value-ecommerce/actions/runs/48761552636/job/149902502199) 后端322项计数HTTP、OpenAPI及原有数据库不变量通过，已提供Cursor交付；前端独立Job失败。
- 本批 GET /merchant-onboarding/me 使用016既有申请表，严格本人且已提交、非draft，返回申请ID、主体名称、类型、原始审核状态及提交/审核时间，真实分页、日期及排序，排除联系方式、审核内部理由、审核者、附件。不提交申请、不授予商家角色、不将审核状态当作正式开店授权。新增16项计数HTTP断言及OpenAPI，CI待验。
- 下一批核查本人发票已开具记录、已核验支付记录及其状态边界；其余A依赖保持关闭。未修改A、B、前端及生产。


## 2026-12-11 C04-2 物流及售后商品明细候选
- C03-2 实际受测 2ce5b467 [Run 48752445494 / Job 149871319059](https://github.com/2111854296/value-ecommerce/actions/runs/48752445494/job/149871319059) 后端304项计数HTTP、OpenAPI及原有数据库不变量通过，已交付Cursor；前端独立Job失败。
- 本批新增 GET /orders/{id}/logistics/{shipment_id}/items、GET /orders/{id}/after-sales/{refund_id}/items，按017原始物流/退款子项及003订单商品快照读取，严格本人订单、商家、已发货/已提交父记录，真实分页、日期及稳定排序；不暴露草稿，不重算金额，不宣称退款到账。新增18项计数HTTP断言及OpenAPI，CI待验。
- 下一批独立可核查016已提交本人商家入驻申请状态查询、017本人开票记录（正式状态边界待核查），以及已核验支付记录（支付渠道/核验规则待A）。商城公开契约issue #1、代金券正式实例、客服正式状态仍阻塞；不因阻塞停止其他独立接口。未修改A、B、前端及生产。


## 2026-12-11 C03-2 本人订单状态历史候选
- 最新实际受测 dca09cfe [Run 48751146118 / Job 149866926561](https://github.com/2111854296/value-ecommerce/actions/runs/48751146118/job/149866926561) 后端290项计数HTTP、OpenAPI及原有数据库不变量通过；C08-2已交付Cursor；前端独立Job失败。
- 新增 GET /orders/{id}/status-events：使用003现有order_status_events，严格本人订单及商家归属，只投影原始from_status/to_status/created_at，不暴露内部事件键、ID或操作者，不推断支付、收货或退款结果。真实分页、日期、排序，新增HTTP回归及OpenAPI，CI待验。未改A、B、前端及生产。
- 后续核查客服正式可读范围及A公开商城、代金券等契约；业务未确认项保持关闭，不重复优化已验收分页。


## 2026-12-11 C08-2 本人账户安全事件候选
- C09-1 最新实际受测 fd4df25c [Run 48747450378 / Job 149854561872](https://github.com/2111854296/value-ecommerce/actions/runs/48747450378/job/149854561872) 后端275项计数HTTP、OpenAPI及原有数据库不变量通过，已交付Cursor；前端独立Job失败。
- 本批 GET /account/security-events 使用017现有表，严格本人范围，仅事件种类、结果、渠道、时间，真实分页、日期、排序及事务内读取。不暴露内部事件键、原因码及操作者，不将现有事件表称为完整登录审计，不生成虚构记录。新增HTTP回归及OpenAPI，CI待验；未改A、B、前端或生产。
- C10券实例和使用记录待A，C11/12/13公开商品/店铺及可售规则待A issue #1；下一批优先核实可交付业务契约与剩余独立接口，不重复优化已交付接口。


## 2026-12-11 C09-1 本人贡献值账户及账本候选（正式任务 C-06）
- 最新实际受测 dec4c243 [Run 48746655964 / Job 149851875945](https://github.com/2111854296/value-ecommerce/actions/runs/48746655964/job/149851875945) 后端254项计数HTTP、OpenAPI及原有库内不变量通过；前端独立Job失败。C07-2 adc8a61b 已验并交付Cursor。
- 按 FUNCTION_API_MATRIX C-06 及007技术账本契约实现 GET /contribution/account、GET /contribution/entries；仅认证本人且merchant_id为空的账户，缺账户404不虚构余额，所有单位/修订/总数保持十进制字符串；真实分页、日期、排序及事务内一致读取，不暴露内部账户、操作者或事件键。GET /contribution/rules 默认503，未确认公式、单位换算、发放、兑换一律不开放。隔离合成测试及OpenAPI已提交，CI待验。
- C10代金券仍缺正式券实例与使用明细，不将008草稿意向当到账；后续核实A正式契约及其它独立模块。未修改A、B、前端或生产。


## 2026-12-11 C07-2 FIX1
- 实际失败基线 6a3cb1c8 [Run 48741363900 / Job 149834153128](https://github.com/2111854296/value-ecommerce/actions/runs/48741363900/job/149834153128)：OpenAPI及前置43项计数HTTP通过，启用态第235行会话批量已读返回503，未完成后续测试。日志未公开SQL异常，推定INSERT SELECT自连接中的ON DUPLICATE KEY UPDATE read_at=read_at存在歧义。
- 删除冗余ON DUPLICATE子句，保留同actor行锁、成员锁、LEFT JOIN排除已有回执、事务回滚、唯一键约束及全部原有断言。所有现有单条/批量已读共享actor锁，重放不插入旧记录。新CI待验证，不宣称根因已证实，不降低权限、不开放发送、不部署。前端失败由Cursor负责。


## 2026-12-11 C07-2 批量已读候选
- C07-1 实际受测 cbdc889d95dcf75375c0212b85347471a0fb4679，[Run 48733388773 / Job 149807848630](https://github.com/2111854296/value-ecommerce/actions/runs/48733388773/job/149807848630)，240项计数HTTP、OpenAPI及原有库内不变量通过；7接口Cursor交付已发，前端独立Job失败。尚未验生产迁移或联调。
- 新增 PATCH /messages/read-all 与 PATCH /chat/sessions/{id}/read-all：本人通知及已加入会话中可见的他人消息批量已读，沿用A actor锁和事务，保留首次已读时间、幂等、排除自己发送及加入前消息；返回data.updated十进制字符串。无正文及查询参数。新增HTTP回归，CI待验。不修改A服务原件、前端、生产。批量语义为工程默认，待业务验收；发送权限、会话创建及资料投影仍待确认，发送默认503。
- 下一批优先核查贡献值/代金券及商城正式可交付契约，避免重复优化已交付接口。


## 2026-12-11 C07-1 站内通知/私信读取与逐条已读候选
- 最新 C 基线 885cbe52 [Run 48711887910 / Job 149736946229](https://github.com/2111854296/value-ecommerce/actions/runs/48711887910/job/149736946229) 后端211项计数HTTP通过；前端Job失败独立由Cursor负责。
- 按 A docs/development/C07_MESSAGING_HANDOFF.md 精确引入受测 f31c802e 的029及服务、测试源文件；A仅候选隔离验收，C新增真实HTTP接入，CI待验。GET /messages、/messages/unread-count、/messages/{id}、/chat/sessions、/chat/sessions/{id}/messages；PATCH /messages/{id}/read、/chat/sessions/{id}/messages/{message_id}/read。UTC ISO时间、公开ID、十进制字符串计数、历史游标；本人归属与事务回滚。POST聊天发送默认503，不开放全允许策略；批量已读、创建会话、头像/摘要投影、发送权限及正式迁移仍待。A原测试文件保留，C本轮运行独立HTTP回归，不宣称已重跑全部A测试。未修改前端、A分支或生产。
- 下一批优先完成C07已读批处理及经确认的会话展示；并行核查C09/10及商品、店铺、购物车可交付契约，不重复优化已验收分页。


## 2026-12-11 C04 订单详情商品明细分页候选
- 上批地址分页 fd8daa7e [Run 48708254550 / Job 149724774006](https://github.com/2111854296/value-ecommerce/actions/runs/48708254550/job/149724774006) 后端204项计数HTTP通过，OpenAPI和存储不变量通过。
- GET /orders/{id} 新增page/page_size（默认100），原record.items保持原字段；新增items_page/items_page_size/items_total/items_truncated，事务内COUNT与明细读取，归属校验、ID稳定排序、真实空页、拒绝非法参数。避免原100条静默截断。新增HTTP回归，CI待验。
- 不修改A线、前端、迁移及生产；C07、C09/10和公开商品契约仍待确认。


## 2026-12-11 C03 地址分页完善（独立交付候选）
- 本批 GET /addresses 真实COUNT/LIMIT/OFFSET，默认100兼容原列表，page 1..1000000、page_size 1..100，保留items/truncated及新增page/page_size/total；本人未归档记录，稳定ID倒序，事务内计数和列表。新增分页、空页、跨用户、非法参数回归，CI待验。
- C08-1 e2110a0 [Run 48703117541 / Job 149707404182](https://github.com/2111854296/value-ecommerce/actions/runs/48703117541/job/149707404182) 195项计数HTTP通过。C07依赖A正式消息模型；C09/10单位/券实例待确认。未修改前端、迁移、生产。


## 2026-12-11 C08-1 本人账户会话只读候选
- C06-1 c6248f3 [Run 48700913602 / Job 149699987858](https://github.com/2111854296/value-ecommerce/actions/runs/48700913602/job/149699987858) 及 f6e09c3 [Run 48702483963 / Job 149705284633](https://github.com/2111854296/value-ecommerce/actions/runs/48702483963/job/149705284633) 后端185项计数HTTP通过，OpenAPI及存储不变量通过。
- C07阻塞：019通知投递、偏好、客服均草稿态；无正式收件箱/会话成员/已读契约，不将草稿冒充消息。待A确认并补正式模型。
- 本批 GET /account/sessions：本人consumer会话历史，真实COUNT分页，仅created_at/expires_at/revoked_at/state；不返回token/hash/内部用户ID，不宣称设备或登录审计。状态根据真实到期和撤销推导。CI待验，生产未发布；不改前端。会员等级正式状态规则仍待确认。


## 2026-12-11 C06-1 评价/售后详情只读候选
- C05-1 53c4fc26 [Run 48696963593 / Job 149686526265](https://github.com/2111854296/value-ecommerce/actions/runs/48696963593/job/149686526265) 及 Cursor 后续 HEAD 521aab13 [Run 48699899357 / Job 149696569940](https://github.com/2111854296/value-ecommerce/actions/runs/48699899357/job/149696569940) 后端均通过167项计数HTTP、OpenAPI及库内不变量；整体前端Job独立处理。
- 本批新增 GET /orders/{id}/reviews（本人订单未归档评价，分页/日期/排序，非公开评价；不返回资源键）及 GET /orders/{id}/after-sales/{refund_id}（本人已提交申请，买家说明与申请金额，不暴露内部审批，不代表退款到账）。复用017，CI待验，生产未发布。保留 Cursor 全部提交。
- 公开评价、发表/上传评价、申请/撤销售后及资金执行仍需A确认业务规则；不伪造成功。下一批核实消息/私信及本人账户安全可读模型。


## 2026-12-11 交付批次 C05-1（不覆盖正式任务编号）
- 上批 d498e819 [Run 48694879790](https://github.com/2111854296/value-ecommerce/actions/runs/48694879790/job/149679344946) 后端成功，145项计数HTTP通过。
- 本批候选 GET/PATCH /profile（仅本人基础资料与昵称）、GET /favorites（本人真实分页、日期、排序，仅收藏引用，禁止未发布商品详情）、DELETE /favorites/{merchant_id}/{product_id}（本人、幂等）。016/017既有表；隔离测试最小新增 DELETE 授权仅 product_favorites。CI待验，生产未发布。
- 阻塞：新增收藏及商品展示待A公开契约#1；店铺收藏、浏览记录缺已确认模型；头像、手机邮箱修改需要资源/验证规则。下批可独立推进本人评价读取；不修改前端。


## 2026-12-11 C 物流/售后只读候选
- 01006da 后端 Run 48691801561 Job 149668817700 成功，122项已计数HTTP断言通过；原非法路径另有断言。
- 新增本人订单物流/轨迹、售后记录/进度4个GET；使用既有017候选表，CI隔离应用017，生产迁移仍由A确认。仅已发货/已提交记录，轨迹仅verified_at非空；状态原样、不宣称真实退款到账，不暴露内部审阅备注/actor。真实分页、日期、排序、状态过滤、子记录归属；本批CI待验。物流与售后公开字段及事件种类仍须业务验收；不开放写入、退款执行或配送。
- Cursor路径：/orders/{id}/logistics、/orders/{id}/logistics/{shipment_id}/events、/after-sales-records、/orders/{id}/after-sales/{refund_id}/events；详见OpenAPI。下一批优先本人收藏及通知公开规则；不修改前端或部署。


## 2026-12-11 C 后端回归修复
- Run 48521682489 / Job 149065745558：商品详情 fixture-test 返回404而非503；OpenAPI、健康及支付测试已过，订单新增测试尚未运行。为7条动态关闭路由显式设置有界ID pattern，保留全部18项503断言，增加非法ID404测试。新CI待验，不降低门禁。A HEAD 77b2abc，候选迁移至028，未部署。


## 2026-12-10 后端独立推进：订单筛选与 fixture 安全门禁
- 9cda4c2 [Run 48519539212](https://github.com/2111854296/value-ecommerce/actions/runs/48519539212) API Job 149058346824 成功；日志 5健康+5支付+6默认关闭+75启用态=91真实HTTP；OpenAPI及存储不变量通过。前端独立由 Cursor 负责，不阻止 C 后端开发。
- A HEAD 77b2abc8c3d501f431a5d037370f1cae2589b4e3；商品公开 issue #1 仍 open、0评论，继续阻塞真实目录。
- 本批候选：订单 status 精确存储状态过滤（不定义新业务状态），date_from/date_to 数据库日历含首尾，sort newest/oldest 同时按时间和内部ID稳定排序；参数严格校验、COUNT 同一过滤条件、本人归属。未实现跨请求一致性或日期时区转换。
- 18 条商品/分类/视频/点餐/本地生活/购物车 fixture 路由统一503 CAPABILITY_DISABLED，保留旧控制器仅作为代码参考，不允许公网路由执行。正式数据源与权限规则待 A；Cursor 应展示不可用状态而非成功。OpenAPI 和真实 HTTP 回归同步，CI待验。未修改前端、数据库或部署。
- 接续：检查本批 API Job；优先核实 A 的私信、收藏等真实模型及贡献值单位公开规则，不能将内部技术单位冒充用户余额。



## 2026-12-10 C-05 / C-04 安全及分页接续
- 支付安全关闭提交 7a6c4ee，测试提交 3238668；Run [48518300069](https://github.com/2111854296/value-ecommerce/actions/runs/48518300069)，API Job 149054068337 成功：原健康5、默认关闭6、启用态65及新增支付5请求；APP Job 149054067804 失败 category and feature fonts differ，交 Cursor，不降低门禁。
- 发现 7a6c4ee 自动触发 API Route Deploy [48518243310](https://github.com/2111854296/value-ecommerce/actions/runs/48518243310)，公网 Job 149054175356 成功，日志称认证仍关闭、商品仍缺失；此前未发现该独立发布入口。eba3bad 将其改为手动触发，b0f503a 已移除 CI 自动首页发布。未授权进一步生产操作。
- 本批候选：GET /orders 新增真实 COUNT/LIMIT/OFFSET、page(1..1000000)、page_size(1..100，默认100兼容旧客户端)、total、稳定排序及旧 truncated 字段，保留 buyer_id 隔离；OpenAPI 和真实 HTTP 测试同步，实际 CI 待核验。筛选/日期尚未实现，需核对业务枚举及日期契约。支付四路由固定503，不接受模拟成功。
- 下一步核验本批 CI，补全商品等 fixture 安全门禁与 A 线契约，按 [APP_API_COVERAGE](docs/development/app-api/APP_API_COVERAGE.md) 继续；无前端改动。


## C 线首页还原最新验收记录

2026-12-07 C-HOME-UI-01–03：已测提交 `b4556069659935648aeb6dbfbc0a17ac6db10e62`，[CI 47793122596](https://github.com/2111854296/value-ecommerce/actions/runs/47793122596)，APP Job 146540092067、API Job 146540092477 均成功。10 张独立参考稿裁切 WebP 已接入且仓库 Blob SHA 全部匹配；九种 Chromium 尺寸布局断言通过，[截图证据 Artifact 16047827802](https://github.com/2111854296/value-ecommerce/actions/runs/47793122596/artifacts/16047827802)。人工视觉对比、真实商品方图验收、独立 SHA-256 回读尚待完成；不得宣称像素一致。最新候选尚未发布；现有发布工作流仅 workflow_dispatch，当前连接器不提供 dispatch，保留权限及回滚。旧线上已验证版本 67f5d63 / Run 47644133744；生产商品 API 仍待 A 线 #1，不用假数据。下一步审查截图后经授权手动发布 C 分支，再核验公网版本及页面。


2026-12-07 状态复核：C 静态首页已部署，订单/登录态 C API 代码通过独立 CI；C PHP API 生产未部署，生产 `/api/app/v1/*` 仍 404，故生产登录注册不可用。A 最新 HEAD `ded4ba5` 已通过 Foundation CI 与 Admin Preview Acceptance，增加的是平台管理员商品目录读取，不是消费者公开目录，且其 SKU 价/库存字段不承诺可售。用户同意 A 开放消费者商品；A 线任务 [#1](https://github.com/2111854296/value-ecommerce/issues/1) 仍开放无回复。C 等 A 发布明确消费者目录契约后接入。

## 必读入口

1. [Codex 接续 Prompt](docs/development/app-api/CODEX_HANDOFF.md)
2. [C 线路总体需求与架构](docs/development/app-api/MASTER_PLAN.md)
3. [数据库全量迁移索引与模块映射](docs/development/app-api/DATABASE_SYNC.md)
4. [APP 全部页面、功能与接口任务矩阵](docs/development/app-api/FUNCTION_API_MATRIX.md)
5. [核心业务服务接入与安全边界](docs/development/app-api/BUSINESS_LOGIC.md)
6. [API 规范、权限及测试验收](docs/development/app-api/API_CONTRACT_AND_TEST.md)
7. [跨线路同步、CI、合并流程](docs/development/app-api/SYNC_CI_PLAN.md)
8. [实际研发状态](docs/development/app-api/STATUS.md) / [下一步任务](docs/development/app-api/NEXT_TASKS.md)

## 上游真实基线（不可用截图或旧文档替代）

- A 线路：当前 HEAD [0e6eaabdb909d9652b9a4452f2f6b1d3b868514b](https://github.com/2111854296/value-ecommerce/commit/0e6eaabdb909d9652b9a4452f2f6b1d3b868514b)。[Foundation Run 47633972590](https://github.com/2111854296/value-ecommerce/actions/runs/47633972590) 未通过：backend-api 成功，browser-integration-v2 因 Playwright inspector cache eviction 失败。最新改动是商家草稿图片工作台 UI；此前已验收的私有图片后端候选见 e82f7f3d / Run 47633352419。它不提供消费者公开图片来源。C 父基线为 737ede27fed9fd70b77e67e37c73ef0f66aca66a。B HEAD 为 8a4bb80c781f27b3dee273e4c2584a3489424223。
- B 线路：design/b-ui，参考 Commit [8a4bb80c781f27b3dee273e4c2584a3489424223](https://github.com/2111854296/value-ecommerce/commit/8a4bb80c781f27b3dee273e4c2584a3489424223)；[B1–B8 UI 归档及审核状态](https://github.com/2111854296/value-ecommerce/blob/8a4bb80c781f27b3dee273e4c2584a3489424223/docs/development/consumer-app/design/b-ui/README.md)、[真实页面路由](https://github.com/2111854296/value-ecommerce/blob/8a4bb80c781f27b3dee273e4c2584a3489424223/apps/consumer-app/src/pages.json)。C 仅基于该已提交版本导入 uni-app 页面并接独立消费者 API；未带入 B 未提交文件，也未改 B。公网 H5 浏览器验收不等于真机或 PHP API 生产验收。
- [用户确认的 APP 首页功能](docs/development/consumer-app/HOME_REQUIREMENTS.md) 仍为基准；B 图示数值及未确认规则均非正式业务规则。
- C 直接继承 A 的全部 SQL、核心服务及测试；不另造数据库，不复制账本，不独立修改公共迁移。

## 当前实施

入口按 [NEXT_TASKS](docs/development/app-api/NEXT_TASKS.md) 执行。C 主页新版本已部署：提交 `67f5d63` 的 [首页部署 Run 47644133744](https://github.com/2111854296/value-ecommerce/actions/runs/47644133744)，build/deploy/public-verification Jobs 均成功，Chromium 检查滚动后红色品牌头仍固定。消费者订单 API CI `b690dff` / [Run 47643845461](https://github.com/2111854296/value-ecommerce/actions/runs/47643845461) 成功：Node 9 项、H5 build、PHP 8.3/ThinkPHP 8.1.4、OpenAPI 3、MySQL 5.7.44 与 HTTP 76 请求通过。认证缺省关闭；协议/隐私同意及 PHP API 生产部署/启用仍未配置。只改 C，不变更 A/B。

