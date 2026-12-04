# 第三代工具价值电商平台

研发分支：`dev/initial-homepage`。45 天目标研发周期。

## 研发交接入口（每次启动先读）

- [总研发计划](docs/development/MASTER_PLAN.md) · [45 天进度表](docs/development/DEVELOPMENT_SCHEDULE.md) · [技术栈](docs/development/TECH_STACK.md)
- [数据库设计](docs/development/DATABASE_DESIGN.md) · [API 设计](docs/development/API_DESIGN.md) · [CI/CD 计划](docs/development/CI_CD_PLAN.md)
- [平台后台](docs/development/admin-console/STATUS.md) · [商家工作台](docs/development/merchant-workbench/STATUS.md) · [后端](docs/development/backend/STATUS.md) · [服务商](docs/development/provider-workbench/STATUS.md) · [消费者 APP](docs/development/consumer-app/STATUS.md)

## 新窗口接续 Prompt（复制给下一窗口）

> 继续价值电商项目研发。仓库 2111854296/value-ecommerce，授权账户 2111854296，研发分支 dev/initial-homepage。先读取 README.md、docs/development/MASTER_PLAN.md、TECH_STACK.md、DEVELOPMENT_SCHEDULE.md、DATABASE_DESIGN.md、API_DESIGN.md、CI_CD_PLAN.md 和各研发线 STATUS.md / NEXT_TASKS.md。实时查询分支 HEAD、最近实际被测 Commit、CI Run ID、Job ID 及真实日志。当前顺序：优先数据库/API 设计、平台管理后台（按已确认 UI）、商家工作台，再核心业务和服务商，消费者 uni-app 最后开发。管理端 React + Ant Design，服务端 ThinkPHP 8.1，MySQL 5.7，前后端 API 分离。严格按客户已确认需求和任务编号推进；不能自行假定业务公式。仅操作本项目，刷新有效授权连接，不重复运行中的任务，不虚报，不把保密方案、凭据或真实客户数据写入公开仓库。CI 失败分析修复重测，CI 成功后保存证据并按计划继续。每次完成任务更新对应 STATUS、NEXT_TASKS、MASTER_PLAN 和进度表，更新本 README 交接入口。窗口不足时先将真实进度、阻塞、下一步落库并核验，再交接；已完成全部研发目标后停止。

## 最新已验证研发进度

已验证研发 Commit `f4a22af1b8203a90a2dd0ec36e1a0c47e68b8fa7`，[Foundation CI Run 47362247985](https://github.com/2111854296/value-ecommerce/actions/runs/47362247985)，2026-12-04 15:13 UTC，completed/success（3/3 Job）。
平台后台、商家工作台构建及菜单结构测试通过，MySQL 5.7.44 首批六表迁移及约束测试通过。尚未实现真实业务 API/权限，未部署后台。下一步：数据库完整设计、ThinkPHP 基础工程、后台浏览器验收和依赖锁定。详细任务见进度表与各端档案。

## 代码分区

- apps/admin-console：平台管理后台
- apps/merchant-workbench：商家工作台
- apps/provider-workbench：服务商工作台
- apps/consumer-app：消费者 APP（最后开发）
- services/backend：统一 API、数据库设计与测试
- packages/shared：共享代码
- site：既有测试首页，不用业务原型替换

本仓库当前公开，保密需求在受控渠道核对。研发状态以最新真实测试证据为准，不能将原型当作正式功能。

## 当前接续任务
第二批：区域团队与商品库存基础迁移、ThinkPHP API 健康检查，Foundation CI 扩展为四个 Job，提交后实时检查 SHA、Run、Job 与日志，完成后更新各研发档案。下一步认证权限、数据库其余模块、后台浏览器/API 联调；APP 最后。不要把待验代码当成已完成。
