# CI/CD 计划

第一批新增 Foundation CI（GitHub 托管 Ubuntu 环境，非生产 Runner）：admin-build、merchant-build、database-migration 三个独立 Job。仅在指定研发分支及相关路径变更时触发，权限 contents: read。前端先锁定直接依赖版本，CI 安装、测试菜单结构、构建；下一步提交经验证的 lockfile 并切换 npm ci，再补浏览器/接口测试。数据库使用一次性 MySQL 5.7 测试容器，不连接真实数据库。

Homepage CI 保持既有部署，触发路径限定 site/**，避免后台/数据库提交重跑源站部署。暂不将后台原型部署到域名。

后续按研发阶段逐步增加 provider-ci、backend-ci、app-ci、integration-ci、deploy-ci。发布只使用经验证构建物，独立批准、健康检查、回滚。每次检查真实 Run、Job、日志；失败修复，完成后落库。Foundation CI 首轮已成功；与历史首页 CI 区分。

## 首轮 Foundation CI 验证结果
已验证研发 Commit `f4a22af1b8203a90a2dd0ec36e1a0c47e68b8fa7`，[Foundation CI Run 47362247985](https://github.com/2111854296/value-ecommerce/actions/runs/47362247985)，2026-12-04 15:13 UTC，completed/success（3/3 Job）。

| Job | ID | 实际结果 |
|---|---|---|
| admin-build | 145142615095 | npm 安装、17 个一级菜单结构/键唯一性测试（1 个测试通过）、Vite build 成功 |
| merchant-build | 145142614964 | npm 安装、14 个一级菜单结构/键唯一性测试（1 个测试通过）、Vite build 成功 |
| database-migration | 145142614323 | MySQL 5.7.44 容器、6 张表、6 个外键、有效测试数据插入、拒绝无效外键及重复唯一键；API 草案 JSON 解析通过 |

CI 仅验证构建、菜单结构、基础迁移及 JSON 语法，不证明浏览器视觉、真实 API、认证、角色隔离、完整数据库设计或生产部署通过。外键 ERROR 1452、唯一键 ERROR 1062 是预期负向测试通过证据。前端构建有 Ant Design use client 忽略及大于 500 kB 分包警告；GitHub actions v4 的 Node 20 弃用警告。直接依赖已固定，但 lockfile 尚未提交。下一步：固化依赖、补浏览器测试及分包；继续 DB-04–18、ThinkPHP 基础工程、认证授权和 API 契约；涉及业务规则先私密核对。APP 暂缓。现有站点未重新部署，公网验收仍独立待验证。

## CI-02
Foundation CI 新增 backend-api job（PHP 8.3、Composer、ThinkPHP 8.1.4、依赖审计、lint 与 HTTP smoke test）；数据库 job 增加 002 迁移与跨归属关联和库存回滚测试。未通过不得宣称完成。现有首页部署不变。

## 第二批验收结果（CI-02）
已验证研发 Commit `101736f62e133df37f6d4dd7949129cd8ea520c4`，[Foundation CI Run 47363873000](https://github.com/2111854296/value-ecommerce/actions/runs/47363873000)，2026-12-04 15:21 UTC，completed/success（4/4 Job）。

| Job | ID | 实际验证 |
|---|---|---|
| admin-build | 145148300037 | 17 个一级菜单结构测试 1/1，Vite 编译成功 |
| merchant-build | 145148299550 | 14 个一级菜单结构测试 1/1，Vite 编译成功 |
| database-migration | 145148300217 | MySQL 5.7.44，001+002 共 15 表、21 外键，六类跨归属关系被拒绝，库存事务回滚，基础唯一键及外键测试、API JSON 解析通过 |
| backend-api | 145148300008 | PHP 8.3、ThinkPHP 8.1.4 安装与平台检查、Composer audit（当时未发现已知漏洞）、PHP lint、真实健康路由 HTTP 200 JSON、3 个未实现路由 HTTP 404 JSON |

上一轮 Run 47363272705 失败已修复：显式 CI 样本 ID，不再假定 AUTO_INCREMENT 无间隙；补 ThinkPHP 文件缓存、日志、无连接数据库配置及安全错误消息，使用测试专用 router。未放宽验收。最新 CI 证明基础框架与迁移约束，不证明完整业务、登录、实际 API 数据读取或生产上线。数据库仅在隔离容器测试，未连接生产数据库。未提交 Composer/npm lockfile；依赖锁定、前端真实浏览器验收、业务表、权限和 API 联调仍待开展。下一步优先认证与租户权限、管理端真实用户/商家查询、数据库订单基础设计；客户保密业务规则在私密渠道核对。APP 最后开发。

## 第三批 API-02A / DB-06A（待 CI）
新增 003 迁移：auth_credentials、auth_sessions、orders、order_items、order_status_events（累计 20 表、30 外键）；订单跨商家关联及幂等键负向测试。ThinkPHP 新增登录、退出、会话、平台用户/商家列表、商家门店/商品只读接口；密码哈希、随机 bearer token 的 SHA-256 存储、过期/撤销、账户失败锁定、服务端角色和商家范围校验。初版角色仅 platform-admin、merchant-owner、merchant-staff；不是完整 RBAC/菜单权限。真实 MySQL 5.7 隔离 CI，随机测试凭据，不接触生产数据。订单仅结构，无支付、履约或奖励执行。待验证后更新状态，后续需全局限流、凭据管理、密码重置、细粒度权限、浏览器接入及依赖锁定；未完成不得生产部署。
