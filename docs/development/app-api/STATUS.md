# C 线路实际状态

日期 2026-12-06。C HEAD 8a3e840918857ead7bfb5fceac2f0a77a26c1448，父基线 A 737ede27fed9fd70b77e67e37c73ef0f66aca66a；B 需求固定点 8a4bb80c781f27b3dee273e4c2584a3489424223。仅在 C 分支开发，未改 A/B。

## 已完成：C-01A

- ThinkPHP 自动加载 services/backend/src/route/ 中独立路由；新增 consumer.php、消费者健康控制器，不改 A 的公共 app.php 路由。
- GET /api/app/v1/health 返回 {"data":{"status":"ok","service":"consumer-api"}} 与 Cache-Control: no-store；拒绝任何查询参数，返回 422 VALIDATION_ERROR。健康响应不查询数据库或泄露配置。
- 未知 APP 路径及注册/登录路径当前均由 A 的 miss 规则以 404 NOT_FOUND 关闭。A 原 /api/v1/health 响应经 HTTP 回归保持不变。
- 新增 services/backend/contracts/consumer-app.openapi.json 与 C 专属 .github/workflows/consumer-api.yml。真实 CI 使用 PHP 8.3、ThinkPHP 8.1.4、独立 MySQL 5.7.44 服务并启动 HTTP 服务器验证响应和路由边界。
- 提交 8a3e840918857ead7bfb5fceac2f0a77a26c1448；[Run 47629027439](https://github.com/2111854296/value-ecommerce/actions/runs/47629027439)，Job 146017029543 成功。前置实现提交 5c225aa4a96e0a943a589608196f224b92b3a7f2 的 Run 47628844022 亦成功。CI 断言：C 健康成功及缓存头、未知 query 422、A 健康不变、未知及未启用认证路径 404；PHP lint、Composer 平台检查、OpenAPI JSON、MySQL 版本检查通过。

## 上游与未完成项

A 当前分支 HEAD ca3b896 尚无对应成功的 Foundation CI；最近可核实成功基线仍为 A 737ede27... / Run 47612344016。因此没有把未经验证的 A HEAD 合并进 C。B 当前 HEAD 为固定点 8a4bb80...，作为 UI 需求参考；当前 C 不导入 B 预览代码。数据库继承 A 的迁移文件，不新增或执行迁移。

C-01B 消费者鉴权、会话、注册/登录政策与双向 token 隔离均未实现。业务政策未确认前保持关闭；按 NEXT_TASKS 先核查 A 的账号与凭证策略并将阻塞项明确记录。商品、订单、支付、奖励等 API 均未实现。未部署生产、未做消费者 UI 或真机验收。
