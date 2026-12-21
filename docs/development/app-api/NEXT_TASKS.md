# C 线路开发任务清单（Codex 执行）

## C 线 A HTTP 视频联合验收（`bf92fba` / [Run 50711568403](https://github.com/2111854296/value-ecommerce/actions/runs/50711568403) success）

- [x] 对照 A `471bddb` Foundation [Run 50490110762](https://github.com/2111854296/value-ecommerce/actions/runs/50490110762) success，不合并整个 A 分支。
- [x] 隔离 MySQL + 真实 A/C HTTP：上传、提交审核、后台审核、正式发布、消费者查询；待审核/拒绝/下架不可访问；发布后商品、时长、播放资产一致；`signed_url` 保持 null。
- [x] 复核明细级售后审核：A 仍 `INVALID_STATE`，保留 A 线阻塞。
- [x] 本批 C CI 通过：consumer-api 156483011073 / consumer-app 156483010679。
- [ ] A 适配明细级售后审核、CDN 签名、激励奖励、生产迁移/部署：等待 A 线或客户确认。
- [ ] 人工视觉对照原图与 Android/iOS 真机：待验。

## C 线视频发布联动与售后审核（`8d8c129` / [Run 50463612490](https://github.com/2111854296/value-ecommerce/actions/runs/50463612490) success）

- [x] 核对 A `41cb914` Foundation [Run 50461908394](https://github.com/2111854296/value-ecommerce/actions/runs/50461908394) success 后，同步 035/036 与视频审核/发布服务，不合并整个 A 分支。
- [x] 隔离库联合：商家草稿上传 → 提交审核 → 后台决定 → 正式发布；草稿/待审核/拒绝不进消费者列表；发布后列表/详情/播放解析兼容；`signed_url` 保持 null。
- [x] 消费者视频页接真实已发布数据；真实 API 不发送 `channel`；播放与奖励门禁不伪造。
- [x] 定位 A 审核 C 明细级售后 `INVALID_STATE`：A `OrderRefundIntake::review` 仅接受 `full_order` + 已核验支付意向。C 不改申请契约。资金退款仍关闭。
- [x] 本批 C CI 通过：consumer-api 155708582549 / consumer-app 155708582331。
- [ ] A 适配明细级售后审核、CDN 签名、激励奖励、生产迁移/部署：等待 A 线或客户确认。
- [ ] 人工视觉对照原图与 Android/iOS 真机：待验。

## C 线定向收尾（`70609bf` / [Run 50453702504](https://github.com/2111854296/value-ecommerce/actions/runs/50453702504) success）

- [x] 核对 food/faqs/feedback/gifts/reward-videos：需求未确认，记录阻塞，不发明接口。
- [x] 核对 A `9c8cbcb`：商家草稿上传不解除消费者播放。
- [x] 隔离环境执行联合验收 HTTP；页面真实操作；修复联调缺陷并通过 CI。
- [ ] 生产部署、支付/退款/奖励、CDN `signed_url`、距离政策、订单 UI 分态映射、FAQ/礼包/激励契约：待客户确认与发布授权。
- [ ] 人工视觉对照原图与 Android/iOS 真机：待验。

## C-DEP batch1 后续

- [x] 浏览记录/店铺收藏/买家工单创建·只读/通知偏好 wiring + OpenAPI + CI 032 + batch1 HTTP。
- [x] Batch2/3/收尾：发票互斥、视频 playback、本地生活、任务 hash、迁移/联合验收文档。
- [x] 设置页通知偏好：真实 list + 明细开关；Vite 真实 API 下放行 local-life/videos/tasks/support/notification-preferences。
- [ ] 生产部署与支付/奖励/CDN/距离等仍待客户确认（见 CAPABILITY_MATRIX）。

## C 线无阻塞收尾（Vite 真实 API 放行续批）

- `12b876e` [Run 50281010690](https://github.com/2111854296/value-ecommerce/actions/runs/50281010690) success（功能 `32934f5` / 50280562524）；续批清理 food/faqs/feedback/gifts/reward-videos 正式路径夹具成功。
- 验收报告：[FINAL_ACCEPTANCE_C.md](FINAL_ACCEPTANCE_C.md)。
- 残余门禁：CDN signed_url、距离政策、多媒体采集、生产 032–034 执行窗口。见 [CAPABILITY_MATRIX.md](CAPABILITY_MATRIX.md)。
- **无阻塞 C 研发任务已完成**；后续仅客户确认项与生产授权。

## C-05/C-FE 对照 A 99c35fcd + 撤回 16 项恢复 + 确认收货页联调

- A HEAD 曾刷新为 `99c35fcd`；现以 `9ae8a54` 为准。

## C-05 确认收货 + 页面联调续批

- 已接 A `receive` 门禁确认收货；CI `5d10d4e` [Run 50244225370](https://github.com/2111854296/value-ecommerce/actions/runs/50244225370) api 154963862503 / app 154963862800。
- 前端续批：商品详情/收藏、确认订单 quote/draft（无支付成功）、购物车进结算。

## C-08/C-06 消息发送与代金券只读

- 已实现门禁私信发送与代金券账户/draft 意向只读；视频播放固定关闭；任务详情投影本人最新提交态。
- 前端售后/评价/私信/任务详情/发票取消已接真实契约。
- 阻塞不发明：support/settings 通知偏好在 upgrade-candidate 019，未入 CI schema；本地生活正式投影与定位规则未确认（路由保持 503）；店铺收藏/浏览记录缺模型；任务证据采集 UI 未确认故前端不伪造提交成功。
- 提请 A：见 A_LINE_DEPENDENCIES（019、发票开具锁、浏览/店铺收藏、播放、本地生活、证据采集）。售后审核须写 `reviewed_at`。
- 已验 `26b6158` [Run 50236422592](https://github.com/2111854296/value-ecommerce/actions/runs/50236422592) api 154938433705 / app 154938433422；chat send 14、voucher 11。前端续接 `e77e8b2` [Run 50236945771](https://github.com/2111854296/value-ecommerce/actions/runs/50236945771) api 154940092647 / app 154940092919。

## C-05/C-07 发票取消、任务提交、确认收货依赖

- 已实现发票 draft 取消与任务未核验证据提交（默认关闭）。确认收货已改为复用 A `receive`（默认关）。
- 已补充撤回 vs 已审核互斥回归。`4144b57` Run 50233248706 consumer-api/app 均成功。
- 真实支付、真实退款、激励视频奖励保持关闭。

## C-05 消费者评价归档

新增默认关闭 `POST /api/app/v1/orders/{id}/reviews/{review_id}/archive`。pending 未公开软隐藏；唯一键仍占用。前端客户端同步评价提交/归档、售后撤回、发票申请与详情。`34a057f` Run 50230510789 consumer-api/app 均成功。

## C-05 消费者售后撤回

新增默认关闭 `POST /api/app/v1/orders/{id}/after-sales/{refund_id}/withdraw`。未审核 submitted→withdrawn；事件幂等；不执行退款；撤回后可再申请。`ff6fdf7` Run 50227942969 consumer-api/app 均成功。

## C-05 消费者发票申请

新增默认关闭 `POST /api/app/v1/orders/{id}/invoice-requests`。个人电子发票 draft 申请；金额=订单总额快照；拒税号/邮箱；一单一申请+幂等。`eacd5dd` Run 50227232593 consumer-api/app 均成功。

## C-05 消费者订单评价提交

新增默认关闭 `POST /api/app/v1/orders/{id}/reviews`。已发货本人订单行、pending 审核态、幂等与冲突防护；不公开、不改订单。`27db96a` Run 50225149890 consumer-api/app 均成功。

## C-05 消费者售后申请

新增默认关闭 `POST /api/app/v1/orders/{id}/refund-requests`。本人订单归属、已发货条件、币种校验、快照金额申请、幂等与明细冲突防护；不执行真实退款。`63ac9dd` Run 50224453497 consumer-api/app 均成功。确认收货仍无订单生命周期写入点，保持关闭。

## C-05 发票记录详情

新增 GET /invoices/{id}，仅本人申请记录，字段与列表一致。税号、邮箱、私有文件键不返回；草稿不表示已开票。合成 MySQL 真实 HTTP 检查本人、跨用户、未登录和参数注入，待 CI。

## C-05 售后与物流真实 HTTP 隔离验收

新增隔离数据库合成订单、售后及物流样本，验证本人读取、跨用户拒绝、草稿隐藏、分页与状态过滤。测试夹具仅允许 GitHub 托管 CI 数据库运行。结果待 CI 核验。

## C-02 商品搜索

新增 GET /search，必填 keyword，复用目录可售过滤、字面量搜索、分页及商家门店筛选。默认关闭目录开关时返回不可用。搜索不引入个性化排序。新增真实 HTTP 搜索与参数校验，待 CI。

## C-09 API 契约自动审计

新增路由与 OpenAPI 双向覆盖、operationId 唯一性、路径参数及认证方案检查，接入后端 CI。修正任务接口的 consumerBearer 声明。该检查不代替真实 HTTP、数据库及发布验收，结果待 CI。

## C-03 消费者其他会话撤销

新增 POST /account/sessions/revoke-others。重新核验当前会话后，仅撤销本人其他有效消费者会话，保留当前会话及其他门户。重复调用返回零；拒绝账户参数。真实 HTTP 验证待 CI。

## C-05 订单履约与售后查询

新增 GET /orders/{id}/after-sales 及 /orders/{id}/shipments。复用本人订单归属、已提交售后及已发货物流范围，支持分页和日期状态筛选。售后申请金额不表示退款到账。新增真实 HTTP 未登录、未知订单和参数注入检查，待 CI 验证。

## C-07 短视频发布元数据候选

GET /videos、/videos/{id}、/videos/{id}/products 使用已发布内容、已发布版本及通过审核记录，关联商品复用目录可售条件。默认关闭 CONSUMER_VIDEO_ENABLED，关联商品另需目录开关。仅返回元数据，不提供播放地址、观看核验或奖励。新增 MySQL 可见性回归，待 CI 核验；媒体发布契约仍待确认。

## 2026-12-17 C-07 任务只读候选

新增 GET /tasks、/tasks/{id}、/tasks/submissions，使用消费者认证和默认关闭开关。仅公开 published 任务，提交记录按本人过滤，隐藏证据和操作人。现有任务草稿不会作为已发布任务展示。发布、提交、完成及奖励仍需正式业务授权。OpenAPI 与 MySQL 可见性隔离测试随本批核验。

## 2026-12-17 C-02 商品公开评价查询候选

新增 GET /api/app/v1/products/{id}/reviews，复用目录可售条件及默认关闭开关，分页只返回已审核且发布时间已到、未归档的评价。公开字段仅含评价 ID、评分、正文和发布时间，隐藏买家身份。新增 HTTP、MySQL 可见性回归和 OpenAPI，待 CI 核验。评价提交及审核政策仍需确认。

## 2026-12-17 Cursor 前端联调（发票/会员/支付观测/配送快照/收藏写入/取消）

- 同步至 `f95a1c8`；最新 consumer-api [Job 154112351562](https://github.com/2111854296/value-ecommerce/actions/runs/49996503297/job/154112351562) 成功（整体 Run 因 consumer-app 布局失败）。
- 前端已接：`GET /invoices`、`GET /membership`、`GET /payment-observations`、`GET /orders/{id}/delivery-snapshot`、`POST /favorites/{product_id}`、`POST /orders/{id}/cancel`；并预留 `orders.quote`/`orders.createDraft`、`cart.putItem`、`catalog.*`（默认开关关闭，不伪造成交/到账）。
- 我的页新增会员/发票/支付观测入口；订单详情展示区域快照（无姓名电话街道）；商品详情可点收藏；演示站 API 不可用时回落预览数据。首页区块间距与资产数字样式小优化。生产 API/支付未确认。
- 二次检查完成：客户可读中文状态/时间映射、导航返回样式、我的页贡献值展示修复；视觉抽检发票/消息/物流/入驻/安全/售后/我的。下一步仍等后端新接口与 consumer-app CI 布局修复；生产未发布。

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


## 2026-12-14 购物车基础已验 / 批量操作候选
实际受测 1872439b6138479db8f8af79268b5785e7b1c17b，[Run 49257654634 / Job 151543297521](https://github.com/2111854296/value-ecommerce/actions/runs/49257654634/job/151543297521) 后端成功，购物车34项、目录48项HTTP通过。本批门店勾选、全选及删除已选候选，事务内仅本人，选中不可售项整批拒绝，取消勾选不受可售限制。新CI待验。下一批补齐异常及并发回归、结算预览，生产默认关闭，不修改前端。

## 2026-12-14 C02 真实商品目录后端已验 / 购物车接续
- 实际受测 `820d3f15532f2614f6efbe1ec4c184930f65586b`，[Run 49251728092 / consumer-api Job 151523218278](https://github.com/2111854296/value-ecommerce/actions/runs/49251728092/job/151523218278) success；MySQL 5.7.44、OpenAPI、原有鉴权及隔离回归、C02 48项真实HTTP（关闭8、开启34、撤销6）通过。前端独立Job不作为C后端阻塞。
- `/api/app/v1` 下 GET /products, /products/{id}, /products/{id}/cover, /categories, /merchants, /merchants/{merchant_public_id}, /stores, /stores/{id}；真实可售过滤、十进制价格字符串、注册图片字节校验，CONSUMER_CATALOG_ENABLED 默认关闭。品牌、首页配置、评价、配送、成交价及生产启用不在本批验收范围。Cursor 前端对接未验，不修改前端或生产。
- 下一批按V1.1及受测A-CATALOG-03A复用016购物车服务，真实消费者会话与所有权、最小权限、事务及HTTP回归；不预占库存、不生成订单、不推断业务公式。旧记录保留，以本节为最新状态。

## 2026-12-14 当前交付基准（仅文档调整）
以 [V1.1交付路线](../RELEASE_ROADMAP_V1.1.md) 为准。优先小程序商城真实交易API：实时检查CI，核对A-CATALOG-01B/02与03A实际受测契约，优先真实目录及购物车、结算下单、支付回调和履约退款；复用已有个人地址、订单、物流、售后等接口，缺失能力保持安全关闭。权益依正式规则与合规门禁；外部生态及非必要IM后置。Cursor负责消费者前端及授权发布。 历史记录保留；旧“APP最后开发”顺序不再适用。未改变实现或测试状态。

## 2026-12-11 C09/C20 前端对接 + 客户浏览联通
- C09-1 / C20-1 consumer-api 已通过；Cursor 已接贡献值与本人入驻进度，并疏通首页/我的主要入口便于客户浏览。
- 生产未发布；规则/申请提交/在线客服等仍按契约关闭。

## 2026-12-11 C04-2 物流及售后商品明细（前端对接）
- 后端 `87f21a0` [Run 48761552636 / Job 149902502199](https://github.com/2111854296/value-ecommerce/actions/runs/48761552636/job/149902502199) 322项计数HTTP。
- 前端物流详情/售后进度已接 `.../items`；生产未发布。

## 2026-12-11 C20-1 本人商家入驻申请进度候选（正式 C-08）
- C04-2 实际受测 87f21a0d [Run 48761552636 / Job 149902502199](https://github.com/2111854296/value-ecommerce/actions/runs/48761552636/job/149902502199) 后端322项计数HTTP、OpenAPI及原有数据库不变量通过，已提供Cursor交付；前端独立Job失败。
- 本批 GET /merchant-onboarding/me 使用016既有申请表，严格本人且已提交、非draft，返回申请ID、主体名称、类型、原始审核状态及提交/审核时间，真实分页、日期及排序，排除联系方式、审核内部理由、审核者、附件。不提交申请、不授予商家角色、不将审核状态当作正式开店授权。新增16项计数HTTP断言及OpenAPI，CI待验。
- 下一批核查本人发票已开具记录、已核验支付记录及其状态边界；其余A依赖保持关闭。未修改A、B、前端及生产。
- **前端**：已对接（见上节）。


## 2026-12-11 C04-2 物流及售后商品明细候选
- C03-2 实际受测 2ce5b467 [Run 48752445494 / Job 149871319059](https://github.com/2111854296/value-ecommerce/actions/runs/48752445494/job/149871319059) 后端304项计数HTTP、OpenAPI及原有数据库不变量通过，已交付Cursor；前端独立Job失败。
- 本批新增 GET /orders/{id}/logistics/{shipment_id}/items、GET /orders/{id}/after-sales/{refund_id}/items，按017原始物流/退款子项及003订单商品快照读取，严格本人订单、商家、已发货/已提交父记录，真实分页、日期及稳定排序；不暴露草稿，不重算金额，不宣称退款到账。新增18项计数HTTP断言及OpenAPI，CI待验。
- 下一批独立可核查016已提交本人商家入驻申请状态查询、017本人开票记录（正式状态边界待核查），以及已核验支付记录（支付渠道/核验规则待A）。商城公开契约issue #1、代金券正式实例、客服正式状态仍阻塞；不因阻塞停止其他独立接口。未修改A、B、前端及生产。

## 2026-12-11 C03-2 订单状态历史（前端对接）
- 后端 `2ce5b46` [Run 48752445494 / Job 149871319059](https://github.com/2111854296/value-ecommerce/actions/runs/48752445494/job/149871319059) 304项计数HTTP。
- 前端订单详情已接 `GET /orders/{id}/status-events`；生产未发布。

## 2026-12-11 C03-2 本人订单状态历史候选
- 最新实际受测 dca09cfe [Run 48751146118 / Job 149866926561](https://github.com/2111854296/value-ecommerce/actions/runs/48751146118/job/149866926561) 后端290项计数HTTP、OpenAPI及原有数据库不变量通过；C08-2已交付Cursor；前端独立Job失败。
- 新增 GET /orders/{id}/status-events：使用003现有order_status_events，严格本人订单及商家归属，只投影原始from_status/to_status/created_at，不暴露内部事件键、ID或操作者，不推断支付、收货或退款结果。真实分页、日期、排序，新增HTTP回归及OpenAPI，CI待验。未改A、B、前端及生产。
- 后续核查客服正式可读范围及A公开商城、代金券等契约；业务未确认项保持关闭，不重复优化已验收分页。


## 2026-12-11 C08-2 账户安全事件（前端对接）
- 后端 `165a1cc` [Run 48749069103 / Job 149859970943](https://github.com/2111854296/value-ecommerce/actions/runs/48749069103/job/149859970943) 290项计数HTTP。
- 前端 B15-05 已接 `GET /account/security-events`；生产 017 未发布。

## 2026-12-11 C08-2 本人账户安全事件候选
- C09-1 最新实际受测 fd4df25c [Run 48747450378 / Job 149854561872](https://github.com/2111854296/value-ecommerce/actions/runs/48747450378/job/149854561872) 后端275项计数HTTP、OpenAPI及原有数据库不变量通过，已交付Cursor；前端独立Job失败。
- 本批 GET /account/security-events 使用017现有表，严格本人范围，仅事件种类、结果、渠道、时间，真实分页、日期、排序及事务内读取。不暴露内部事件键、原因码及操作者，不将现有事件表称为完整登录审计，不生成虚构记录。新增HTTP回归及OpenAPI，CI待验；未改A、B、前端或生产。
- C10券实例和使用记录待A，C11/12/13公开商品/店铺及可售规则待A issue #1；下一批优先核实可交付业务契约与剩余独立接口，不重复优化已交付接口。


## 2026-12-11 C09-1 本人贡献值账户及账本候选（正式任务 C-06）
- 最新实际受测 dec4c243 [Run 48746655964 / Job 149851875945](https://github.com/2111854296/value-ecommerce/actions/runs/48746655964/job/149851875945) 后端254项计数HTTP、OpenAPI及原有库内不变量通过；前端独立Job失败。C07-2 adc8a61b 已验并交付Cursor。
- 按 FUNCTION_API_MATRIX C-06 及007技术账本契约实现 GET /contribution/account、GET /contribution/entries；仅认证本人且merchant_id为空的账户，缺账户404不虚构余额，所有单位/修订/总数保持十进制字符串；真实分页、日期、排序及事务内一致读取，不暴露内部账户、操作者或事件键。GET /contribution/rules 默认503，未确认公式、单位换算、发放、兑换一律不开放。隔离合成测试及OpenAPI已提交，CI待验。
- C10代金券仍缺正式券实例与使用明细，不将008草稿意向当到账；后续核实A正式契约及其它独立模块。未修改A、B、前端或生产。

## 2026-12-11 C07-2 批量已读（前端对接）
- 后端 `adc8a61` [Run 48742492730 / Job 149837890585](https://github.com/2111854296/value-ecommerce/actions/runs/48742492730/job/149837890585) 254项计数HTTP。
- 前端 B11-01/B11-04 已接 `PATCH /messages/read-all` 与 `PATCH /chat/sessions/{id}/read-all`；发送/建会话仍关闭。生产 029 未发布。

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


## 2026-12-11 C07-1 消息与私信（前端对接）
- 后端 `cbdc889d` [Run 48733388773 / Job 149807848630](https://github.com/2111854296/value-ecommerce/actions/runs/48733388773/job/149807848630) 240项计数HTTP。
- 前端 B11-01～04 已接真实接口；发送/建会话仍关闭。生产 029 未发布。

## 2026-12-11 C04 订单详情商品明细分页（前端对接）
- 后端 `0fcd78c9` [Run 48710026274 / Job 149730684930](https://github.com/2111854296/value-ecommerce/actions/runs/48710026274/job/149730684930) 211项计数HTTP通过。
- 前端已接明细加载更多与金额字符串展示；生产未发布。


## 2026-12-11 C03 地址列表真实分页（前端对接）
- 后端 `fd8daa7e` [Run 48708254550 / Job 149724774006](https://github.com/2111854296/value-ecommerce/actions/runs/48708254550/job/149724774006) 204项计数HTTP通过。
- 前端已接 B9-01/B9-02/确认订单选址：服务端分页、刷新加载、CRUD 后刷新；不重复实现地址写接口。生产未发布。

## 2026-12-11 C08-1 本人账户会话只读（前端对接完成，待 CI）
- 后端 `e2110a0e` [Run 48703117541 / Job 149707404182](https://github.com/2111854296/value-ecommerce/actions/runs/48703117541/job/149707404182) 195项计数HTTP通过。
- 前端已接 B15-05 登录会话列表（真实分页、状态文案、异常态）；无设备/IP/强制退出。生产 API 未发布。
- C07阻塞：019通知投递、偏好、客服均草稿态；不将草稿冒充消息。下一批核实会员/贡献值公开规则或其它已确认只读契约。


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
- 下一步核验本批 CI，补全商品等 fixture 安全门禁与 A 线契约，按 [APP_API_COVERAGE](APP_API_COVERAGE.md) 继续；无前端改动。


## C 线首页还原最新验收记录

2026-12-07 C-HOME-UI-01–03：已测提交 `b4556069659935648aeb6dbfbc0a17ac6db10e62`，[CI 47793122596](https://github.com/2111854296/value-ecommerce/actions/runs/47793122596)，APP Job 146540092067、API Job 146540092477 均成功。10 张独立参考稿裁切 WebP 已接入且仓库 Blob SHA 全部匹配；九种 Chromium 尺寸布局断言通过，[截图证据 Artifact 16047827802](https://github.com/2111854296/value-ecommerce/actions/runs/47793122596/artifacts/16047827802)。人工视觉对比、真实商品方图验收、独立 SHA-256 回读尚待完成；不得宣称像素一致。最新候选尚未发布；现有发布工作流仅 workflow_dispatch，当前连接器不提供 dispatch，保留权限及回滚。旧线上已验证版本 67f5d63 / Run 47644133744；生产商品 API 仍待 A 线 #1，不用假数据。下一步审查截图后经授权手动发布 C 分支，再核验公网版本及页面。

- [x] C-HOME-UI-01–03 结构、素材接入、九尺寸浏览器自动布局验证。
- [ ] C-HOME-UI-04 视觉对比、发布、公网复核；等待人工视觉证据和发布触发。


- [x] C-00 继承 A 数据库/业务基线，固定 B UI 需求版本，创建完整交接文档（仅文档，无 C CI）。
- [x] C-01A 先读 AGENTS、C 文档、A 总计划/API/数据库/CI/源码，实时查 HEAD 与 A CI；核验路由加载，建立 /api/app/v1/health、独立路由模块、请求验证/错误、OpenAPI 及真实隔离 HTTP CI。验旧路由不变、未知 APP 路径拒绝。实际证据：提交 8a3e840918857ead7bfb5fceac2f0a77a26c1448，Run 47629027439 / Job 146017029543 成功；STATUS 与 SYNC_CI_PLAN 有测试范围和限制。
- [x] C-01B 消费者专属鉴权、会话、个人范围、注册/登录/退出/身份接口：用户确认账号密码自助注册；认证默认关闭。代码提交 b6a8be794cda62eec581c751207c0318fdf4bc28，计数测试提交 c380a32d9450d2ff71a3c79099efc6564ad88d44；Run 47631119444 / Job 146023655608 成功。隔离 MySQL 执行 001–003；HTTP 38 请求启用态 + 3 请求默认关闭态，覆盖双消费者、并发会话、跨三端 token、C token→A 拒绝、禁用/撤销/过期、限流、锁定、输入校验；库内验证凭证/token 哈希及零角色分配。详见 STATUS、API_CONTRACT_AND_TEST。无 schema 变更。
- [x] C-01B-UI 登录、会话校验、退出已接消费者页面；注册 API 客户端已映射，Node/H5 CI 已覆盖。C 静态 APP 已发布至站点根路径 `https://b.aikissgo.com/`，不使用 `/H5`。发布提交 `37e57acdcfe61f8bd2f36592ae8ab57096dc5fc9` 的 [CI Run 47640366848](https://github.com/2111854296/value-ecommerce/actions/runs/47640366848) 成功；[首页部署 Run 47640446605](https://github.com/2111854296/value-ecommerce/actions/runs/47640446605) 的 build/deploy/public-verification Jobs 146053384659/146053507223/146053600805 成功。浏览器在手机 390×844 与桌面 1440×900 检查首页、图标资源、登录模式与后台/API 路由；未做真机验收。注册/登录真实提交仍因服务协议/隐私版本与认证服务配置未启用而不可用。
- [x] C-01B-H5 修正生产截图中的 `uni.request is not a function`：加入标准浏览器 fetch 与 sessionStorage 回退、明确区分生产服务器 404；本地 9 项测试与 H5 build 通过，GitHub APP CI Job 146064125178 通过。H5 登录会话和身份校验已接；生产 PHP API 仍 404，不能宣称公网注册/登录已跑通。更新 commit `9b541de7e765f6a11c19c3c6702ab9f8911f3de4` 与修正 `73851b3d7003dd29a0269fa69f2f04e32606aa45` 均已纳入最终通过 SHA `b690dff7dfc914fa63818bf26747d904c5fa5a9b`。
- [x] C-01B-H5 根首页视觉修正发布：C commit `67f5d635e39f7f32c7df6adef863461b231419db` 的部署 [Run 47644133744](https://github.com/2111854296/value-ecommerce/actions/runs/47644133744) build/deploy/public-verification jobs 146065062342/146065206209/146065312839 均成功。滚动时品牌头部保留红色渐变并固定显示；发布范围仅 root index + C 静态版本资源。此前部署的登录/个人页 UI 现已更新，生产 PHP API 仍未部署。
- [ ] C-02 BLOCKED：APP 首页/商城/分类/搜索/详情已接目录客户端和明确空/错误状态，但消费者 `/products` 后端路由/契约仍未实现。已创建 [A 线商品目录任务 #1](https://github.com/2111854296/value-ecommerce/issues/1)，截至 2026-12-07 仍开放、无回复。A 最新 Admin 商品列表/详情/关联图片接口仅平台管理员使用，不能透传给消费者；其数据定义也明确 catalog SKU 价不等于正式售价、库存汇总不证明可售。等 A 明确消费者可售条件、公开字段、价格/库存语义和图片来源并完成真实 CI，C 再复用；不能读草稿/预览或假造正式目录。轮播/推荐模型也待确认。
- [ ] C-03 个人资料、设置、地址、收藏、购物车；继续个人资料/设置、收藏、购物车，地址已先完成一部分：实现提交 b160ed2fce0efc0027f321e5580fa271d84e2efb；并发测试稳定性修正 52d7043ec9975dabe5e7a1bc310c26720af617f5，[Run 47634063139 / Job 146032973778](https://github.com/2111854296/value-ecommerce/actions/runs/47634063139/job/146032973778) 成功。此前 Run 47633932358 失败原因是断言未考虑并发赢家可能为任一地址，服务及数据约束无失败；修正后按实际赢家检验归档语义。CI 在隔离 MySQL 执行 A 001–015 + 候选 016，真实 HTTP 启用态 58 次、默认关闭态 4 次；双用户隔离、越权编辑/删除、软归档/默认指针清理、认证隔离通过，另核实 DB 归档状态。地址 API 仍受 CONSUMER_AUTH_ENABLED 默认关闭；协议/隐私同意存证及地址 PII 删除保留政策未核准，因此不启用生产。收藏/购物车依赖正式目录 C-02 解阻。
- [ ] C-04（只读子项已通过 CI）新增 GET `/api/app/v1/orders` 与 `/orders/{uuid}`；会话归属隔离、明细快照、未登录拦截、跨用户 404 在隔离 MySQL + 真实 HTTP 验证。提交 `b690dff7dfc914fa63818bf26747d904c5fa5a9b` / [Run 47643845461](https://github.com/2111854296/value-ecommerce/actions/runs/47643845461)，PHP/OpenAPI 与 HTTP 通过；本次 65 启用态请求覆盖订单及原有消费者回归。生产 API 未部署。草稿报价/创建、授权库存、配送读取仍待核对 A 服务及政策，禁止擅自开放写执行。
- [ ] C-05 支付/售后/物流/退款/开票；先只读与安全关闭，正式渠道/状态/退款政策及 A 服务明确后方可真实写入。签名/金额/重放/隔离真实测试。
  - [x] 2026-12-11 只读子项（B9）：`GET /orders/{id}/logistics`、`GET /orders/{id}/logistics/{shipment_id}/events`、`GET /after-sales-records`、`GET /orders/{id}/after-sales/{refund_id}/events` — 后端 CI Job 149679344946 成功；APP 已真实对接（本地隔离库），生产 017/发布未确认。
- [ ] C-06 贡献值、券、明细、规则说明、会员、职级及推荐；只读真实个人数据，缺模型/规则请 A，禁止自定义奖励及换算。
- [ ] C-07 任务、短视频、激励视频；审核/发布与有效参与、渠道/版权、奖励门禁；不能以报告代替有效观看或发放。
- [ ] C-08 大牌点餐、本地生活、扫码、商家入驻、礼包、客服、消息；分别核实功能模型、第三方与业务授权，先已批准读/安全候选及明确不可用。
- [ ] C-08-FAQ/Feedback（B 线 UI 已预览，待正式契约）：`GET /faqs`、`GET /faqs/{id}`（纯文本正文，禁未净化 HTML）、`GET /feedback/meta`、`POST /feedback`（防重复、账户归属、禁止假成功）、`GET /feedback`（分页+status+total）、`GET /feedback/{id}`（原文/时间线/回复仅本人可见）。状态枚举、字段与权限需 OpenAPI + 真实 HTTP 确认后再替换 Vite fixture。
- [ ] C-07/C-08-B14（B 线 UI 已预览，待正式契约）：`GET /videos/{id}`（播放源、权限、关联商品；观看≠奖励）、`GET /tasks/{id}`（说明/进度/action 权限）、`GET /task-records`（分页+status+total；提交≠完成）、`GET /transactions` 与 `GET /transactions/{id}`（支付/退款/到账区分；未确认不得标支付成功）、`GET /merchant-applications/{id}/progress`（审核事件仅服务端；身份原文脱敏）。OpenAPI + 真实 HTTP 确认后替换 Vite fixture。
- [ ] C-01B/C-03-B15（B 线 UI 已预览，待正式契约；禁止伪造成功）：
  - `GET /account/security`（密码/手机绑定状态，仅脱敏手机号；不可用态）
  - `GET /account/security/forgot-password|change-password|change-phone|delete-account`（能力探测；`writes_enabled`）
  - `POST /account/security/send-code`（场景：forgot/change_phone_old|new/delete；限流；不回显验证码）
  - `POST /account/security/reset-password`、`change-password`、`change-phone`、`delete-account`（真实鉴权与审计；失败不伪装成功；注销不可恢复规则待政策）
  - `GET /legal/agreement`、`GET /legal/privacy`（仅正式审核发布版本；未发布 `published=false` + 空 body）
  - `GET /about`（版本对齐构建；主体/联系/备案仅正式资料，未确认留空）
  OpenAPI + 真实 HTTP + 安全测试（无明文密码/验证码落日志）确认后替换 Vite fixture；注册勾选依赖协议正式发布。
- [ ] C-08-B16（B 线 UI 已预览，待正式契约；业务动作保持安全关闭）：
  - `GET /food/brands/{id}`（品牌资料/渠道；不下单、不承诺价格/门店可用性）
  - `GET /local-life/merchants/{id}`、`GET /local-life/services/{id}`（公开商家/服务；定位授权后才可有距离；禁止虚构评分；预约/核销/购买未确认不开放）
  - `GET /reward-videos/records`（观看事件+核验状态+分页+total；观看≠奖励到账）
  - 扫码交易详情复用 `GET /transactions/{id}`（需 `channel_kind=scan` 等字段；金额/币种/渠道/状态服务端核验；不重发支付；未确认不得标成功）
  - `GET /gifts/{id}`、`GET /gifts/records`（内容/资格/状态+分页；领取/购买/奖励未确认不开放；禁模拟领取）
  OpenAPI + 真实 HTTP 确认后替换 Vite fixture。
- [ ] C-09 全部 OpenAPI/真实 HTTP、鉴权/跨租户/并发/安全/性能、旧库失败关闭、A 既有回归、联调说明、合并评审；未批准生产不部署，不宣称 APP UI 或真机已验收。

每批实际 CI 成功后勾选对应子项、更新 STATUS、README 和相关契约/映射；如果失败修复再跑，运行中不重复提交。某项受业务政策阻塞时列 A 变更请求，允许先做独立已确认任务，但不绕过门禁。最终所有未完成项单独列出；不把关闭态或候选当正式功能。
