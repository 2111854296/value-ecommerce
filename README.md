# 价值电商｜C 线路：消费者 APP 独立 API（Codex 研发入口）

2026-12-06 用户授权 C 线路消费者 API 研发。账户 2111854296，仓库 2111854296/value-ecommerce，分支 dev/c-app-api。此分支仅面向消费者 API，正式 APP UI 不在本分支开发。C-01A/01B 已实现健康、账号密码注册/登录/退出/身份接口、OpenAPI 与真实 HTTP/MySQL CI；认证默认关闭，未部署或升级数据库。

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

- A 线路：当前 HEAD [2f3d167787e742d67c5fc642fd4aa14d279b2eb9](https://github.com/2111854296/value-ecommerce/commit/2f3d167787e742d67c5fc642fd4aa14d279b2eb9)，[Foundation CI Run 47632277921](https://github.com/2111854296/value-ecommerce/actions/runs/47632277921) 成功。该提交更新商家商品草稿工作台及浏览器检查，不改 C 所用数据库 schema 或公共服务；C 父基线仍为 737ede27fed9fd70b77e67e37c73ef0f66aca66a。B HEAD 仍为 8a4bb80c781f27b3dee273e4c2584a3489424223。
- B 线路：design/b-ui，参考 Commit [8a4bb80c781f27b3dee273e4c2584a3489424223](https://github.com/2111854296/value-ecommerce/commit/8a4bb80c781f27b3dee273e4c2584a3489424223)；[B1–B8 UI 归档及审核状态](https://github.com/2111854296/value-ecommerce/blob/8a4bb80c781f27b3dee273e4c2584a3489424223/docs/development/consumer-app/design/b-ui/README.md)、[真实页面路由](https://github.com/2111854296/value-ecommerce/blob/8a4bb80c781f27b3dee273e4c2584a3489424223/apps/consumer-app/src/pages.json)。B 线当前包含 H5 预览实现，不等于真实 API、真机或生产验收；不合并其预览代码到 C。
- [用户确认的 APP 首页功能](docs/development/consumer-app/HOME_REQUIREMENTS.md) 仍为基准；B 图示数值及未确认规则均非正式业务规则。
- C 直接继承 A 的全部 SQL、核心服务及测试；不另造数据库，不复制账本，不独立修改公共迁移。

## 当前实施

入口按 [NEXT_TASKS](docs/development/app-api/NEXT_TASKS.md) 执行。C 当前 HEAD 735658251bbf4e517637bc7b47690b26462a37e7 的 [Consumer API CI Run 47631865670](https://github.com/2111854296/value-ecommerce/actions/runs/47631865670) 成功；认证功能及计数测试见 [Run 47631119444](https://github.com/2111854296/value-ecommerce/actions/runs/47631119444)。PHP 8.3/ThinkPHP 8.1.4、MySQL 5.7.44、OpenAPI 3 校验及真实 HTTP/认证边界通过。认证需显式设置 CONSUMER_AUTH_ENABLED=1，默认 503 关闭；协议同意存证尚未实现，生产和多实例启用尚未配置。C 只在本分支推进，不变更 A/B，不发布生产。

