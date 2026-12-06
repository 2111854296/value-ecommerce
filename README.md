# 价值电商｜C 线路：消费者 APP 独立 API（Codex 研发入口）

2026-12-06 用户授权 C 线路消费者 API 研发，并将消费者 APP 静态首页发布到既有网站根路径。账户 2111854296，仓库 2111854296/value-ecommerce，分支 dev/c-app-api。C HEAD `67f5d63` 已发布至 `https://b.aikissgo.com/` 根路径；部署 Run 47644133744 的构建、服务器 Runner 部署、公网 Chromium 验收均成功，首页红色 sticky 头部和请求兼容更新已生效。C HEAD `b690dff` 的 CI Run 47643845461 对登录态订单 API、本人隔离、Node/H5 与 PHP/OpenAPI/MySQL 5.7.44 真实 HTTP 测试成功。C PHP API 生产仍未部署，`/api/app/v1/*` 目前为 404；生产登录/注册没有跑通，认证默认关闭，注册 UI 等待协议/隐私文本。用户已同意 A 线开放正式消费者商品，已提交 [A 线商品目录任务 #1](https://github.com/2111854296/value-ecommerce/issues/1)；C 待 A 明确可售条件与公开投影后接入。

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

