# 三线路同步、冲突处理与 CI

## 当前固定同步点
A 当前 HEAD e82f7f3df49821452fe36fabd018c0c72929a93f，Foundation Run 47633352419 completed/success；增商家图片候选 upload/list/private content 路由与租户/审计控制，backend-api-v2 146030755044 图片默认关闭及 46 检查通过，browser-integration-v2 146030754948 143 Chromium 与 68 服务商隔离断言通过。C 父基线仍为 737ede27fed9fd70b77e67e37c73ef0f66aca66a。该候选为商家工作区内部使用，不是 consumer public media source；C 不引入其商家路径，C-02 仍因缺正式公开目录/图片投影而阻塞。B 当前 HEAD 8a4bb80c781f27b3dee273e4c2584a3489424223，不导入预览源码。C 地址代码 SHA b160ed2fce0efc0027f321e5580fa271d84e2efb 的 [Run 47633131992 / Job 146030029538](https://github.com/2111854296/value-ecommerce/actions/runs/47633131992/job/146030029538) 成功；研发文档提交 067ef66a4ac69ce35597f2391f87f60522ed1701 的 Run 47633462791 / Job 146031093747 和元数据提交 d8c405c9f8f42dd5991245c5f1b30ee5888a3318 的 Run 47633610653 / Job 146031543179 也通过完整 CI。地址代码在 PHP 8.3、ThinkPHP 8.1.4、MySQL 5.7.44、OpenAPI 3 下有真实 HTTP 67 请求（健康 5、默认关闭 4、启用 58），地址归属/并发默认/归档及认证数据库断言通过；CI 在隔离库执行 001–015 + 候选 016。

## 每次 Codex 启动
1. 只使用 2111854296/value-ecommerce 的 dev/c-app-api。确认授权身份、git status、三线远程 HEAD、运行中的 CI；不重复提交；不使用历史授权连接或误操作别的仓库。
2. git fetch origin dev/initial-homepage design/b-ui dev/c-app-api；检查 git log、git diff 上次 A 基线..新 A HEAD 的 database、src/app、route、contracts、tests、docs；核验 A 最近真实受测 commit 与 CI，不盲接失败 commit。B 页面/需求差异用固定提交读取，不将整个设计分支 merge 进 C。
3. A 可继续并行研发。C 经核验在自身分支采用正常 merge 或团队批准方式同步 A 成功基线，保留 C README/AGENTS/独立文件；不 force push、不改 A/B ref、不重写共同历史。若 A 与 C 共同文件冲突，停止自动覆盖、列出差异与 A 协调；旧路由或服务签名更改必须验证。B 新页面仅更新需求映射、契约，不复制图片或预览代码，除非负责人明确要求。
4. 每次同步记录 A/B 新 SHA、SQL 增删/字段差异、公共方法/授权变化、受影响的 C API、测试及未决事项，更新 DATABASE_SYNC、FUNCTION_API_MATRIX、BUSINESS_LOGIC、STATUS、NEXT_TASKS、README。数据库 schema 以 A 实际 SQL 为唯一源；C 不直接 ALTER/CREATE 公共正式表，不自行分配迁移号或生产迁移。
5. C 每一批独立提交并运行 C CI，若失败先定位修复重测；运行中查询不重复提交；通过后记录真实证据再继续。仅文档可 [skip ci]，不得用于跳过实际代码测试。必要公共改动需完整 A 回归、独立 C CI，最终联调在受控环境由项目负责人审核。
6. 合并回 A/发布必须由负责人确认；先提交 PR 供审查，不擅自合并或部署。A/B/C 使用同一业务数据库 schema，但开发/CI 各自独立库；生产预览/正式库均禁止 C 自行操作。未完成视觉、支付/账务、审批、外部授权保持明确待验。

## A 变更请求模板
C 任务、当前 A SHA、所需公共表/字段/索引/服务接口、现状、业务需求来源、向后兼容影响、授权/租户范围、迁移与回滚、测试用例、是否阻塞、A 审批/交付 SHA。未回复前记录 BLOCKED，并进行不依赖该改动的已确认任务。
