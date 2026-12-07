# 给 Codex 的 C 线路交接 Prompt

## 2026-12-06 最新接续状态（覆盖下方较早状态记录）

截至 2026-12-07：A 分支 HEAD 已到 `ded4ba53ae1dfa11b2f89a9f2c65008345af962b`，Foundation CI Run 47737722053、Admin Preview Acceptance Run 47737722074 均成功。A 现在有仅管理员使用的商品列表 `/api/v1/admin/products/v2/expanded`、详情和正式关联图片读取；这些不属于消费者商品目录，目录读取服务也明示 SKU 价/库存登记不等于可售。商品接入请求 [issue #1](https://github.com/2111854296/value-ecommerce/issues/1) 仍 open、无回复。生产 C APP API 路由 `/health`、`/products`、`/auth/me`、`/orders` 复查仍为 Nginx 404；静态前端上线不等于 PHP API 上线。

C 当前源码 HEAD `67f5d635e39f7f32c7df6adef863461b231419db`，前端/API 实现基线 `b690dff7dfc914fa63818bf26747d904c5fa5a9b`（修正提交 `9b541de`、`73851b3`、`d1fb196` 均包含）。[Consumer API CI Run 47643845461](https://github.com/2111854296/value-ecommerce/actions/runs/47643845461) 成功，Node/H5 Job 146064125178 与 API Job 146064124971 均通过；订单列表/详情隔离由隔离 MySQL 5.7.44 上 65 次消费者启用态真实 HTTP 断言覆盖，总计 76 个 C HTTP 请求通过。文档更新 CI Run 47644054598 也成功。

用户指出首页视觉未对齐参考图，重点为顶部品牌区及搜索栏须在红色渐变背景内。C 前端设置红色浏览器 theme color、红色渐变 sticky masthead；[部署 Run 47644133744](https://github.com/2111854296/value-ecommerce/actions/runs/47644133744) 的 build/deploy/public Chromium Jobs 146065062342/146065206209/146065312839 均成功，滚动后头部仍在顶部且保留渐变的验收已通过；最新静态页面已更新在网站根首页。

H5 已修复浏览器环境没有 `uni.request` 时的 TypeError，采用同源 fetch/sessionStorage；登录调用 C `/auth/login` + `/auth/me`。登录态后可进入仅本人订单列表/详情。注册仍因服务协议/隐私政策文本未发布而禁用。部署后复查公网 `/api/app/v1/health`、`/auth/me`、`/products`、`/orders` 仍由 Nginx 返回 404，因此生产注册登录并未跑通，PHP API 未部署、认证仍默认关闭；本次只授权静态站点更新，不擅自部署/启用 PHP API。

C 未实现 `/products` 后端。A 当前 HEAD `240fe4f4263b83883fb82d8c6f995870b05ef2b7` 已实时核对，改动为 Admin 用户业务记录和资产读取，不包含消费者正式可售 predicate 或公开媒体投影。用户已同意 A 线开放消费者正式商品；已创建 [A 线商品目录任务 #1](https://github.com/2111854296/value-ecommerce/issues/1)，等待 A 确认谓词、字段和安全图片来源并真实验收，不能用后台草稿冒充真实商品。B HEAD `8a4bb80c781f27b3dee273e4c2584a3489424223`。

继续价值电商 C 线路独立 APP API 研发。仓库 2111854296/value-ecommerce，账户 2111854296（不是 trade3403），分支 dev/c-app-api。A 正式研发 dev/initial-homepage、B UI design/b-ui 并行，禁止修改或强推 A/B、master，禁止操作其他项目。先读取本 README、AGENTS、docs/development/app-api 下全部文档，A 总计划 MASTER_PLAN.md、TECH_STACK.md、DEVELOPMENT_SCHEDULE.md、DATABASE_DESIGN.md、API_DESIGN.md、CI_CD_PLAN.md、backend STATUS/NEXT_TASKS、consumer-app HOME_REQUIREMENTS.md 和 B 固定版本 UI README/pages.json。实时获取 A/B/C HEAD、最近实际受测 SHA、CI Run/Job 及必要日志，按 SYNC_CI_PLAN 同步。初始 A 737ede27fed9fd70b77e67e37c73ef0f66aca66a（Foundation 47612344016 成功），B 8a4bb80c781f27b3dee273e4c2584a3489424223。本分支已有完整继承的 27 份 SQL、A 核心业务源码及测试，不重新设计数据库；DATABASE_SYNC 有全量迁移与字段字典链接。 

任务：C 只实现消费者 APP 的 /api/app/v1/ 独立路由、控制器、消费者鉴权、权限隔离、限流、OpenAPI、真实 HTTP/MySQL 5.7 自动化及联调说明。ThinkPHP 8.1，复用 A 已授权领域服务，严禁调用后台 API、复用管理员 token、重复实现账本/库存/支付、直接改公共表或自行假定业务公式。单独 route 文件，若框架必须接入统一入口只做最小挂载并保持 A 全量回归。数据库共享 schema，开发/CI 各自隔离库。用户 ID 从会话推导，严格作用域及字段白名单。照片只存路径及元数据，不泄露私有路径。消费 API 可以先行，但不在 C 写消费者 UI、合并 B 预览或提前发布。正式注册/商品发布/支付、券、贡献值、职级、激励、第三方、礼包等政策未确认时保持关闭并记录依赖；不得写保密方案、凭据、真实客户数据到公开仓库。

用户在 2026-12-06 明确要求登录和商品信息接入消费者 APP；该最新授权覆盖上文“C 不写消费者 UI”的旧范围。只在 C 分支集成已提交的 B uni-app 页面，不写回 B、不复制 B 未提交文件。认证必须保持默认关闭，注册页面在协议/隐私政策版本未发布前不得提交。商品 UI 可先连接独立客户端与待接入状态，但后端商品公开目录继续遵守 C-02：只有 A 明确正式可售谓词与字段投影后才实施，不能猜状态或从商家草稿读数据。

最新消费者前端提交 b33a321bb3e6fca58c7161d44cbaba4de941033c；Run 47636924594 的 consumer-app 与 consumer-api jobs 均成功。A 当前 HEAD 3460c8c1e4a2405618204f912e0cc33c533dd7f0 / Run 47635736470 成功，但该提交只更新商家草稿 UI 浏览器测试，C-02 商品规则仍未确认。B HEAD 8a4bb80c781f27b3dee273e4c2584a3489424223。只在 C 工作树提交。

用户于 2026-12-06 明确将消费者 APP 发布目标从 `/H5` 改为网站首页根路径，并授权发布到服务器。C 静态首页现已部署至既有 `https://b.aikissgo.com/`，C 发布提交 `37e57acdcfe61f8bd2f36592ae8ab57096dc5fc9` 的 Consumer API CI Run 47640366848 与首页部署 Run 47640446605 均成功；build/deploy/public-verification Jobs 146053384659/146053507223/146053600805 成功。公网浏览器在手机和桌面检查首页、图标资源、登录页、旧 `/admin/` 与 API 路由；未做真机验收。仅部署 C 分支静态资源及根 `index.html`，未改 Nginx 配置、后台/API 路由、A/B 分支或数据库；C PHP API 未部署，认证仍关闭，商品目录规则仍阻塞。

C-01A、C-01B 已完成；C-03 地址子项实现 SHA b160ed2fce0efc0027f321e5580fa271d84e2efb，测试修正 SHA 52d7043ec9975dabe5e7a1bc310c26720af617f5 的 Run 47634063139 成功。静态 C 首页部署提交 37e57acdcfe61f8bd2f36592ae8ab57096dc5fc9 的 CI Run 47640366848、部署 Run 47640446605 均成功，公网根路径已验收。A 当前 e82f7f3d 的商家私有图片候选后端通过 46 项图片检查；商家图片工作台 UI 的 Foundation Run 47633972590 未通过浏览器集成（Playwright inspector cache eviction）；这些都不提供消费者公开目录投影，C-02 继续阻塞。需要 A 确认正式可售目录来源/状态谓词；期间可做与其无依赖的 C-03 个人功能。先检查 CI，运行中不重复提交；失败分析、修复、重测。成功后更新 README、STATUS、NEXT_TASKS 与接口文档。记录实际 SHA、CI Run/Job、真实测试数、限制；不虚报。C 父基线为 737ede27fed9fd70b77e67e37c73ef0f66aca66a，B 当前 HEAD 8a4bb80c781f27b3dee273e4c2584a3489424223。只改 C；静态根首页授权已完成，PHP API 生产部署仍需另行评估，不启用认证或上线商品目录。
