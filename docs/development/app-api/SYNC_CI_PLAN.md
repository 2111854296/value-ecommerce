# 三线路同步、冲突处理与 CI

## 当前固定同步点
A 最近成功验证基线 737ede27fed9fd70b77e67e37c73ef0f66aca66a：Foundation Run 47612344016 completed/success；backend-api-v2 Job 145964623336，browser-integration-v2 145964623331，browser-integration 145964623398，db-v2-upgrade-proof 145964623048（143 表/1407 列/279 外键）；9 成功、1 条件跳过。A 当前 HEAD ca3b896 尚无可核实的成功 Foundation CI，本轮未同步该未验证提交；C-01A 不改 A 公共服务或路由。B 当前 HEAD 8a4bb80c781f27b3dee273e4c2584a3489424223，仍作为 UI 需求参考，不导入预览源码。C 提交 8a3e840918857ead7bfb5fceac2f0a77a26c1448 的 Consumer API CI Run 47629027439 / Job 146017029543 成功：PHP 8.3、ThinkPHP 8.1.4、MySQL 5.7.44、OpenAPI JSON、健康接口 query validation 与实际 C/A HTTP 边界检查通过。

## 每次 Codex 启动
1. 只使用 2111854296/value-ecommerce 的 dev/c-app-api。确认授权身份、git status、三线远程 HEAD、运行中的 CI；不重复提交；不使用历史授权连接或误操作别的仓库。
2. git fetch origin dev/initial-homepage design/b-ui dev/c-app-api；检查 git log、git diff 上次 A 基线..新 A HEAD 的 database、src/app、route、contracts、tests、docs；核验 A 最近真实受测 commit 与 CI，不盲接失败 commit。B 页面/需求差异用固定提交读取，不将整个设计分支 merge 进 C。
3. A 可继续并行研发。C 经核验在自身分支采用正常 merge 或团队批准方式同步 A 成功基线，保留 C README/AGENTS/独立文件；不 force push、不改 A/B ref、不重写共同历史。若 A 与 C 共同文件冲突，停止自动覆盖、列出差异与 A 协调；旧路由或服务签名更改必须验证。B 新页面仅更新需求映射、契约，不复制图片或预览代码，除非负责人明确要求。
4. 每次同步记录 A/B 新 SHA、SQL 增删/字段差异、公共方法/授权变化、受影响的 C API、测试及未决事项，更新 DATABASE_SYNC、FUNCTION_API_MATRIX、BUSINESS_LOGIC、STATUS、NEXT_TASKS、README。数据库 schema 以 A 实际 SQL 为唯一源；C 不直接 ALTER/CREATE 公共正式表，不自行分配迁移号或生产迁移。
5. C 每一批独立提交并运行 C CI，若失败先定位修复重测；运行中查询不重复提交；通过后记录真实证据再继续。仅文档可 [skip ci]，不得用于跳过实际代码测试。必要公共改动需完整 A 回归、独立 C CI，最终联调在受控环境由项目负责人审核。
6. 合并回 A/发布必须由负责人确认；先提交 PR 供审查，不擅自合并或部署。A/B/C 使用同一业务数据库 schema，但开发/CI 各自独立库；生产预览/正式库均禁止 C 自行操作。未完成视觉、支付/账务、审批、外部授权保持明确待验。

## A 变更请求模板
C 任务、当前 A SHA、所需公共表/字段/索引/服务接口、现状、业务需求来源、向后兼容影响、授权/租户范围、迁移与回滚、测试用例、是否阻塞、A 审批/交付 SHA。未回复前记录 BLOCKED，并进行不依赖该改动的已确认任务。
