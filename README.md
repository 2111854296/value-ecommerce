# 第三代工具价值电商平台

研发分支：`dev/initial-homepage`。45 天目标研发周期。

## 研发交接入口（每次启动先读）

- [总研发计划](docs/development/MASTER_PLAN.md) · [45 天进度表](docs/development/DEVELOPMENT_SCHEDULE.md) · [技术栈](docs/development/TECH_STACK.md)
- [数据库设计](docs/development/DATABASE_DESIGN.md) · [API 设计](docs/development/API_DESIGN.md) · [CI/CD 计划](docs/development/CI_CD_PLAN.md)
- [平台后台](docs/development/admin-console/STATUS.md) · [商家工作台](docs/development/merchant-workbench/STATUS.md) · [后端](docs/development/backend/STATUS.md) · [服务商](docs/development/provider-workbench/STATUS.md) · [消费者 APP](docs/development/consumer-app/STATUS.md)

## 新窗口接续 Prompt（复制给下一窗口）

> 继续价值电商项目研发。仓库 2111854296/value-ecommerce，授权账户 2111854296，研发分支 dev/initial-homepage。先读取 README.md、docs/development/MASTER_PLAN.md、TECH_STACK.md、DEVELOPMENT_SCHEDULE.md、DATABASE_DESIGN.md、API_DESIGN.md、CI_CD_PLAN.md 和各研发线 STATUS.md / NEXT_TASKS.md。实时查询分支 HEAD、最近实际被测 Commit、CI Run ID、Job ID 及真实日志。当前顺序：优先数据库/API 设计、平台管理后台（按已确认 UI）、商家工作台，再核心业务和服务商，消费者 uni-app 最后开发。管理端 React + Ant Design，服务端 ThinkPHP 8.1，MySQL 5.7，前后端 API 分离。严格按客户已确认需求和任务编号推进；不能自行假定业务公式。仅操作本项目，刷新有效授权连接，不重复运行中的任务，不虚报，不把保密方案、凭据或真实客户数据写入公开仓库。CI 失败分析修复重测，CI 成功后保存证据并按计划继续。每次完成任务更新对应 STATUS、NEXT_TASKS、MASTER_PLAN 和进度表，更新本 README 交接入口。窗口不足时先将真实进度、阻塞、下一步落库并核验，再交接；已完成全部研发目标后停止。

## 最新已验证研发进度

已验证研发 Commit `101736f62e133df37f6d4dd7949129cd8ea520c4`，[Foundation CI Run 47363873000](https://github.com/2111854296/value-ecommerce/actions/runs/47363873000)，2026-12-04 15:21 UTC，completed/success（4/4 Job）。
数据库累计 15 表、21 外键、六类跨范围关联拒绝、库存回滚通过；ThinkPHP 8.1.4 健康接口真实 HTTP 200、未实现接口 404，平台后台与商家构建通过。下一步：认证、服务端租户权限、用户/商家查询 API、订单基础表、依赖锁定及后台浏览器测试。仍未部署业务系统。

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
第二批已验收，先读进度表和各端 STATUS/NEXT_TASKS。下一阶段 API-02 认证、角色及租户权限、真实数据访问和测试；DB-06 订单基础表设计；平台和商家后台接入已验证接口并进行浏览器验收。APP 最后。历史失败及修复见 backend/STATUS.md 和 DEVELOPMENT_SCHEDULE.md。

## 第三批 API-02A / DB-06A（待 CI）
新增 003 迁移：auth_credentials、auth_sessions、orders、order_items、order_status_events（累计 20 表、30 外键）；订单跨商家关联及幂等键负向测试。ThinkPHP 新增登录、退出、会话、平台用户/商家列表、商家门店/商品只读接口；密码哈希、随机 bearer token 的 SHA-256 存储、过期/撤销、账户失败锁定、服务端角色和商家范围校验。初版角色仅 platform-admin、merchant-owner、merchant-staff；不是完整 RBAC/菜单权限。真实 MySQL 5.7 隔离 CI，随机测试凭据，不接触生产数据。订单仅结构，无支付、履约或奖励执行。待验证后更新状态，后续需全局限流、凭据管理、密码重置、细粒度权限、浏览器接入及依赖锁定；未完成不得生产部署。
