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
