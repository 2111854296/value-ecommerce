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

## 第三批 API-02A / DB-06A（已验证基础子任务）
新增 003 迁移：auth_credentials、auth_sessions、orders、order_items、order_status_events（累计 20 表、30 外键）；订单跨商家关联及幂等键负向测试。ThinkPHP 新增登录、退出、会话、平台用户/商家列表、商家门店/商品只读接口；密码哈希、随机 bearer token 的 SHA-256 存储、过期/撤销、账户失败锁定、服务端角色和商家范围校验。初版角色仅 platform-admin、merchant-owner、merchant-staff；不是完整 RBAC/菜单权限。真实 MySQL 5.7 隔离 CI，随机测试凭据，不接触生产数据。订单仅结构，无支付、履约或奖励执行。CI 已通过，后续需全局限流、凭据管理、密码重置、细粒度权限、浏览器接入及依赖锁定；未完成不得生产部署。

## 第三批验收结果（CI-03）
已验证研发 Commit `7d799a2f7522ce635787a91c6a75c17bebac547a`，[Foundation CI Run 47364919613](https://github.com/2111854296/value-ecommerce/actions/runs/47364919613)，2026-12-04 15:27 UTC，completed/success（4/4 Job）。

| Job | ID | 实际验证 |
|---|---|---|
| admin-build | 145151988422 | 菜单结构 1/1、Vite build 成功 |
| merchant-build | 145151988397 | 菜单结构 1/1、Vite build 成功 |
| database-migration | 145151988261 | MySQL 5.7.44 共20表、30外键，订单跨租户关系、幂等唯一键及前序迁移/库存回滚测试通过 |
| backend-api | 145151987919 | ThinkPHP 8.1.4、Composer audit 当时无已知漏洞、PHP lint、健康检查和404回归、29项真实HTTP认证及隔离测试、持久化撤销和账号锁定验证通过 |

API-02A：密码哈希登录、随机 bearer token 哈希存储、服务端平台/商家角色及归属校验、退出撤销和失败锁定。真实测试覆盖错误凭据、错误角色、伪造参数、跨商家/平台访问拒绝、双商家门店与商品隔离；当前只读列表最多100条。DB-06A：订单、明细、状态事件仅基础表及约束测试，未实现订单创建服务、支付、退款或资金流。CI 首轮成功，无重复运行。

未完成：完整RBAC菜单/权限矩阵、会话过期及角色实时撤销专项测试、全局限流、密码生命周期、安全审查、分页、API完整OpenAPI契约、依赖锁定及前端真实浏览器接入。环境变量配置的PDO用于本次ThinkPHP API数据库访问；没有生产数据库连接或部署。真实业务规则及合规事项必须确认后实施；APP最后。

下一批：API-02B 补充上述认证边界及契约，AD/MW-002A 平台/商家登录和只读真实列表、同源API客户端（令牌不持久化在localStorage）、浏览器端到端测试；继续订单服务设计及依赖锁定。禁止把演示仪表盘当成真实业务数据。
