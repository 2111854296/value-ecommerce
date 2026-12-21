# C 线路实际状态

## C 线 A HTTP 视频联合验收 CI 通过（`bf92fba`）

- 受测 `bf92fba0dfe2fe086e351f03c82eab65dcbb65c6`，[Run 50711568403](https://github.com/2111854296/value-ecommerce/actions/runs/50711568403) consumer-api Job 156483011073 / consumer-app Job 156483010679 **success**。契约审计 111 routes；consumer-app 单测 22/22；H5 布局断言 320–1440 通过。Artifact：[consumer-home-layout-50711568403](https://github.com/2111854296/value-ecommerce/actions/runs/50711568403/artifacts/17400249299)。
- 对照 A `471bddb8e0ce1f84a9af3d03ef1c8f37e7bbe5cc`，Foundation [Run 50490110762](https://github.com/2111854296/value-ecommerce/actions/runs/50490110762) **success**。未合并整个 A 分支。本轮使用干净 `471bddb` 归档运行 A `/api/v1`，C 工作树运行 `/api/app/v1`，共享隔离 MySQL 5.7.26。
- 真实 HTTP：商家上传 → 提交审核 → 后台决定 → 正式发布 → 消费者列表/详情/关联商品/播放解析。草稿、待审核、拒绝、已审核未发布、下架后消费者详情/商品/播放均为 404。发布后 `duration_ms=8000` 与探测时长、关联商品 `995501`、播放资产 SHA/object_key 一致。`signed_url` 仍为 null。视频联合 17 次 A HTTP + 28 次 C HTTP，36 项断言。
- 售后复跑 4 次 C HTTP：A `OrderRefundIntake::review` 对明细级 `refund` 仍返回 `INVALID_STATE`，消费者查询保持 `submitted`。资金退款门禁关闭。C CI 复跑既有视频联合 15 次 HTTP、售后审核联合 3 次 HTTP，仍记录 A `INVALID_STATE`。认证隔离 363。
- 无 C 消费者契约缺陷，未改消费者代码。生产未部署。CDN/支付/奖励门禁保持关闭。人工视觉/真机待验。

## C 线视频发布联动与售后审核交接 CI 通过（`8d8c129`）

- 受测 `8d8c1297a0fb7a16a584553affb4c75fd825fb27`，[Run 50463612490](https://github.com/2111854296/value-ecommerce/actions/runs/50463612490) consumer-api Job 155708582549 / consumer-app Job 155708582331 **success**。契约审计 111 routes；consumer-app 单测 22/22；H5 布局断言 320–1440 通过。Artifact：[consumer-home-layout-50463612490](https://github.com/2111854296/value-ecommerce/actions/runs/50463612490/artifacts/17300052182)。
- A 对照 HEAD `41cb9143cb0935afb2e0d62d159612792c733f81`，Foundation [Run 50461908394](https://github.com/2111854296/value-ecommerce/actions/runs/50461908394) **success**（backend-api 155703187395 等必过 Job 成功；`origin-ai-photo-stage` skipped）。未合并整个 A 分支。
- 仅同步 A `035`/`036` 与 `VideoReviewSubmission` / `VideoReviewDecision` / `VideoPublication`（及联合审核所需 `OrderRefundIntake` 副本，未改写审核规则）。A 当前无商家提交审核 / 后台决定 / 正式发布 HTTP，联合测试在隔离库直接调用上述服务，再打 C 消费者 HTTP。
- CI 隔离 MySQL：草稿、待审核、审核拒绝、已审核未发布均不进入消费者列表/详情；正式发布后可查列表/详情/关联商品，并与 `VideoPlaybackService::resolve` 兼容。`signed_url` 仍为 null。视频联合 15 次 HTTP；售后审核联合 3 次 HTTP，记录 A `INVALID_STATE`。认证隔离 363。
- 消费者视频页接真实已发布列表/详情/`duration_ms`；真实 API 下不发送未交付的 `channel`。H5 真实数据下列表/详情保持播放门禁。人工视觉/真机待验。CI 布局通过不等于视觉验收。
- 售后：C 申请写入 `request_kind=refund`、明细快照、`payment_intent_id=null`。A `OrderRefundIntake::review` 要求 `full_order` 且 `verified_paid` 意向，返回 `INVALID_STATE`。属 A/C 契约不兼容，C 不改申请契约、不改 A 分支。资金退款门禁保持关闭。交接见 [A_LINE_DEPENDENCIES.md](A_LINE_DEPENDENCIES.md)。
- 生产未部署。无其他可独立开发的阻塞解除项，等待 A 审核适配或客户确认 CDN/退款。

## C 线定向收尾 CI 通过（`70609bf`）

- 受测 `70609bfdc186222c29665b477eb27be882d7f9b3`，[Run 50453702504](https://github.com/2111854296/value-ecommerce/actions/runs/50453702504) consumer-api Job 155677424975 / consumer-app Job 155677425321 **success**。契约审计 111 routes；consumer-app 单测 22/22；H5 布局断言 320–1440 通过。Artifact：[consumer-home-layout-50453702504](https://github.com/2111854296/value-ecommerce/actions/runs/50453702504)。
- 对照客户首页需求：`food` / `faqs` / `feedback` / `gifts` / `reward-videos` 仅为入口或 B 线预览，渠道、契约、资格、观看与奖励规则未确认，**不补造正式 API**。真实路径保持 food 503、其余 404；礼包/激励视频页在真实 API 下不再展示演示卡片。
- A `9c8cbcb` 仅商家 `POST /api/v1/merchant/video-assets/upload` 草稿上传（Foundation [Run 50279886990](https://github.com/2111854296/value-ecommerce/actions/runs/50279886990) success）；断言 `published/playback_available/reward_eligible=false`。**未解除** C 消费者 `signed_url` 播放依赖。
- 隔离库执行 [AC_JOINT_ACCEPTANCE.md](AC_JOINT_ACCEPTANCE.md) HTTP 用例（复跑 43 次，`ok=true`）；A `OrderRefundIntake::review` 不能审核 C 明细级 `request_kind=refund`。H5 真实操作覆盖登录、目录、详情加购、购物车、地址、quote/draft（`can_pay` 关闭）、订单、发票、任务 hash、本地生活、视频不可播、工单、设置/安全、浏览/收藏。
- 本批修复：Vite 真实 API 全量转发；购物车/搜索/订单/详情/安全中心契约对齐；底栏 slot；结算预览返回 `merchant_id` 且应付不拿商品小计冒充；认证 PDO 使用 UTC；收藏页按目录 `min_price` 展示且真实 API 下去掉演示详情文案。
- 支付/退款/奖励门禁保持关闭；未部署生产。人工视觉/真机待验。无阻塞项完成后停止，等待业务确认与发布授权。

## C 线 Vite 真实 API 放行（`12b876e`）

- 受测 `12b876e4474ae8f6fdb47f01ea4ec816ade14bc1`，[Run 50281010690](https://github.com/2111854296/value-ecommerce/actions/runs/50281010690) **success**；功能批 `32934f5` / [50280562524](https://github.com/2111854296/value-ecommerce/actions/runs/50280562524) consumer-api 155085497915 / consumer-app 155085497460 **success**。
- H5 在 `CONSUMER_API_ORIGIN` 下对 local-life/videos/tasks/support/notification-preferences（及 food/faqs/feedback/gifts/reward-videos）`next()`+proxy，不再夹具伪造成功。
- FE：通知偏好明细开关、发票详情刷新、视频正式元数据+products、本地商家投影复用服务详情。
- 无阻塞 C 研发已收口；支付/退款/CDN/距离/奖励/生产部署仍门禁。见 [CAPABILITY_MATRIX.md](CAPABILITY_MATRIX.md)、[FINAL_ACCEPTANCE_C.md](FINAL_ACCEPTANCE_C.md)。

## C 线收尾 CI 通过（`794f9c0`）

- 受测 `794f9c0dc2db57b774cb9053b944e712582df9bb`，[Run 50279536049](https://github.com/2111854296/value-ecommerce/actions/runs/50279536049) consumer-api Job 155081997244 / consumer-app Job 155081996679 **success**。
- 同步 A `012be12` 的 034 + `VideoDraftAssetService`（无消费者路由）；wrapup 5 + batch1 17 + batch2 14；契约 111；认证 363。
- FE：本地生活服务详情、任务 evidence_hash 提交、工单创建、订单申请发票。
- 清单：[MIGRATION_DEPLOY_CHECKLIST.md](MIGRATION_DEPLOY_CHECKLIST.md)、[AC_JOINT_ACCEPTANCE.md](AC_JOINT_ACCEPTANCE.md)、[CAPABILITY_MATRIX.md](CAPABILITY_MATRIX.md)。

## C-DEP batch2 CI 通过（`f4d3a494`）

- 受测 `f4d3a494f9ce3c8d0b0945600f06ae9c00053abb`，[Run 50277282980](https://github.com/2111854296/value-ecommerce/actions/runs/50277282980) consumer-api Job 155074307566 / consumer-app Job 155074307922 success。
- 契约 111 routes；batch1 17 + batch2 14 专项 HTTP；认证隔离 363；售后/评价/发票/任务/确认收货/私信/代金券专项仍通过。
- 发票取消改走 `OrderInvoiceService::cancel`；播放 `VideoPlaybackService::resolve`；本地生活 `LocalLifePublicRead`；门禁默认关；`signed_url`/`distance_m` 不伪造。

## C-DEP batch1 CI 通过（`d897a40`）

- 受测 `d897a40ff2336b6cfefb3086592504198d641567`，[Run 50276189309](https://github.com/2111854296/value-ecommerce/actions/runs/50276189309) success（OpenAPI Forbidden 修复 + SupportPage）。
- 工单/浏览/店铺收藏/通知偏好接 A `9ae8a54` + 032。

## C-DEP batch1 浏览/店铺收藏/工单/通知偏好（默认关）

- 复用 A 副本服务：`BrowsingHistoryService`、`StoreFavoriteService`、`SupportTicketService::create/listForBuyer/setNotificationPreference`；路由见 OpenAPI `consumerBrowsingHistory*`、`consumerStoreFavorites*`、`consumerSupport*`、`consumerNotificationPreferences*`。
- 门禁（默认关）：`CONSUMER_BROWSING_HISTORY_ENABLED`、`CONSUMER_STORE_FAVORITES_ENABLED`、`CONSUMER_SUPPORT_ENABLED`、`CONSUMER_NOTIFICATION_PREFERENCES_ENABLED`。CI 应用 `032`/`033` 并对 `browsing_history`/`store_favorites` 授 DELETE。
- 前端：浏览/店铺收藏/设置通知/客服工单列表在真实 API 时接契约；商品详情 best-effort 写入浏览。
- 专项 HTTP：`c_dep_batch1_http.py`。

## C-05/C-FE 对照 A `99c35fcd` + 撤回覆盖恢复 + 确认收货联调

- A 基准曾为 `99c35fcd`；现以 `9ae8a54` 为准。履约/售后互斥结论不变；浏览/店铺收藏/工单/通知偏好已于 Batch1 解除；发票开具互斥/播放/本地生活转入 Batch2。
- C `OrderFulfillmentService` 相对 A 仅 UUID+hex；`receive` 事务/归属/幂等与 A 一致；会话复核在 receive 事务内。
- 售后撤回：恢复第 16 项——已审核 409、跨用户 404、幂等、再申请保留；并对 apply 订单确认收货断言 422（门禁开+状态拒绝，非 CAPABILITY_DISABLED）。
- 前端：订单列表/详情 `POST …/confirm-receipt`；真实 API 禁用 demo fallback 与 preview 横幅；Vite 代理补齐。
- 矩阵口径：103 路由中 11 为固定 503 占位，不计正式可用。依赖见 [A_LINE_DEPENDENCIES.md](A_LINE_DEPENDENCIES.md)。

## C-05 确认收货 CI 通过 + 前端结算/详情联调

- 复用 A `OrderFulfillmentService::receive`：`POST /orders/{id}/confirm-receipt`（`CONSUMER_CONFIRM_RECEIPT_ENABLED` 默认关）；会话复核在 receive 事务内；UUID+32-hex；shipped→received；非结算/奖励。
- 浏览/店铺收藏固定 503；代金券 draft≠可用余额；私信幂等+成员+≤4000。
- 前端真实 API：商品详情/收藏、确认订单 quote→draft（不支付）、购物车进结算；任务列表/售后撤回已接。
- 受测 `5d10d4ed11c41c48e7a0a3164425309d390dadec`，[Run 50244225370](https://github.com/2111854296/value-ecommerce/actions/runs/50244225370) consumer-api Job 154963862503 / consumer-app Job 154963862800 成功。契约 103 routes；认证隔离 363；confirm-receipt 10、chat send 15、voucher 11；售后/评价/发票/任务专项仍通过。A 依赖见 [A_LINE_DEPENDENCIES.md](A_LINE_DEPENDENCIES.md)。支付/真实退款/奖励关闭。

## C-05 确认收货接入 + 任务列表联调 + 浏览/店铺收藏正式 503

- 复用 A `OrderFulfillmentService::receive`：`POST /orders/{id}/confirm-receipt`（`CONSUMER_CONFIRM_RECEIPT_ENABLED` 默认关）；shipped→received；非承运商签收/结算/奖励。
- 浏览记录/店铺收藏后端固定 503；Vite 配置真实 API 时 proxy，禁止夹具冒充正式成功。
- 前端：任务列表/提交记录接 `/tasks`、`/tasks/submissions`；售后进度可撤回；代金券 draft 不显示 ¥/可用余额。
- 私信：幂等+成员锁+正文≤4000；超长 422。A 依赖见 [A_LINE_DEPENDENCIES.md](A_LINE_DEPENDENCIES.md)。支付/真实退款/奖励仍关闭。

## C-08/C-06/C-07 消息发送 + 代金券只读 + 视频播放门禁 + 前端联调

- `POST /chat/sessions/{id}/messages`（`CONSUMER_CHAT_SEND_ENABLED`）：复用 `AppMessagingWrite::send`；仅已有双人会话成员；`request_key` 幂等；不建会话、不发系统通知、无附件。
- `GET /vouchers/account`、`GET /vouchers/intents`（`CONSUMER_VOUCHERS_ENABLED`）：本人技术账户与 draft 意向；`balance_units`≠可兑付；draft≠已发放/核销。
- `GET /videos/{id}/playback`：固定 503；发布元数据不含播放地址。
- 任务详情增加 `own_submission`（无 evidence_hash/奖励字段）。
- 前端：私信发送探测门禁；售后申请/写评价改为真实 `refund-requests` / `reviews` 契约（不伪造成功）。
- 安全核查：C 撤回 `FOR UPDATE`+`reviewed_at IS NULL`；发票取消 `draft AND issued_at IS NULL`；任务提交幂等+奖励隔离；rate 清理仅 CI `auth_http.sh` 临时目录。A 审核/开票须同行锁并写 `reviewed_at`/`issued_at`，否则存在竞态风险（待 A 确认）。
- 资产核查：贡献值账户/条目、会员职级、商品收藏已有；店铺收藏缺模型；浏览记录缺已确认模型（阻塞，不发明规则）。

本批已验：受测 `26b61581afd37ef8c1c06269e8b10d6ef741215d`，[Run 50236422592](https://github.com/2111854296/value-ecommerce/actions/runs/50236422592) consumer-api Job 154938433705 / consumer-app Job 154938433422 成功。专项：chat send 14、voucher 11；售后撤回16、发票取消10、任务提交10 仍通过；auth 启用态 360；契约审计 98 routes。
前端续接 `e77e8b29bbb7750aec475bf7a53e6cf21135c242`：[Run 50236945771](https://github.com/2111854296/value-ecommerce/actions/runs/50236945771) api 154940092647 / app 154940092919 成功（任务详情正式投影、草稿发票取消；证据采集 UI 未确认故不伪造提交）。

## C-05/C-07 发票取消 + 任务证据提交 + 确认收货门禁 + 撤回互斥加固

- `POST /api/app/v1/invoices/{id}/cancel`（`CONSUMER_INVOICE_CANCEL_ENABLED`）：本人 draft 且 `issued_at IS NULL` → `cancelled`；幂等重放；取消后同单可再申请；不表示作废已开税票。
- `POST /api/app/v1/tasks/{id}/submissions`（`CONSUMER_TASK_SUBMIT_ENABLED`）：仅 published 任务；写入 `unverified` + `evidence_hash`；响应不含证据哈希；不发贡献值/不标记完成。
- `POST /api/app/v1/orders/{id}/confirm-receipt`：固定 `503 CAPABILITY_DISABLED`。A `OrderStockService` 仅 `draft→reserved→cancelled/expired`，无 shipped/delivered/completed 可复用；不自行定义签收规则。
- 售后撤回互斥：事务内 `FOR UPDATE` + `state=submitted AND reviewed_at IS NULL`；合成已审核样例断言撤回 409。
- 链路核查：评价 `pending` → 后台审核 `approved`+`published_at` 后才进公开 `GET /products/{id}/reviews`；发票 consumer 查 `state`（无税号/票号/文件键），开票由 A/后台写 `issued_at`/state，C 不伪造已开票。
- 浏览记录仍缺已确认模型；消息/私信读已交付、发送仍关闭；真实支付/资金退款门禁保留。

实际受测 `4144b5799bc407b9765a5cac8a41ff239b03062c`（功能 `035fcd3` + fixture/rate 修复），[Run 50233248706](https://github.com/2111854296/value-ecommerce/actions/runs/50233248706) / consumer-api Job 154928057618 成功；consumer-app Job 154928057324 成功。本批新增 HTTP：invoice cancel 10、task submit 9；撤回互斥回归纳入 withdraw 16。

## C-05 消费者评价归档

新增默认关闭 `POST /api/app/v1/orders/{id}/reviews/{review_id}/archive`（`CONSUMER_REVIEW_ARCHIVE_ENABLED`）。仅本人 pending 且未公开评价；软隐藏（`archived_at`），列表不再返回；同订单行唯一键仍占用，不可再插新评价。空请求体。前端 `consumer.js` 同步评价/售后撤回/发票申请/发票详情客户端。

实际受测 `34a057feb8a267d7310ff3857e9a852de84cf4a4`，[Run 50230510789](https://github.com/2111854296/value-ecommerce/actions/runs/50230510789) / consumer-api Job 154919148872 成功；consumer-app Job 154919148491 成功。

## C-05 消费者售后撤回

新增默认关闭 `POST /api/app/v1/orders/{id}/after-sales/{refund_id}/withdraw`（`CONSUMER_AFTER_SALES_WITHDRAW_ENABLED`）。仅本人已提交且未审核申请；`submitted→withdrawn` 并写 withdraw 事件；不改订单/库存/支付、不表示退款到账。撤回后明细可再申请。

实际受测 `ff6fdf72ca858f0d3d4922f6c2bb0871c2ec2e59`，[Run 50227942969](https://github.com/2111854296/value-ecommerce/actions/runs/50227942969) / consumer-api Job 154910853582 成功；consumer-app Job 154910853176 成功。

## C-05 消费者发票申请

新增默认关闭 `POST /api/app/v1/orders/{id}/invoice-requests`（`CONSUMER_INVOICE_APPLY_ENABLED`）。仅个人电子发票；金额取订单 `total_amount` 与已知币种；写入 draft，不表示已开票；拒绝税号/邮箱入参且响应不回传。同单仅一条申请（幂等键重放除外）。

实际受测 `eacd5ddc28d06c2e68e6fe8e0e76bb478b9ad9ad`，[Run 50227232593](https://github.com/2111854296/value-ecommerce/actions/runs/50227232593) / consumer-api Job 154908534683 成功（含 invoice apply 15 项 HTTP）；consumer-app Job 154908534494 成功。

## C-05 消费者订单评价提交

新增默认关闭 `POST /api/app/v1/orders/{id}/reviews`（`CONSUMER_REVIEW_SUBMIT_ENABLED`）。本人已发货订单行；写入 `pending` 评价，不设 `published_at`，不改订单状态。同订单行幂等重放；载荷冲突 409。

实际受测 `27db96a4b1a231a847232f1633e9aacdc3a2e277`，[Run 50225149890](https://github.com/2111854296/value-ecommerce/actions/runs/50225149890) / consumer-api Job 154901803108 成功；consumer-app Job 154901802820 成功。

## C-05 消费者售后申请

新增默认关闭 `POST /api/app/v1/orders/{id}/refund-requests`（`CONSUMER_AFTER_SALES_APPLY_ENABLED`）。本人订单、已发货包裹、已知币种；申请金额仅订单商品快照行合计，不改订单状态、库存或支付，不表示退款到账。幂等键写入 `request_key`；同键重放；冲突与已占用明细行返回 409。合成 HTTP 覆盖关闭态、跨用户、未发货、缺币种、幂等与详情可读。

实际受测 `63ac9dd750e437d7a5e21565e208163052934cce`，[Run 50224453497](https://github.com/2111854296/value-ecommerce/actions/runs/50224453497) / consumer-api Job 154899492499 成功；consumer-app Job 154899492289 成功。确认收货与真实资金退款仍关闭。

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

## C-05 派发截止时间与取消并发验收（2026-12-17）

f95a1c8 的 Run 49996503297 后端 Job 154112351562 成功，前端布局失败。派发写入再次检查预留截止时间，过期回滚绑定；并发取消与派发由订单锁互斥。无新增 HTTP 路径，真实支付保持关闭。系统过期释放的公共事务保护需 A 线处理。

## 2026-12-17 Cursor 前端联调（发票/会员/支付观测/配送快照/收藏写入/取消）

- 同步至 `f95a1c8`；最新 consumer-api [Job 154112351562](https://github.com/2111854296/value-ecommerce/actions/runs/49996503297/job/154112351562) 成功（整体 Run 因 consumer-app 布局失败）。
- 前端已接：`GET /invoices`、`GET /membership`、`GET /payment-observations`、`GET /orders/{id}/delivery-snapshot`、`POST /favorites/{product_id}`、`POST /orders/{id}/cancel`；并预留 `orders.quote`/`orders.createDraft`、`cart.putItem`、`catalog.*`（默认开关关闭，不伪造成交/到账）。
- 我的页新增会员/发票/支付观测入口；订单详情展示区域快照（无姓名电话街道）；商品详情可点收藏；演示站 API 不可用时回落预览数据。首页区块间距与资产数字样式小优化。生产 API/支付未确认。
- 二次检查：发票/会员/支付/售后/入驻/安全/物流/消息等页统一中文状态与本地时间展示（`display-labels.js`）；去掉返回按钮白底方块；贡献值兼容 `balance`/`balance_units`；不伪造到账/开票/开店授权。本地 `consumer-api` 单测 21 通过，`build:h5` 通过。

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
- C09-1 后端 `4e0a27b2` consumer-api [Job 149853736913](https://github.com/2111854296/value-ecommerce/actions/runs/48747206245/job/149853736913) 成功；前端已接贡献值 `account`/`entries`（规则 503 友好空态），本地无后端仍可用 overview fixture 浏览。
- C20-1 后端 `d605c0c9` consumer-api [Job 149911064458](https://github.com/2111854296/value-ecommerce/actions/runs/48764039146/job/149911064458) 成功；前端入驻进度优先 `GET /merchant-onboarding/me`，失败回退预览 fixture。
- 首页扫码→扫码支付；我的菜单/订单分态/贡献值/代金券/商家入驻等入口可进页查看；生产 API 未确认。
- 线上静态站（PHP API 未部署）客户演示：客户端在 404/网络失败时同步回落演示数据；动态 import 分片在公网加载失败，已改为静态打入主包后再发 Homepage Deploy。演示数据非正式业务，不承诺发送/到账/开店。

## 2026-12-11 C04-2 物流及售后商品明细（前端对接）
- 后端 Commit `87f21a0` [Run 48761552636 / Job 149902502199](https://github.com/2111854296/value-ecommerce/actions/runs/48761552636/job/149902502199) 322项计数HTTP通过。
- Cursor 前端已对接：物流详情 `GET .../logistics/{shipment_id}/items`；售后进度 `GET .../after-sales/{refund_id}/items`；快照字符串；不重算金额；不宣称签收/退款到账。生产未确认。

## 2026-12-11 C20-1 本人商家入驻申请进度候选（正式 C-08）
- C04-2 实际受测 87f21a0d [Run 48761552636 / Job 149902502199](https://github.com/2111854296/value-ecommerce/actions/runs/48761552636/job/149902502199) 后端322项计数HTTP、OpenAPI及原有数据库不变量通过，已提供Cursor交付；前端独立Job失败。
- 本批 GET /merchant-onboarding/me 使用016既有申请表，严格本人且已提交、非draft，返回申请ID、主体名称、类型、原始审核状态及提交/审核时间，真实分页、日期及排序，排除联系方式、审核内部理由、审核者、附件。不提交申请、不授予商家角色、不将审核状态当作正式开店授权。新增16项计数HTTP断言及OpenAPI，CI待验。
- 下一批核查本人发票已开具记录、已核验支付记录及其状态边界；其余A依赖保持关闭。未修改A、B、前端及生产。


## 2026-12-11 C04-2 物流及售后商品明细候选
- C03-2 实际受测 2ce5b467 [Run 48752445494 / Job 149871319059](https://github.com/2111854296/value-ecommerce/actions/runs/48752445494/job/149871319059) 后端304项计数HTTP、OpenAPI及原有数据库不变量通过，已交付Cursor；前端独立Job失败。
- 本批新增 GET /orders/{id}/logistics/{shipment_id}/items、GET /orders/{id}/after-sales/{refund_id}/items，按017原始物流/退款子项及003订单商品快照读取，严格本人订单、商家、已发货/已提交父记录，真实分页、日期及稳定排序；不暴露草稿，不重算金额，不宣称退款到账。新增18项计数HTTP断言及OpenAPI，CI待验。
- 下一批独立可核查016已提交本人商家入驻申请状态查询、017本人开票记录（正式状态边界待核查），以及已核验支付记录（支付渠道/核验规则待A）。商城公开契约issue #1、代金券正式实例、客服正式状态仍阻塞；不因阻塞停止其他独立接口。未修改A、B、前端及生产。

## 2026-12-11 C03-2 订单状态历史（前端对接）
- 后端 Commit `2ce5b46` [Run 48752445494 / Job 149871319059](https://github.com/2111854296/value-ecommerce/actions/runs/48752445494/job/149871319059) 304项计数HTTP通过。
- Cursor 前端已对接订单详情「状态历史」：`GET /orders/{id}/status-events`；仅 from_status/to_status/created_at；真实分页；不推断支付/签收/退款。生产 API 未确认。

## 2026-12-11 C03-2 本人订单状态历史候选
- 最新实际受测 dca09cfe [Run 48751146118 / Job 149866926561](https://github.com/2111854296/value-ecommerce/actions/runs/48751146118/job/149866926561) 后端290项计数HTTP、OpenAPI及原有数据库不变量通过；C08-2已交付Cursor；前端独立Job失败。
- 新增 GET /orders/{id}/status-events：使用003现有order_status_events，严格本人订单及商家归属，只投影原始from_status/to_status/created_at，不暴露内部事件键、ID或操作者，不推断支付、收货或退款结果。真实分页、日期、排序，新增HTTP回归及OpenAPI，CI待验。未改A、B、前端及生产。
- 后续核查客服正式可读范围及A公开商城、代金券等契约；业务未确认项保持关闭，不重复优化已验收分页。


## 2026-12-11 C08-2 账户安全事件（前端对接）
- 后端 Commit `165a1cc` [Run 48749069103 / Job 149859970943](https://github.com/2111854296/value-ecommerce/actions/runs/48749069103/job/149859970943) 290项计数HTTP通过。
- Cursor 前端已对接 B15-05「安全记录」：`GET /account/security-events`；仅 event_kind/outcome/channel/created_at；total 十进制字符串；不暴露 event_key/actor/reason；不宣称完整登录审计。生产 017/API 未确认。

## 2026-12-11 C08-2 本人账户安全事件候选
- C09-1 最新实际受测 fd4df25c [Run 48747450378 / Job 149854561872](https://github.com/2111854296/value-ecommerce/actions/runs/48747450378/job/149854561872) 后端275项计数HTTP、OpenAPI及原有数据库不变量通过，已交付Cursor；前端独立Job失败。
- 本批 GET /account/security-events 使用017现有表，严格本人范围，仅事件种类、结果、渠道、时间，真实分页、日期、排序及事务内读取。不暴露内部事件键、原因码及操作者，不将现有事件表称为完整登录审计，不生成虚构记录。新增HTTP回归及OpenAPI，CI待验；未改A、B、前端或生产。
- C10券实例和使用记录待A，C11/12/13公开商品/店铺及可售规则待A issue #1；下一批优先核实可交付业务契约与剩余独立接口，不重复优化已交付接口。


## 2026-12-11 C09-1 本人贡献值账户及账本候选（正式任务 C-06）
- 最新实际受测 dec4c243 [Run 48746655964 / Job 149851875945](https://github.com/2111854296/value-ecommerce/actions/runs/48746655964/job/149851875945) 后端254项计数HTTP、OpenAPI及原有库内不变量通过；前端独立Job失败。C07-2 adc8a61b 已验并交付Cursor。
- 按 FUNCTION_API_MATRIX C-06 及007技术账本契约实现 GET /contribution/account、GET /contribution/entries；仅认证本人且merchant_id为空的账户，缺账户404不虚构余额，所有单位/修订/总数保持十进制字符串；真实分页、日期、排序及事务内一致读取，不暴露内部账户、操作者或事件键。GET /contribution/rules 默认503，未确认公式、单位换算、发放、兑换一律不开放。隔离合成测试及OpenAPI已提交，CI待验。
- C10代金券仍缺正式券实例与使用明细，不将008草稿意向当到账；后续核实A正式契约及其它独立模块。未修改A、B、前端或生产。

## 2026-12-11 C07-2 批量已读（前端对接）
- 后端 Commit `adc8a61` [Run 48742492730 / Job 149837890585](https://github.com/2111854296/value-ecommerce/actions/runs/48742492730/job/149837890585) 254项计数HTTP通过。
- Cursor 前端已对接：B11-01 `PATCH /messages/read-all`；B11-04 进页 `PATCH /chat/sessions/{id}/read-all`；`updated` 十进制字符串；成功后刷新未读/列表；不重复改 C07-1 七接口；发送仍 503。生产 029/API 未确认。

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
- 后端 Commit `cbdc889d`（及后续 bulk-read `6a3cb1c`/`adc8a61`）[Run 48733388773 / Job 149807848630](https://github.com/2111854296/value-ecommerce/actions/runs/48733388773/job/149807848630) 240项计数HTTP通过。
- Cursor 前端已对接 B11-01～04：`/messages*`、`/chat/sessions*`；去掉 Vite 模拟；计数字符串、纯文本正文、发送保持 503 不可用；不编造头像/昵称/摘要。生产 029/API 未确认。

## 2026-12-11 C04 订单详情商品明细分页（前端对接）
- 后端 Commit `0fcd78c9` [Run 48710026274 / Job 149730684930](https://github.com/2111854296/value-ecommerce/actions/runs/48710026274/job/149730684930) 211项计数HTTP通过。
- Cursor 前端已对接：`orders.detail(id,{page,page_size})`、明细加载更多、金额只用 `total_amount` 字符串；去掉订单详情 Vite fixture。生产 PHP API 未确认。

## 2026-12-11 C04 订单详情商品明细分页候选（后端）
- 上批地址分页 fd8daa7e [Run 48708254550 / Job 149724774006](https://github.com/2111854296/value-ecommerce/actions/runs/48708254550/job/149724774006) 后端204项计数HTTP通过。
- GET /orders/{id} 新增page/page_size（默认100），items_page/items_page_size/items_total/items_truncated。后端 CI 已过；前端对接见上节。未改迁移、生产。


## 2026-12-11 C03 地址分页（前端对接）
- 后端 Commit `fd8daa7e` [Run 48708254550 / Job 149724774006](https://github.com/2111854296/value-ecommerce/actions/runs/48708254550/job/149724774006) 204项计数HTTP通过：GET /addresses 真实分页。
- Cursor 前端已对接 B9-01/B9-02/B3-01 选择态：`addresses.list({page,page_size})`、下拉刷新/上拉加载、空态、增删改/设默认后刷新 total；编辑页按服务端 total 判断首条默认并跨页定位记录。生产 PHP API 未确认。

## 2026-12-11 C03 地址分页完善（独立交付候选）
- 本批 GET /addresses 真实COUNT/LIMIT/OFFSET，默认100兼容原列表，page 1..1000000、page_size 1..100，保留items/truncated及新增page/page_size/total；本人未归档记录，稳定ID倒序，事务内计数和列表。后端 CI 已过；前端对接见上节。未改迁移、生产。


## 2026-12-11 C08-1 本人账户会话只读（前端对接）
- 后端 Commit `e2110a0e` [Run 48703117541 / Job 149707404182](https://github.com/2111854296/value-ecommerce/actions/runs/48703117541/job/149707404182) 195项计数HTTP通过：GET /account/sessions。
- Cursor 前端已对接 B15-05：`consumerApi.accountSecurity.sessions`、Vite `next→proxy`、安全中心页「登录会话」分区（active/expired/revoked 文案、服务端分页、空/加载/401/422/503/网络）；不编造设备/IP/地理、不模拟强制退出。
- 生产 PHP API 发布未确认；仅隔离联调，不得宣称生产成功。C07 消息模型仍阻塞。会员等级正式状态规则仍待确认。

## 2026-12-11 C08-1 本人账户会话只读候选（后端）
- C06-1 c6248f3 [Run 48700913602 / Job 149699987858](https://github.com/2111854296/value-ecommerce/actions/runs/48700913602/job/149699987858) 及 f6e09c3 [Run 48702483963 / Job 149705284633](https://github.com/2111854296/value-ecommerce/actions/runs/48702483963/job/149705284633) 后端185项计数HTTP通过，OpenAPI及存储不变量通过。
- C07阻塞：019通知投递、偏好、客服均草稿态；无正式收件箱/会话成员/已读契约，不将草稿冒充消息。待A确认并补正式模型。
- 本批 GET /account/sessions：本人consumer会话历史，真实COUNT分页，仅created_at/expires_at/revoked_at/state；不返回token/hash/内部用户ID，不宣称设备或登录审计。状态根据真实到期和撤销推导。后端 CI 已过；前端对接见上节。生产未发布。


## 2026-12-11 C06-1 评价/售后详情只读候选
- 后端 Commit `c6248f3a` [Run 48700913602 / Job 149699987858](https://github.com/2111854296/value-ecommerce/actions/runs/48700913602/job/149699987858) 185项计数HTTP通过：GET /orders/{id}/reviews、GET /orders/{id}/after-sales/{refund_id}。
- Cursor 前端已对接订单详情「我的评价」、B9-09 售后详情+既有 events 时间轴；申请金额保持字符串且不解释为到账；pending 不视为审核通过。生产017与PHP API发布未确认。
- 公开评价、发表/上传评价、申请/撤销售后及资金执行仍需A确认业务规则；不伪造成功。


## 2026-12-11 交付批次 C05-1（不覆盖正式任务编号）
- 上批 d498e819 [Run 48694879790](https://github.com/2111854296/value-ecommerce/actions/runs/48694879790/job/149679344946) 后端成功，145项计数HTTP通过。
- 本批候选 GET/PATCH /profile（仅本人基础资料与昵称）、GET /favorites（本人真实分页、日期、排序，仅收藏引用，禁止未发布商品详情）、DELETE /favorites/{merchant_id}/{product_id}（本人、幂等）。016/017既有表；隔离测试最小新增 DELETE 授权仅 product_favorites。后端 Commit `53c4fc26` [Run 48696963593 / Job 149686526265](https://github.com/2111854296/value-ecommerce/actions/runs/48696963593/job/149686526265) 167项计数HTTP通过。
- Cursor 前端已对接：`consumerApi.profile` / `favorites` DELETE 路径、我的/个人资料/B10-01 收藏页；去掉 Vite 收藏模拟；客户端单测覆盖。生产 016/017 与 PHP API 发布未确认，不得宣称生产联调成功。
- 阻塞：新增收藏及商品展示待A公开契约#1；店铺收藏、浏览记录缺已确认模型；头像、手机邮箱修改需要资源/验证规则。


## 2026-12-11 B9 物流/售后读接口前端联调
- 后端目标 Commit：`d498e81965aa2c54ed27ae4854da7d2deb2d2690`。CI Run [48694879790](https://github.com/2111854296/value-ecommerce/actions/runs/48694879790)：**consumer-api Job 149679344946 成功**；consumer-app Job 因 H5 字体布局失败导致整体 Run failure（与本批四接口无关）。
- 契约四读接口已在 OpenAPI / `ConsumerOrderHistoryController` / `consumer.php`：发货列表、轨迹事件、售后记录、售后事件。金额与 ID 以字符串投影。
- APP 已去掉 Vite 模拟数据并经本地隔离库真实 HTTP 联调；证据见 consumer-app STATUS 与 `.visual-evidence/*/b9-*-real.png`。
- **生产库 017 与 PHP API 发布未确认**；不得假定公网 `/api/app/v1` 已可用。本批仅静态 H5 首页部署，不发布 PHP API。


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


## 2026-12-06 消费者 APP 联调状态

### 2026-12-07 A 线目录进展复核

- A 线当前 HEAD `ded4ba53ae1dfa11b2f89a9f2c65008345af962b`；[Foundation CI Run 47737722053](https://github.com/2111854296/value-ecommerce/actions/runs/47737722053) 与 [Admin Preview Acceptance Run 47737722074](https://github.com/2111854296/value-ecommerce/actions/runs/47737722074) 均成功。A 新增了平台管理员商品目录列表/详情/已关联图片读取能力，例如 `/api/v1/admin/products/v2/expanded`，但合同明确为 platform-admin only；源码也明确 SKU 价不是已核定销售价、库存行汇总不代表可售。它不能直接作为 APP 公共 API。
- 商品公开任务 [#1](https://github.com/2111854296/value-ecommerce/issues/1) 仍为 OPEN 且无回复。C 生产 `/api/app/v1/products` 仍为 404，C 不会向消费者透传 admin token 或管理员字段。继续等 A 明确消费者可售谓词与公开投影后，再在 C 接入。

- 2026-12-06 最新修正提交 `b690dff7dfc914fa63818bf26747d904c5fa5a9b` 的 [Consumer API CI Run 47643845461](https://github.com/2111854296/value-ecommerce/actions/runs/47643845461) 成功：APP Job 146064125178 完成 9 项 Node 测试、H5 构建和发布包检查；API Job 146064124971 完成 PHP lint、OpenAPI 3、ThinkPHP 8.1.4 与 MySQL 5.7.44 测试。真实 HTTP 合计 76 次（C-01A 5、认证默认关闭 6、启用态 65），覆盖 C 身份、本人订单列表/快照详情、跨消费者订单 404、未登录 401、查询参数拒绝、既有地址/会话/限流与 A 路由边界。测试使用隔离数据库和合成账号，不是生产账号或生产服务验收。
- H5 在缺少 `uni.request` 时回退使用同源 `fetch`；登录后通过 `/auth/me` 显示消费者身份，“我的订单”由登录态控制；新增只读 GET `/orders` 与 `/orders/{uuid}`，后端按当前会话 `user_id` 限定订单并返回快照。首页品牌头部使用红色渐变并在滚动时 sticky 固定，公共首页发布验证器新增滚动位置/背景检查。
- 静态首页已随 C 提交 `67f5d635e39f7f32c7df6adef863461b231419db` 发布到 `https://b.aikissgo.com/` 根路径；[部署 Run 47644133744](https://github.com/2111854296/value-ecommerce/actions/runs/47644133744) 的 build Job 146065062342、deploy Job 146065206209、公网 Chromium Job 146065312839 均成功。公网验收含手机/桌面布局、登录 UI、图标资源与滚动头部检查。生产 `/api/app/v1/health`、`/auth/me`、`/products`、`/orders` 仍返回 Nginx 404；生产登录/注册没有跑通，API 默认认证仍关闭。注册提交仍受未发布的协议/隐私文本阻断。只读订单接口虽已隔离 CI 通过，但没有部署 PHP API。
- C 代码仅添加订单读取 API，没有消费者公开商品路由。A 线 HEAD `5cc6681d418f416a6f7ba57f06c2ec3c89a07f4a`（Admin 用户预览路由 allowlist 同步），B 线 HEAD `8a4bb80c781f27b3dee273e4c2584a3489424223`；从之前商品规则核查点到该 A HEAD，没有触及正式消费者目录来源/公开谓词/媒体投影的变更，C-02 仍等待 A 正式规则。
- 2026-12-06 再查 A 线，HEAD 已前进至 `240fe4f4263b83883fb82d8c6f995870b05ef2b7`，新增的是后台用户业务记录和资产读取，没有消费者公开目录/可售谓词/媒体投影。用户明确同意由 A 线开放正式消费者商品；已在仓库创建请求 [A 线商品目录任务 #1](https://github.com/2111854296/value-ecommerce/issues/1)，请 A 明确可售条件、公开字段、价格/库存和图片来源并用真实 CI 验证。C 线待 A 契约/服务完成后再接，不暴露草稿或未审核商品。

- 用户明确授权在 C 分支把登录和商品信息接入 APP。引入 B 固定提交 `8a4bb80c781f27b3dee273e4c2584a3489424223` 中已提交的 uni-app 页面基线；未复制 B 工作区未提交文件，未修改 B。
- 登录页调用 `POST /api/app/v1/auth/login`，随后调用 `/auth/me` 校验身份；“我的”页刷新消费者会话并调用 logout。前端客户端匹配 C 的 `data` 成功 envelope、`code/message` 错误 envelope 和 64 位小写十六进制 token。
- 注册 API 客户端调用 `/auth/register`；页面在服务协议及隐私政策版本发布前禁用提交。服务端认证仍由 `CONSUMER_AUTH_ENABLED` 显式启用，缺省关闭。
- 首页、商城、分类、搜索和详情已接入消费者商品目录客户端；但 C-02 的 `/products` 后端路由未实现。用户明确选择等待 A 线确认可售谓词与公开字段投影。页面显示服务不可用/待规则状态，不展示本地示例商品、图片或价格；购物车不显示虚构商品或金额。
- 新增 APP API client Node 测试和 H5 构建 CI job。本地使用 `/tmp` npm cache 安装依赖后，6 项 API client 测试通过，H5 构建成功。提交 `b33a321bb3e6fca58c7161d44cbaba4de941033c` 的 [GitHub CI Run 47636924594](https://github.com/2111854296/value-ecommerce/actions/runs/47636924594) 通过：APP Job 146042160602 完成 npm ci、6 项 Node 测试及 H5 构建；API Job 146042160845 完成既有 PHP/OpenAPI、MySQL 5.7、真实 HTTP/鉴权/地址隔离回归。没有对真实服务器登录或视觉适配做验收。
- 真正联调登录仍要求服务端已部署当前 C API、数据库可用、`CONSUMER_AUTH_ENABLED=1` 并具备有效消费者凭据；本次不启用生产或部署。
- A 线已同步至 HEAD `3460c8c1e4a2405618204f912e0cc33c533dd7f0`，Run 47635736470 成功；该变更仅修正商家草稿 UI 浏览器验证，未增加消费者目录规则/API，因此 C-02 仍阻塞。B 线 HEAD 仍为 `8a4bb80c781f27b3dee273e4c2584a3489424223`。本轮只提交 C。
- 用户随后明确将发布目标从 `/H5` 改为网站根首页，并授权服务器发布。C 专用手动工作流在 GitHub-hosted Ubuntu 构建并打包，服务器 Runner 仅接收本次 Artifact，将资源写入独立 revision 目录并原子替换 root `index.html`，原首页备份在 webroot 外；未改 Nginx/API/后台路由，未部署 PHP API。预检 Run 47637664438 成功。Origin 8080 Forwarding Check Run 47637716732 在改动前因自托管 Runner 下载只读检查脚本时 raw.githubusercontent.com 超时，未写入；后续 C 工作流以 Artifact 传输绕开该问题。
- 首页发布已完成：C 发布定义提交 `ff381817c9683878c4c5d3b8a0f871f032d03ecd`，CI Run 47639705358 成功；第一次发布 Run 47639796304 已自动回滚（公网检查断言文案错误），第二次 Run 47640099638 已自动回滚（验证器误用 `img.home-icon` 选择器）。修正后，C 提交 `37e57acdcfe61f8bd2f36592ae8ab57096dc5fc9` 的 CI [Run 47640366848](https://github.com/2111854296/value-ecommerce/actions/runs/47640366848) 成功；[部署 Run 47640446605](https://github.com/2111854296/value-ecommerce/actions/runs/47640446605) 中 build Job 146053384659、deploy Job 146053507223、public-verification Job 146053600805 均成功，rollback 因验收成功而跳过。公网检查通过手机 390×844、桌面 1440×900：首页渲染、可见 UniApp 图标组件及 SVG/JS/CSS 资源、登录页交互、无横向溢出和浏览器错误；并验证现有 `/admin/` 为 200、`/api/v1/health` 为 200、匿名后台 API 为 401。访问 `https://b.aikissgo.com/`。此发布仅为静态消费者前端，C PHP API 未发布，注册/登录仍依赖未启用的认证服务；商品目录后端未实现，首页显示待接入状态。

日期 2026-12-06。C 地址实现 SHA b160ed2fce0efc0027f321e5580fa271d84e2efb / Run 47633131992 成功；上游同步文档 SHA eb6dc64f9a52dac461c12ce57118c79090cd42c7 的 Run 47633932358 因 HTTP 测试对并发默认地址结果作了不确定假设而失败，未发现服务故障。测试修正 SHA 52d7043ec9975dabe5e7a1bc310c26720af617f5 的 [Run 47634063139 / Job 146032973778](https://github.com/2111854296/value-ecommerce/actions/runs/47634063139/job/146032973778) 完整通过；最终 HTTP 67 次及 MySQL 地址归档/隔离验证通过。最终 C HEAD d167b4df3663d497abdacb9d600ff9ce4e02d651 的 [Run 47634337965 / Job 146033866244](https://github.com/2111854296/value-ecommerce/actions/runs/47634337965/job/146033866244) 也成功。C 父基线 A 737ede27fed9fd70b77e67e37c73ef0f66aca66a。A 当前 HEAD 0e6eaabdb909d9652b9a4452f2f6b1d3b868514b；Foundation Run 47633972590 未通过：backend-api Job 146032684367 成功，browser-integration-v2 Job 146032684602 因 Playwright `Network.getResponseBody` inspector cache eviction 失败。该提交仅商家图片工作台 UI；前一提交 e82f7f3d 的私有图片后端通过 CI，不涉及 C 消费者路由。B 当前 HEAD 8a4bb80c781f27b3dee273e4c2584a3489424223。仅在 C 分支开发，未改 A/B。

## 已完成：C-01A

- ThinkPHP 自动加载 services/backend/src/route/ 中独立路由；新增 consumer.php、消费者健康控制器，不改 A 的公共 app.php 路由。
- GET /api/app/v1/health 返回 {"data":{"status":"ok","service":"consumer-api"}} 与 Cache-Control: no-store；拒绝任何查询参数，返回 422 VALIDATION_ERROR。健康响应不查询数据库或泄露配置。
- 未知 APP 路径由 A 的 miss 规则以 404 NOT_FOUND 关闭。C-01A 期间注册/登录尚无路由，曾由 miss 返回 404；C-01B 已增加认证路由，当前默认关闭时返回 503 CAPABILITY_DISABLED。A 原 /api/v1/health 响应经 HTTP 回归保持不变。
- 新增 services/backend/contracts/consumer-app.openapi.json 与 C 专属 .github/workflows/consumer-api.yml。真实 CI 使用 PHP 8.3、ThinkPHP 8.1.4、独立 MySQL 5.7.44 服务并启动 HTTP 服务器验证响应和路由边界。
- 提交 8a3e840918857ead7bfb5fceac2f0a77a26c1448；[Run 47629027439](https://github.com/2111854296/value-ecommerce/actions/runs/47629027439)，Job 146017029543 成功。前置实现提交 5c225aa4a96e0a943a589608196f224b92b3a7f2 的 Run 47628844022 亦成功。CI 断言：C 健康成功及缓存头、未知 query 422、A 健康不变、未知及未启用认证路径 404；PHP lint、Composer 平台检查、OpenAPI JSON、MySQL 版本检查通过。

## 已完成：C-01B

- 用户确认消费者账号密码自助注册。C 增加 POST /api/app/v1/auth/register 与 /login、POST /logout、GET /me。注册只写 A 现有 users/auth_credentials 表，不创建 role；登录签发 8 小时随机 Bearer token，auth_sessions 只保存 SHA-256 哈希与 portal=consumer。每次身份请求从 session 推导用户，不接收 user_id；管理员、商家、服务商 token 在 C 均拒绝，C token 在 A 返回 403。
- 账号密码策略：login 去除首尾空白、最多 100 字符；注册密码 8–72 字节；只接受严格 JSON 字段。认证由 CONSUMER_AUTH_ENABLED=1 显式启用，缺省关闭并返回 503。注册限 5 次/IP/小时，登录限 10 次/IP/5 分钟，并沿用 A 凭证 failed_attempts/locked_until 锁定。当前 IP 限流为单主机文件锁，生产多实例还需共享边缘限流；本次不部署、不启用生产配置。
- 不新增或修改任何 SQL。C CI 在专用 consumer_api_ci 库实际执行 A 的 001–003 迁移，使用受限 CI DB 用户，以合成账号做 HTTP/数据库验收。
- 代码提交 b6a8be794cda62eec581c751207c0318fdf4bc28；计数测试提交 c380a32d9450d2ff71a3c79099efc6564ad88d44；[Run 47631119444](https://github.com/2111854296/value-ecommerce/actions/runs/47631119444)，Job 146023655608 成功。OpenAPI 3 validator、PHP lint、平台检查通过。真实 HTTP 断言：C-01A 5 次；默认关闭 3 次；启用后的 C-01B 38 次；数据库额外确认凭证与 token 哈希、注销撤销、无角色分配。场景包括双消费者、并行会话、跨 portal token、禁用/过期/撤销、错误字段、账号锁定与 IP 限流。

## 上游与未完成项

A 当前 HEAD 经 GitHub ref 实时查询为 0e6eaabdb909d9652b9a4452f2f6b1d3b868514b；Foundation Run 47633972590 未通过。backend-api Job 146032684367 成功，browser-integration-v2 Job 146032684602 失败于 Playwright 的 `Network.getResponseBody` inspector cache eviction，未见 C 相关后端失败。该提交是商家图片工作台 UI；此前 e82f7f3d 的商家独立图片候选后端在 Run 47633352419 通过（backend-api-v2 46 项图片租户/文件检查，browser-integration-v2 143 Chromium 与 68 服务商隔离检查）。图片能力仍是商家草稿内部候选，不构成消费者公开目录/图片授权，也未改变 C 独立 consumer.php 路由；C-02 继续阻塞。C 不同步商家路由或使用此候选服务，待 A 正式批准公开商品与媒体投影后再评估。B 当前 HEAD 为固定点 8a4bb80c781f27b3dee273e4c2584a3489424223，C 不导入 B 预览代码。数据库继承 A 迁移，不新增正式迁移；地址 CI 在临时库执行 001–015 和候选 016。

C-02 当前阻塞：迁移 002 的 products.status 默认 0，没有正式可售定义；V2 的 published_at/review_status 与商品发布执行仍是候选，不是正式消费者目录源；A 未提供已验证的公开目录服务。需 A 明确正式可售状态谓词、公开字段投影和图片/库存来源；不读取草稿/预览或未审核目录。轮播和推荐规则也待确认。

## C-03 地址子项

- C-03 地址 API 提交 b160ed2fce0efc0027f321e5580fa271d84e2efb；[Run 47633131992 / Job 146030029538](https://github.com/2111854296/value-ecommerce/actions/runs/47633131992/job/146030029538) 成功。真实 HTTP 断言共 67 次：健康 5、认证默认关闭 4、认证/地址启用 58；隔离 MySQL 执行 001–015 + 候选 016。OpenAPI、ThinkPHP/PHP 检查、双用户资源隔离、地址 CRUD、并发默认切换、软归档及数据库约束验证通过。
- 路由：GET/POST `/api/app/v1/addresses`，PATCH/DELETE `/api/app/v1/addresses/{id}`，POST `/api/app/v1/addresses/{id}/default`。会话确定所有者；删除将 `archived_at` 写入并清理默认指针，不做无政策授权的物理删除。候选 016 仅用于一次性 CI，不代表生产已升级。
- C-03 整项仍未完成：个人资料、设置、收藏、购物车仍待开发；收藏/购物车还依赖 C-02 正式目录来源。协议/隐私同意版本与存证、地址 PII 保留/物理删除政策未确认，所以账号/地址仍默认关闭，不启用生产配置。

订单、支付、奖励 API 均未实现。静态首页已发布并通过公网浏览器验收；未做真机验收，也未部署 PHP API、启用认证或确认正式商品目录规则。
