# 给 Codex 的 C 线路交接 Prompt

继续价值电商 C 线路独立 APP API 研发。仓库 2111854296/value-ecommerce，账户 2111854296（不是 trade3403），分支 dev/c-app-api。A 正式研发 dev/initial-homepage、B UI design/b-ui 并行，禁止修改或强推 A/B、master，禁止操作其他项目。先读取本 README、AGENTS、docs/development/app-api 下全部文档，A 总计划 MASTER_PLAN.md、TECH_STACK.md、DEVELOPMENT_SCHEDULE.md、DATABASE_DESIGN.md、API_DESIGN.md、CI_CD_PLAN.md、backend STATUS/NEXT_TASKS、consumer-app HOME_REQUIREMENTS.md 和 B 固定版本 UI README/pages.json。实时获取 A/B/C HEAD、最近实际受测 SHA、CI Run/Job 及必要日志，按 SYNC_CI_PLAN 同步。初始 A 737ede27fed9fd70b77e67e37c73ef0f66aca66a（Foundation 47612344016 成功），B 8a4bb80c781f27b3dee273e4c2584a3489424223。本分支已有完整继承的 27 份 SQL、A 核心业务源码及测试，不重新设计数据库；DATABASE_SYNC 有全量迁移与字段字典链接。 

任务：C 只实现消费者 APP 的 /api/app/v1/ 独立路由、控制器、消费者鉴权、权限隔离、限流、OpenAPI、真实 HTTP/MySQL 5.7 自动化及联调说明。ThinkPHP 8.1，复用 A 已授权领域服务，严禁调用后台 API、复用管理员 token、重复实现账本/库存/支付、直接改公共表或自行假定业务公式。单独 route 文件，若框架必须接入统一入口只做最小挂载并保持 A 全量回归。数据库共享 schema，开发/CI 各自隔离库。用户 ID 从会话推导，严格作用域及字段白名单。照片只存路径及元数据，不泄露私有路径。消费 API 可以先行，但不在 C 写消费者 UI、合并 B 预览或提前发布。正式注册/商品发布/支付、券、贡献值、职级、激励、第三方、礼包等政策未确认时保持关闭并记录依赖；不得写保密方案、凭据、真实客户数据到公开仓库。

用户在 2026-12-06 明确要求登录和商品信息接入消费者 APP；该最新授权覆盖上文“C 不写消费者 UI”的旧范围。只在 C 分支集成已提交的 B uni-app 页面，不写回 B、不复制 B 未提交文件。认证必须保持默认关闭，注册页面在协议/隐私政策版本未发布前不得提交。商品 UI 可先连接独立客户端与待接入状态，但后端商品公开目录继续遵守 C-02：只有 A 明确正式可售谓词与字段投影后才实施，不能猜状态或从商家草稿读数据。

最新消费者前端提交 b33a321bb3e6fca58c7161d44cbaba4de941033c；Run 47636924594 的 consumer-app 与 consumer-api jobs 均成功。A 当前 HEAD 3460c8c1e4a2405618204f912e0cc33c533dd7f0 / Run 47635736470 成功，但该提交只更新商家草稿 UI 浏览器测试，C-02 商品规则仍未确认。B HEAD 8a4bb80c781f27b3dee273e4c2584a3489424223。只在 C 工作树提交。

用户于 2026-12-06 明确将消费者 APP 发布目标从 `/H5` 改为网站首页根路径，并授权发布到服务器。仅把 C 分支 uni-app 静态构建物放入版本化资源目录并切换根 `index.html`；使用现有 GitHub 项目 Runner，必须完成服务器前后 HTTP 和公网浏览器验收，失败则恢复旧首页。不得修改 Nginx 配置、后台/API路由、A/B 分支或数据库；该授权不包括部署 C PHP API、启用认证或开放注册。目标站点为既有 `https://b.aikissgo.com/`。

C-01A、C-01B 已完成；C-03 地址子项实现 SHA b160ed2fce0efc0027f321e5580fa271d84e2efb，测试修正 SHA 52d7043ec9975dabe5e7a1bc310c26720af617f5 的 Run 47634063139 成功。最终 C HEAD d167b4df3663d497abdacb9d600ff9ce4e02d651 / Run 47634337965 成功。A 当前 e82f7f3d 的商家私有图片候选后端通过 46 项图片检查；其新 UI 提交 0e6eaabd 的 Foundation Run 47633972590 未通过浏览器集成（Playwright inspector cache eviction），因此不视为完整验收；图片候选不提供消费者公开投影，C-02 继续阻塞。需要 A 确认正式可售目录来源/状态谓词；期间可做与其无依赖的 C-03 个人功能。先检查 CI，运行中不重复提交；失败分析、修复、重测。成功后更新 README、STATUS、NEXT_TASKS 与接口文档。记录实际 SHA、CI Run/Job、真实测试数、限制；不虚报。C 父基线为 737ede27fed9fd70b77e67e37c73ef0f66aca66a，B 当前 HEAD 8a4bb80c781f27b3dee273e4c2584a3489424223。只改 C。未获批准不合并、不部署生产。
