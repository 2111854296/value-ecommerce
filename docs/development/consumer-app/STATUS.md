# 消费者 APP — STATUS

## 2026-12-19 视频页真实已发布数据

真实 API 下列表/详情读取已发布审核视频；展示 `duration_ms`；不发送未交付 `channel`。正式发布且已绑定资产时仍无 `signed_url`，详情保持「播放源待接入」。草稿/待审核深链失败。布局未改版。功能提交 `8d8c129` / [Run 50463612490](https://github.com/2111854296/value-ecommerce/actions/runs/50463612490) success。人工视觉/真机待验。CI 布局通过不等于视觉验收。

## 2026-12-19 真实 API 页面收尾（`70609bf` / Run 50453702504 success）

隔离 H5 `CONSUMER_API_ORIGIN` 对本地 C API：登录、首页/商城/搜索真实价、详情加购、购物车结算、地址、确认订单草稿（应付 `¥ —`，不可支付）、订单列表/详情、发票、任务 hash、本地生活、视频不可播、工单、设置通知、安全会话、浏览/收藏、支付观测只读。food 503；FAQ/反馈/礼包记录/激励记录 404；支付 503。礼包/激励真实 API 下改为未交付空态。收藏页展示目录 `min_price`。人工视觉与真机待验。未部署生产。首页宫格与确认原图十大入口尚未对照验收，本轮不改版。

## 2026-12-14 当前交付基准（仅文档调整）
以 [V1.1交付路线](../RELEASE_ROADMAP_V1.1.md) 为准。优先小程序商城真实交易API：实时检查CI，核对A-CATALOG-01B/02与03A实际受测契约，优先真实目录及购物车、结算下单、支付回调和履约退款；复用已有个人地址、订单、物流、售后等接口，缺失能力保持安全关闭。权益依正式规则与合规门禁；外部生态及非必要IM后置。Cursor负责消费者前端及授权发布。 历史记录保留；旧“APP最后开发”顺序不再适用。未改变实现或测试状态。

## 2026-12-11 客户演示预览数据（含线上）

- 本地 Vite：未设 `CONSUMER_API_ORIGIN` 时中间件返回 preview 样例。
- **线上静态站**：`client.js` 在接口 404/网络/非 JSON 时回落 `demo-client-fallback` 虚拟数据；启动写入演示会话。真实 API 可用后优先真实响应。
- 一律 `preview` 标注；不伪造成功写操作/到账。生产 PHP API 仍未确认部署。

## 2026-12-11 C09/C20 + 客户浏览联通

分支 `dev/c-app-api`。

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /contribution/account` + `entries` | 贡献值 / 明细 | C09-1；缺账户空态；规则 503 友好说明 |
| `GET /merchant-onboarding/me` | 入驻进度 | C20-1；原始 `review_status`；失败回退预览 |

导航：首页扫码→扫码支付；我的订单分态、贡献值/券/收藏/地址/交易/商家入驻等入口可进页。生产未确认。

## 2026-12-11 C04-2 物流/售后商品明细

分支 `dev/c-app-api`。对接后端 Commit `87f21a0dd1d4dac98576cdbd44b28913325bfe7f`（CI Job 149902502199，322 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /orders/{id}/logistics/{shipment_id}/items` | 物流详情「发货商品」 | 快照 `quantity` 字符串；不重算金额 |
| `GET /orders/{id}/after-sales/{refund_id}/items` | 售后进度「申请商品」 | `requested_quantity`/`requested_amount` 字符串；≠到账 |

生产未确认。证据：`.visual-evidence/c04-2-line-items/`。

### 页面验收（UI Skill 1.1.0）
| ID | 结果 | 说明 |
|---|---|---|
| UI-01 | PASS | 保留物流/售后既有卡片，仅增明细区 |
| UI-02 | PASS | 复用 `lg-*` / `asp-*` |
| UI-03 | N/A | 无新增媒资 |
| UI-04 | PASS | 分页触控保留 |
| UI-05 | NOT TESTED | 系统大字未本批测 |
| UI-06 | PASS | 二级页无 TabBar |
| UI-07 | PASS | 空/加载/错误态 |
| UI-08 | PASS | 不宣称签收/退款到账 |
| UI-09 | PARTIAL | 本地单测含 C04-2；CI 待本提交 |
| UI-10 | PENDING | 截图见 `.visual-evidence/c04-2-line-items/`；人工对照待完成 |
| UI-11 | NOT TESTED | 真机未测 |

## 2026-12-11 C03-2 订单状态历史（订单详情）

分支 `dev/c-app-api`。对接后端 Commit `2ce5b4676bc2d7ff5315f2a1e23a82e923b08fcb`（CI Job 149871319059，304 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /orders/{id}/status-events` | 订单详情「状态历史」 | 真实分页；仅 `from_status`/`to_status`/`created_at`；默认 `sort=newest`；不推断支付/签收/退款 |

不重复改订单列表/详情查询。生产未确认。证据：`.visual-evidence/c03-2-order-status-events/`。

### 页面验收（UI Skill 1.1.0）
| ID | 结果 | 说明 |
|---|---|---|
| UI-01 | PASS | 保留订单详情红头与卡片结构，仅增状态历史区 |
| UI-02 | PASS | 复用 `od-*`；时间轴对齐售后进度样式 |
| UI-03 | N/A | 无新增媒资 |
| UI-04 | PASS | 加载更多触控高度保留 |
| UI-05 | NOT TESTED | 系统大字未本批测 |
| UI-06 | PASS | 二级页无 TabBar |
| UI-07 | PASS | 空/加载/401/404/422/503 |
| UI-08 | PASS | 状态码原文展示；不伪造到账结论 |
| UI-09 | PARTIAL | 本地 `consumer-api` 19 通过含 C03-2；CI 待本提交 |
| UI-10 | PENDING | 截图见 `.visual-evidence/c03-2-order-status-events/`；人工对照待完成 |
| UI-11 | NOT TESTED | 真机未测 |

## 2026-12-11 C08-2 账户安全记录（B15-05）

分支 `dev/c-app-api`。对接后端 Commit `165a1cce03d24f66b24f3865c6e1c4a00b81d2f6`（CI Job 149859970943，290 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /account/security-events` | B15-05「安全记录」 | 真实 `page`/`page_size`/`total`（十进制字符串）；仅 `event_kind`/`outcome`/`channel`/`created_at`；默认 `sort=newest` |

不暴露 event_key/actor/reason；不宣称完整登录审计；不编造设备/地点。生产 017 未确认。证据：`.visual-evidence/c08-2-security-events/`。

### 页面验收（UI Skill 1.1.0）
| ID | 结果 | 说明 |
|---|---|---|
| UI-01 | PASS | 保留 B15-05 卡片与会话区，仅增安全记录分区 |
| UI-02 | PASS | 复用 `sec-*` 样式族 |
| UI-03 | N/A | 无新增媒资 |
| UI-04 | PASS | 分页触控高度保留 |
| UI-05 | NOT TESTED | 系统大字未本批测 |
| UI-06 | PASS | 二级页无 TabBar |
| UI-07 | PASS | 空/加载/401/422/503/404 |
| UI-08 | PASS | 仅契约字段；未知 event_kind 原样展示 |
| UI-09 | PARTIAL | 本地 `consumer-api` 18 通过含 C08-2；CI 待本提交 |
| UI-10 | PENDING | 截图见 `.visual-evidence/c08-2-security-events/`；人工对照待完成 |
| UI-11 | NOT TESTED | 真机未测 |

## 2026-12-11 C07-2 消息批量已读（B11-01 / B11-04）

分支 `dev/c-app-api`。对接后端 Commit `adc8a61beb380c338d2a5c87c1a2991d9427712d`（CI Job 149837890585，254 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `PATCH /messages/read-all` | B11-01 | 导航「全部已读」；`updated` 十进制字符串；成功后刷新未读角标与列表 |
| `PATCH /chat/sessions/{id}/read-all` | B11-04 | 进入会话后批量已读接收消息；不含本人发送；会话列表 onShow 刷新未读 |

不重复改动 C07-1 七接口；发送/建会话仍关闭。生产 029 未确认。证据：`.visual-evidence/c07-2-bulk-read/`。

### 页面验收（UI Skill 1.1.0）
| ID | 结果 | 说明 |
|---|---|---|
| UI-01 | PASS | 保留 B11 布局；未新增控件样式 |
| UI-02 | PASS | 复用既有 `mc/cd-*` |
| UI-03 | N/A | 无新增媒资 |
| UI-04 | PASS | 触控高度保留 |
| UI-05 | NOT TESTED | 系统大字未本批测 |
| UI-06 | PASS | 二级页无 TabBar |
| UI-07 | PASS | 批量已读失败 toast；401/403/404/422/503 |
| UI-08 | PASS | 不编造已读时间；不伪发送成功 |
| UI-09 | PARTIAL | 本地 `consumer-api` 17 通过含 C07-2；CI 待本提交 |
| UI-10 | PENDING | 截图见 `.visual-evidence/c07-2-bulk-read/`；人工对照待完成 |
| UI-11 | NOT TESTED | 真机未测 |

## 2026-12-11 C07-1 消息与私信（B11-01～04）

分支 `dev/c-app-api`。对接后端 Commit `cbdc889d95dcf75375c0212b85347471a0fb4679`（CI Job 149807848630，240 项计数 HTTP；后续含 bulk-read）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /messages` | B11-01 | 分页 + `unread_only`；字段仅契约列表 |
| `GET /messages/{id}` + `PATCH .../read` | B11-02 | 纯文本 `body_text`；打开标记已读 |
| `GET /messages/unread-count` | B11-01 | 角标；十进制字符串 |
| `GET /chat/sessions` | B11-03 | 无对方昵称/摘要编造 |
| `GET /chat/sessions/{id}/messages` | B11-04 | 倒序→正序；`before` 游标 |
| `PATCH .../messages/{id}/read` | B11-04 | 仅标记收到的未读 |
| `POST .../messages` | B11-04 | 保持不可用，不伪造成功 |

去掉旧 `/chat-sessions` 与消息 fixture。生产 029 与 PHP API 未确认。证据：`.visual-evidence/c07-1-messaging/`。

### 页面验收（UI Skill 1.1.0）
| ID | 结果 | 说明 |
|---|---|---|
| UI-01 | PASS | 保留 B11 布局类名与结构 |
| UI-02 | PASS | 复用既有 `mc/nd/cs/cd-*` |
| UI-03 | N/A | 无新增媒资 |
| UI-04 | PASS | 列表/发送区触控高度保留 |
| UI-05 | NOT TESTED | 系统大字未本批测 |
| UI-06 | PASS | 二级页无 TabBar |
| UI-07 | PASS | 空/加载/401/403/404/422/503 |
| UI-08 | PASS | 不编造头像昵称摘要；发送不成功伪装 |
| UI-09 | PARTIAL | 本地 `consumer-api` 16 通过含 C07-1；CI 待本提交 |
| UI-10 | PENDING | 截图见 `.visual-evidence/c07-1-messaging/`（无 API 时 503/能力关闭态，无虚构数据）；人工对照待完成 |
| UI-11 | NOT TESTED | 真机未测 |

## 2026-12-11 C04 订单详情商品明细分页

分支 `dev/c-app-api`。对接后端 Commit `0fcd78c9bd538bbc9b0cbd5096ca4b2345603e3c`（CI Job 149730684930，211 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /orders/{id}?page&page_size` | 订单详情 | `items_*` 分页元数据；加载更多；`total_amount` 字符串原样展示，不按当前页重算 |

去掉订单详情 Vite fixture。401/404/422/503/空页/网络已映射。生产 PHP API 未确认。证据：`.visual-evidence/c04-order-items-pagination/`。

### 页面验收（UI Skill 1.1.0）
| ID | 结果 | 说明 |
|---|---|---|
| UI-01 | PASS | 保留原详情布局，仅增明细加载 |
| UI-02 | PASS | 复用 `od-*` |
| UI-03 | N/A | 无新增媒资 |
| UI-04 | PASS | 加载更多触控高度 ≥48 |
| UI-05 | NOT TESTED | 系统大字未本批测 |
| UI-06 | PASS | 二级页无 TabBar |
| UI-07 | PASS | 空页/加载/错误态 |
| UI-08 | PASS | 金额不重算；无模拟订单 |
| UI-09 | PENDING | 客户端单测；CI 待本提交 |
| UI-10 | PENDING | 截图证据；人工对照待完成 |
| UI-11 | NOT TESTED | 真机未测 |

## 2026-12-11 C03 收货地址列表真实分页（B9-01 / B9-02 / B3-01）

分支 `dev/c-app-api`。对接后端 Commit `fd8daa7eb5379ff5885b056394e157aff03d0d67`（CI Job 149724774006，204 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /addresses?page&page_size` | B9-01 列表 / B3-01 选址 | 真实分页；`total`/`truncated`；下拉刷新、上拉加载、空态 |
| 既有 POST/PATCH/DELETE/default | B9-02 编辑返回列表 | 增删改/设默认后整表刷新；编辑定位跨页查找；首条默认看 `total` |

不在前端截取固定数组模拟分页；不改认证；保留原 UI。Vite `next→proxy`。生产 PHP API 未确认。证据：`.visual-evidence/c03-address-pagination/`。

### 页面验收（UI Skill 1.1.0）
| ID | 结果 | 说明 |
|---|---|---|
| UI-01 | PASS | 保留原卡片/页脚布局，仅增分页状态 |
| UI-02 | PASS | 复用 `ad-*` 变量与间距 |
| UI-03 | N/A | 无新增媒资 |
| UI-04 | PASS | 加载更多触控高度 ≥48 |
| UI-05 | NOT TESTED | 系统大字未本批测 |
| UI-06 | PASS | 二级页无 TabBar；列表可滚动 |
| UI-07 | PASS | 空/加载/401/422/503/网络 |
| UI-08 | PASS | 仅本人地址字段；选择模式不改默认 |
| UI-09 | PENDING | 客户端单测；CI 待本提交 |
| UI-10 | PENDING | 截图证据目录；人工对照待完成 |
| UI-11 | NOT TESTED | 真机未测 |

## 2026-12-11 C08-1 账户会话只读对接（B15-05）

分支 `dev/c-app-api`。对接已验收后端 Commit `e2110a0e177857509126c2bf0794f36771a35243`（CI Job 149707404182，195 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /account/sessions` | B15-05 账户与安全「登录会话」 | 真实 `page`/`page_size`/`total`；仅 `created_at`/`expires_at`/`revoked_at`/`state`；状态文案 active=有效会话、expired=已过期、revoked=已撤销 |

不编造设备型号、登录地点、当前设备标识；不提供/不模拟指定会话强制退出。安全中心密码/手机/注销行仍走既有预览契约。Vite 将本接口 `next→proxy` 至 `CONSUMER_API_ORIGIN`。客户端单测已覆盖。生产 PHP API 未确认，不得宣称公网联调成功。证据：`.visual-evidence/c08-1-account-sessions/`。

### 页面验收（UI Skill 1.1.0）
| ID | 结果 | 说明 |
|---|---|---|
| UI-01 | PASS | 保留 B15-05 原卡片行，仅增会话分区 |
| UI-02 | PASS | 复用 `sec-*` 字号/间距/品牌色 |
| UI-03 | N/A | 无新增媒资 |
| UI-04 | PASS | 分页按钮沿用 `AppPagination` 触控高度 |
| UI-05 | NOT TESTED | 系统大字/深色未本批测 |
| UI-06 | PASS | 二级页无 TabBar；长列表可滚动 |
| UI-07 | PASS | 空/加载/401/422/503/网络映射 |
| UI-08 | PASS | 不虚构设备/强制退出；仅本人会话字段 |
| UI-09 | PARTIAL | 客户端单测 13 通过；API Job 149715074242 成功；APP Job 因既有首页「category and feature fonts differ」失败（与本批无关） |
| UI-10 | PENDING | 截图见 `.visual-evidence/c08-1-account-sessions/`；人工对照待完成 |
| UI-11 | NOT TESTED | 真机未测 |

## 2026-12-11 C06-1 本人订单评价与售后详情对接

分支 `dev/c-app-api`。对接已验收后端 Commit `c6248f3a2994aed99e71f10681407c0cd2d80bdc`（CI Job 149699987858，185 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /orders/{id}/reviews` | 订单详情「我的评价」 | 仅本人未归档评价；评分/匿名/ID 为字符串；pending≠通过；非公开评价 |
| `GET /orders/{id}/after-sales/{refund_id}` | B9-09 售后进度 | 填充申请类型/说明/申请金额等；金额≠到账 |
| `GET .../events`（既有） | B9-09 | 继续作为时间轴 |

发表评价、评价图片、公开评价仍未开放，不伪造成功。Vite 将上述读接口转发至 `CONSUMER_API_ORIGIN`。生产 017/PHP API 未确认，不得宣称公网联调成功。证据：`.visual-evidence/c06-1-reviews-after-sales/`。

## 2026-12-11 C05-1 本人资料与商品收藏引用对接

分支 `dev/c-app-api`。对接已验收后端 Commit `53c4fc26b4a3857fb72fcd06583a3d33869e21e1`（CI Job 149686526265，167 项计数 HTTP）：

| 接口 | 页面 | 说明 |
|---|---|---|
| `GET /profile` | 我的 / 个人资料 | 仅 `public_id`、`nickname`、时间字段；ID 保持字符串 |
| `PATCH /profile` | 个人资料 | 仅昵称；写保护；头像/手机/邮箱明确未开放 |
| `GET /favorites` | B10-01 商品收藏 | 真实分页/下拉刷新/上拉加载；仅收藏引用 |
| `DELETE /favorites/{merchant_id}/{product_id}` | B10-01 | 幂等移除；批量管理按逐条真实 DELETE |

实现：`consumerApi.profile` / `favorites.remove` 路径修正；`MinePage` / `ProfilePage` / `ProductFavoritesPage`；Vite 去掉收藏 fixture，`CONSUMER_API_ORIGIN` 代理 `/profile` 与 `/favorites`。不根据商品 ID 生成名称/图片/售价。生产 016/017 与 PHP API 发布未确认，不得宣称生产联调成功。客户端单测已覆盖 profile/favorites 路径。证据：`.visual-evidence/c05-1-profile-favorites/`（本地隔离或会话态截图；无生产成功声明）。

## 2026-12-11 B16-01～07 首页业务延伸七项批量还原

分支 `dev/c-app-api`。按 `ui资料包/B16-ALL-Cursor-V2` 及七份独立包还原；复用 B5 点餐/本地生活、B6 激励视频/扫码、B7 礼包、B14-05 交易详情（B16-05 仅扫码渠道变体，不新建交易路由）。GLOBAL-UI-02：固定导航、内容独立滚动、详情 `#footer`+安全区、记录页可见 `AppPagination`、二级页无 TabBar。点餐/预约/核销/支付/礼包领取/奖励保持关闭；禁止伪造交易成功、奖励到账、商家评分、领取结果。

| 页 | 路由 | 实现 | 预览接口 | 关键约束 |
|---|---|---|---|---|
| B16-01 | `pages/food-brand/index` | `FoodBrandDetailPage` | `GET /food/brands/:id` | 下单禁用；无价格承诺 |
| B16-02 | `pages/local-merchant/index` | `LocalMerchantDetailPage` | `GET /local-life/merchants/:id` | 无虚构距离/评分；预约禁用 |
| B16-03 | `pages/local-service/index` | `LocalServiceDetailPage` | `GET /local-life/services/:id` | 预约/核销/购买禁用 |
| B16-04 | `pages/reward-records/index` | `RewardWatchRecordsPage` | `GET /reward-videos/records` | 可见分页；观看≠奖励 |
| B16-05 | `pages/transaction-detail`（复用） | `TransactionDetailPage` | 既有 `GET /transactions/:id` + `txn-scan-001` | 扫码渠道徽章；未确认不显示成功；不重发支付 |
| B16-06 | `pages/gift-detail/index` | `GiftDetailPage` | `GET /gifts/:id` | 领取禁用 |
| B16-07 | `pages/gift-records/index` | `GiftRecordsPage` | `GET /gifts/records` | 可见分页；禁模拟领取 |

入口：大牌点餐→品牌详情；本地生活→商家/服务详情；激励视频→观看记录；扫码支付→扫码交易详情；礼包→详情/记录。本地 H5 `b16-all-report.json`：`ok=true`。证据：`apps/consumer-app/.visual-evidence/b16-home/`。未改 C 后端正式路由；未部署；未提交。阻塞：正式点餐/本地生活/激励观看/扫码支付/礼包契约交 C 线。

## 2026-12-11 B15-01～09 账户与安全九项批量还原

分支 `dev/c-app-api`。按 `ui资料包/B15-ALL-Cursor-V2` 及九份独立包还原；复用 B8 注册登录 / 个人资料 / 设置，不重复登录路由。GLOBAL-UI-02：固定导航、内容独立滚动、表单 `#footer` + `adaptKeyboard`/安全区、二级页无 TabBar。写操作（验证码/改密/换绑/注销）`writes_enabled=false`，Vite 层 `rejectSecurityWrite`，禁止伪造成功；协议/隐私 `published=false` 空正文，禁止编造条款。

| 页 | 路由 | 实现 | 预览/真实 | 关键约束 |
|---|---|---|---|---|
| B15-01 | `pages/account/index`（复用） | `AccountPage` | 登录走真实 `auth.login`；注册因协议未发布不可提交 | 底栏提交；忘记密码/协议/隐私入口 |
| B15-02 | `pages/forgot-password/index` | `ForgotPasswordPage` | `GET …/forgot-password`；写拒绝 | 提交禁用 |
| B15-03 | `pages/change-password/index` | `ChangePasswordPage` | `GET …/change-password`；写拒绝 | 提交禁用；不回显密码 |
| B15-04 | `pages/change-phone/index` | `ChangePhonePage` | `GET …/change-phone`；写拒绝 | 仅脱敏手机号；提交禁用 |
| B15-05 | `pages/security/index` | `SecurityCenterPage` | `GET /account/security` | 入口接改密/换绑/注销 |
| B15-06 | `pages/delete-account/index` | `DeleteAccountPage` | `GET …/delete-account`；写拒绝 | 风险说明；提交禁用 |
| B15-07 | `pages/agreement/index` | `LegalDocumentPage` | `GET /legal/agreement` | 未发布不展示正文 |
| B15-08 | `pages/privacy/index` | `LegalDocumentPage` | `GET /legal/privacy` | 未发布不展示正文 |
| B15-09 | `pages/about/index` | `AboutPage` | `GET /about` | 版本 0.1.0；协议/隐私入口 |

入口：设置→账号与安全/隐私/关于；登录→忘记密码/协议/隐私。本地 H5 验收 `b15-all-report.json`：`ok=true`（无 TabBar、写按钮禁用、协议未发明正文、安全中心 3 行、关于版本）。证据：`apps/consumer-app/.visual-evidence/b15-account/`。未改 C 后端正式路由；未部署；未提交。阻塞：正式安全写契约、法务审核正文、关于主体/备案资料交 C 线。

## 2026-12-10 B14-01～06 核心功能补充六页批量还原

分支 `dev/c-app-api`。按 `ui资料包/B14-ALL-Cursor-V2` 及六份独立包还原；先核对现有视频 Tab / 任务 Tab / 激励视频占位 / 商家入驻占位 / 贡献明细，不重复开发已有页。GLOBAL-UI-02：固定导航、内容独立滚动、任务/交易记录可见 `AppPagination`、任务/入驻/交易详情固定底栏、视频 16:9、二级页无 TabBar。

| 页 | 路由 | 实现 | 预览接口 | 关键约束 |
|---|---|---|---|---|
| B14-01 | `pages/video-detail/index` | `VideoDetailPage` | `GET /videos/:id` | 16:9；静音；观看≠奖励 |
| B14-02 | `pages/task-detail/index` | `TaskDetailPage` | `GET /tasks/:id` | 底栏按 action.enabled；不推断奖励 |
| B14-03 | `pages/task-records/index` | `TaskRecordsPage` | `GET /task-records` | 可见分页；提交≠完成 |
| B14-04 | `pages/transaction-records/index` | `TransactionRecordsPage` | `GET /transactions` | 可见分页；支付/退款/到账分开展示 |
| B14-05 | `pages/transaction-detail/index` | `TransactionDetailPage` | `GET /transactions/:id` | 未确认不显示支付成功；复制单号不触发交易 |
| B14-06 | `pages/merchant-progress/index` | `MerchantProgressPage` | `GET /merchant-applications/:id/progress` | 事件仅服务端；身份原文脱敏 |

入口：视频列表→详情；任务中心→详情/完成记录；我的/扫码支付→交易记录；商家入驻→进度。本地 H5 验收 `ok=true`；证据：`apps/consumer-app/.visual-evidence/b14-core/`。未改 C 后端；未部署；未提交。阻塞：正式任务/交易/入驻/视频发布契约交 C 线。

## 2026-12-10 B13-03～06 客服与反馈四页批量还原

分支 `dev/c-app-api`。按 `ui资料包/B13-ALL-Cursor-V2` 及四份独立包（FAQ 详情 / 意见反馈 / 反馈记录 / 反馈详情）还原，复用 B7-03 客服中心与 B13-02 FAQ 列表，不重复开发。GLOBAL-UI-02：固定导航、内容独立滚动、反馈记录可见 `AppPagination`、提交/返回底栏 + `adaptKeyboard`/安全区、二级页无 TabBar；交付包 SVG 图标与 750rpx `--or`。

| 页 | 路由 | 实现 | 预览接口（Vite fixture，`preview=true`） |
|---|---|---|---|
| B13-03 | `pages/faq-detail/index` | `FaqDetailPage` | `GET /faqs/:id` 纯文本段落，禁 HTML |
| B13-04 | `pages/feedback/index` | `FeedbackSubmitPage` | `GET /feedback/meta` + `POST /feedback`（`confirmed=false` 本地预览写入） |
| B13-05 | `pages/feedback-records/index` | `FeedbackRecordsPage` | `GET /feedback` 分页+状态筛选+总数 |
| B13-06 | `pages/feedback-detail/index` | `FeedbackDetailPage` | `GET /feedback/:id` 原文/时间线/回复仅接口字段 |

入口：客服中心「常见问题」「意见反馈」；FAQ 列表→详情；提交后进详情（toast 标明非正式成功）。本地 H5 多态/多宽度/入口/校验/分页验收 `ok=true`；证据：`apps/consumer-app/.visual-evidence/b13-support/`。未改 C 后端；未部署；未提交。阻塞：正式 FAQ/反馈契约与账户归属写入（交 C 线）。

## 2026-12-10 B13-02「常见问题列表」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B13-02-faq-list-Cursor-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / GLOBAL_LAYOUT_ADDENDUM / layout / reference.rpx.css，以 `list` / `filtered` / `empty` / `error` 四图为基准，新增常见问题列表二级页并接通 B7-03「帮助与反馈」：固定导航 + sticky 搜索/分类；列表独立滚动；`usePagedList` 真实分页去重；筛选重置；返回恢复；详情已由 B13-03 接通；**无 TabBar**；不另建客服首页。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/faq/*`。数据：`GET /api/app/v1/faqs`（Vite + `faq-fixtures`，`preview=true`，示例非正式政策）。实现：`FaqListPage.vue` + `faq-list-page.css`；路由 `pages/faq/index`。本地 H5 四态+多宽度；证据：`apps/consumer-app/.visual-evidence/faq/`。未改 C 后端；未部署；未提交。阻塞：正式 FAQ 契约。

## 2026-12-10 B12-04「店铺信息详情」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B12-04-store-info-Cursor-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / GLOBAL_LAYOUT_ADDENDUM / layout / reference.rpx.css，以 `normal` / `partial` / `error` 三图为基准，新增店铺信息二级页并接通 B12-01「店铺信息/店铺详情」：固定导航；资料区独立滚动；底部「联系店铺」固定并含安全区；简介/类目/公开资质来自接口；缺失显示「暂无/暂未提供」；不伪造执照号/实名/评分/隐私；公开资质仅有授权条目时可展开查看摘要；联系店铺对接 B11 私信；错误态无底栏；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/store-info/*`。数据：`GET /api/app/v1/stores/:id/info`（Vite + `store-info-fixtures`，`preview=true`）。实现：`StoreInfoPage.vue` + `store-info-page.css`；路由 `pages/store-info/index`。本地 H5 三态+多宽度；证据：`apps/consumer-app/.visual-evidence/store-info/`。未改 C 后端；未部署；未提交。阻塞：正式店铺信息契约。

## 2026-12-10 B12-03「店铺分类」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B12-03-store-categories-Cursor-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / GLOBAL_LAYOUT_ADDENDUM / layout / reference.rpx.css，以 `list` / `selected` / `empty` / `error` 四图为基准，新增店铺分类二级页并接通 B12-01「店铺分类」入口：固定红导航 + sticky「全部商品」；左右栏独立滚动（外层不滚）；左栏选中白底红字红指示线；右栏三列子类网格；点击子类/一级「查看该分类全部商品」进入 B12-02 并传真实 `store_id` + `category_id`；商品列表按 `category_id` 服务端分页筛选；分类树完整返回 `has_more=false` 不伪分页；切换一级保留左栏位置、右栏回顶；返回恢复选中与左右滚动；空/错/重试；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/store-categories/*`。数据：`GET /api/app/v1/stores/:id/categories`（Vite + `store-categories-fixtures`，`preview=true`）。实现：`StoreCategoriesPage.vue` + `store-categories-page.css`；路由 `pages/store-categories/index`；B12-02 增补 `category_id`。本地 H5 四态+320/375/430；证据：`apps/consumer-app/.visual-evidence/store-categories/`。未改 C 后端；未部署；未提交。阻塞：正式店铺分类契约。

## 2026-12-10 B12-02「店铺商品列表」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B12-02-store-products-Cursor-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / GLOBAL_LAYOUT_ADDENDUM / layout / reference.rpx.css，以 `list` / `filtered` / `loading-more` / `empty` / `error` 五图为基准，新增店铺商品列表二级页并接通 B12-01「店铺分类」：固定导航+搜索+分类+排序（`#sticky`）；仅商品区滚动；双列复用 `StoreProductGrid`（B12-01 同步改用）；`usePagedList` 真实分页/去重/防乱序；下拉刷新；筛选重置；返回恢复；清除筛选；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/store-products/*`。数据：`GET /api/app/v1/stores/:id/products`（Vite + `store-products-fixtures`，`preview=true`）。实现：`StoreProductsPage.vue` + `store-products-page.css`；路由 `pages/store-products/index`。本地 H5 五态+多宽度+分页/入口验收；`widthsOk/statesOk/behaviorOk=true`；证据：`apps/consumer-app/.visual-evidence/store-products/`。未改 C 后端；未部署；未提交。阻塞：正式店铺商品契约、真实商品图。

## 2026-12-10 B12-01「店铺首页」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B12-01-store-home-Cursor-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / GLOBAL_LAYOUT_ADDENDUM / layout / reference.rpx.css，以 `list` / `loading-more` / `empty` / `error` 四图为基准，新增店铺首页二级页并接通 B10-02「进入店铺」：固定红导航；店铺简介卡随内容滚动；搜索/分类滚过阈值后吸顶；双列商品；`usePagedList` 真实分页去重防乱序；搜索/排序重置分页；返回恢复筛选滚动；收藏与 B10-02 同源 `toggle`；联系店铺进 B11 私信；分类/详情未接入明确提示；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/store-home/*`。数据：`GET /api/app/v1/stores/:id`、`POST /store-favorites/toggle`（Vite + `store-home-fixtures` / 收藏同源，`preview=true`）。实现：`StoreHomePage.vue` + `store-home-page.css`；路由 `pages/store/index`。本地 H5 四态+多宽度+分页/吸顶/收藏/私信/返回验收；`widthsOk/statesOk/behaviorOk=true`；证据：`apps/consumer-app/.visual-evidence/store-home/`。未改 C 后端；未部署；未提交。阻塞：正式店铺契约、店铺分类/详情后续 B12、真实商品图。

## 2026-12-10 B11-04「私信聊天详情」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B11-04-chat-detail-Cursor-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / GLOBAL_LAYOUT_ADDENDUM / layout / reference.rpx.css，以 `normal` / `history` / `failed` / `empty` / `error` 五图为基准，新增私信聊天详情二级页并接通 B11-03 会话入口：`AppPageLayout` 固定导航 + 独立消息滚动 + `#footer` 输入栏（`bodyPadFooter=false`、`adaptKeyboard` 用 visualViewport）；无 TabBar；`before_id` 向上历史分页、锚点保位、请求序号防乱序/去重；发送中/失败/幂等 `client_msg_id` 重试；跨账户拒绝；不伪造在线/已读/发送成功；错误态禁用发送。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/chat-detail/{back,user,store,chat,alert,retry,send,clock,up,plus,image}.svg`（及 PNG）。数据：`GET/POST /api/app/v1/chat-sessions/:id/messages`（Vite + `chat-detail-fixtures`，`preview=true`）。实现：`ChatDetailPage.vue` + `chat-detail-page.css`；路由 `pages/message-chat/index`；B11-03 `chat.available=true`。本地 H5 五态+多宽度+历史分页/发送失败/返回恢复/键盘高度验收；`widthsOk/statesOk/behaviorOk=true`；证据：`apps/consumer-app/.visual-evidence/chat-detail/`。未改 C 后端；未部署；未提交。阻塞：正式私信契约、鉴权隔离、附件能力（接口未支持）。

## 2026-12-10 GLOBAL-UI-02 全站规范化（进行中）

分支 `dev/c-app-api`。公共骨架已建立；审计表**无 pending**（除 unavailable=na）。多数页 `in_progress`（布局已迁、多宽度视觉未完成）；视频/订单/收藏/浏览/消息/通知/私信为 `done`。

- 组件：`AppPageLayout` / `AppNavBar` / `AppListState` / `AppPagination` / `usePagedList` / `app-tokens.css`
- 文档：`GLOBAL_UI_STANDARD` 等已挂 AGENTS / UI Skill；清单见 `GLOBAL_UI_AUDIT.md`
- 视频页：`layoutOk/behaviorOk=true`
- Batch2 抽样 `batch2-report.json`：`ok=true`（video/mall/tasks/messages/chats/orders/favorites/history/cart/ledger）
- 阻塞：正式目录/视频接口；部分列表无 `has_more`（已记缺口、未假分页）；全站人工视觉与提交待指示

## 2026-12-10 B11-03「私信会话列表」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B11-03-chat-sessions-Cursor-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `list.png` / `unread.png` / `empty.png` / `error.png` 为基准，新增私信会话列表二级页并接通 B11-01「私信」入口：红渐变导航、全部/未读筛选、会话卡（头像占位或授权头像、名称、摘要、时间、未读胶囊）、图片消息摘要按类型展示、空态、查询失败重试、服务未接入/未登录态；列表读取不写已读；点击会话进入 B11-04（未接入明确提示）；返回保留筛选与滚动；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/chat-sessions/{back,user,store,chat,alert,retry,next,image}.svg`（及 PNG）。数据：`GET /api/app/v1/chat-sessions`（Vite + `chat-sessions-fixtures`，`preview=true`，`mark_read_on_list=false`）。实现：`ChatSessionsPage.vue` + `chat-sessions-page.css`；路由 `pages/message-chats/index`。本地 H5 四态+多宽度截图；`widthsOk/statesOk=true`；证据：`apps/consumer-app/.visual-evidence/chat-sessions/`。未改 C 后端；未部署；未提交。阻塞：正式私信契约、鉴权隔离、B11-04 聊天详情。

## 2026-12-10 B11-02「通知详情」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B11-02-notification-detail-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `notice.png` / `order.png` / `error.png` 为基准，新增通知详情二级页并接通 B11-01 消息入口：红渐变导航、类型图标/分类/时间、长标题与纯文本正文（禁 HTML/脚本）、订单通知「查看订单详情」（仅授权关联订单）、提示栏、失败重试；详情查询失败不标已读；已读仅在契约 `mark_read_on_view` 且读取成功后写入；返回消息中心保留筛选滚动；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/notification-detail/{back,bell,order,next,alert,retry,info}.svg`（及 PNG）。数据：`GET /api/app/v1/messages/{id}`、`POST /messages/mark-read`（Vite + `notification-detail-fixtures`，`preview=true`）。实现：`NotificationDetailPage.vue` + `notification-detail-page.css`；路由 `pages/notification/index`。本地 H5 三态+多宽度截图；证据：`apps/consumer-app/.visual-evidence/notification-detail/notification-detail-b11-02-final.png`。准备提交并经授权触发 Consumer App Homepage Deploy 发布静态根首页；PHP API 不在本次发布范围。阻塞：正式通知契约、鉴权与订单归属校验。

## 2026-12-10 B11-01「消息中心」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B11-01-message-center-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `list.png` / `unread.png` / `empty.png` / `error.png` 为基准，新增消息中心二级页并接通首页「消息」入口：红渐变导航、系统通知/订单消息/私信分类、全部消息与仅看未读、消息卡（类型/时间/标题/未读点+文案/摘要）、全部已读（仅接口支持且查询成功时）、空态、失败重试；系统消息衔接 B11-02（未接入明确提示）、私信衔接 B11-03、订单消息跳转 `/pages/order/index`；查询失败不触发已读；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/message-center/{back,bell,order,chat,next,empty,alert,retry,read}.svg`（及 PNG）。数据：`GET /api/app/v1/messages`、`POST /messages/mark-all-read`（Vite + `message-center-fixtures`，`preview=true`）。实现：`MessageCenterPage.vue` + `message-center-page.css`；路由 `pages/messages/index`。本地 H5 四态+多宽度截图；证据：`apps/consumer-app/.visual-evidence/message-center/message-center-b11-01-final.png`。未部署；未提交。阻塞：正式消息契约、鉴权、B11-02/B11-03。

## 2026-12-10 B10-03「浏览记录」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B10-03-browsing-history-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `list.png` / `manage.png` / `empty.png` / `error.png` 为基准，新增浏览记录二级页并接通「我的」→「浏览记录」：红渐变导航、按浏览日期分组（今天/昨天等由接口下发）、商品卡（图/名/价或不可访问文案）、管理模式（单选/全选当前已加载项/底部删除记录与安全区）、空态去商城、失败重试；点击进真实详情；删除记录≠删商品/收藏/订单；不自定保留期限；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/browsing-history/{back,history,product,selected,unselected,delete,alert,retry}.svg`（及 PNG）。数据：`GET /api/app/v1/browsing-history`、`POST /browsing-history/remove`（Vite + `browsing-history-fixtures`，`preview=true`）；批量按分项结果，部分失败保留。实现：`BrowsingHistoryPage.vue` + `browsing-history-page.css`；路由 `pages/browsing-history/index`。本地 H5 四态+多宽度截图；证据：`apps/consumer-app/.visual-evidence/browsing-history/browsing-history-b10-03-final.png`。未部署；未提交。阻塞：正式浏览记录契约与鉴权。

## 2026-12-09 B10-02「店铺收藏」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B10-02-store-favorites-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `list.png` / `manage.png` / `empty.png` / `error.png` 为基准，新增店铺收藏二级页并与 B10-01「商品收藏」分段入口衔接：红渐变导航、统计、店铺卡（LOGO/名/介绍、进入店铺或暂不可访问）、管理模式（单选/全选当前已加载项/底部取消收藏与安全区）、空态去商城、失败重试；进入店铺在 B12 未接入时明确提示，不伪造店铺页；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/store-favorites/{back,store,heart,selected,unselected,alert,retry,next}.svg`（及 PNG）。数据：`GET /api/app/v1/store-favorites`、`POST /store-favorites/remove`（Vite + `store-favorites-fixtures`，`preview=true`）；取消收藏≠删店铺/商品；批量按分项结果，部分失败保留。实现：`StoreFavoritesPage.vue` + `store-favorites-page.css`；路由 `pages/store-favorites/index`；B10-01 增加「店铺收藏」切换。本地 H5 四态+多宽度截图；证据：`apps/consumer-app/.visual-evidence/store-favorites/store-favorites-b10-02-final.png`。未部署；未提交。阻塞：正式店铺收藏契约、鉴权与 B12 店铺首页。

## 2026-12-09 B10-01「商品收藏」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B10-01-product-favorites-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `list.png` / `manage.png` / `empty.png` / `error.png` 为基准，新增商品收藏二级页并接通「我的」→「我的收藏」：红渐变导航、统计、商品卡（图/名/价或不可售文案）、心形取消确认、管理模式（单选/全选当前已加载项/底部取消收藏与安全区）、空态去商城、失败重试；点击进真实详情；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/favorites/{back,heart,selected,unselected,package,alert,retry,trash}.svg`（及 PNG）。数据：`GET /api/app/v1/favorites`、`POST /favorites/remove`（Vite + `favorites-fixtures`，`preview=true`）；取消收藏≠删商品；批量按分项结果，部分失败保留；不可售不伪造价格。实现：`ProductFavoritesPage.vue` + `favorites-page.css`；路由 `pages/favorites/index`。本地 H5 四态+多宽度截图；证据：`apps/consumer-app/.visual-evidence/favorites/favorites-b10-01-final.png`。未部署；未提交。阻塞：正式收藏契约与鉴权。

## 2026-12-11 B17 全站公共状态组件

分支 `dev/c-app-api`。按 `ui资料包/B17-ALL-Cursor-V2`（含 B17-01…06）落地统一公共状态，**不按页重复造异常组件/路由**。实现：`AppGlobalState` / `AppUpdateDialog` / `AppGlobalHost`（挂 AppPageLayout）/ `utils/global-state.js` / `useApiGlobalState`；复用 `pages/unavailable?kind=`。分类基于真实 API 码；支付写保护；401 清凭据不重放写请求。更新弹窗仅 `normalizeTrustedUpdatePayload` 通过后展示（仓库尚无正式版本 API，不伪造更新成功）。H5 证据：`.visual-evidence/b17-global/`（`b17-report.json` ok）。全站核查：`docs/development/consumer-app/B1_B17_SITE_AUDIT.md`。未改 C 后端；真机与生产未测。

## 2026-12-11 B9-05/08/09 真实接口对接

分支 `dev/c-app-api`。对齐后端 Commit `d498e81965aa2c54ed27ae4854da7d2deb2d2690` / OpenAPI：`GET /orders/{id}/logistics`、`GET /orders/{id}/logistics/{shipment_id}/events`、`GET /after-sales-records`、`GET /orders/{id}/after-sales/{refund_id}/events`。后端 CI：Run [48694879790](https://github.com/2111854296/value-ecommerce/actions/runs/48694879790) 中 **consumer-api Job 149679344946 成功**（整体 Run 因 consumer-app 字体布局 Job 失败，与本批 API 无关）。Vite 去掉物流/售后列表/旧 progress fixture；`CONSUMER_API_ORIGIN` 代理真实后端。页面：`LogisticsPage` / `AfterSalesRecordsPage` / `AfterSalesProgressPage` 使用统一 Bearer 客户端；ID/金额保持字符串；状态原样展示；不解释签收/到账；401/404/422/503 分态；服务端分页+下拉刷新。本地隔离库 + PHP `127.0.0.1:18765` 真实 HTTP 联调通过；H5 证据：`b9-05-logistics-real.png`、`b9-08-after-sales-records-real.png`、`b9-09-after-sales-progress-real.png` 与 `logistics/b9-real-api-report.json`。**生产 017 迁移与 PHP API 发布未确认**，不得假定线上可用。未提交；真机人工视觉待完成。

## 2026-12-09 B9-09「售后进度详情」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-09-after-sales-progress-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `processing.png` / `completed.png` / `error.png` 为基准，新增售后进度详情二级页并接通 B9-08「查看进度」：红渐变导航、状态卡、售后信息（可复制真实单号）、商品快照、申请/核准/实际退款分立（未知显示待核验，不把受理当到账）、服务端时间轴、查询失败仅重试查询、底部返回售后记录（navigateBack 保留列表筛选与滚动）；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/after-sales-progress/{back,clock,check,alert,copy,package,chevron,retry}.svg`（及 PNG）。数据：已于 2026-12-11 改接真实 `GET /orders/{id}/after-sales/{refund_id}/events`（见上文）。实现：`AfterSalesProgressPage.vue` + `after-sales-progress-page.css`；路由 `pages/after-sales-progress/index`。样式期证据：`after-sales-progress-b9-09-final.png`。

## 2026-12-09 B9-08「售后记录」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-08-after-sales-records-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `list.png` / `empty.png` / `error.png` 为基准，新增售后记录二级页并接通「我的」→「退款/售后」入口：红渐变导航、接口下发筛选、售后单号/状态/申请类型、申请金额字符串展示、查看进度、空态与加载失败重试；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/after-sales-records/{back,empty,alert,package,check,clock,chevron,retry}.svg`（及 PNG）。数据：已于 2026-12-11 改接真实 `GET /after-sales-records`（见上文）。实现：`AfterSalesRecordsPage.vue` + `after-sales-records-page.css`；路由 `pages/after-sales-records/index`。样式期证据：`after-sales-records-b9-08-final.png`。

## 2026-12-09 B9-07「发表商品评价」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-07-write-review-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `initial.png` / `filled.png` / `error.png` 为基准，新增发表评价二级页并接通订单「去评价」入口：红渐变导航、订单快照商品卡、五星评分、文字评价与字数、图片添加/预览/删除、匿名开关（接口支持时）、提交失败保留内容与重新提交；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/write-review/{back,star-filled,star-outline,camera,close,alert,image,plus,retry}.svg`（及 PNG）。数据：`GET/POST /api/app/v1/orders/{id}/write-review*`（Vite + `write-review-fixtures`，`preview=true`/`policy_confirmed=false`/`can_submit=false`）；**不伪造评价成功**；字数/图片上限与匿名仅为接口预览字段。实现：`WriteReviewPage.vue` + `write-review-page.css`；路由 `pages/write-review/index`；订单 action `review` 跳转本页。本地 H5 三态+多宽度截图；证据：`apps/consumer-app/.visual-evidence/write-review/write-review-b9-07-final.png`。未部署；未提交。阻塞：正式评价写入/媒体上传契约与鉴权。

## 2026-12-09 B9-06「商品评价列表」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-06-product-reviews-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `list.png` / `empty.png` / `error.png` 为基准，新增商品评价列表二级页并接通商品详情「评价」入口：红渐变导航、综合评分卡、接口下发筛选芯片、买家信息/规格/正文/三列晒图预览/商家回复、空态与加载失败重试；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/reviews/{back,star-filled,star-outline,avatar,empty,alert,image,close}.svg`（及 PNG）。数据：`GET /api/app/v1/products/{id}/reviews`（Vite + `review-fixtures`，`preview=true`）；评分/数量/筛选口径仅用接口字段，**不自定好中差阈值**；无评价不展示虚构评分；不可用态明确失败可重试。实现：`ProductReviewsPage.vue` + `product-reviews-page.css`；路由 `pages/reviews/index`；`ProductDetailPage` 评价行跳转本页。本地 H5 三态+多宽度截图；证据：`apps/consumer-app/.visual-evidence/product-reviews/reviews-b9-06-final.png`。未部署；未提交。阻塞：正式商品评价契约与鉴权。

## 2026-12-09 B9-05「物流详情」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-05-logistics-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `transit.png` / `pending.png` / `error.png` 为基准，新增物流详情二级页并接通订单详情入口：红渐变导航、状态卡、运单卡（可复制真实运单号）、轨迹时间轴/空态/失败重试、底部返回订单详情；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/logistics/{back,truck,package,alert,copy,check,pin,refresh}.svg`（及 PNG）。数据：已于 2026-12-11 改接真实 `GET /orders/{id}/logistics` + `.../logistics/{shipment_id}/events`（见上文 B9 真实对接）。实现：`LogisticsPage.vue` + `logistics-page.css`；路由 `pages/logistics/index`；`OrderDetailPage` 物流行跳转本页。样式期证据：`logistics-b9-05-final.png`。

## 2026-12-09 B9-04「订单代金券选择」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-04-order-voucher-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `selected.png` / `none.png` / `unavailable.png` 为基准，新增确认订单二级页「选择代金券」：红渐变导航、核验提示卡、不使用行、可用/不可用分组票券卡、底部预计抵扣与确认；**无 TabBar**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/order-voucher/{back,info,radio-on,radio-off,ticket,warning}.svg`（及 PNG）。数据：`POST /api/app/v1/cart/checkout-vouchers`（Vite + `order-voucher-fixtures`，`preview=true`/`policy_confirmed=false`）；可用/不可用原因与 `display_discount` 由接口下发，**面额≠抵扣**；单选；商品 fingerprint 变化作废旧选择；取消返回不写 storage；确认仅记录选择上下文，不改结算应付、不伪造成功。实现：`OrderVoucherPage.vue` + `order-voucher-page.css`；路由 `pages/order-voucher/index`；`ConfirmOrderPage` 代金券行跳转本页。本地 H5 三态截图；证据：`apps/consumer-app/.visual-evidence/order-voucher/order-voucher-b9-04-final.png`。未部署；未提交。阻塞：正式结算券核验/叠加规则与应付扣减契约。

## 2026-12-09 B9-03「SKU 商品规格选择弹层」样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-03-sku-selector-V2` 的 CURSOR_TASK / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `initial.png` / `selected.png` / `stock.png` 为基准，仅在商品详情页接入共用底部规格弹层：44% 遮罩、顶圆角 32rpx、可滚动规格区、安全区确认钮；未选/已选/缺货三态。尺寸 750rpx（`--sk`）。正式素材：`apps/consumer-app/src/static/sku-selector/{bag,check,close,minus,minus-disabled,plus,warning}.svg`（及 PNG）。数据：详情 `sku_selector` 显式 `groups`+`variants`（Vite fixture + PHP `ConsumerProductController` UI preview，`purchasable=false`/`preview=true`）；**禁止 invent 组合**；未选完整/缺货/无契约禁用确认；切换同步图片/价格/库存文案；数量受库存与 `quantity_rules` 约束。加入购物车/立即购买/「选择」行复用同一 `SkuSelectorSheet`；预览与未接入购物车/下单不伪造成功。无 TabBar。实现：`SkuSelectorSheet.vue` + `sku-selector.css`；`ProductDetailPage` 替换旧简易弹层。本地 H5 `fixture-sku-demo` / `fixture-apple`；Chromium 320/375/390/414 无横向溢出、`tabBars=0`；证据：`apps/consumer-app/.visual-evidence/sku-selector/sku-b9-03-final.png`（及 initial/selected/stock）。未宣称真机完整视觉通过；未部署；未提交。阻塞：A 线正式消费者 SKU/库存/报价契约与购物车写入。

## 2026-12-09 B9-02「新增／编辑收货地址」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-02-address-edit`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `add.png` / `edit.png` / `error.png` 为基准，新增独立表单二级页并与 B9-01 统一红头/白卡风格：收货信息必填行、详细地址字数、地址标签、默认地址开关、失败提示块、底部固定保存。**禁止底栏**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/address-edit/{back,home,check,close,warning}.svg`（及 PNG）。业务：复用既有 `list/create/update/makeDefault`；防重复提交；失败保留输入；成功返回列表刷新；`from=select` 保留订单选址上下文；已默认地址不可在本页取消。实现：`AddressEditPage.vue` + `address-edit-page.css`；路由 `pages/addresses/edit`；B9-01 列表改为跳转本页并移除内嵌表单。本地 H5 三态截图；证据：`apps/consumer-app/.visual-evidence/address-edit/address-edit-b9-02-final.png`。未部署；未提交。

## 2026-12-09 B9-01「收货地址列表」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B9-01-address-list`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / API_NOTES / layout / reference.rpx.css，以 `manage.png` / `select.png` / `empty.png` 为基准，仅改收货地址列表二级页：红渐变导航（返回/标题/首页）、管理模式卡片（默认标签、设默认/编辑/删除）、`select=1` 选择模式（左侧 radio + 提示文案）、空态插画卡、底部固定「新增收货地址」。**禁止底栏**。尺寸 750rpx（`--or`）。正式素材：`apps/consumer-app/src/static/addresses/{back,home,pin,plus,edit,delete,radio-on,radio-off}.svg`（及 PNG）。业务：保留 `list/create/update/makeDefault/archive`；删除需确认；订单选择与设默认分离；编辑走真实 PATCH，不伪造成功；**B9-02 前保留页内新增/编辑表单**。实现：`AddressListPage.vue` + `address-list-page.css`；`pages/addresses/index.vue` 改挂新页。本地 H5 320/375/390/414 截图；证据：`apps/consumer-app/.visual-evidence/addresses/address-b9-01-final.png`。未部署；未提交。阻塞：B9-02 独立新增/编辑页交付。

## 2026-12-09 B8-03「设置」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B8-03-settings`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css，以 `settings-no-tab.png` 为纠正基准，仅改设置二级页：红色渐变导航（返回/标题「设置」）、白卡四行（账号与安全／通知偏好／隐私政策／关于我们）、独立退出登录卡。**禁止底栏**：不挂 `AppTabBar`，取消 TabBar 占位，仅系统安全区。尺寸按 750 设计 rpx（`--or`）。正式素材：`apps/consumer-app/src/static/settings/{back,shield,bell,lock,info,logout,chevron}.svg`（及 192 PNG），**未引用** reference 裁片。业务：四项保持真实待接入提示；**退出登录按 `auth/me` 会话启用**，走既有 `auth.logout` + 清本地会话，确认后执行，不伪造成功；未登录保持禁用「登录后可用」。实现：`SettingsPage.vue` + `settings-page.css`；`pages/settings/index.vue` 改挂新页（未改注册登录/个人资料及其他已完成页）。本地 H5 `http://localhost:5175/#/pages/settings/index`；Chromium 320/375/390/414 无横向溢出、`tabBars=0`、未登录退出禁用实测；证据：`apps/consumer-app/.visual-evidence/settings/settings-b8-03-final.png`。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式账号安全/通知/隐私/关于内容授权。

## 2026-12-09 B8-02「个人资料」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B8-02-personal-profile`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css，以 `profile-no-tab.png` 为纠正基准，仅改个人资料二级页：红色渐变导航（返回/标题「个人资料」）、暖粉横幅 + hero-landscape 插画 + 默认头像占位 + 登录状态文案、白卡三行（头像/昵称/联系方式）、「账户信息待授权」提示。**禁止底栏**：不挂 `AppTabBar`，取消 TabBar 占位，仅系统安全区。尺寸按 750 设计 rpx（`--or`）。正式素材：`apps/consumer-app/src/static/profile/{back,user,edit,phone,chevron,info,avatar-placeholder,hero-landscape}.svg`（及 PNG），**未引用** reference 裁片。业务：**保留 `auth/me` 鉴权**；仅展示接口真实字段（当前 `public_id`）；无头像/昵称/联系方式写入接口时不伪造、不新增未确认编辑流程；未登录行跳转注册登录。实现：`ProfilePage.vue` + `profile-page.css`；`pages/profile/index.vue` 改挂新页（未改注册登录/设置及其他已完成页）。本地 H5 `http://localhost:5175/#/pages/profile/index`；Chromium 320/375/390/414 无横向溢出、`tabBars=0`；证据：`apps/consumer-app/.visual-evidence/profile/profile-b8-02-final.png`。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式个人资料字段与编辑 API。

## 2026-12-09 B8-01「注册登录」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B8-01-account`（Cursor-V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css，以 `account-no-tab.png` 为纠正基准，仅改注册登录二级页：红色渐变导航（返回/标题）、白卡内注册/登录切换、账号/设置密码/确认密码输入行（登录态两行复用既有字段）、协议待配置勾选区、注册禁用钮与「注册服务待接入」提示。**禁止底栏**：不挂 `AppTabBar`，取消 TabBar 占位，仅系统安全区 + 键盘高度避让。尺寸按 750 设计 rpx（`--or`）。正式素材：`apps/consumer-app/src/static/account/{back,checkbox-default,checkbox-checked}.svg`（及 192 PNG），**未引用** reference 裁片。业务：**保留真实登录**（`consumerApi.auth.login` + `me`，会话跳转我的）；注册因服务协议/隐私政策未发布保持不可提交，不伪造协议或注册成功；不降级已接通登录。实现：`AccountPage.vue` + `account-page.css`；`pages/account/index.vue` 改挂新页（未改个人资料/设置及其他已完成页）。本地 H5 `http://localhost:5175/#/pages/account/index`；Chromium 320/375/390/414 无横向溢出、`tabBars=0`；注册禁用与登录可启用实测；证据：`apps/consumer-app/.visual-evidence/account/account-b8-01-final.png`。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式协议文案发布后方可开放注册提交。

## 2026-12-09 B7-03「客服中心」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B7-03-support`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css，以 `support-no-tab.png` 为纠正基准，仅改客服中心二级页：红色渐变导航（返回/标题「客服中心」）、红橙横幅「客服中心 / 为您提供服务支持」+ 耳机插画 + CSS 波浪、三张白功能卡（在线客服／工单服务／帮助与反馈，副文案保持待接入）、灰色禁用「联系客服待接入」。**禁止底栏**：不挂 `AppTabBar`，取消 TabBar 占位，仅系统安全区。尺寸按 750 设计 rpx（`--or`）。正式素材：`apps/consumer-app/src/static/support/{back,support-illustration,headset,work-order,help,chevron}.svg`（及 PNG），**未引用** reference 裁片。业务：保持既有待接入语义；不自造客服渠道/工单流程/反馈规则，不模拟连接或提交成功；当前无已确认正式客服接口可启用。实现：`SupportPage.vue` + `support-page.css`；`pages/support/index.vue` 改挂新页（未改商家入驻/礼包及其他已完成页）。本地 H5 `http://localhost:5175/#/pages/support/index`；Chromium 320/375/390/414 无横向溢出、`tabBars=0`、禁用态实测；证据：`apps/consumer-app/.visual-evidence/support/support-b7-03-final.png`。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式客服渠道、工单与帮助内容授权。

## 2026-12-09 B7-02「礼包专区」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B7-02-gifts`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css，以 `gifts-no-tab.png` 为纠正基准，仅改礼包专区二级页：红色渐变导航（返回/标题「礼包专区」）、红橙横幅「礼包专区 / 优选礼包·精心呈现」+ gift-banner 插画、全部/其他分类胶囊、白卡左图右文（礼包内容待配置 / 活动规则待确认）、灰色禁用「领取功能待接入」。**禁止底栏**：不挂 `AppTabBar`，取消 TabBar 占位，仅系统安全区。尺寸按 750 设计 rpx（`--or`）。正式素材：`apps/consumer-app/src/static/gifts/{back,gift-banner,gift-cream,gift-red}.svg`（及 PNG），**未引用** reference 裁片。业务：保持待接入；不自造礼包内容/领取条件/活动规则/奖励，不模拟领取成功；「其他」无真实分类显示空态。实现：`GiftsPage.vue` + `gifts-page.css`；`pages/gifts/index.vue` 改挂新页（未改商家入驻/客服及其他已完成页）。本地 H5 `http://localhost:5175/#/pages/gifts/index`；Chromium 320/375/390/414 无横向溢出、`tabBars=0`、分类切换与禁用领取实测；证据：`apps/consumer-app/.visual-evidence/gifts/gifts-b7-02-final.png`。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式礼包目录与领取规则授权。

## 2026-12-09 B7-01「商家入驻」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B7-01-merchant-entry`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css，以 `merchant-no-tab.png` 为纠正基准，仅改商家入驻二级页：红色渐变导航（返回/标题「商家入驻」）、红橙横幅「商家入驻申请」+ storefront 插画 + CSS 波浪、白信息卡（入驻信息待确认 + 三行待确认列表）、灰色禁用「申请功能待接入」。**禁止底栏**：不挂 `AppTabBar`，取消 113rpx TabBar 占位，仅系统 `safe-area-inset-bottom`。尺寸按 750 设计 rpx（`--or`）。正式素材：`apps/consumer-app/src/static/merchant-entry/{back,storefront,store,document,shield,layers,chevron}.svg`（及 PNG），**未引用** reference 裁片。业务：保持待接入；不自造申请材料/准入条件/审核规则，不发起申请；当前无已确认正式入驻提交接口。实现：`MerchantEntryPage.vue` + `merchant-entry-page.css`；`pages/merchant-join/index.vue` 改挂新页（未改礼包/客服及其他已完成页）。本地 H5 `http://localhost:5175/#/pages/merchant-join/index`；Chromium 320/375/390/414 无横向溢出、`tabBars=0`、禁用按钮实测；证据：`apps/consumer-app/.visual-evidence/merchant-entry/merchant-b7-01-final.png`。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式入驻规则与申请接口授权。

## 2026-12-09 B6-02「扫码支付」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B6-02-scan-pay`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改扫码支付页：红色渐变导航（返回/标题「扫码支付」）、白扫码卡 + 灰色扫码框插画 +「相机权限及支付服务待接入」、规则白卡三行（支付渠道待确认 / 交易授权与回调待确认 / 请勿使用真实付款码测试）、灰色禁用「扫码功能待接入」、底部提示「页面不会发起真实交易。」、复用 Global-TabBar-V2 `AppTabBar`（非五栏页继承 `current=home`，与原稿一致，不改全局图标尺寸）。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/scan-pay/{back,scan-frame,payment-card,shield-check,warning,info}.svg`（及 PNG），**未引用** reference 裁片。业务：**保持待接入**，不请求摄像头、不读付款码、不发起/模拟交易；项目当前无已确认正式扫码支付可保留逻辑。实现：`ScanPayPage.vue` + `scan-pay-page.css`；`pages/scan-pay/index.vue` 改挂新页（未改其他已完成页）。本地 H5 `http://localhost:5175/#/pages/scan-pay/index`；Chromium 320/375/390/414 无横向溢出；扫码框 1:1、图标清晰、单底栏、禁用按钮实测；证据：`apps/consumer-app/.visual-evidence/scan-pay/scan-pay-b6-02-final.png`（对照 `scan-pay-original.png`）。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式扫码支付授权与摄像头/交易接入。

## 2026-12-09 Global-TabBar-V2 全局底部导航专项整改

分支 `dev/c-app-api`。按 `ui资料包/Global-TabBar-V2` 的 CURSOR_TASK / UI_SPEC / tabbar.rpx.css / icon-metrics / ACCEPTANCE 仅整改公共底部五栏：内容高 112rpx＋安全区、图标容器 52×52rpx、顶距 14rpx、图文距 6rpx、文字 24rpx/行高 30rpx，默认 `#333` 线框 / 选中 `#E60012` 实心，**禁止选中缩放或位移**。正式素材：`apps/consumer-app/src/static/tabbar/{home,mall,video,task,me}-{default,active}.svg`（及 192 PNG）；H5 用 SVG。实现：重写 `AppTabBar.vue`（`--or`）；主 Tab 与带底栏二级页（含 food/local-life/reward-video）及遗留 B5–B8/MainTabPage **全部复用**该组件，删除内联自定义 tab；页面留白统一 `113rpx + safe-area`；**未改**各页主体业务与无底栏页样式。无原生 TabBar，无双导航。本地 H5 五态选中截图：`.visual-evidence/tabbar/tabbar-{home,mall,video,tasks,mine}-*-390.png`；390 宽图标容器约 27px（=52rpx）、基线对齐、每次仅一选中。规范已写入 UI Skill `mobile-layout-media.md` / `design-tokens.md`。未宣称真机完整通过；未部署；未提交。

## 2026-12-09 B6-01「激励视频」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B6-01-reward-video`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改激励视频页：红色渐变导航（返回/标题「激励视频」）、暖橙横幅插画 +「视频内容待接入」、白色规则卡（有效观看条件待确认 / 贡献值规则待平台确认）、灰底温馨提示、灰色禁用「观看功能待接入」、复用 `AppTabBar`（`current=home`，不改全局导航）。尺寸按 750 设计 rpx（`--or`）。正式图标与插画：`apps/consumer-app/src/static/reward-video/{back,banner-art,rule-video,points,info}.svg`（及 PNG），**未引用** reference 裁片；背景/卡片/按钮/分隔线用 CSS。业务：**保持设计稿待接入态**，不请求广告、不启用播放/奖励、不自造贡献值规则；旧 `B6Page` 激励分支无正式业务可保留差异点（扫码支付页仍用 `B6Page`，未改）。实现：`RewardVideoPage.vue` + `reward-video-page.css`；`pages/reward-video/index.vue` 改挂新页（未改其他已完成页）。本地 H5 `http://localhost:5175/#/pages/reward-video/index`；Chromium 320/375/390/414 无横向溢出；图标 dw>0、无 reference 路径；禁用按钮实测；证据：`apps/consumer-app/.visual-evidence/reward-video/reward-video-b6-01-final.png`（对照 `reward-video-original.png`）。插画为矢量近似，非像素级一致。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式激励广告/观看规则与贡献值发放授权。

## 2026-12-09 B5-02「本地生活」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B5-02-local-life`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改本地生活页：顶部红至浅粉渐变（导航+定位卡+搜索）、定位服务未开启卡（开启定位）、白圆角搜索、美食/到店服务/休闲娱乐/生活服务四分类卡、单列左图右文服务卡（查看服务）、复用 `AppTabBar`（`current=home`）。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/local-life/*.svg`（及 192 PNG），**未引用** reference 裁片。数据：`GET /api/app/v1/local-life/services`（Vite + `local-life-fixtures` / PHP `ConsumerLocalLifeController`，`preview=true`）；定位 `capability=false` 主动点击仅 toast、**不请求系统权限、不伪造坐标距离**；服务 `available=false` 拦截。照片：餐饮/到店/休闲复用首页已授权 `local_*` 运营图；家政清洁 `cover_pending`。实现：`LocalLifePage.vue` + `local-life-page.css`；`pages/local-life/index.vue` 改挂新页（未改大牌点餐及其他已完成页）。本地 H5 `http://localhost:5175/#/pages/local-life/index`；Chromium 320/375/390/414 无横向溢出；图标/运营图 dw>0、无 reference 路径；分类筛选与查看服务拦截实测；证据：`apps/consumer-app/.visual-evidence/local-life/local-life-b5-02-final.png`（对照 `local-life-original.png`）。未宣称真机完整视觉通过；未部署；未提交。阻塞：C-08 正式公开服务投影、家政清洁高清运营图、真实定位能力。

## 2026-12-09 B5-01「大牌点餐」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B5-01-food-order`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改大牌点餐页：红色渐变导航（返回/标题）、白胶囊搜索+红搜索钮、全部/汉堡/咖啡/轻食四分类（选中红底白字）、精选餐厅美食横幅（CSS 红橙渐变 + production 图标装饰，**未用** reference 食物裁片）、餐厅推荐左图右文卡片（距离待授权/价格以页面为准/查看菜单）、复用 `AppTabBar`（`current=home`，不改全局导航）。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/food/*.svg`（及 192 PNG）。数据：`GET /api/app/v1/food/stores`（Vite + `food-fixtures` / PHP `ConsumerFoodController`，`preview=true`/`channel_blocked=true`）；**不伪造商家距离与可成交报价**；菜单 `available=false` 拦截；`media_pending` 标明餐厅照片与横幅食物高清运营素材待补。实现：`FoodOrderPage.vue` + `food-order-page.css`；`pages/food/index.vue` 改挂新页（未改本地生活及其他已完成页）。本地 H5 `http://localhost:5175/#/pages/food/index`；Chromium 320/375/390/414 无横向溢出；图标 dw/dh>0、无 reference 路径；咖啡分类与菜单拦截实测；证据：`apps/consumer-app/.visual-evidence/food/food-b5-01-final.png`（对照 `food-original.png`）。未宣称真机完整视觉通过；未部署；未提交。阻塞：C-08 正式合作渠道/门店投影、高清餐厅与横幅运营图、定位授权与真实菜单。

## 2026-12-09 视频列表本地预览接口接通

分支 `dev/c-app-api`。为解除视频页 404 空态，新增本地 UI 预览：`GET /api/app/v1/videos`（及 `/{id}`、`/{id}/products`）。Vite middleware + `video-fixtures.js`；PHP `ConsumerVideoController` 同步提供同结构 fixture。返回 `preview=true`/`policy_confirmed=false`，封面复用已有 `static/demo|mall|home/preview` 图，**无正式播放地址**、不读后台 video 草稿、不宣称审核发布。前端 `VideoPage` 用 `assetUrl` 解析相对媒资路径；分类 channel 筛选可用。证据：`apps/consumer-app/.visual-evidence/video/video-fixture-connected.png`。正式 C-07 已发布投影与播放仍阻塞。

## 2026-12-09 B4-06「代金券使用记录」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B4-06-voucher-history`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改使用记录页：红色渐变导航、全部/已使用/已过期三分类（红选中下划线）、白卡列表（左券 SVG、中标题/订单号/时间、右状态标签+红金额）；已使用浅绿标签、已过期浅灰标签；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/voucher-history/{back,voucher,info}.svg`（及 192 PNG），**未引用** reference 低清裁片。数据：`GET /api/app/v1/vouchers/usage?status=&page=`（Vite middleware + `buildVoucherUsageList`，`preview=true`/`policy_confirmed=false`）；名称/金额/订单/时间/状态由接口下发，**不定义抵扣/过期/兑换规则**；过期样例不下发订单号、时间标签为「过期时间」而非「使用时间」。分类切换/分页/加载/空态/错误重试保留。实现：`VoucherHistoryPage.vue` + `voucher-history-page.css`；`pages/usage/index.vue` 改挂新页（未改其他已完成页）。本地 H5 `http://localhost:5175/#/pages/usage/index`；Chromium 320/375/390/414 无横向溢出；图标 dw/dh>0、无 reference 路径；已过期 Tab 实测；证据：`apps/consumer-app/.visual-evidence/voucher-history/voucher-history-b4-06-final.png`（对照 `history-original.png`）、used/expired 与多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式代金券使用记录接口与核销规则。

## 2026-12-09 B4-05「代金券详情」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B4-05-voucher-detail`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改代金券详情页：红色渐变导航、券面粉色金额区+白色信息区（上下缺口与侧边锯齿 CSS）、使用范围/有效期/使用限制三规则区、底部「立即使用」与提示；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/voucher-detail/{back,scope,calendar,shield,info}.svg`（及 192 PNG），**未引用** reference 低清裁片；背景/券面/按钮用 CSS。数据：`GET /api/app/v1/vouchers/{id}`（Vite middleware + `buildVoucherDetail`，`preview=true`/`policy_confirmed=false`）；金额/门槛/有效期/范围/限制/状态由接口下发，**不定义抵扣/叠加/兑换规则**；`can_use=false` 点击立即使用仅 toast，不伪造成功；已使用态按钮文案「已使用」。实现：`VoucherDetailPage.vue` + `voucher-detail-page.css`；`pages/coupon/index.vue` 改挂新页（未改列表及其他已完成页组件）。本地 H5 `http://localhost:5175/#/pages/coupon/index?id=fixture-voucher-available-01`；Chromium 320/375/390/414 无横向溢出；图标 dw/dh>0、无 reference 路径；立即使用拦截与已使用态实测；证据：`apps/consumer-app/.visual-evidence/voucher-detail/voucher-detail-b4-05-final.png`（对照 `detail-original.png`）、used 与多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式代金券模型与核销规则。

## 2026-12-09 B4-04「我的代金券」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B4-04-my-vouchers`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改我的代金券列表页：红色渐变导航 + CSS 波浪 + 金色券插画、三分类（可用/已使用/已失效，红下划线与接口数量）、横向券卡（左粉金额区缺口/锯齿、右白信息区、红「去使用」）、底部提示；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式素材：`apps/consumer-app/src/static/vouchers/{back,info,hero-ticket}.svg`（及 PNG），**未引用** reference 低清裁片；券边/波浪/渐变用 CSS。数据：`GET /api/app/v1/vouchers?status=&page=`（Vite middleware + `voucher-fixtures`，`preview=true`）；金额/门槛/有效期/状态由接口下发，**不定义抵扣/叠加/兑换规则**；`can_use=false` 不伪造成功核销，去使用进详情；分类切换/分页/空态失败保留。实现：`MyVouchersPage.vue` + `my-vouchers-page.css`；`pages/coupons/index.vue` 改挂新页（未改券详情/其他已完成页）。本地 H5 `http://localhost:5175/#/pages/coupons/index`；Chromium 320/375/390/414 无横向溢出；已使用 Tab 实测；证据：`apps/consumer-app/.visual-evidence/vouchers/vouchers-b4-04-final.png`（对照 `vouchers-original.png`）、used 与多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式代金券模型与核销规则。

## 2026-12-09 B4-03「贡献值规则说明」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B4-03-contribution-rules`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改贡献值规则说明页：红色渐变导航、关于贡献值横幅 + 剪贴板插画、三信息卡（来源/核验与生效/记录查询）、温馨提示要点卡；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标/插画：`apps/consumer-app/src/static/rules/{back,clipboard,layers,shield,record,info,chevron}.svg`（及 PNG），**未引用** reference 低清裁片；背景/卡片/文字用 CSS。数据：`GET /api/app/v1/contribution/rules`（Vite middleware + `buildContributionRules`，`preview=true`/`policy_confirmed=false`）；**不含计算/兑换公式，不承诺收益**；仅「记录查询」返回已确认路由 `/pages/ledger/index` 并显示箭头，不擅自新增入口。实现：`ContributionRulesPage.vue` + `contribution-rules-page.css`；`pages/rules/index.vue` 改挂新页（未改总览/明细/其他已完成页）。本地 H5 `http://localhost:5175/#/pages/rules/index`；Chromium 320/375/390/414 无横向溢出；图标 dw/dh>0；记录查询跳转实测；证据：`apps/consumer-app/.visual-evidence/rules/rules-b4-03-final.png`（对照 `rules-original.png`）、多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式贡献值规则文案确认。

## 2026-12-09 B4-02「贡献值明细」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B4-02-contribution-detail`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改贡献值明细页：红色渐变导航（返回/标题）、浅灰主体顶圆角、四胶囊分类（全部/获得/使用/调整，选中红底白字）、白卡流水列表（左红图标、中标题+时间、右金额+已核验浅绿标签）；正数 `#D10C13`、负数 `#333`；底部提示；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/ledger/{back,cart,calendar,play,gift,ledger,info}.svg`（及 192 PNG），**未引用** reference 低清裁片。数据：`GET /api/app/v1/contribution/entries?category=&page=`（Vite middleware + `contribution-fixtures` 扩展分类/核验字段，`preview=true`）；金额符号与核验标签由接口下发，**不计算兑换/收益公式**；筛选/分页/竞态序号/空态/失败保留。实现：`ContributionLedgerPage.vue` + `contribution-ledger-page.css`；`pages/ledger/index.vue` 改挂新页（未改贡献值总览/其他已完成页）。本地 H5 `http://localhost:5175/#/pages/ledger/index`；Chromium 320/375/390/414 无横向溢出；正负色与「使用/调整」筛选实测；证据：`apps/consumer-app/.visual-evidence/ledger/ledger-b4-02-final.png`（对照 `ledger-original.png`）、use/adjust 与多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式贡献值账本鉴权与真实核验状态。

## 2026-12-09 B4-01「贡献值总览」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B4-01-contribution-overview`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改贡献值总览页：红色渐变英雄区（返回/标题「贡献值」、余额标签+信息图标、大号余额、演示提示、金币插画）、上浮四快捷入口（明细/规则/代金券/常见问题）、粉橙权益横幅（礼盒插画+圆箭头）、近期动态列表（图标/标题/时间/变动）、底部提示；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标与插画：`apps/consumer-app/src/static/contribution/*.svg`（及 PNG 备选），**未引用** reference 低清裁片；渐变/卡片/分隔线用 CSS。数据：`GET /api/app/v1/contribution/overview`（Vite middleware + `contribution-fixtures`，`preview=true`/`policy_confirmed=false`）；余额、流水、时间、变动值由接口下发，**不计算兑换比例或收益公式**；权益入口 `blocked=true` 不伪造领取成功。快捷跳转保留 ledger/rules/coupons/support；查看更多→明细。实现：`ContributionPage.vue` + `contribution-page.css`；`pages/contribution/index.vue` 改挂新页（未改其他已完成页）。本地 H5 `http://localhost:5175/#/pages/contribution/index`；Chromium 320/375/390/414 无横向溢出；图标 dw/dh>0、无 reference 路径；明细跳转与权益拦截实测；证据：`apps/consumer-app/.visual-evidence/contribution/contribution-b4-01-final.png`（对照 `contribution-original.png`）、多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式贡献值规则/账本鉴权与真实余额接口。

## 2026-12-09 B3-06「申请售后」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B3-06-after-sales`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改申请售后页：红色渐变导航（返回/标题）、白色主体顶圆角、商品行（API 封面/标题/规格/红价/数量）、售后类型三选项（选中红图标+浅粉胶囊）、问题原因选择、问题描述与字数、上传凭证格（相机 SVG，预览/删除/失败重试）、固定底栏「提交申请」红渐变按钮；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/after/{back,chevron,radio-on,radio-off,camera}.svg`（及 192 PNG），**未引用** reference 低清裁片；商品图取售后预览 API 返回封面。数据：`GET /orders/{id}/after-sales`、`POST .../after-sales/evidence`、`POST .../refund-requests`（Vite middleware + `after-sales-fixtures`）；类型/原因/描述上限/凭证数量由接口下发（`policy_confirmed=false` 预览字段，**不当作已批准规则**）；资格依订单 `after_sales` 动作；**提交 `confirmed=false`，失败保留表单，不伪造成功退款**。实现：`AfterSalesPage.vue` + `after-sales-page.css`；`pages/after/index.vue` 改挂新页（未改订单详情/其他已完成页）。本地 H5 `http://localhost:5175/#/pages/after/index?id=fixture-order-detail-001`；Chromium 320/375/390/414 无横向溢出；原因选择与提交拦截实测；证据：`apps/consumer-app/.visual-evidence/after-sales/after-sales-b3-06-final.png`（对照 `after-sales-original.png`）、多宽与提交截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式售后/退款政策确认、归属鉴权与真实退款写接口。

## 2026-12-09 B3-05「订单详情」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B3-05-order-detail`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改订单详情页：红色渐变导航（返回/标题）、状态区红渐变 + 白色物流车 SVG + 状态/提示文案、白卡物流行与收货地址（覆盖渐变下沿）、店铺/商品信息、订单编号（复制）/下单时间/支付方式/订单金额、固定底栏按接口 `actions` 渲染（参考态：申请售后 + 确认收货）；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/order-detail/{back,truck,logistics,location,shop,chevron}.svg`（及 192 PNG 备选），**未引用** reference 低清裁片；商品封面取 API `/static/demo/apple.jpg` 等。数据：`GET /api/app/v1/orders/{id}`（Vite middleware + `buildOrderFixtureDetail`，`preview=true`）；操作 `POST /orders/{id}/actions/{action}`，**确认收货须二次确认且 `confirmed=false` 不变更状态**；底部按钮由服务端 `detail_actions`/`actions` 返回，前端不自造状态映射。实现：`OrderDetailPage.vue` + `order-detail-page.css`；`pages/order/index.vue` 改挂新页（未改订单列表/其他已完成页）。本地 H5 `http://localhost:5175/#/pages/order/index?id=fixture-order-detail-001`；Chromium 320/375/390/414 无横向溢出；复制/确认弹窗/售后跳转实测；证据：`apps/consumer-app/.visual-evidence/order-detail/order-detail-b3-05-final.png`（对照 `order-detail-original.png`）、多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式登录态订单详情归属鉴权、物流查询、确认收货/售后写接口。

## 2026-12-09 B3-04「我的订单」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B3-04-orders`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / ACCEPTANCE / layout / colors / assets / reference.rpx.css 仅改我的订单列表页：红色渐变导航（返回/标题/搜索）、五分类（全部/待付款/待发货/待收货/待评价，选中红下划线）、单列白卡（店标+店名左、状态右、商品左图右文、规格/数量/红价）、右对齐操作按钮（联系商家描边、提醒发货浅红、确认收货红底）；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/orders/{back,search,shop-red,shop-purple}.svg`（及 160 PNG），**未引用** reference 低清裁片；商品封面取 API 的 `/static/demo/apple.jpg`、`/static/mall/product-*.png`。数据：`GET /api/app/v1/orders`（status/keyword/page，Vite middleware + `order-fixtures`，`preview=true`）；操作 `POST /orders/{id}/actions/{action}`，**确认收货 `confirmed=false` 不变更状态**；按钮集合由服务端 `actions` 返回，前端不自造状态映射。实现：`OrdersPage.vue` + `orders-page.css`；`pages/orders/index.vue` 改挂新页（未改订单详情/其他已完成页）。本地 H5 `http://localhost:5175/#/pages/orders/index`；Chromium 320/375/390/414 无横向溢出；分类切换与确认/提醒留在本页；证据：`apps/consumer-app/.visual-evidence/orders/orders-b3-04-final.png`（对照 `orders-original.png`）、待收货 Tab 与多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式登录态订单列表扩展字段、确认收货/物流/提醒真实写接口。

## 2026-12-09 B3-03「支付结果」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B3-03-payment-result`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / layout / colors / assets / reference.rpx.css 仅改支付结果页：红色渐变顶部（仅返回、无标题）、白色圆角主体、绿色成功勾（**仅服务端 confirmed+succeeded**）、红金额、订单编号、流式排列的「查看订单」（描边）与「返回首页」（红底）；**按钮不固定屏幕底部**；**无五栏 Tab**。尺寸按 750 设计 rpx（`--rr`）。正式图标：`apps/consumer-app/src/static/result/{back,success}.svg`（及高清 PNG 备选），**未引用** reference 低清裁片。数据：`GET /api/app/v1/payments/result`（Vite middleware + `ConsumerPaymentController::result`）；金额来自结算核验；订单号由服务端生成；待确认/失败/取消/超时显示非成功态（感叹号占位），不伪装绿勾。查看订单→`/pages/orders/index`（有 public_id 则详情）；返回首页 `reLaunch` 首页。实现：`PaymentResultPage.vue` + `result-page.css`；`pages/result/index.vue` 改挂新页。未改支付/确认订单页。本地 H5 `http://localhost:5175/#/pages/result/index?order_id=fixture-pay-success`；Chromium 320/375/390/414 无横向溢出；成功/待确认/失败/取消状态实测；证据：`apps/consumer-app/.visual-evidence/result/result-b3-03-final.png`（对照 `result-original.png`）、pending/failed 与多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式支付成功回调与真实订单 public_id。

## 2026-12-09 B3-02「支付订单」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B3-02-payment`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / layout / colors / assets / reference.rpx.css 仅改支付订单页：红色渐变导航（返回/标题）、白色应付金额卡（标签/大号红价/倒计时）、支付方式白卡（微信/支付宝/银行卡单选）、固定底栏「立即支付」；**无五栏 Tab**。尺寸按 750 设计 rpx（`--pr`）。正式通用图标：`apps/consumer-app/src/static/pay/{back,bank,selected,unselected}.svg`（及 160 PNG 备选），**未引用** `assets/reference/`；微信/支付宝官方授权高清品牌标在仓库中缺失，预览使用中性色块文字标识（「微」「支」），正式视觉待官方素材补齐。数据：`GET /api/app/v1/payments/preview`、`POST /payments/select-method`、`POST /payments/attempt`（Vite middleware + `ConsumerPaymentController`）；金额取自购物车结算核验；`expires_at`/`remaining_seconds` 由服务端时钟给出；attempt 返回 `confirmed=false`，取消/失败/超时/阻塞均不跳转成功；仅 `confirmed===true` 才进结果页。实现：`PaymentPage.vue` + `pay-page.css`；`pages/pay/index.vue` 改挂新页。未改确认订单/购物车/结果页业务。本地 H5 `http://localhost:5175/#/pages/pay/index?order_id=fixture-pay-order`；Chromium 320/375/390/414 无横向溢出；图标 dw=dh>0、无 reference 路径；支付点击留在本页。证据：`apps/consumer-app/.visual-evidence/pay/pay-b3-02-final.png`（对照 `payment-original.png`）、多宽与切换支付宝截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式支付意图/渠道、微信支付宝官方品牌素材、服务端支付成功回调。

## 2026-12-09 B3-01「确认订单」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B3-01-confirm-order`（V2）的 CURSOR_TASK / ASSET_QUALITY / UI_SPEC / layout / colors / assets / reference.rpx.css 仅改确认订单页：红色渐变导航（返回/标题）、地址卡（定位 SVG、收货人、脱敏电话、地址、箭头、底部红白蓝 CSS 斜纹）、商品信息卡（左图右文/规格数量/红价）、配送方式/运费/代金券/备注行、固定底栏（应付 + 提交订单）；**无五栏 Tab**。尺寸按 750 设计 rpx（`--or`）。正式图标：`apps/consumer-app/src/static/confirm/*.svg`（及 `@3x.png` 兼容备选），**未引用** `assets/reference/` 低清裁片；商品图取结算预览 API 返回的封面（fixture 苹果用 `/static/demo/apple.jpg`）。数据走 `POST /api/app/v1/cart/checkout-preview`（Vite middleware + `ConsumerCartController`，服务端核验单价×数量与库存上限）；地址优先用户选择，否则 UI fixture 地址（`preview=true`）；提交前再次核验，`can_submit=false`/preview 时不跳转、不模拟支付成功。购物车「去结算」改为携带 `item_ids` 进入本页。实现：`ConfirmOrderPage.vue` + `confirm-page.css`；`pages/confirm/index.vue` 改挂新页（未改 pay/orders/result 等）。本地 H5 `http://localhost:5175/#/pages/confirm/index?item_ids=fixture-cart-fuji`；Chromium 320/375/390/414 无横向溢出，确认图标 dw=dh>0、无 reference 路径；证据：`apps/consumer-app/.visual-evidence/confirm/confirm-b3-01-final.png`（对照 `confirm-original.png`）、多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式创建订单/支付意图、运费与代金券规则、登录态地址强制校验上线。

## 2026-12-09 图标清晰度专项修复

分支 `dev/c-app-api`。对已完成消费者页面功能图标做清晰度专项：审计设计裁切 PNG（多数仅 6–24px），普通功能图标改走 `static/icons/*.svg` + `HomeIcon`（返回/搜索/分享/客服/购物车/筛选/价格排序/勾选/设置/消息/收藏/订单/任务等）；移除红头上的 `filter: invert` 伪白化。新增 `CartBadge.vue` 独立渲染购物车角标。商城五分类改为彩色底 + 白描边 SVG。商品封面/分类商品图等媒资仍走 API，未把低清裁片放大冒充高清。布局与业务逻辑未改。证据：`apps/consumer-app/.visual-evidence/icons/`。未部署；未提交。

## 2026-12-09 B2-04「购物车」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B2-04-cart` 的 CURSOR_TASK / UI_SPEC / layout / colors / assets / reference.rpx.css 仅改购物车页：红色渐变导航（返回/购物车数量/管理）、店铺分组白卡、勾选、左图右文、红价、数量步进器、固定底栏（全选/合计/去结算）；**无五栏 Tab**。尺寸按 750 设计 rpx（`--kr`）。数据走 `GET/PATCH/DELETE /api/app/v1/cart*` UI fixture；勾选/全选/店铺选择/数量/删除经 API；**合计与结算预览由服务端按单价×数量核验返回**（`display_total`/`checkout-preview`），前端不本地编造优惠；原图第三店勾选矛盾未照搬。素材：`apps/consumer-app/src/static/cart/`；实现 `CartPage.vue` + `cart-page.css`。未改搜索/分类/详情/五个 Tab。本地 H5 `http://localhost:5175/#/pages/cart/index`；Chromium 320/375/390/414 无横向溢出；证据：`apps/consumer-app/.visual-evidence/cart/cart-b2-04-final.png`（对照 `cart-original.png`）、`cart-b2-04-manage.png`、多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：正式购物车/优惠运费结算契约；登录鉴权购物车。

## 2026-12-09 B2-03「搜索结果」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B2-03-search` 的 CURSOR_TASK / UI_SPEC / layout / colors / assets / reference.rpx.css 仅改搜索结果页：红色渐变搜索导航（返回/圆角搜索框/搜索）、四等分排序栏（综合红下划线、销量、价格双箭头、筛选漏斗）、**单列左图右文**列表、红色粗体价格、右下红圆购物车按钮；**无五栏 Tab**。尺寸按 750 设计 rpx（`--sr`）。数据走 `GET /api/app/v1/products`（keyword/sort/order/page，UI fixture，价格与文案经 API 返回，前端不硬编码设计价）；保留搜索刷新、排序切换、筛选提示、分页防覆盖、详情跳转、加购登录/预览拦截。素材：`apps/consumer-app/src/static/search/`；实现 `SearchPage.vue` + `search-page.css`。未改分类/详情/五个 Tab。本地 H5 `http://localhost:5175/#/pages/search/index?q=苹果`；Chromium 320/375/390/414 无横向溢出；证据：`apps/consumer-app/.visual-evidence/search/search-b2-03-final.png`（对照 `search-original.png`）、`search-b2-03-sales.png`、多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：A 线正式可售目录与筛选字段契约；购物车写入 API。

## 2026-12-09 B2-02「商品分类」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B2-02-category` 的 CURSOR_TASK / UI_SPEC / layout / colors / assets / reference.rpx.css 仅改分类页：红色渐变导航（返回/标题/搜索）、左侧纵向一级分类与红色选中竖线、右侧白卡双列子类图+名称；左右独立滚动；**无五栏 Tab**。尺寸按 750 设计 rpx（`--cr`）。数据走 `GET /api/app/v1/categories`（Vite middleware + `ConsumerCategoryController` UI fixture，`source=ui_fixture`/`preview=true`，真实 fixture ID，非前端硬编码业务字典）；子类点击跳转搜索并传 `category_id`。素材：`apps/consumer-app/src/static/category/`（导航图标 + fixture 封面）；实现 `CategoryPage.vue` + `category-page.css`。未改商城/详情/五个 Tab。本地 H5 `http://localhost:5175/#/pages/category/index`；Chromium 320/375/390/414 无横向溢出；证据：`apps/consumer-app/.visual-evidence/category/category-b2-02-final.png`（对照 `category-original.png`）、`category-b2-02-switched.png`、多宽截图。未宣称真机完整视觉通过；未部署；未提交。阻塞：A 线正式分类字典契约；正式封面媒资。

## 2026-12-09 B2-01「商品详情」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B2-01-product-detail` 的 CURSOR_TASK / UI_SPEC / layout / colors / reference.rpx.css 仅改商品详情页：红色渐变顶栏（返回/标题/分享）、主图 swiper（约 737×582rpx、顶圆角、动态计数）、价格/划线价/销量、价值优选标签与标题副标题、三保障条、规格/配送卡片、固定底栏（客服/购物车/橙加入购物车/红立即购买）。尺寸按 750 设计 rpx（`--dr`）。**不显示五栏 Tab**。数据走 `GET /api/app/v1/products/{id}`（本地 Vite middleware + UI fixture `fixture-apple`，`preview=true`）；保留 SKU 弹层、购物车/立即购买登录校验、分享/客服既有逻辑。未改五个 Tab 页。素材：`apps/consumer-app/src/static/detail/`；实现 `ProductDetailPage.vue` + `detail-page.css`。本地 H5 `http://localhost:5175/#/pages/detail/index?id=fixture-apple`；Chromium 320/375/390/414 无横向溢出；证据：`apps/consumer-app/.visual-evidence/detail/detail-b2-01-final.png`（对照 `detail-original.png`）、`detail-b2-01-sku.png`、多宽截图。未宣称真机/iOS/Android 完整视觉通过；未部署；未提交。阻塞：A 线正式消费者可售目录契约（issue #1）；购物车/下单正式 API 未接通。

## 2026-12-09 B1-01「商城」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B1-01-mall` 的 CURSOR_TASK / UI_SPEC / assets / reference 仅改商城页：红色渐变头（含搜索）、五等分彩色分类图标（非文字横滑）、分层促销横幅（真实文案+可点「立即选购」，非整页截图背景）、热门推荐栏、**三列**商品网格。尺寸按 750 设计 rpx（`--mr`）。复用首页 logo 与 `AppTabBar`。商城列表改为请求 `GET /api/app/v1/products`：后端 `ConsumerProductController` + 本地 Vite middleware 返回 **UI fixture**（`source=ui_fixture`，价格 `¥ —`，`preview=true`），明确非正式可售目录；前端不再内嵌假数组。素材：`apps/consumer-app/src/static/mall/`。未改首页/视频/任务/我的。证据：`apps/consumer-app/.visual-evidence/mall/mall-b1-01-final.png`。未部署正式 PHP 到公网；未提交。阻塞：A 线正式消费者可售目录契约（issue #1）。

## 2026-12-09 B1-02「视频」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B1-02-video` 的 CURSOR_TASK / UI_SPEC / assets / reference 仅改视频页：红色渐变品牌头、五项横向分类（推荐激活下划线、「更多」chevron）、纵向单列卡片结构（封面独立播放钮/时长胶囊、关联商品行与「查看商品」描边按钮）、复用 `AppTabBar` 与首页 logo。尺寸按 750 设计 rpx（`--vr`）。客户端新增 `consumerApi.videos`（`/videos`、`/videos/{id}`、`/videos/{id}/products`）；页面真实请求列表，**禁止**使用资料包封面裁片或设计文案冒充业务数据。当前正式发布接口未开放（本地 404/不可用态文案 + 重试），故列表卡片无真实媒资，卡片视觉模块待接口后复验。未改首页/商城/任务/我的。证据：`apps/consumer-app/.visual-evidence/video/video-b1-02-final.png`。未部署；未提交。阻塞：C-07 已发布视频公开 API。

## 2026-12-09 B1-03「每日任务」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B1-03-task` 的 CURSOR_TASK / UI_SPEC / assets / reference 仅改任务页：红橙渐变横幅、品牌行、消息、剪贴板金币插画（裁片边缘 mask 融合，非整页背景）、奶油云朵、待完成/已完成分段、四项任务行、温馨提示原文；尺寸按 750 设计 rpx（`--tr`）。复用 `AppTabBar` 与首页 `brand-logo`。保留「去完成」既有 toast（任务服务未接入），不编造奖励数值。素材：`apps/consumer-app/src/static/tasks/`；实现 `TasksPage.vue` + `tasks-page.css`。未改首页/商城/视频/我的。本地 H5 `http://localhost:5175/#/pages/tasks/index` 443 宽截图对照；证据：`apps/consumer-app/.visual-evidence/tasks/task-b1-03-final.png`。未宣称真机多尺寸完整通过；未部署；未提交。阻塞：任务完成判定与贡献值发放 API 未接通。

## 2026-12-09 B1-04「我的」页面样式还原

分支 `dev/c-app-api`。按 `ui资料包/B1-04-profile` 的 CURSOR_TASK / UI_SPEC / assets / reference 仅改「我的」页：红色渐变头、品牌行、设置/消息、待登录行、横向两列资产卡（贡献值/代金券显示 `—`）、五列订单、五行菜单、复用 `AppTabBar`。素材落盘 `apps/consumer-app/src/static/mine/`；实现 `components/MinePage.vue` + `mine-page.css`。未改首页业务代码。保留登录校验、退出、订单/地址/客服/设置跳转；收藏/浏览/帮助/消息/贡献值详情仍 toast「尚未接入」。本地 H5 `http://localhost:5175/#/pages/mine/index` 在 443 CSS 宽截图对照原图；证据：`apps/consumer-app/.visual-evidence/mine/mine-b1-04-final.png`（对照 `profile-original.png`）。未宣称真机/多尺寸完整视觉通过；未部署；未提交。阻塞：收藏/浏览记录/帮助与反馈无独立路由；贡献值/代金券无余额接口。

## 2026-12-06 C 线联调

用户授权在 C 分支集成账号登录与商品信息 API。已将 B 提交版 uni-app UI 基线导入 C；登录调用消费者 `/auth/login`、`/auth/me`，我的页校验会话并退出。注册客户端已映射到 `/auth/register`，注册按钮等服务协议/隐私政策版本发布后再开放。认证服务器默认关闭，当前未部署/启用。

首页、商城、分类、搜索、详情页面已连消费者商品目录客户端。商品公开路由未实现；按用户“等 A 线正式规则”的决定，页面不读草稿或猜售卖状态，显示待接入信息。购物车、订单、视频和其他业务暂未连正式 API。

本地验证：Node API client tests 6/6 通过，uni-app H5 build 成功。提交 `b33a321bb3e6fca58c7161d44cbaba4de941033c` 的 [GitHub CI Run 47636924594 / APP Job 146042160602](https://github.com/2111854296/value-ecommerce/actions/runs/47636924594/job/146042160602) 通过；真实服务端登录、真机/多尺寸视觉验收和部署未做。详情见 [C 线路 STATUS](../app-api/STATUS.md)。

更新：2026-12-04（UTC）。

- 已完成：uni-app 工程初始化、登录页面 API 接入、商品目录页面客户端接入及客户端测试；见本状态上文。
- 未完成：注册协议/隐私发布及真实 UI 开放、商品公开目录后端、购物车/订单等业务 API、实际服务端登录联调、真机和多尺寸视觉验收。
- 本骨架未执行 CI、未部署，未宣称功能通过。最近已验证的现有测试首页 Commit 为 30106dfb64c681d934c3f86591eea5a59c4ea5b0，CI Run 47356530532，Job 145122432433；该测试不覆盖本目录。
- 当前 HEAD 实时查询；本次目录提交不作为功能测试证据。
- 源码：../../../apps/consumer-app/；下一步见 [NEXT_TASKS](NEXT_TASKS.md)。

## 2026-12-04 技术栈确认
uni-app，前后端分离，通过统一 API 对接 ThinkPHP 8.1.x；数据库由服务端使用 MySQL 5.7。详见 [TECH_STACK](../TECH_STACK.md)。仅完成技术选型记录，正式工程未初始化、未运行新 CI。

## 2026-12-05 消费者 APP 首页确认
用户指定红色参考图作为前端功能及视觉基准，详细见 [HOME_REQUIREMENTS.md](HOME_REQUIREMENTS.md）。保留十大功能宫格及首页/商城/视频/任务/我的五栏导航；原图已通过二进制补丁中转恢复与双哈希校验，真实 WebP 随归档提交保存。APP 仍最后开发，未启动代码或测试，不改变当前CI任务。

## 消费者 APP 原图无损归档
[查看用户确认的原始设计图](design/consumer-home-reference.webp)。107204 字节，WebP 709×1536，SHA-256 `01ea3feb9d7595b52b909d9f0a6bb2a2aa30f86f8eed73dc2425fa4418a92131`，Git Blob SHA `401c52eb0730d7ae1302d44a746f37f0a7791154`。按照用户指定规范使用 Git 二进制补丁恢复、双哈希校验和 Git Blob API 提交原始字节，未重绘、压缩或转码。仅文档/参考图归档，不提前启动 APP 或重复触发 CI。

## 2026-12-05 用户确认新增交付门槛：管理员后台预览
在消费者APP完成之前，优先完成平台管理员后台的独立可访问预览环境及交付网址；不得等APP整体完成才提供。按现有授权范围先做只读部署环境预检，核实此前配置的目标域名 b.aikissgo.com 及隔离Nginx 8080源站；拟定预览路径 https://b.aikissgo.com/admin/（待TLS、路由及实际浏览器验收，非已开通地址）。详细计划见 docs/development/admin-console/PREVIEW_DEPLOYMENT.md。使用独立测试数据库及合成数据，真实API与授权登录，管理员凭据通过安全渠道设置，不在公开仓库/日志/聊天交接文件暴露；禁止公开已知测试口令、生产资金及未授权接口。保留现有首页、站点服务及APP原图，不擅自停止服务、修改其他项目或绕过外部管理授权。暂不发布生产版本；APP仍最后开发。
