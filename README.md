# 价值电商｜C 线路：消费者 APP 独立 API（Codex 研发入口）

2026-12-06 用户授权准备 C 线路交接。账户 2111854296，仓库 2111854296/value-ecommerce，分支 dev/c-app-api。此分支仅面向消费者 API，正式 APP UI 不在本分支开发。当前仅需求、数据库与研发规范同步，未实现 APP API、未执行本分支 CI、未部署或升级数据库。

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

- A 线路：dev/initial-homepage，受测 Commit [737ede27fed9fd70b77e67e37c73ef0f66aca66a](https://github.com/2111854296/value-ecommerce/commit/737ede27fed9fd70b77e67e37c73ef0f66aca66a)；[Foundation CI 47612344016](https://github.com/2111854296/value-ecommerce/actions/runs/47612344016) 成功，9 Job 成功、1 条件跳过。A 线原始 [README](https://github.com/2111854296/value-ecommerce/blob/737ede27fed9fd70b77e67e37c73ef0f66aca66a/README.md) 与 [总计划](docs/development/MASTER_PLAN.md)、[技术栈](docs/development/TECH_STACK.md)、[进度表](docs/development/DEVELOPMENT_SCHEDULE.md)、[数据库设计](docs/development/DATABASE_DESIGN.md)、[API 设计](docs/development/API_DESIGN.md)、[CI/CD](docs/development/CI_CD_PLAN.md) 全部继承，均保留。
- B 线路：design/b-ui，参考 Commit [8a4bb80c781f27b3dee273e4c2584a3489424223](https://github.com/2111854296/value-ecommerce/commit/8a4bb80c781f27b3dee273e4c2584a3489424223)；[B1–B8 UI 归档及审核状态](https://github.com/2111854296/value-ecommerce/blob/8a4bb80c781f27b3dee273e4c2584a3489424223/docs/development/consumer-app/design/b-ui/README.md)、[真实页面路由](https://github.com/2111854296/value-ecommerce/blob/8a4bb80c781f27b3dee273e4c2584a3489424223/apps/consumer-app/src/pages.json)。B 线当前包含 H5 预览实现，不等于真实 API、真机或生产验收；不合并其预览代码到 C。
- [用户确认的 APP 首页功能](docs/development/consumer-app/HOME_REQUIREMENTS.md) 仍为基准；B 图示数值及未确认规则均非正式业务规则。
- C 直接继承 A 的全部 SQL、核心服务及测试；不另造数据库，不复制账本，不独立修改公共迁移。

## 立即开始

复制 [CODEX_HANDOFF.md](docs/development/app-api/CODEX_HANDOFF.md) 给 Codex。先核对三条分支 HEAD、基线实际测试和仓库权限；按 NEXT_TASKS 从 C-01 开始。APP URL 命名空间采用 /api/app/v1/；独立路由文件、控制器、鉴权、限流及 OpenAPI，调用 A 公共服务，严禁使用后台接口给消费者。C 的入口仅在本分支覆盖 A 原来“APP 最后开发”的限制：允许提前开发独立 APP API，不提前合并或发布消费者 UI，不变更 A/B 线路。未经批准的资金、业务公式、生产迁移和第三方接入保持关闭。

