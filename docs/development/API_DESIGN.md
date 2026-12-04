# API 设计 V0.1（草案）

ThinkPHP 8.1 API；前后端分离。统一 /api/v1；JSON；HTTPS；鉴权及权限在服务端实施，前端不直连数据库。初始只读仪表盘契约见 services/backend/contracts/dashboard.openapi.json。

- 角色从服务端会话/令牌解析，不接受客户端自报权限。
- 商家接口按服务端核实的 merchant_id 范围查询，用户不能越权传入其他商家。
- 平台管理员 API 与商家 API 独立权限；默认拒绝。
- 响应约定：data，错误 code/message/request_id；HTTP 401/403/422/429/500 语义明确。
- 时间范围使用 from/to，UTC，金额使用十进制字符串；数量整数；指标定义和口径需在业务实现前确认。
- 当前 UI 使用明确标注的固定演示数据；不连接假 API、不宣称已授权或已联调。
- 后续实现身份认证、分页、幂等、审计、接口测试，按已批准需求逐项扩展。不得在公开契约写入客户保密规则。

## 草案校验
已验证研发 Commit `f4a22af1b8203a90a2dd0ec36e1a0c47e68b8fa7`，[Foundation CI Run 47362247985](https://github.com/2111854296/value-ecommerce/actions/runs/47362247985)，2026-12-04 15:13 UTC，completed/success（3/3 Job）。
Job 145142614323 仅验证 dashboard.openapi.json 为合法 JSON；尚未执行 OpenAPI 语义校验或真实 HTTP API 测试。ThinkPHP 服务未初始化。

## API-01A 基础服务
采用 ThinkPHP 8.1.4 / PHP 8.3 独立工程 services/backend/src；GET /api/v1/health 返回服务状态 JSON，不暴露凭据。尚未实现的 dashboard 及其他路由返回 404；未实现鉴权，不开放真实数据或写入。CI 安装依赖、审计、PHP lint、真实 HTTP 200/404 测试通过。后续实现认证、角色范围、数据库读取和 API 契约联调。

## API-01A 测试结果
已验证研发 Commit `101736f62e133df37f6d4dd7949129cd8ea520c4`，[Foundation CI Run 47363873000](https://github.com/2111854296/value-ecommerce/actions/runs/47363873000)，2026-12-04 15:21 UTC，completed/success（4/4 Job）。
Job 145148300008：PHP 8.3、ThinkPHP 8.1.4、依赖审计及 lint 通过；GET /api/v1/health 200 JSON；两个未实现 dashboard 及不存在接口均返回 404 JSON。尚未配置数据库连接、认证、权限或业务 API；下一阶段 API-02。

## 第三批 API-02A / DB-06A（待 CI）
新增 003 迁移：auth_credentials、auth_sessions、orders、order_items、order_status_events（累计 20 表、30 外键）；订单跨商家关联及幂等键负向测试。ThinkPHP 新增登录、退出、会话、平台用户/商家列表、商家门店/商品只读接口；密码哈希、随机 bearer token 的 SHA-256 存储、过期/撤销、账户失败锁定、服务端角色和商家范围校验。初版角色仅 platform-admin、merchant-owner、merchant-staff；不是完整 RBAC/菜单权限。真实 MySQL 5.7 隔离 CI，随机测试凭据，不接触生产数据。订单仅结构，无支付、履约或奖励执行。待验证后更新状态，后续需全局限流、凭据管理、密码重置、细粒度权限、浏览器接入及依赖锁定；未完成不得生产部署。
