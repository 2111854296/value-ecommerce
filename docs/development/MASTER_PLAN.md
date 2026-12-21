# 价值电商研发总计划

## 2026-12-14 当前交付基准
当前总计划以 [V1.1交付路线](RELEASE_ROADMAP_V1.1.md) 为准；历史批次与验收记录保留。

更新日期：2026-12-04（UTC）。状态：P0 源站测试首页已部署，公网验收待完成；完整业务尚未开发。

## 研发交接入口

- [前端/UI状态](frontend-ui/STATUS.md) / [前端/UI下一步](frontend-ui/NEXT_TASKS.md)
- [后端状态](backend/STATUS.md) / [后端下一步](backend/NEXT_TASKS.md)

## 当前基线

最近已验证研发提交：`30106dfb64c681d934c3f86591eea5a59c4ea5b0`；[CI Run 47356530532](https://github.com/2111854296/value-ecommerce/actions/runs/47356530532)，Job `145122432433`，completed/success。2026-12-04 14:41 UTC 日志确认。此记录不等同于后续纯文档提交的 HEAD；接手时实时查询。
- 静态测试首页结构、内部锚点及 HTTP 临时预览通过。
- 独立 Nginx 8080 用户服务启动、配置检查及本机 HTTP 200、内容逐字节比较通过；已配置用户服务自动启动，未进行重启验收。
- 公网 HTTPS 尚无有效验收证据；需验证回源可达、TLS 有效、HTTP 200 且内容为本项目。
- 当前仅测试首页，不代表 APP、业务 API、数据库或支付系统完成。

## 已确认阶段规划

用户确认 45 天目标和执行顺序。以 [DEVELOPMENT_SCHEDULE.md](DEVELOPMENT_SCHEDULE.md) 为准：数据库/API、平台管理后台及商家优先，核心业务、服务商及第三方联调随后，消费者 APP 最后。UI 采用确认的深蓝侧栏、浅灰工作区、白卡片、指标、趋势、状态占比与待办表。正式规则在私密渠道核对。

[数据库设计](DATABASE_DESIGN.md) · [API 设计](API_DESIGN.md) · [CI/CD 计划](CI_CD_PLAN.md)。

## 每次研发必须执行的规范

1. 只操作本仓库和授权分支 dev/initial-homepage；本项目使用仓库所有者账户 2111854296，实时获取有效连接，授权错误刷新后重试；不得切换账户或项目。
2. 开始前读 README.md、总计划、TECH_STACK.md、DEVELOPMENT_SCHEDULE.md、DATABASE_DESIGN.md、API_DESIGN.md、CI_CD_PLAN.md 及各独立研发线 STATUS/NEXT_TASKS，查询实时 HEAD、对应 CI run、job、日志；避免重复提交正在运行的任务，发现并发变更先核对。
3. 按 NEXT_TASKS 中优先级推进；失败分析、最小修复、重新测试；完成以可复现的测试证据为准。
4. 每次实际研发或验收完成后，更新 MASTER_PLAN、DEVELOPMENT_SCHEDULE 的阶段状态以及对应 STATUS/NEXT_TASKS，并维护 README 交接入口；记录工作日期、已完成任务、被测 Commit SHA、CI Run ID、Job ID、实际测试及范围、失败原因、阻塞、下一步及风险。无 CI 则标明未运行/等待，不能编造。
5. 纯文档或未接入现有部署的目录骨架提交可使用 [skip ci]（须注明未测试） 避免重复部署；将最近已验证研发提交与当前分支 HEAD 区分，不要求文档记录自身 SHA。下一轮实时检查 HEAD。
6. 仅使用可信代码和已授权资源；不覆盖其他站点、不停止其他服务、不扩大权限、不绕过授权。不得记录密码、令牌、连接标识、内网敏感参数、客户保密资料或真实个人数据。公开仓库使用自托管 Runner 存在风险，建议经授权后转私有并限制运行来源。
7. 公网首页验收成功后停止首页上线专项任务，不等同于业务研发全部完成。完整研发任务全部完成后停止。
8. 上下文即将不足时先落库并核实提交，再给出交接 Prompt。新窗口从本目录恢复，无需重复已通过的工作。

## 新窗口交接 Prompt

读取本仓库 dev/initial-homepage 的 docs/development/MASTER_PLAN.md 、TECH_STACK.md 和各独立研发线的 STATUS.md、NEXT_TASKS.md。按当前授权账户查询真实 HEAD、CI、job、日志，依优先级继续。每次完成后更新对应文档，区分已验证、待验证、失败与阻塞；严禁虚报、泄露凭据或修改其他项目。

## 独立代码目录与研发线

| 代码目录 | 研发档案 |
|---|---|
| apps/consumer-app/ — 消费者 APP | [STATUS](consumer-app/STATUS.md) / [NEXT_TASKS](consumer-app/NEXT_TASKS.md) |
| apps/merchant-workbench/ — 商家工作台 | [STATUS](merchant-workbench/STATUS.md) / [NEXT_TASKS](merchant-workbench/NEXT_TASKS.md) |
| apps/provider-workbench/ — 服务商工作台 | [STATUS](provider-workbench/STATUS.md) / [NEXT_TASKS](provider-workbench/NEXT_TASKS.md) |
| apps/admin-console/ — 平台管理后台 | [STATUS](admin-console/STATUS.md) / [NEXT_TASKS](admin-console/NEXT_TASKS.md) |
| services/backend/ — 统一后端 | [STATUS](backend/STATUS.md) / [NEXT_TASKS](backend/NEXT_TASKS.md) |
| packages/shared/ — 共享组件 | [共享前端状态](frontend-ui/STATUS.md) |

本次已创建四个独立静态入口骨架及源码/测试目录，后端与共享目录为空骨架。各端正式技术栈已确认，具体依赖版本与运行环境待验证；独立源码目录不代表必须四个独立安装包。现有 site/index.html 及 CI 部署路径保持不变，平台及商家工程已接入独立 Foundation CI，尚未接入部署。历史 Homepage CI 仅证明原测试首页，最新 Foundation CI 覆盖首批管理端构建与数据库基础迁移。新窗口读取对应研发线文件，不要混写不同角色的代码或状态。公共进度仍更新总计划；前端共性工作更新 frontend-ui，角色工作更新对应独立档案。

## 已确认技术栈（2026-12-04）

**uni-app + React/Ant Design + ThinkPHP 8.1.x + MySQL 5.7，前后端分离、API 通信。** 正式约束见 [TECH_STACK.md](TECH_STACK.md)。本次只更新选型与任务档案；正式工程初始化、依赖及数据库测试待执行。未经用户批准不得更换框架或数据库主版本。

后台三端统一采用 React + Ant Design（antd），具体版本待初始化验证；消费者端 uni-app 保持不变。以 TECH_STACK.md 为技术选型基线。

## 正式启动（2026-12-04）
已确认研发顺序。首批提交平台后台、商家 React/Ant Design 仪表盘及菜单原型、MySQL 5.7 六表基础迁移草案、API 契约草案和独立 Foundation CI。首轮构建与基础数据库迁移 CI 已验证通过，尚无真实接口、权限、业务功能或部署验收。原首页不变；后台原型不对公网部署。APP 暂缓。README 已提供新窗口交接 Prompt。

## 首轮 Foundation CI 验证结果
已验证研发 Commit `f4a22af1b8203a90a2dd0ec36e1a0c47e68b8fa7`，[Foundation CI Run 47362247985](https://github.com/2111854296/value-ecommerce/actions/runs/47362247985)，2026-12-04 15:13 UTC，completed/success（3/3 Job）。

| Job | ID | 实际结果 |
|---|---|---|
| admin-build | 145142615095 | npm 安装、17 个一级菜单结构/键唯一性测试（1 个测试通过）、Vite build 成功 |
| merchant-build | 145142614964 | npm 安装、14 个一级菜单结构/键唯一性测试（1 个测试通过）、Vite build 成功 |
| database-migration | 145142614323 | MySQL 5.7.44 容器、6 张表、6 个外键、有效测试数据插入、拒绝无效外键及重复唯一键；API 草案 JSON 解析通过 |

CI 仅验证构建、菜单结构、基础迁移及 JSON 语法，不证明浏览器视觉、真实 API、认证、角色隔离、完整数据库设计或生产部署通过。外键 ERROR 1452、唯一键 ERROR 1062 是预期负向测试通过证据。前端构建有 Ant Design use client 忽略及大于 500 kB 分包警告；GitHub actions v4 的 Node 20 弃用警告。直接依赖已固定，但 lockfile 尚未提交。下一步：固化依赖、补浏览器测试及分包；继续 DB-04–18、ThinkPHP 基础工程、认证授权和 API 契约；涉及业务规则先私密核对。APP 暂缓。现有站点未重新部署，公网验收仍独立待验证。

## P1/P2 第二批研发
区域团队与商品库存 9 表迁移草案、ThinkPHP 8.1.4 API 健康检查及未实现路由拒绝代码已准备提交，扩展 Foundation CI 为四个 job。修复首轮失败后，第二批 CI 全部通过，见下列验收结果。框架依赖以 Composer 审计与实际运行结果为准；PHP 8.3 是本次 CI 测试基线，不更改生产服务器。真实认证、账务和完整业务仍未完成。

## CI-02 首轮失败与修复（待重测）
Commit `73974da8a368b875f951d72733f3c28947bf4c7b`，[Run 47363272705](https://github.com/2111854296/value-ecommerce/actions/runs/47363272705) completed/failure。admin-build 145146199132、merchant-build 145146199735 成功；database-migration 145146199795 在新增合法样本插入失败：前序预期拒绝的 INSERT 消耗 AUTO_INCREMENT，样本不能假定连续 ID。backend-api 145146199697 的 Composer 8.1.4 安装、平台检查、审计（未发现已知漏洞）及 PHP lint 通过，但 HTTP 失败，默认异常模板因 error_message 缺失对 null 调用 htmlentities，掩盖原始启动错误。经核对框架源码，Db 初始化需要 cache store；补文件缓存、日志及无连接数据库配置，固定项目根目录与测试 router，安全错误消息和 JSON 请求；修复样本显式 ID，不减少外键、回滚、HTTP 200/404 验收。下一次 CI 需确认根因修复，未通过前不标完成。

## 第二批验收结果（CI-02）
已验证研发 Commit `101736f62e133df37f6d4dd7949129cd8ea520c4`，[Foundation CI Run 47363873000](https://github.com/2111854296/value-ecommerce/actions/runs/47363873000)，2026-12-04 15:21 UTC，completed/success（4/4 Job）。

| Job | ID | 实际验证 |
|---|---|---|
| admin-build | 145148300037 | 17 个一级菜单结构测试 1/1，Vite 编译成功 |
| merchant-build | 145148299550 | 14 个一级菜单结构测试 1/1，Vite 编译成功 |
| database-migration | 145148300217 | MySQL 5.7.44，001+002 共 15 表、21 外键，六类跨归属关系被拒绝，库存事务回滚，基础唯一键及外键测试、API JSON 解析通过 |
| backend-api | 145148300008 | PHP 8.3、ThinkPHP 8.1.4 安装与平台检查、Composer audit（当时未发现已知漏洞）、PHP lint、真实健康路由 HTTP 200 JSON、3 个未实现路由 HTTP 404 JSON |

上一轮 Run 47363272705 失败已修复：显式 CI 样本 ID，不再假定 AUTO_INCREMENT 无间隙；补 ThinkPHP 文件缓存、日志、无连接数据库配置及安全错误消息，使用测试专用 router。未放宽验收。最新 CI 证明基础框架与迁移约束，不证明完整业务、登录、实际 API 数据读取或生产上线。数据库仅在隔离容器测试，未连接生产数据库。未提交 Composer/npm lockfile；依赖锁定、前端真实浏览器验收、业务表、权限和 API 联调仍待开展。下一步优先认证与租户权限、管理端真实用户/商家查询、数据库订单基础设计；客户保密业务规则在私密渠道核对。APP 最后开发。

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

## 第四批 AD/MW-002A（待 CI）
两个 React 管理端新增真实登录、退出、同源 API 客户端及内存会话；平台用户/商家列表与商家门店/商品列表接入已验证 API。列表只读，最多100条；其他菜单仍占位，仪表盘仍明确演示。新增 Chromium 与真实 ThinkPHP/MySQL 集成测试，覆盖双商家隔离、登录退出和刷新后内存令牌清除。新增 browser-integration Job。Vite proxy 仅开发/CI 使用，不修改生产 Nginx；依赖锁定和细粒度 RBAC 待后续。未通过 CI 前不得标完成。

## CI-04 首轮故障修复（重测待验）
Commit b41059d12a0a8d6457a586d9d2d6da6bd66c1a18，Run [47366017164](https://github.com/2111854296/value-ecommerce/actions/runs/47366017164)。admin-build 145155888039、merchant-build 145155888383、database-migration 145155888057、backend-api 145155888256 全部成功（29项HTTP、20表30外键回归）。browser-integration 145155887583 失败，日志：Playwright does not support chromium on ubuntu26.04-x64。仅将浏览器 Job 固定 Ubuntu 24.04，保留真实 Chromium/MySQL/ThinkPHP 测试，重测后再标记完成。

## 第四批修复后 CI 状态
研发 Commit `fdf3bcc941baf950a498cb6f277ff339c866ee93`，[Run 47366336306](https://github.com/2111854296/value-ecommerce/actions/runs/47366336306)：in_progress/pending。
- admin-build Job 145157015688: completed/success
- merchant-build Job 145157016141: completed/success
- database-migration Job 145157016220: completed/success
- browser-integration Job 145157016382: in_progress/pending
- backend-api Job 145157016491: completed/success
两端构建与菜单测试通过；数据库20表/30外键回归、后端29项HTTP认证回归通过。浏览器 Job 尚未完成，不能标记端到端验收通过。
第一次浏览器失败 Run 47366017164 已通过固定 Ubuntu 24.04 发起重测。接续窗口必须先查询 Run 47366336306 最终状态及浏览器日志，失败修复重测，成功才进入下一阶段；勿重复触发运行中的 CI。 仪表盘仍为演示，其余菜单功能尚未实现。未部署、未连接生产数据库，消费者APP最后开发。

## CI-04 第二次失败与修复
Run [47366336306](https://github.com/2111854296/value-ecommerce/actions/runs/47366336306) completed/failure，常规4项通过；browser-integration Job 145157016382 在 Chromium 启动成功后等待精确名称“登录”的按钮超时，未发送登录请求。源码使用 Ant Design 两字中文按钮自动插空格，推定可访问名称不匹配；本次为两端登录按钮显式 aria-label 且关闭自动插空格，退出/刷新按钮也明确可访问名称。浏览器测试仍使用精确角色名称、真实 API，增加登录 HTTP 200 断言和阶段日志。待新 CI 验证，不宣称已修复成功，不跳过浏览器测试。

## CI-04 第二次修复后检查
被测 Commit `7edd8b52fba24d92675096167dc00e9b684d5c60`，[Foundation CI 47368689431](https://github.com/2111854296/value-ecommerce/actions/runs/47368689431)：in_progress/pending。
- database-migration Job 145165388870: completed/success
- browser-integration Job 145165389348: in_progress/pending
- backend-api Job 145165389368: completed/success
- merchant-build Job 145165389547: completed/success
- admin-build Job 145165389578: completed/success
已检查构建与菜单测试、20表30外键和29项认证HTTP回归日志，均通过。浏览器仍待最终验收。 上轮 Run 47366336306 的浏览器失败在登录按钮定位，修复显式 aria-label、关闭中文自动插空格，增加真实HTTP 200断言。先检查本Run真实浏览器结果，失败继续修复重测，成功才进入下一批。禁止重复提交正在运行的任务。 未部署；仪表盘仍为演示，完整业务与权限尚未完成，APP最后研发。

## CI-04 第三次浏览器修复
Run [47368689431](https://github.com/2111854296/value-ecommerce/actions/runs/47368689431) completed/failure，4个回归Job通过。browser-integration Job 145165389348 的真实管理员登录 HTTP 200 已通过；随后精确菜单可访问名称“用户管理”定位超时。推定菜单图标名称混入可访问名称，给两端菜单图标设置 aria-hidden、菜单文本增加稳定 nav-<key> 测试标识，浏览器点击实际可见菜单标签并核对文本，保留真实API、真实数据库、列表内容/隔离、退出及会话清除断言。新CI待验，不跳过测试。

## 第四批菜单定位修复后 CI
被测 Commit `97e1b9d94b0229e21062b4a65dd7418679ce1abb`，[Foundation CI 47370162660](https://github.com/2111854296/value-ecommerce/actions/runs/47370162660)：in_progress/pending。
- merchant-build Job 145170575128: completed/success
- browser-integration Job 145170575489: in_progress/pending
- database-migration Job 145170575531: completed/success
- backend-api Job 145170575561: in_progress/pending
- admin-build Job 145170575760: completed/success
上一轮真实管理员登录已通过，菜单定位失败已提交修复。本轮浏览器最终结果待核实。 接续先检查本轮真实CI及浏览器日志；失败修复重测，成功再继续。禁止重复运行。 未部署生产环境。

## 第四批最终验收（CI-04）
已验证 Commit `97e1b9d94b0229e21062b4a65dd7418679ce1abb`，[Run 47370162660](https://github.com/2111854296/value-ecommerce/actions/runs/47370162660) completed/success，5/5 Job。browser-integration 145170575489：12项真实Chromium登录、列表、退出、双商家隔离、刷新清除内存会话检查通过。admin-build 145170575760、merchant-build 145170575128、database-migration 145170575531、backend-api 145170575561 均成功，20表30外键及29项HTTP回归通过。此前三轮浏览器故障已修复验证。仅完成登录与四个只读列表子任务，不代表业务全部完成。

## 第五批 API-02B1 / DB-06B1
研发 Commit `26fe45b4e0b9c5e98faaf20c851fbb01951bc96e`，[CI Run 47371852133](https://github.com/2111854296/value-ecommerce/actions/runs/47371852133)：in_progress/pending。
- backend-api Job 145176529752: completed/success
- browser-integration Job 145176530107: in_progress/pending
- merchant-build Job 145176530301: completed/success
- database-migration Job 145176530378: completed/success
- admin-build Job 145176530616: completed/success
服务端按当前数据库角色和商家归属逐请求计算明确权限；/auth/me 返回 permissions，平台和商家后台据此过滤已实现菜单。默认拒绝，保守初始权限：平台管理员用户/商家/订单只读，商家 owner 本商家门店/商品/订单只读，staff 门店/商品只读，订单权限暂不开放待业务确认；不提供权限修改接口。新增两端订单查询页面和API、精确金额字符串、商家范围隔离。增加会话过期、实时角色变更、禁用账号、staff 越权和浏览器权限测试。订单仅查询草稿及既有记录，不执行订单创建、付款、状态变更或奖励。全局限流、动态权限管理、完整菜单矩阵、依赖锁定、订单事务服务待后续。未部署。先核实本轮真实日志，失败修复重测，全部成功才继续，不重复运行。

## 第五批最终验收 CI-05
已验证代码 Commit `26fe45b4e0b9c5e98faaf20c851fbb01951bc96e`，[Run 47371852133](https://github.com/2111854296/value-ecommerce/actions/runs/47371852133) completed/success，5/5 Job。backend-api 145176529752：41项真实HTTP检查通过；browser-integration 145176530107：18项真实Chromium检查通过，覆盖管理员、两家商家、店员登录、订单列表与归属隔离、菜单授权、退出及会话检查。merchant-build 145176530301、database-migration 145176530378、admin-build 145176530616 均成功。第五批细粒度只读权限和订单查询子任务验收通过。店员暂不开放订单权限是保守初始设定，待业务确认。订单创建、状态写入、库存事务、支付、完整动态RBAC及生产部署仍未完成。下一批优先订单草稿创建、服务端金额计算、幂等与事务测试；不得自行假定支付或奖励规则。APP最后开发。

## 第六批 DB-06B2 订单草稿服务
被测 Commit `bc2a38dcf22d611ca530f73778f7776e1d9c3d06`，[Foundation CI 47373089977](https://github.com/2111854296/value-ecommerce/actions/runs/47373089977)：in_progress/pending。
- merchant-build Job 145180909090: completed/success
- browser-integration Job 145180909542: in_progress/pending
- backend-api Job 145180909735: completed/success
- database-migration Job 145180909859: completed/success
- admin-build Job 145180910047: completed/success
新增内部 OrderDraftService 和 004_order_draft_hash.sql，仍为20表、30外键。迁移新增可空请求指纹，兼容历史订单。服务端以商品 SKU 价格的整数分计算总额，写入订单、明细、创建事件；严格正整数数量、拒绝重复SKU、客户端价格及跨商家门店/SKU；事务中锁定商家和库存行，检查库存，不预占或扣减库存；失败回滚全部订单写入。相同幂等键/相同请求返回原单及原价，不同请求冲突；审计事件记录操作人。商家粒度锁暂用于串行化草稿创建，吞吐和并发压力未验证。内部服务仅可信调用，当前没有公开写入 API 或创建页面；买家授权、实际状态流转、库存预占与释放、支付、奖励规则待确认和后续实现。未修改生产环境。2026-12-04T16:11:54.0665552Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
接续首先核验本轮全部CI及真实日志，失败修复重测，成功继续订单授权接口及状态/库存事务设计；不重复提交运行中任务。APP最后开发。

## 第六批最终验收 CI-06
已验证代码 Commit `bc2a38dcf22d611ca530f73778f7776e1d9c3d06`，[Run 47373089977](https://github.com/2111854296/value-ecommerce/actions/runs/47373089977) completed/success，5/5 Job。backend-api 145180909735：41项HTTP认证及18项订单草稿真实MySQL检查通过；browser-integration 145180909542：18项真实Chromium通过；database-migration 145180909859：20表30外键及历史订单指纹兼容迁移成功；merchant-build 145180909090、admin-build 145180910047 成功。草稿内部服务验收，不代表订单交易上线。

## 第七批 DB-06B3a 库存预占及释放基础
被测 Commit `ef911a1bdc1f5aceb4ddf287c70f6b275039391b`，[Foundation CI 47374377488](https://github.com/2111854296/value-ecommerce/actions/runs/47374377488)：in_progress/pending。
- browser-integration Job 145185462591: in_progress/pending
- merchant-build Job 145185462972: completed/success
- backend-api Job 145185463087: completed/success
- database-migration Job 145185463170: completed/success
- admin-build Job 145185463234: completed/success
新增005迁移：inventory.reserved_quantity 与 order_stock_reservations（目标21表、32外键），保留既有物理库存。内部 OrderStockService 提供暂定技术状态 draft→reserved→cancelled，预占与释放、幂等状态事件、事务回滚、租户范围校验；草稿可用量改为实际库存减预占。新增两个独立PHP进程/数据库会话争抢有限库存测试。采用商家粒度串行锁，不代表高并发性能验收。内部调用前必须先完成买家同意、操作人授权；未开放写入API、不触发付款、发货、奖励或实扣库存。自动过期释放、完整状态规则、取消权限、订单详情及浏览器操作页面、真实授权和压力测试仍待确认或开发。
实际日志：
- 2026-12-04T16:18:51.0504022Z Auth HTTP: 41 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T16:18:51.2480100Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T16:18:51.4283357Z Order stock real MySQL: 20 checks passed (state, reservation, rollback, replay, concurrent sessions)
接续必须先核验本轮最终CI及日志，失败修复重测，成功继续；禁止重复触发。 APP最后，未部署生产。

## 第七批最终验收 CI-07
已验证代码 Commit `ef911a1bdc1f5aceb4ddf287c70f6b275039391b`，[Run 47374377488](https://github.com/2111854296/value-ecommerce/actions/runs/47374377488) completed/success，5/5 Job。backend-api 145185463087：41项HTTP认证、18项订单草稿、20项库存服务真实MySQL检查通过；browser-integration 145185462591：18项真实Chromium通过；database-migration 145185463170：21表32外键迁移成功；merchant-build 145185462972、admin-build 145185463234 成功。内部预占及释放子任务验收通过，不代表支付、发货或生产部署。

## 第八批 DB-06B3b1 订单详情及库存只读联调
被测 Commit `40318ebae41dfd042cd1a43cd3f0a626c3f265f8`，[Foundation CI 47377335449](https://github.com/2111854296/value-ecommerce/actions/runs/47377335449)：in_progress/pending。
- merchant-build Job 145195810512: completed/success
- database-migration Job 145195810890: completed/success
- admin-build Job 145195810978: completed/success
- browser-integration Job 145195811073: in_progress/pending
- backend-api Job 145195811317: completed/success
新增两端订单详情、历史价格快照、状态日志及库存预占明细抽屉；新增分类库存真实API与页面，显示物理数量、预占、可用量。订单详情沿用订单读取权限，商家必须由会话确定归属，跨商家返回404；库存权限仅平台管理员及商家负责人，店员暂不开放待确认。详情子表最多100条并显示截断提示，库存列表沿用100条上限，分页仍待开发。仅只读，不公开写入API，不接真实支付。未新增表。操作人个人信息不返回浏览器。
实际日志：
- 2026-12-04T16:34:25.0114886Z Auth HTTP: 57 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T16:34:25.2141206Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T16:34:25.3844546Z Order stock real MySQL: 20 checks passed (state, reservation, rollback, replay, concurrent sessions)
接续先核验本轮最终CI及日志，失败修复重测，全部成功才继续；禁止重复触发。 APP最后，未部署生产。

## 第八批最终验收 CI-08
已验证代码 Commit `40318ebae41dfd042cd1a43cd3f0a626c3f265f8`，[Run 47377335449](https://github.com/2111854296/value-ecommerce/actions/runs/47377335449) completed/success，5/5 Job。backend-api 145195811317：57项HTTP、18项订单草稿及20项库存真实MySQL检查通过；browser-integration 145195811073：24项真实Chromium通过；database-migration 145195810890：21表32外键迁移通过；merchant-build 145195810512、admin-build 145195810978 成功。订单详情和库存只读联调验收通过。

## 第九批 API 分页及 DB-06B3b2a 显式过期释放基础
被测 Commit `884f016fe1b597d45488ecd8cc69ebad2c32b9d0`，[Foundation CI 47380078962](https://github.com/2111854296/value-ecommerce/actions/runs/47380078962)：in_progress/pending。
- backend-api Job 145205495085: completed/success
- database-migration Job 145205495687: completed/success
- merchant-build Job 145205495729: completed/success
- browser-integration Job 145205495768: in_progress/pending
- admin-build Job 145205496165: completed/success
八类只读列表新增 page/page_size/total，按同一租户查询计算总数，固定排序；服务端最大100条/页、10000页，兼容原默认100条；两端真实分页控件与浏览器翻页测试。订单详情子表仍限制100条。新增006迁移，订单可空 reservation_expires_at 及范围索引，历史订单期限为NULL，不自动过期；内部预占服务接受明确UTC截止时间，expire动作核验到期、事务释放、幂等、日志，状态expired。暂定技术设计，无默认预占时长，无生产定时器、对外写入API或实际支付。操作者需可信调用方授权，买家授权、正式状态/期限、后台调度和跨状态竞态测试仍待确认；商家禁用后的清理策略需另定。未增加表，仍21表32外键。
实际日志：
- 2026-12-04T16:49:08.0045404Z Auth HTTP: 81 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T16:49:08.3700448Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T16:49:08.5805989Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
接续先核验本轮最终CI及日志，失败修复重测，全部成功才继续；禁止重复触发。 APP最后，未部署生产。

## 第九批最终验收 CI-09
已验证代码 Commit `884f016fe1b597d45488ecd8cc69ebad2c32b9d0`，[Run 47380078962](https://github.com/2111854296/value-ecommerce/actions/runs/47380078962) completed/success，5/5 Job。backend-api 145205495085：81项HTTP、18项订单草稿及30项库存真实MySQL检查通过；browser-integration 145205495768：25项真实Chromium通过；database-migration 145205495687：21表32外键和截止时间兼容迁移通过；merchant-build 145205495729、admin-build 145205496165 成功。服务端分页及内部到期释放子任务验收通过。

## 第十批 DB-07A 贡献值账户及流水基础
被测 Commit `a4b628aabe299cee6c592681f169815f051095de`，[Foundation CI 47382840000](https://github.com/2111854296/value-ecommerce/actions/runs/47382840000)：in_progress/pending。
- backend-api Job 145215232897: completed/success
- merchant-build Job 145215233406: completed/success
- admin-build Job 145215233530: completed/success
- database-migration Job 145215233561: completed/success
- browser-integration Job 145215233620: in_progress/pending
新增007迁移，contribution_accounts、contribution_entries（目标23表36外键）。账户区分用户与商家，内部服务校验唯一归属及启用状态；流水记录操作人、事件键、版本、变动及前后余额，按账户锁定事务，重复事件一致性校验，精确整数记账、负余额及溢出拦截、事务回滚、双会话并发、独立余额流水核对。整数单位及上限为暂定技术约束，非业务兑换比例。MySQL5.7不执行CHECK，归属排他由服务校验；应用流水只追加，生产数据库最小权限及防篡改需后续强化。内部调用必须先验证业务事件、主体和操作权限；没有公开余额变更接口、没有自动奖励、真实支付、券释放或兑现。已核对私有原方案，具体发放及释放规则需业务确认，不把原方案内容写入公开仓库。
实际日志：
- 2026-12-04T17:04:13.9966556Z Auth HTTP: 81 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T17:04:14.2109686Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T17:04:14.4159205Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T17:04:14.5642134Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T17:04:11.1395939Z Contribution ledger migration: 23 tables, 36 foreign keys
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续DB-08A；禁止重复提交。 APP最后，未部署生产。

## 第十批最终验收 CI-10
已验证代码 Commit `a4b628aabe299cee6c592681f169815f051095de`，[Run 47382840000](https://github.com/2111854296/value-ecommerce/actions/runs/47382840000) completed/success，5/5 Job。backend-api 145215232897：81项HTTP、18项订单草稿、30项库存、26项贡献值账务真实MySQL检查通过；browser-integration 145215233620：25项真实Chromium通过；database-migration 145215233561：23表36外键迁移通过；merchant-build 145215233406、admin-build 145215233530 成功。贡献值账户与流水基础子任务验收通过。

## 第十一批 DB-08A 代金券账户与生命周期草稿基础
被测 Commit `c7b4d973366a47ce2e5f4542093ac9ea8d770629`，[Foundation CI 47385616606](https://github.com/2111854296/value-ecommerce/actions/runs/47385616606)：in_progress/pending。
- admin-build Job 145225039932: completed/success
- backend-api Job 145225040163: completed/success
- database-migration Job 145225040298: completed/success
- browser-integration Job 145225040300: in_progress/pending
- merchant-build Job 145225040397: completed/success
新增008迁移，voucher_accounts、voucher_dispatch_batches、voucher_lifecycle_intents（目标26表42外键）。账户区分用户/商家，内部草稿服务记录派发批次与生命周期意图（派发、释放、确权、核销、销毁），校验合法主体、启用状态、幂等键及批次计划数量；批次计数与草稿写入同事务，双会话争抢有限计划容量测试及独立汇总核对。不变更真实余额，不实现实际发行、释放、兑现、转让、核销、销毁或上链，不开放HTTP写入和生产调度。整数单位、批次容量、生命周期草稿状态为技术暂定设计，不代表实际额度或业务政策；草稿不是正式券流水。调用方身份授权、正式规则/分配公式、执行及审计防篡改需另行确认，不在公开仓库复述私有方案。
实际日志：
- 2026-12-04T17:19:23.0432026Z Auth HTTP: 81 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T17:19:23.1862553Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T17:19:23.3271799Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T17:19:23.4808558Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T17:19:23.5454010Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T17:19:15.2724685Z Voucher foundation migration: 26 tables, 42 foreign keys
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十一批最终验收 CI-11
已验证代码 Commit `c7b4d973366a47ce2e5f4542093ac9ea8d770629`，[Run 47385616606](https://github.com/2111854296/value-ecommerce/actions/runs/47385616606) completed/success，5/5 Job。backend-api 145225040163：81项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划真实MySQL检查通过；browser-integration 145225040300：25项真实Chromium通过；database-migration 145225040298：26表42外键迁移通过；merchant-build 145225040397、admin-build 145225039932 成功。代金券账户与生命周期草稿基础子任务验收通过，未实际执行券业务。

## 第十二批 DB-07B/08B 账务和券草稿只读管理联调
被测 Commit `62db5bb7ac0cc456ae1d1f4b8cfe0aa4c63ffd92`，[Foundation CI 47388391323](https://github.com/2111854296/value-ecommerce/actions/runs/47388391323)：in_progress/pending。
- backend-api Job 145234819856: completed/success
- database-migration Job 145234820501: completed/success
- browser-integration Job 145234820586: in_progress/pending
- admin-build Job 145234820639: completed/success
- merchant-build Job 145234820731: completed/success
新增9个只读API：两端贡献值账户/流水、券账户/生命周期草稿，另平台派发批次草稿。平台管理员可查看合法归属的账户及相关记录；商家负责人仅能查看当前商家主体，不开放用户账户、全平台派发批次或操作人/事件键等内部信息；普通店员默认拒绝（暂定权限策略）。排除无主体或双主体异常账户；券意图/批次只读draft。分页统计同权限范围，整数余额及流水数量字符串化，前端明确标识内部单位、未执行草稿；暂无写入、现金兑换、真实派发、核销、销毁及上链。独立CI虚构账户读测试数据与专项事务测试数据隔离，在临时MySQL中按明确ID清理读测试夹具；生产数据库未连接。未新增表，仍26表42外键。
实际日志：
- 2026-12-04T17:34:45.7358549Z Auth HTTP: 124 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T17:34:45.8952039Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T17:34:46.0742856Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T17:34:46.2341282Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T17:34:46.3605771Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T17:34:43.7849070Z Voucher foundation migration: 26 tables, 42 foreign keys
接续先核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十二批最终验收 CI-12
已验证代码 Commit `62db5bb7ac0cc456ae1d1f4b8cfe0aa4c63ffd92`，[Run 47388391323](https://github.com/2111854296/value-ecommerce/actions/runs/47388391323) completed/success，5/5 Job。backend-api 145234819856：124项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划真实检查通过；browser-integration 145234820586：38项真实Chromium通过；database-migration 145234820501：26表42外键迁移通过；admin-build 145234820639、merchant-build 145234820731 成功。两端账务及券草稿只读管理子任务验收通过。

## 第十三批 DB-09A/10A 职级版本与商家审核草稿基础
被测 Commit `5eb3738618ff00fad762fd9401a61c0c25d3f5dd`，[Foundation CI 47391008196](https://github.com/2111854296/value-ecommerce/actions/runs/47391008196)：in_progress/pending。
- merchant-build Job 145244049844: completed/success
- database-migration Job 145244050432: completed/success
- browser-integration Job 145244050445: in_progress/pending
- backend-api Job 145244050562: completed/success
- admin-build Job 145244050572: completed/success
新增009迁移与内部 ReviewDraftService：rank_config_versions、rank_definitions、rank_review_requests、merchant_concession_drafts、merchant_tip_intents，目标31表52外键。八级标签及排序版本快照、晋升审核申请草稿、商家让利配置版本占位、订单关联打赏意图；版本指纹、幂等冲突、启用主体校验、商家复合外键隔离及事务回滚。专门对现有角色、订单、库存、贡献值和券表进行前后快照比较，防止草稿触发实际业务。具体职级标签采用CI合成数据，生产职级和配置未初始化；未存入具体门槛、费率、奖励公式或实际金额，无自动晋升、真实打赏、奖励发放、对外写入API或生产调度。当前让利配置只是版本草稿，非可执行的配置。需要确认规则、授权、审核流程、合规与审计防篡改；区域奖励及服务奖励明细暂未实现，不在公开仓库复述私有方案。
实际日志：
- 2026-12-04T17:49:19.3491536Z Review draft migration: 31 tables, 52 foreign keys
- 2026-12-04T17:49:29.6433124Z Auth HTTP: 124 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T17:49:29.8074376Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T17:49:29.9724462Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T17:49:30.2294386Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T17:49:30.3457916Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T17:49:30.4526142Z Review drafts real MySQL: 30 checks passed (rank versions, review drafts, tenant references, replay, no execution)
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十三批最终验收 CI-13
已验证代码 Commit `5eb3738618ff00fad762fd9401a61c0c25d3f5dd`，[Run 47391008196](https://github.com/2111854296/value-ecommerce/actions/runs/47391008196) completed/success，5/5 Job。backend-api 145244050562：124项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿真实检查通过；browser-integration 145244050445：38项真实Chromium通过；database-migration 145244050432：31表52外键；merchant-build 145244049844、admin-build 145244050572 成功。职级版本与商家审核草稿基础验收通过。

## 第十四批 DB-09B/10B 服务商网格与审核草稿只读联调
被测 Commit `fa0bb3ece4b7a19ccec32a8a73414f1be122c7cf`，[Foundation CI 47393675247](https://github.com/2111854296/value-ecommerce/actions/runs/47393675247)：in_progress/pending。
- merchant-build Job 145253393956: completed/success
- database-migration Job 145253394115: completed/success
- backend-api Job 145253394447: completed/success
- browser-integration Job 145253394459: in_progress/pending
- admin-build Job 145253394484: completed/success
新增7个只读API及管理列表：平台服务商列表（区域和团队数）、区域及上级编码、团队及上级/成员数、职级版本定义、晋升申请草稿；商家让利配置草稿与订单关联打赏意图。分页与统计同授权范围。平台范围由管理员权限约束；商家负责人只能读取会话归属商家草稿，普通店员默认拒绝，操作人及事件键不返回前端。职级、晋升、让利和打赏均显示未执行草稿；未配置正式职级、金额或比例，未执行任何奖励。服务商完整详情、区域树操作、团队归属变更、独立服务商工作台及正式审核/写入仍待开发。新增合成数据读测试夹具与专项测试数据隔离，未新增表，仍31表52外键；未接生产数据库。
实际日志：
- 2026-12-04T18:04:18.3684162Z Review draft migration: 31 tables, 52 foreign keys
- 2026-12-04T18:04:23.9945368Z Auth HTTP: 173 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T18:04:24.1965116Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T18:04:24.4047427Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T18:04:24.6135437Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T18:04:24.7570139Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T18:04:24.9333808Z Review drafts real MySQL: 30 checks passed (rank versions, review drafts, tenant references, replay, no execution)
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十四批最终验收 CI-14
已验证代码 Commit `fa0bb3ece4b7a19ccec32a8a73414f1be122c7cf`，[Run 47393675247](https://github.com/2111854296/value-ecommerce/actions/runs/47393675247) completed/success，5/5 Job。backend-api 145253394447：173项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿真实检查通过；browser-integration 145253394459：47项真实Chromium通过；database-migration 145253394115：31表52外键；merchant-build 145253393956、admin-build 145253394484 成功。服务商网格、职级及商家审核草稿只读管理验收通过。

## 第十五批 DB-11A/12A 任务与广告审核基础
被测 Commit `457fa5f53e1bb51bf4758a749698219d8eba81a2`，[Foundation CI 47396336973](https://github.com/2111854296/value-ecommerce/actions/runs/47396336973)：in_progress/pending。
- admin-build Job 145262737108: completed/success
- merchant-build Job 145262737184: completed/success
- browser-integration Job 145262737194: in_progress/pending
- database-migration Job 145262737303: completed/success
- backend-api Job 145262737522: completed/success
新增010迁移与内部 EngagementDraftService：task_definitions、task_submissions、ad_placements、ad_content_drafts、ad_review_requests、ad_view_reports，目标37表65外键。签到/浏览/分享任务定义草稿，用户提交证据哈希引用（unverified），广告位与商家广告内容版本草稿，唯一待审核申请（pending_review），观看证据引用（unverified）；主体启用校验、商家复合外键、事件幂等及冲突回滚。无公开写入路由，调用方必须先完成授权及同意；证据哈希不是任务完成或真实有效观看，不做点击生成、广告展示、计费、奖励、自动批准、真实内容抓取或实际投放。任务类别及状态为技术暂定，正式周期、有效证据标准、广告审核规则、用户隐私及反作弊、业务规则需确认；未写入私有方案的奖励参数。测试比较现有账务、券、订单、库存、角色表前后快照；仅使用CI合成数据，生产未连接。
实际日志：
- 2026-12-04T18:19:09.3438925Z Engagement draft migration: 37 tables, 65 foreign keys
- 2026-12-04T18:19:25.0662256Z Auth HTTP: 173 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T18:19:25.2042570Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T18:19:25.3277931Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T18:19:25.4645013Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T18:19:25.5504071Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T18:19:25.6560260Z Review drafts real MySQL: 30 checks passed (rank versions, review drafts, tenant references, replay, no execution)
- 2026-12-04T18:19:25.7275513Z Engagement drafts real MySQL: 32 checks passed (task drafts, unverified evidence, ad review, scope, replay, no execution)
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十五批最终验收 CI-15
已验证代码 Commit `457fa5f53e1bb51bf4758a749698219d8eba81a2`，[Run 47396336973](https://github.com/2111854296/value-ecommerce/actions/runs/47396336973) completed/success，5/5 Job。backend-api 145262737522：173项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿、32项任务广告草稿真实检查通过；browser-integration 145262737194：47项真实Chromium通过；database-migration 145262737303：37表65外键；merchant-build 145262737184、admin-build 145262737108 成功。任务及广告审核基础验收通过。

## 第十六批 DB-11B/12B 任务及广告只读管理联调
被测 Commit `e8ca6faa49066d8893187ed7bafaded27c461845`，[Foundation CI 47398966354](https://github.com/2111854296/value-ecommerce/actions/runs/47398966354)：in_progress/pending。
- admin-build Job 145271912488: completed/success
- browser-integration Job 145271912842: in_progress/pending
- backend-api Job 145271912892: in_progress/pending
- merchant-build Job 145271912925: completed/success
- database-migration Job 145271913123: completed/success
新增7个只读API及管理列表：平台任务配置草稿、待验证任务记录、广告位草稿、待审核申请、待验证观看记录；商家广告内容草稿及待验证观看记录。分页与计数同授权范围，商家仅可查看会话所属商家内容，普通店员默认拒绝；不返回商家观看用户身份、证据哈希、内部事件键或操作人。显示未申请审核/待审核/待验证，不将证据记录作为有效完成、曝光、投放、计费或奖励。平台任务证据只返回任务和用户公开编号，个人数据权限及留存策略仍需确认。测试合成夹具与专项事务隔离。未新增表，仍37表65外键；未接生产数据库。正式广告审核、任务完成验证、反作弊、写入权限、用户同意及奖励业务规则待确认。
实际日志：
- 2026-12-04T18:33:51.3900815Z Engagement draft migration: 37 tables, 65 foreign keys
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十六批最终验收 CI-16
已验证代码 Commit `e8ca6faa49066d8893187ed7bafaded27c461845`，[Run 47398966354](https://github.com/2111854296/value-ecommerce/actions/runs/47398966354) completed/success，5/5 Job。backend-api 145271912892：220项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿、32项任务广告草稿真实检查通过；browser-integration 145271912842：56项真实Chromium通过；database-migration 145271913123：37表65外键；merchant-build 145271912925、admin-build 145271912488 成功。任务和广告只读管理联调验收通过。

## 第十七批 DB-13A 短视频版本、商品关联与审核草稿基础
初始代码 Commit `befdc82a60831fd70c10c3e96ae6b23cc18330bc`，[CI 47401642212](https://github.com/2111854296/value-ecommerce/actions/runs/47401642212) completed/failure，4/5 Job。backend-api Job 145281323399 在并发视频版本重放时抛出 IDEMPOTENCY_CONFLICT（VideoDraftService.php:61），进程退出255。原因：先读取用户状态建立可重复读快照，后锁定读取版本，但商品关联使用普通快照读取，可能看不到另一会话刚提交的关联。修复为商品关联 SELECT ... FOR UPDATE，保留原测试、不跳过。
修复被测 Commit `12784a68f4958a345f35e7c85f95c5474da92216`，[Foundation CI 47401952811](https://github.com/2111854296/value-ecommerce/actions/runs/47401952811)：in_progress/pending。
- merchant-build Job 145282400726: completed/success
- admin-build Job 145282401425: completed/success
- backend-api Job 145282401470: completed/success
- database-migration Job 145282401523: completed/success
- browser-integration Job 145282401668: in_progress/pending
新增011迁移与内部 VideoDraftService：video_content、video_versions、video_version_products、video_review_requests，目标41表74外键。商家/达人创作者元数据、不可变内容版本哈希与商品集合、租户复合外键、待审核申请、重复提交幂等、商品关联部分写入失败整体回滚与两个数据库会话并发重放。仅草稿与待审核，商品关联只验证归属不认定实际可售，未实现上传/存储、播放、审核通过、发布、自动推荐/流量、交易归因或分佣，不开放HTTP写入。创作者身份与授权、内容权利、审核标准、发布状态与可售校验、数据留存、业务参数需确认。50件关联上限为暂定技术限制，非业务规定；仅CI合成数据，生产未连接。保护账务、券、订单、库存、角色、任务和广告记录的前后快照不变。
实际日志：
- 2026-12-04T18:51:00.8881851Z Auth HTTP: 220 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T18:51:01.0617943Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T18:51:01.2802363Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T18:51:01.4609402Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T18:51:01.5938715Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T18:51:01.8502289Z Review drafts real MySQL: 30 checks passed (rank versions, review drafts, tenant references, replay, no execution)
- 2026-12-04T18:51:02.0785512Z Engagement drafts real MySQL: 32 checks passed (task drafts, unverified evidence, ad review, scope, replay, no execution)
- 2026-12-04T18:51:02.2253496Z Video drafts real MySQL: 30 checks passed (version metadata, product scope, review, rollback, concurrent replay, no publication)
- 2026-12-04T18:50:50.3478105Z Video draft migration: 41 tables, 74 foreign keys
接续必须核验修复轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十七批最终验收 CI-17
已验证修复 Commit `12784a68f4958a345f35e7c85f95c5474da92216`，[Run 47401952811](https://github.com/2111854296/value-ecommerce/actions/runs/47401952811) completed/success，5/5 Job。backend-api 145282401470：220项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿、32项任务广告草稿、30项视频草稿真实检查通过；browser-integration 145282401668：56项真实Chromium通过；database-migration 145282401523：41表74外键；merchant-build 145282400726、admin-build 145282401425 成功。并发版本重放及唯一商品关联通过，首次失败修复完成。

## 第十八批 DB-13B 短视频只读管理联调
被测 Commit `8833db2dac33794e78bb27b95f95eebe8b8dab86`，[Foundation CI 47404327850](https://github.com/2111854296/value-ecommerce/actions/runs/47404327850)：in_progress/pending。
- database-migration Job 145290726924: completed/success
- backend-api Job 145290727472: completed/success
- browser-integration Job 145290727547: in_progress/pending
- admin-build Job 145290727681: completed/success
- merchant-build Job 145290727807: completed/success
新增两端共8个只读API及对应列表：内容草稿、历史版本、关联商品、待审核申请；按商家会话隔离，普通店员默认拒绝，分页计数同授权范围；仅显示创作者类型，不返回创作者/操作人身份、内容哈希、事件键。显示未申请审核及待审核；关联商品名称及状态为当前目录信息而非历史商品快照或可售承诺。保留原有达人管理、转化统计占位入口，未实现真实视频上传、播放、审核通过、发布、分发、转化归因、分佣。新增合成夹具，专项测试前独立清理；未新增表，仍41表74外键。生产未连接，未开放写入；正式权限、内容权利、审核规则、隐私、内容存储及交易规则待确认。
实际日志：
- 2026-12-04T19:04:29.6628755Z Video draft migration: 41 tables, 74 foreign keys
- 2026-12-04T19:04:31.0284047Z Auth HTTP: 272 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T19:04:31.1879370Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T19:04:31.3407137Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T19:04:31.6975861Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T19:04:32.3234686Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T19:04:32.5613463Z Review drafts real MySQL: 30 checks passed (rank versions, review drafts, tenant references, replay, no execution)
- 2026-12-04T19:04:32.6901006Z Engagement drafts real MySQL: 32 checks passed (task drafts, unverified evidence, ad review, scope, replay, no execution)
- 2026-12-04T19:04:32.8552734Z Video drafts real MySQL: 30 checks passed (version metadata, product scope, review, rollback, concurrent replay, no publication)
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十八批最终验收 CI-18
已验证代码 Commit `8833db2dac33794e78bb27b95f95eebe8b8dab86`，[Run 47404327850](https://github.com/2111854296/value-ecommerce/actions/runs/47404327850) completed/success，5/5 Job。backend-api 145290727472：272项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿、32项任务广告草稿、30项视频草稿真实检查通过；browser-integration 145290727547：68项真实Chromium通过；database-migration 145290726924：41表74外键；merchant-build 145290727807、admin-build 145290727681 成功。短视频两端只读管理验收通过。

## 第十九批 DB-14/17A 人工风险审核及状态审计基础
被测 Commit `95ef96791186f95b2aa81570fb71e4de479ce9e4`，[Foundation CI 47406943323](https://github.com/2111854296/value-ecommerce/actions/runs/47406943323)：in_progress/pending。
- database-migration Job 145299912691: completed/success
- browser-integration Job 145299913069: in_progress/pending
- admin-build Job 145299913123: completed/success
- backend-api Job 145299913182: completed/success
- merchant-build Job 145299913302: completed/success
新增012迁移与内部 RiskReviewService：risk_review_cases、risk_case_events，目标43表78外键。订单关联人工审核案件、证据哈希引用、暂定分类、pending→in_review→closed行政状态、版本校验、事件幂等与原状态记录；平台管理员角色及启用主体锁定校验，商家复合外键，旧事件重放返回当前状态，并发状态冲突拦截，案件更新与审计插入同事务。审计流水服务仅追加，尚非防篡改存储。关闭案件仅行政归档，绝非业务放行、核实支付或交易批准。无真实OTC交易、券转移、支付、结算、奖励或对外写入路由；可信调用方必须认证并授权。状态、原因分类为暂定技术设计，证据哈希不代表核实。正式风控标准、留存、业务审批权限、独立审计与合规待确认。未连接生产数据库；测试保护订单、库存、账户、券及角色数据不变。此为订单关联风险审核基础，不是完整OTC模块。
实际日志：
- 2026-12-04T19:19:10.0433525Z Risk review migration: 43 tables, 78 foreign keys
- 2026-12-04T19:19:18.0660317Z Auth HTTP: 272 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T19:19:18.2501419Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T19:19:18.4201809Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T19:19:18.5973716Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T19:19:18.7179171Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T19:19:18.8669148Z Review drafts real MySQL: 30 checks passed (rank versions, review drafts, tenant references, replay, no execution)
- 2026-12-04T19:19:19.0408127Z Engagement drafts real MySQL: 32 checks passed (task drafts, unverified evidence, ad review, scope, replay, no execution)
- 2026-12-04T19:19:19.2315778Z Video drafts real MySQL: 30 checks passed (version metadata, product scope, review, rollback, concurrent replay, no publication)
- 2026-12-04T19:19:19.3742442Z Risk review real MySQL: 26 checks passed (manual triage, authorization, scope, audit, replay, concurrency, rollback, no settlement)
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第十九批最终验收 CI-19
已验证代码 Commit `95ef96791186f95b2aa81570fb71e4de479ce9e4`，[Run 47406943323](https://github.com/2111854296/value-ecommerce/actions/runs/47406943323) completed/success，5/5 Job。backend-api 145299913182：272项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿、32项任务广告草稿、30项视频草稿、26项风险审核真实检查通过；browser-integration 145299913069：68项真实Chromium通过；database-migration 145299912691：43表78外键；merchant-build 145299913302、admin-build 145299913123 成功。人工风险案件与状态审计事务基础验收通过。

## 第二十批 DB-14/17B 风险案件及审计只读管理联调
被测 Commit `5c11b42e14501b5ead5b3a8a72f0b942214a2ae0`，[Foundation CI 47409611550](https://github.com/2111854296/value-ecommerce/actions/runs/47409611550)：in_progress/pending。
- admin-build Job 145309283004: completed/success
- merchant-build Job 145309283489: completed/success
- database-migration Job 145309283516: completed/success
- backend-api Job 145309283730: completed/success
- browser-integration Job 145309283967: in_progress/pending
新增平台专用3个只读API：GET admin/risk-cases、admin/risk-cases/detail?case_id=...、admin/risk-events（统一/api/v1前缀），案件列表、详情抽屉及审核操作日志。权限由平台管理员角色/会话校验，商家、店员拒绝访问；分页统计、详情事务快照、合法无符号BIGINT字符串编号校验、未找到404、日志版本与状态前后记录。详情最多100条事件并标示截断；无证据哈希或内部事件键、仅管理员可看操作人公开编号。归档不是交易批准或资金放行；原OTC与待办占位入口不冒充真实功能。无公开审核写入、真实交易、资金操作、券转移、支付确认或结算。未增加表，仍43表78外键；生产未连接，审计存储防篡改、角色细分、证据核验和正式风控规则待完善。
实际日志：
- 2026-12-04T19:34:31.4424952Z Risk review migration: 43 tables, 78 foreign keys
- 2026-12-04T19:34:39.5499003Z Auth HTTP: 305 checks passed (login, scope, data isolation, spoof rejection, logout, lockout)
- 2026-12-04T19:34:39.7459853Z Order draft real MySQL: 18 checks passed (transaction, pricing, retry, rollback, tenant scope, audit)
- 2026-12-04T19:34:39.9366601Z Order stock real MySQL: 30 checks passed (state, reservation, rollback, replay, concurrent sessions)
- 2026-12-04T19:34:40.1242356Z Contribution ledger real MySQL: 26 checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)
- 2026-12-04T19:34:40.2510313Z Voucher planning real MySQL: 30 checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)
- 2026-12-04T19:34:40.4130999Z Review drafts real MySQL: 30 checks passed (rank versions, review drafts, tenant references, replay, no execution)
- 2026-12-04T19:34:40.5786946Z Engagement drafts real MySQL: 32 checks passed (task drafts, unverified evidence, ad review, scope, replay, no execution)
- 2026-12-04T19:34:40.7868895Z Video drafts real MySQL: 30 checks passed (version metadata, product scope, review, rollback, concurrent replay, no publication)
- 2026-12-04T19:34:40.9808465Z Risk review real MySQL: 26 checks passed (manual triage, authorization, scope, audit, replay, concurrency, rollback, no settlement)
接续必须核验本轮最终CI与实际日志，失败修复重测，全部成功才继续；禁止重复提交。 APP最后，未部署生产。

## 第二十批最终验收 CI-20
已验证代码 Commit `5c11b42e14501b5ead5b3a8a72f0b942214a2ae0`，[Run 47409611550](https://github.com/2111854296/value-ecommerce/actions/runs/47409611550) completed/success，5/5 Job。backend-api 145309283730：305项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿、32项任务广告草稿、30项视频草稿、26项风险审核真实检查通过；browser-integration 145309283967：71项真实Chromium通过；database-migration 145309283516：43表78外键；admin-build 145309283004、merchant-build 145309283489 成功。2026-12-04T19:36:21.7136876Z Real Chromium login/list/logout/tenant checks passed: 71。平台风险案件及操作审计只读管理验收通过。历史 pending 记录为当时观察，不代表最终状态。

## 第二十一批 DB-15A 供应链数据库基础（待 CI）
新增013迁移：supply_suppliers、supply_sku_mappings、supply_sync_drafts，目标46表85外键。供应商按商家归属，外部SKU键按商家与供应商区分，内部SKU使用租户复合外键；同步草稿仅保存请求键、输入指纹和操作人，不保存第三方凭据、真实响应或客户数据，不表示实际同步成功。CI 专项检查跨商家引用、未知操作人、唯一业务键、同一外部键跨供应商隔离、事务回滚及现有库存/订单不变。ASCII区分大小写键及草稿状态为暂定技术设计；唯一约束不是完整幂等服务，调用方认证、授权、有效状态、重放冲突校验、追加审计、真实同步适配器仍待 DB-15B。无HTTP写入、采购、支付、库存变动、网络请求、定时任务及生产迁移。CI 未验前不得标完成。
接续：以开发分支最新非文档提交查询 push Foundation CI，确认 Run ID、5个 Job及实际日志；失败修复重测，成功后记录证据并继续 DB-15B 服务层。APP最后。

## 第二十一批最终验收 CI-21
已验证 Commit `4d57f95a0a3cfbe6a742ce17409fdf053502c75b`，[Run 47446469279](https://github.com/2111854296/value-ecommerce/actions/runs/47446469279) completed/success，5/5 Job。database-migration 145437089698：46表85外键、10类拒绝、作用域、回滚和订单商品库存不变；backend-api 145437089628：305项HTTP、18项订单、30项库存、26项贡献值、30项券计划、30项职级、32项任务广告、30项视频、26项风险审核回归通过；browser-integration 145437089438：71项真实Chromium通过；admin-build 145437089740、merchant-build 145437089913 成功。2026-12-04T23:26:22.7383200Z Real Chromium login/list/logout/tenant checks passed: 71。DB-15A验收通过。

## 第二十二批 DB-15B 内部供应链服务（待CI）
新增014迁移 supply_audit_events（目标47表87外键）、SupplyDraftService：仅当前启用商家的启用 merchant-owner（可信调用方先认证）创建供应商草稿、不可变SKU映射、同步请求草稿和停用供应商。锁定商家及权限后事务内写入，作用域、有效状态、指纹冲突、并发重放、追加审计与失败回滚专项测试。ASCII键字符集和长度、仅owner、停用后不再写入、不可变映射均为暂定最小权限及技术规则，不是正式采购授权；同步输入哈希仅标识调用方草稿，不验证外部数据。审计仅服务追加，非防篡改存储；未开放HTTP写入、真实同步/采购/支付、库存变更、自动调度或生产部署。CI须核验后才标完成。下一步：通过后推进供应链只读API、平台及商家联调，APP最后。

## 第二十二批最终验收 CI-22
已验证 Commit `49e477d8038a07665bc81c72e1ef0b12c1b8fef9`，[Run 47447380495](https://github.com/2111854296/value-ecommerce/actions/runs/47447380495) completed/success，5/5 Job。database-migration 145440180505：47表87外键；backend-api 145440180418：305项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险审核、33项供应链真实MySQL专项；browser-integration 145440180459：71项真实Chromium；admin-build 145440180117、merchant-build 145440180532 成功。2026-12-04T23:31:59.6080591Z Supply drafts real MySQL: 33 checks passed (authorization, scope, replay, concurrency, audit, rollback, no execution)。DB-15B内部服务通过。

## 第二十三批 DB-15C 供应链两端只读联调（待CI）
平台与商家各4个GET分页接口：supply-suppliers、supply-mappings、supply-sync-drafts、supply-audit-events，统一/api/v1/{admin|merchant}/前缀。保留原17/14一级菜单及供应链订单占位；两端商品管理新增4个真实只读子入口。管理员跨商家查询，merchant-owner限定会话商家，店员默认拒绝；不返回内部操作键、请求指纹、操作人身份或凭据，外部SKU键仅授权范围内显示。商品及供应商状态为当前目录数据；同步草稿不是成功同步，不做采购、交易、支付、网络请求或生产部署。真实合成夹具、HTTP权限/分页/隔离、Chromium双商家与店员检查、既有事务专项回归；无新增表，目标仍47表87外键。独立OpenAPI草案仅JSON语法检查，完整契约验证待完善。CI成功后记录实际结果，再依原计划核对后续核心业务任务；APP最后。

## 第二十三批最终验收 CI-23
已验证代码 Commit `c8b6d337a3d5e4459ae4da98efce352b4476b0bb`，[Run 47448448486](https://github.com/2111854296/value-ecommerce/actions/runs/47448448486) completed/success，5/5 Job。backend-api 145443805641：365项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险审核、33项供应链专项通过；browser-integration 145443805588：83项真实Chromium；database-migration 145443805472：47表87外键；admin-build 145443805147、merchant-build 145443805422 成功。2026-12-04T23:40:43.4130892Z Real Chromium login/list/logout/tenant checks passed: 83。DB-15C两端只读管理验收通过。

## 第二十四批 结算与对账基础（暂定 DB-18A，待CI）
总计划包含结算及对账，现有两端财务菜单仍占位。本批仅新增015迁移 reconciliation_drafts 和内部 ReconciliationDraftService：平台管理员在可信调用方认证后记录订单金额快照、未验证报告金额、输入证据哈希、操作人、请求键，商家复合外键、精确DECIMAL字符串、作用域、并发重放和冲突检查。无状态审批、差额计算、费用分摊、实际到账确认、支付、退款、结算、券/账务变更或第三方访问；金额同订单单位为调用方前置约束，币种、对账匹配规则、渠道核验及正式结算授权尚未确认。报告金额不等于实收金额。内部记录只追加，非防篡改存储；仅平台角色是暂定最小权限。目标48表89外键，迁移负向、回滚和内部服务专项CI待验。下一步通过后可做两端未验证对账草稿只读查询；原结算菜单不得冒充实际资金业务，APP最后。

## CI-24 首轮失败及修复重测
实际被测 Commit `a67bc5ae53eb133a2e8760c9f3cbd46312beee36`，[Run 47449722308](https://github.com/2111854296/value-ecommerce/actions/runs/47449722308) completed/failure，4/5 Job 成功。database-migration 145448114897：48表89外键、非法引用及唯一键拒绝、回滚与原订单库存账户不变；browser-integration 145448114746：83项真实Chromium通过；admin-build 145448114976、merchant-build 145448114924 成功。backend-api 145448115182 失败：2026-12-04T23:49:48.5178432Z PHP Warning: Object of class PDOStatement could not be converted to int，reconciliation_drafts.php 第44行，随后 Failed: rejections create no records，退出255。此前新对账服务的25项断言（含并发及唯一记录）通过，末两项未完成。根因是测试将PDOStatement对象转int而非取SQL COUNT(*)标量；本次仅添加fetchColumn()，保留原预期5条记录及其后保护表不变断言，不降低验收标准，不改业务代码。完整Foundation CI重测，未通过不得标记DB-18A完成或进入DB-18B。

## 第二十四批最终验收 CI-24
重测代码 Commit `fdd8e108c8e81953f822f695c266add6de078b23`，[Run 47451443812](https://github.com/2111854296/value-ecommerce/actions/runs/47451443812) completed/success，5/5 Job。database-migration 145453957706：48表89外键、负向约束、回滚与原数据不变；backend-api 145453957791：365项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险、33项供应链、27项对账专项真实MySQL通过；browser-integration 145453957729：83项真实Chromium；admin-build 145453957455、merchant-build 145453957812 成功。2026-12-05T00:03:29.1504771Z Reconciliation drafts real MySQL: 27 checks passed (authorization, tenant scope, decimal exactness, replay, concurrency, no payment or settlement)。原测试计数读取错误已修复验证，DB-18A（暂定编号）内部对账草稿验收通过。

## 第二十五批 DB-18B（暂定）对账草稿两端只读联调（待CI）
新增 GET /api/v1/admin/reconciliation-drafts 与 /api/v1/merchant/reconciliation-drafts，统一服务端分页、权限、租户范围；两端财务原对账子入口改为“未验证对账草稿”，一级菜单17/14不变。仅平台管理员或本商家owner查询，店员默认拒绝；返回记录/商家/订单公开编号、订单金额快照与未验证报告金额（精确十进制字符串）、草稿状态及时间，不返回内部操作人、证据哈希、请求键。金额相同不代表已到账，未核验币种或渠道，不执行差额确认、付款、退款、结算、奖励、提现或外部请求；结算记录仍占位。合成夹具测试金额相同、零报告及不一致记录、HTTP分页与双商家隔离、店员拒绝、Chromium实际菜单联调；无新增数据库表，预计仍48表89外键。独立OpenAPI草案仅JSON语法检查，完整契约验证待完善。CI成功后按原45天计划核对剩余后端及后台基础任务，继续服务商工作台前置准备，APP最后。

## 第二十五批最终验收 CI-25
已验证 Commit `e1f47c3f44d59d1f83320bc1756f0461d4ed251a`，[Run 47452524605](https://github.com/2111854296/value-ecommerce/actions/runs/47452524605) completed/success，5/5 Job。backend-api 145457670744：387项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险、33项供应链、27项对账专项通过；browser-integration 145457670789：86项真实Chromium；database-migration 145457670697：48表89外键；admin-build 145457670452、merchant-build 145457670751 成功。2026-12-05T00:12:53.2796062Z Real Chromium login/list/logout/tenant checks passed: 86。DB-18B对账草稿两端只读联调通过。

## 第二十六批 PW-001A 服务商认证和数据范围基础（待CI）
进入P5前置任务，P1–P4尚未完整验收。暂定最小权限角色 provider-owner/scope provider，服务商独立portal=provider，必须同时有当前有效角色及启用的service_providers记录，复用哈希会话但不绑定商家、不接受客户端provider_id或role。新增GET /api/v1/provider/regions、/provider/teams，查询由会话用户ID、当前有效服务商记录和角色约束，仅明确分配区域及该服务商自身团队，不自动扩大至区域下级、其他团队或成员个人资料。分页、禁用、角色撤销、跨portal、越权参数、退出测试独立夹具，原两端回归不降低。无新表，仍48表89外键；未为真实用户授予新角色，生产角色配置、正式角色矩阵、UI页面及收益权限仍待确认，不执行奖励、结算或真实第三方调用。服务商React+Ant Design工程下一批初始化并联调；消费者APP最后。

## 第二十六批最终验收 CI-26
已验证代码 Commit `3ddd321728e7e86654aef9fd638cb94f6828e0c9`，[Run 47453492513](https://github.com/2111854296/value-ecommerce/actions/runs/47453492513) completed/success，5/5 Job。backend-api 145460970884：387项HTTP、77项服务商认证HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险、33项供应链、27项对账专项通过；browser-integration 145460971239：86项原两端真实Chromium；database-migration 145460971235：48表89外键；admin-build 145460971344、merchant-build 145460971275 成功。2026-12-05T00:19:57.7029070Z Provider auth HTTP: 77 checks passed (portal, active role, provider scope, pagination, revocation, logout)。PW-001A认证及明确区域团队范围基础验收通过。

## 第二十七批 PW-001B 服务商独立工作台与真实联调（待CI）
新增apps/provider-workbench React 18.3.1 + Ant Design 5.27.6 + Vite 6.4.1独立工程，复用既有管理端视觉方向、独立登录portal=provider、内存令牌、退出、授权菜单、区域团队只读分页和错误状态。仅三项初始菜单（概览、区域、团队），为暂定功能最小集，不是客户完整确认的正式菜单；不展示虚构指标、不开放收益、成员资料、写入、奖励、支付或部署。新增provider-build独立Job与双服务商Chromium专项；原两端浏览器测试先运行以保留原数据断言，再加载独立服务商夹具。数据库仍48表89外键；直接依赖版本与既有端一致，传递依赖锁文件尚未固化。正式UI/功能矩阵、收益及角色审批、成员权限、完整业务规则待确认，P1–P4仍有未完成项。CI通过后按PW-002及剩余优先级继续，不提前消费者APP或正式生产发布。

## 第二十七批最终验收 CI-27
已验证代码 Commit `8e3d2e50541ddc108ec5dbc90fd1a195050d431c`，[Run 47455317164](https://github.com/2111854296/value-ecommerce/actions/runs/47455317164) completed/success，6/6 Job。provider-build 145467183125：1项菜单单测及Vite生产构建通过；browser-integration 145467183322：原两端86项、服务商18项真实Chromium通过；backend-api 145467183334：387项原HTTP、77项服务商HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险、33项供应链、27项对账专项通过；database-migration 145467183437：48表89外键；merchant-build 145467183350、admin-build 145467183369成功。2026-12-05T00:35:58.2668415Z Provider Chromium login/scope/revocation/logout checks passed: 18。PW-001B独立工作台基础及真实联调通过。

## 第二十八批 PW-002A 服务商真实概览与团队汇总（待CI）
新增GET /api/v1/provider/overview及provider-overview权限，按当前会话用户、启用服务商、有效角色限制查询；只返回明确分配区域数、所属团队数、成员关联记录数（十进制整数字符串）。团队列表新增直接成员关联数，不递归汇总下级。同一人员跨团队可重复计数，包含关联记录而非独立或有效人数，不推断业绩、等级、佣金及收益；不公开个人资料。服务商概览增加真实API指标卡、刷新、加载及失败状态；无数据/失败不假造零值。新增独立OpenAPI草案JSON检查及双服务商HTTP/Chromium范围、零关联、跨团队重复计数、越权、撤权、退出检查，保留既有回归。原三项初始菜单不变；数据库仍48表89外键。统计口径是最小技术基础，正式成员管理、区域层级扩权、业务权限和收益规则仍待确认，未部署生产。通过后按PW-002及原计划继续，APP最后。

## 2026-12-05 消费者 APP 首页确认
用户指定红色参考图作为前端功能及视觉基准，详细见 [HOME_REQUIREMENTS.md](consumer-app/HOME_REQUIREMENTS.md）。保留十大功能宫格及首页/商城/视频/任务/我的五栏导航；原图已通过二进制补丁中转恢复与双哈希校验，真实 WebP 随归档提交保存。APP 仍最后开发，未启动代码或测试，不改变当前CI任务。

## 消费者 APP 原图无损归档
[查看用户确认的原始设计图](consumer-app/design/consumer-home-reference.webp)。107204 字节，WebP 709×1536，SHA-256 `01ea3feb9d7595b52b909d9f0a6bb2a2aa30f86f8eed73dc2425fa4418a92131`，Git Blob SHA `401c52eb0730d7ae1302d44a746f37f0a7791154`。按照用户指定规范使用 Git 二进制补丁恢复、双哈希校验和 Git Blob API 提交原始字节，未重绘、压缩或转码。仅文档/参考图归档，不提前启动 APP 或重复触发 CI。

## 第二十八批最终验收 CI-28
已验证代码 Commit `7d43e650b6c15b37d651b254ba12d4cf089c0afb`，[Run 47457127780](https://github.com/2111854296/value-ecommerce/actions/runs/47457127780) completed/success，6/6 Job。backend-api 145473302123：387项原HTTP、95项服务商HTTP及原有订单、库存、贡献值、券、职级、任务广告、视频、风险、供应链、对账专项全部通过；browser-integration 145473302284：原两端86项、服务商22项真实Chromium；database-migration 145473302079：48表89外键；merchant-build 145473301968、provider-build 145473302012、admin-build 145473302032成功。2026-12-05T00:51:47.2376481Z Provider Chromium login/scope/revocation/logout checks passed: 22。PW-002A概览及团队汇总通过。

## 第二十九批 PW-002B 服务商区域及团队详情（待CI）
新增GET /api/v1/provider/region-detail 与 /api/v1/provider/team-detail，沿用provider-regions/provider-teams授权，record_id为严格正整数十进制字符串（无符号BIGINT边界）；查询与同一会话用户、有效角色和启用服务商绑定，外部或不存在记录统一404，拒绝伪造角色及作用域参数。详情仅展示已授权记录、明确分配区域或本人团队的直接下级（最多100条并返回truncated），不因区域层级扩大授权，不返回成员个人资料。详情和直接下级查询使用同一事务，团队仅统计直接成员关联记录，不是独立人数或收益。React列表新增详情抽屉、加载、空数据、错误和关闭状态，撤权清理会话；新增HTTP及真实Chromium隔离回归。区域B设为A的下级但仅分配给服务商B，用于验证不跨服务商扩权。无新增表，目标仍48表89外键。OpenAPI更新，依赖和完整契约校验仍待完善。暂定只读最小技术功能，正式服务商完整功能矩阵、成员管理、收益/分佣规则仍未确认，未实施写入和生产部署。APP原图及首页需求保持原样，消费者APP最后开发。

## UI 强制设计 Skill（2026-12-05）
依据用户要求，仓库所有 UI 设计、开发、修复和审查必须先读取根目录 AGENTS.md 与 .agents/skills/value-ecommerce-ui/SKILL.md 及适用 references。消费者 APP 按红色原图与移动尺寸规范，三个后台保留现有深蓝/浅灰/白卡与 React/Ant Design。每次交付记录真实截图、可访问性、设备适配及测试证据；无真实证据不标验收。当前仅提交规范，不启动 APP，不修改应用/CI/生产，不把既有页面标为已符合。具体数值是工程起始值，按实际设备验证。

## CI-29 首轮失败与修复重测
实际受测 Commit `9c41e48a7b9f2b9ffd08b0e4b085b65ebf11e433`，[Run 47458907652](https://github.com/2111854296/value-ecommerce/actions/runs/47458907652) completed/failure，5/6 Job通过。admin-build 145479262194、provider-build 145479262200、merchant-build 145479262335、database-migration 145479262387、backend-api 145479262299成功；backend-api 真实387项原HTTP、174项服务商HTTP及既有专项通过。browser-integration 145479262013：原两端86项通过，2026-12-05T01:07:01.5096749Z locator.waitFor: Timeout 30000ms exceeded；等待 getByRole('dialog', { name: '区域详情' }).getByText('暂无授权直接下级', { exact: true }) 可见，browser_provider.mjs:48:56。
源码分析：Ant Design 5.27.6 Drawer 的 title 用于可见头部；rc-drawer 对话框通过 aria 属性提供名称。已查阅 Ant Design 5.27.6 components/drawer/index.tsx（rest 转发）和 rc-drawer v7.3.0 src/DrawerPopup.tsx / DrawerPanel.tsx（aria 转发、role=dialog）。最可能的原因是未显式提供可访问名称，首轮日志未含实际DOM/截图，根因需重测证实。修复：区域/团队 Drawer 可见标题及 aria-label 使用同一值，保持角色、范围、样式与数据逻辑；浏览器 helper 先验证真实详情 GET 200、record.id/name、children.id及truncated，再要求命名dialog和可见详情、原有空状态/隔离/关闭检查；不增加超时、不跳过、不弱化断言，不改后端/数据库/CI配置。通过完整6项CI再进入下一批。
UI Skill v1.0 执行记录：已读取 AGENTS、Skill、设计变量、交互可访问性、后台及验收规范和服务商源码；UI-01/04：源码保持既有视觉/导航并补齐语义名称，实际可访问性待CI；UI-02/03/05/06/07/08：无主题/媒体/布局/业务变更，旧页面全量适配与视觉证据仍待验收，不能宣称通过；UI-09待完整重测；UI-10实际截图与人工对照未完成；UI-11不适用本次后台修复，消费者APP最后。

## 第二十九批最终验收 CI-29（修复后）
实际受测 Commit `9ba6c4530b72fb251ddde39a62dac5cc7613c7b3`，[Run 47460315067](https://github.com/2111854296/value-ecommerce/actions/runs/47460315067) completed/success，6/6 Job。backend-api 145483959271：387项原HTTP、174项服务商HTTP，既有专项全部通过；browser-integration 145483958931：原两端86项、服务商25项真实Chromium（2026-12-05T01:19:32.0014366Z Provider Chromium login/scope/revocation/logout checks passed: 25）；database-migration 145483958993：48表89外键；provider-build 145483958955、merchant-build 145483958971、admin-build 145483959247成功。明确可访问名称及真实详情响应回归通过，PW-002B最小只读功能验收通过，不等于服务商全部功能或视觉通过。

## 第三十批 PW-003A 服务商异常状态及桌面渲染证据（待CI）
先行实施PW-003已有功能的测试加固，不将PW-001/PW-002整体勾为完成，不新增未批准业务。保留原浏览器及HTTP断言；独立CI夹具暂时把区域A的归属移至无服务商角色的用户404所对应服务商，原列表过期后从真实API得到404、抽屉不显示记录及其他区域，再恢复原夹具并复测真实200、键盘Escape关闭；独立B会话在服务商被禁用后真实详情403、清除会话及数据，保留原列表403。只调整测试夹具、测试及CI证据上传，无业务代码/数据库迁移、角色扩权、APP改动。截图使用隔离合成数据，登录空表单、概览、区域空下级、团队有下级，在1280×800、1440×900、1920×1080检查非预期页面横向溢出并截图；404状态另截图。CI artifact provider-ui-evidence保留7天，人工查看仍待完成；不得将截图生成当视觉验收。已读取仓库AGENTS、UI Skill v1.0、设计变量、交互及管理后台、验收门禁和现有服务商源码。UI-01：已读规范且不改变原设计；UI-02/05/06/10：待渲染证据和人工查看（200%缩放、窄屏、真实对比、字体及焦点恢复未覆盖）；UI-03：无新媒体；UI-04/07/08：新增局部键盘、真实404/403、隔离及恢复验证待CI；UI-09：本批CI待完成；UI-11：后台不适用。完整权限、成员管理、收益规则及第三方授权仍未确认；正式发布和APP开发不得提前。

## 第三十批最终验收 CI-30
实际受测 Commit `8057901a07a3ef9051a1b6388897e525b1ea2a47`，[Run 47462200035](https://github.com/2111854296/value-ecommerce/actions/runs/47462200035) completed/success，6/6 Job。backend-api 145490208564：387项原HTTP、174项服务商HTTP及既有专项通过；browser-integration 145490208585：原两端86项、服务商42项真实Chromium（2026-12-05T01:36:47.0470092Z）；database-migration 145490208309：48表89外键；admin-build 145490208627、merchant-build 145490208577、provider-build 145490208527成功。[截图artifact 15908490053](https://github.com/2111854296/value-ecommerce/actions/runs/47462200035/artifacts/15908490053)，ZIP 735954字节；实际下载、完整解压检查通过，13张合成数据PNG尺寸与日志相符，逐张查看缩略总览并对1440×900登录、概览及404截图检查像素。三种桌面宽度下登录、概览、区域空下级及团队有下级截图保留深蓝侧栏、浅灰/白卡视觉，无明显截断；404截图未显示已通过DOM/API断言的错误抽屉，推定截图时仍处于进入动画，不能作为错误态视觉通过证据。登录按钮实际底色RGB(22,119,255)与白字的对比约4.10:1，低于小字4.5:1要求。功能CI通过，UI-05/10仍不满足完整视觉验收；需修复后重新取证。

## 第三十一批 PW-003B 服务商可访问性及窄宽适配（待CI）
在现有UI Skill v1.0基础上修正实际截图发现的错误态证据和登录按钮对比问题：使用Drawer afterOpenChange区分进入/关闭动画，截图前等待打开完成；关闭后恢复触发按钮焦点；保持撤权清会话逻辑。服务商局部CSS将登录主按钮、选中菜单、详情链接深蓝加深至#0958d9，空态、统计标题、详情标签及辅助说明提高文本可读性，保持既有品牌/布局；新增计算实际DOM前景/背景色对比的登录、选中菜单、详情链接断言，阈值4.5:1；其他组合颜色待全面检查。Sider在lg断点响应收起，顶部和卡片标题操作区在窄宽换行；真实Chromium新增720×450、640×400 CSS viewport重排/无整体横向溢出/退出和抽屉关闭可达及截图、键盘Escape/按钮关闭后的焦点恢复，保留原有所有测试。此为200%缩放等效布局宽度检查，不等于真实浏览器200%缩放/触屏/深色/屏幕阅读器验收。继续上传截图产物，错误态待实际复核。无新业务接口、权限或数据库迁移，消费者APP及原图不变。UI-01 已核对实际规范和源码、CI-30截图；UI-02/04/05/06/07/10 本批改动待CI真实复测及人工截图复核；UI-03 无新增媒体；UI-08 业务范围不变，原测试通过且继续回归；UI-09 待CI；UI-11 后台不适用。正式业务权限及收益、完整视觉验收仍阻塞发布；不提前APP，不部署生产。

## 第三十一批最终验收 CI-31
实际受测 Commit `1d502f580a0a3cc6fc2c7033d2f40a998cb44cd4`，[Run 47464002636](https://github.com/2111854296/value-ecommerce/actions/runs/47464002636) completed/success，6/6 Job。backend-api 145496148477：387项原HTTP、174项服务商HTTP及既有专项通过；browser-integration 145496148352：原两端86项、服务商55项真实Chromium（2026-12-05T01:54:00.7034750Z），登录按钮、选中菜单、区域详情链接实际DOM对比均6.16:1；database-migration 145496148385：48表89外键；admin-build 145496148319、merchant-build 145496148074、provider-build 145496148540成功。[截图artifact 15907303537](https://github.com/2111854296/value-ecommerce/actions/runs/47464002636/artifacts/15907303537)，ZIP 954260字节，实际下载解压完整性检查通过，19张PNG尺寸逐张核对并查看总览，404异常抽屉已完整显示，窄宽概览正常重排、窄宽详情关闭按钮可见。原CI-30两项已发现问题复测通过；未覆盖全部页面组合色、实际浏览器200%缩放、实体触屏、暗色设置/屏幕阅读器等，不宣称全端视觉验收完成。PW-003B本批测试通过。

## 第三十二批 PW-003C 服务商长列表、分页与触屏仿真（待CI）
基于现有只读区域与团队列表，不扩大权限、不增接口或迁移。将列表横向溢出限制在带可访问名称且可键盘聚焦的内部滚动区（最小表格宽640 CSS px，固定表布局，长名称可断行），保留全部字段和详情入口；coarse pointer 下服务商按钮、菜单、分页控件及登录输入扩大触控区域，继续保持既有深蓝/浅灰/白卡及路由。隔离CI数据库仅在原有测试完成后新增12条分配给A的合成长区域名称记录；独立640×400 Chromium touch emulation会话检查真实API第一页10条、第二页3条、上一页、每页20条与13条真实总数、另一服务商区域排除、长名称详情GET 200及返回ID、内部滚动区键盘滚动、48 CSS px目标尺寸、触控点击和焦点恢复，截图存档。保留原六个Job与全部既有测试。UI-01已核对AGENTS、UI Skill v1.0及后台/交互/设计/视觉规范、现有源码和CI-31截图；UI-02/04/06/07/10本批真实复测及截图复核待完成；UI-03无新增媒体；UI-05前批三项已通过但全面对比及真实缩放仍待；UI-08原权限不变、真实隔离待回归；UI-09本批待CI；UI-11后台不适用。仅Chromium触屏仿真，不等于实体触屏或消费者APP真机。正式功能矩阵、成员及收益规则、第三方授权仍待确认，不实施生产发布、消费者APP继续最后开发。

## 第三十二批最终验收 CI-32
实际受测 Commit `f69118c278c4972a3c89b6b5882a3ff95fd717d4`，[Run 47465458672](https://github.com/2111854296/value-ecommerce/actions/runs/47465458672) completed/success，6/6 Job。backend-api 145501002035：387项原HTTP、174项服务商HTTP及既有专项回归通过；browser-integration 145501001811：原两端86项、服务商68项真实Chromium（2026-12-05T02:08:15.4972738Z），触屏仿真分页、键盘内部滚动及长记录通过，三项DOM对比均6.16:1；database-migration 145501001933：48表89外键；admin-build 145501001995、merchant-build 145501002043、provider-build 145501002119成功。[截图artifact 15909441075](https://github.com/2111854296/value-ecommerce/actions/runs/47465458672/artifacts/15909441075)，ZIP 1020568字节，实际下载及ZIP CRC检查通过，22张PNG尺寸与日志一致，已查看总览及640×400长名称详情，长名称换行、列表内部横滚及关闭按钮可见。长列表截图显示可滚动内容局部，不代表全页或真实设备全面视觉通过。PW-003C本批功能及证据通过；真实浏览器200%缩放、实体触屏、全部组合色、暗色/屏幕阅读器等仍未覆盖。

## 第三十三批 PW-001C / API-02 服务商契约一致性验收（待CI）
继续已授权的服务商范围内基础契约与真实联调任务，不扩大业务权限。provider-overview.openapi.json从0.1.0更新0.2.0，补齐GET /api/v1/provider/regions列表、统一五个已实现读接口的成功和401/403/422/503错误结构及详情404、Cache-Control no-store、分页默认值/范围、字符串ID/数量、区域层级与名称边界。契约忠实于当前AuthApi返回，未实现的request_id不虚构。新增标准库Python测试专用严格schema子集校验器（非通用OpenAPI语义校验器），拒绝未知schema关键字、额外字段、缺字段、错误类型、超出无符号BIGINT/分页上限和错误缓存头；12项负向变异测试验证拒绝，原provider_auth.py每次真实provider HTTP响应执行契约检查并输出独立计数，保留所有现有权限/隔离/字段/撤权断言。未增加外部依赖、业务代码、API路由、迁移、UI或生产调用；数据库仍目标48表89外键，完整全系统契约及正式业务权限、成员/收益规则、第三方授权待确认。只做已有接口的一致性验收，P1–P5不标整体完成。消费者APP仍最后开发，原图与专属UI Skill保持不变。UI本批无改动，沿用CI-32局部视觉证据，不宣称未测项通过。

## 第三十三批最终验收 CI-33
实际受测 Commit `33e33e6584a2729f77440116f1afd8648e95c273`，[Run 47466953193](https://github.com/2111854296/value-ecommerce/actions/runs/47466953193) completed/success，6/6 Job。backend-api 145506000280：387项原HTTP、174项服务商HTTP、12项负向变异拒绝、144项真实HTTP契约检查通过（2026-12-05T02:21:27.1120959Z），原订单、库存、贡献值、券、职级、任务广告、视频、风控、供应链及对账专项通过；browser-integration 145506000227：原两端86项、服务商68项；database-migration 145506000090：48表89外键；admin-build 145505999927、merchant-build 145506000138、provider-build 145506000213成功。仅现有服务商只读API契约子集验收通过，非全部OpenAPI/完整业务验收。

## 2026-12-05 用户确认新增交付门槛：管理员后台预览
在消费者APP完成之前，优先完成平台管理员后台的独立可访问预览环境及交付网址；不得等APP整体完成才提供。按现有授权范围先做只读部署环境预检，核实此前配置的目标域名 b.aikissgo.com 及隔离Nginx 8080源站；拟定预览路径 https://b.aikissgo.com/admin/（待TLS、路由及实际浏览器验收，非已开通地址）。详细计划见 docs/development/admin-console/PREVIEW_DEPLOYMENT.md。使用独立测试数据库及合成数据，真实API与授权登录，管理员凭据通过安全渠道设置，不在公开仓库/日志/聊天交接文件暴露；禁止公开已知测试口令、生产资金及未授权接口。保留现有首页、站点服务及APP原图，不擅自停止服务、修改其他项目或绕过外部管理授权。暂不发布生产版本；APP仍最后开发。

## AD-PREVIEW-01 环境预检实际结果
被测Commit `4ed65bcc3b76222774ddd743964527b70ad0430b`，[Run 47467575064](https://github.com/2111854296/value-ecommerce/actions/runs/47467575064) completed/success，2/2 Job。public-homepage 145508080048 日志2026-12-05T02:26:54.4964540Z：公网 https://b.aikissgo.com/ TLS验证、HTTP200、价值电商品牌标记通过；source-readiness 145508080301 日志2026-12-05T02:26:56.0108807Z：已有项目Nginx active、本机8080 HTTP200且与部署文件一致。Runner PATH未检测到node/npm/php/composer/docker/mysql/php-fpm/php-fpm8.3；不是证明整台服务器没有这些软件，不能标记后端环境可用。下一步AD-PREVIEW-02：在GitHub hosted CI构建前端，核对独立受控PHP-FPM及MySQL5.7运行环境安装权限和安全隔离方案；若缺安装/管理授权先报告，不擅自提权。只读检查已完成，不重复运行；后台目标 /admin/ 仍未部署、未通过登录验收。不得将首页公网200等同后台上线。

## AD-PREVIEW-02A 管理员后台 /admin/ 构建与独立运行栈验收（待CI）
依据用户要求优先推进管理员后台预览交付。新增独立 Admin Preview Acceptance 工作流，不修改原 Foundation CI、Homepage CI、正式源码和既有站点。GitHub hosted Ubuntu 24.04 中安装 Nginx/PHP8.3-FPM（仅一次性测试Runner），以 Vite --base=/admin/ 构建平台后台；MySQL5.7.44 隔离容器应用现有全部迁移，使用独立随机CI凭据、最小SELECT/INSERT/UPDATE授权和合成数据。新增 deploy/admin-preview/ 下Nginx/FPM模板及验收脚本；仅监听127.0.0.1:18765，FPM Unix socket 0600，仅将选定同源API路由转发到固定入口，不直接暴露PHP源码、配置、商家/服务商列表路由；不使用Vite/PHP开发服务器作为本次验收入口。保留首页内容逐字节一致断言，真实HTTP检查资源路径/MIME、健康接口、未授权401、拒绝源码/跨端路径、真实Chromium登录/用户列表/退出及令牌撤销；截图使用合成数据且不拍摄凭据，CI成功才打包前端构建物、生成的npm/Composer锁文件与SHA256清单（锁文件未固化进源码，构建物非完整生产安装包）。独立自托管Runner只读清点OS/架构、常用运行时绝对路径、Docker socket是否存在、精确sudo apt安装策略及磁盘空间门槛，不实际执行安装、不连接现有数据库、不调整任何服务或开放端口。仅在hosted临时Runner运行模拟部署，既有公网首页/APP原图不变。已读取AGENTS、UI Skill及设计/交互/视觉/管理后台reference；不改变UI或菜单，UI-01规范已读，UI-08/09待真实测试，UI-10待截图人工复核，其他完整视觉检查仍待完成。正式环境运行时、安装管理授权、独立访问控制、管理员安全凭据交付和公网登录验收仍为AD-PREVIEW-02B/03/04门槛，未经验证不得宣称https://b.aikissgo.com/admin/已开通。

## AD-PREVIEW-02A 独立部署实际验收
受测Commit `e766f49a7b4863be56c4aad4bd40eeab7ad60864`，[Run 47468508534](https://github.com/2111854296/value-ecommerce/actions/runs/47468508534) completed/success，2/2 Job。isolated-preview 145511120725：Nginx、PHP-FPM配置语法通过，首页字节一致，真实MySQL5.7、同源/admin/资源与真实登录、查询、退出、撤销等17项检查通过（2026-12-05T02:37:56.7024961Z）。[构建物15911115508](https://github.com/2111854296/value-ecommerce/actions/runs/47468508534/artifacts/15911115508) 338390字节，ZIP SHA256 db207682266625db01c30d3b0b5ab1bd4148084b2b37392a8bc8fb44c453fca5；实际下载、CRC、REVISION及6项SHA256SUMS逐项核验通过。[截图15910741912](https://github.com/2111854296/value-ecommerce/actions/runs/47468508534/artifacts/15910741912) 282459字节，SHA256 73986efeb4fb896d8ecd1c7311e77c5d599bb50b8aa12ba7fd22253074ad4cad；实际下载、CRC与三张1440×900截图查看通过：登录、演示仪表盘、真实用户列表可见；仪表盘不是经营数据，完整对比度、其他宽度及业务验收未完成。origin-runtime-inventory 145511121021：Ubuntu24.04 x86_64、HOME可用至少5GiB，未检测到常用PHP/FPM、mysql、Docker/Podman路径及Docker socket，精确非交互apt安装授权未确认。该Job成功表示检查执行成功，不表示运行环境已安装。未改源站。

## AD-PREVIEW-02B1 用户级独立运行时可行性验证（待CI）
在明确未确认sudo安装策略的情况下，先验证无需在项目源站执行系统级安装的备选方案；只在一次性GitHub hosted Ubuntu24.04 x86_64进行，不是规避管理权限，不部署源站。新增独立Admin Preview Runtime Proof：使用签名APT索引下载并解包PHP8.3 CLI/FPM/common/mysql/mbstring及libonig5包，不在源站安装；使用已用于既有CI的MySQL5.7.44 Docker镜像作为测试Runner内的文件来源，记录镜像digest，抽取原生mysqld/mysql及所需非glibc库、share/plugin，以非root用户和私有目录测试。首次数据库只开放Unix socket，设置随机凭据、最小应用权限后再绑定127.0.0.1:18766，执行全部既有迁移、48表校验、PDO查询、DDL拒绝及FPM私有socket真实FastCGI测试。使用私有临时目录并清理进程；无真实数据，无外部端口，无部署凭据输出。此试验只验证hosted环境可行性，不证明源站依赖兼容/授权、软件再分发或安全发布条件满足，不产出可直接安装的正式包；MySQL5.7已结束常规维护，维持用户指定版本仅隔离测试，生产安全风险仍待处理。新脚本处于deploy/admin-preview路径，既有Admin Preview Acceptance工作流可能同时正常触发回归；只检查实际Run，不额外重跑。无业务/UI/数据库迁移或APP原图改动；实际源站安装或用户级部署仍须核验管理授权和安全访问门禁。若可行性失败先修复，成功后才评估目标机依赖清点、受控构建物及访问控制/管理员凭据交付、回滚；未完成不得对外开放。目标https://b.aikissgo.com/admin/尚未开通。

## AD-PREVIEW-02B1 最终验收 / 02B2 门禁与源站依赖预检（待CI）
实际受测Commit `fe018f10784b500c38f1b240429d58f4423b6573`，[Runtime Proof 47470223185](https://github.com/2111854296/value-ecommerce/actions/runs/47470223185) completed/success，Job 145516727990 日志2026-12-05T02:54:56Z：原生MySQL5.7.44、48表迁移、PDO回环连接、私有FastCGI通过。[Acceptance 47470223177](https://github.com/2111854296/value-ecommerce/actions/runs/47470223177) completed/success，origin-runtime-inventory 145516727946、isolated-preview 145516728141；后者真实17项检查通过（02:55:41Z）。源站非交互apt授权仍未确认，常见PHP/MySQL/Docker路径未检测到，未安装或连接源站数据库。B1仅hosted可行性完成。B2新增hosted回环外层Nginx auth_request门禁试验，独立一次性随机cookie仅供合成授权服务测试（不是正式凭据签发服务）；保护/admin/、资源与/api/v1/，保留应用Bearer验证，未授权/伪造身份、授权服务停止时拒绝、首页字节不变，复用原真实浏览器登录/列表/退出测试。新增源站只读常见共享库与工具清点，不安装、不启动运行时、不修改服务器、不打印敏感路径或凭据。正式身份提供方、运行时依赖完整性、源站管理授权及安全凭据交付仍待确认；未部署公网。回滚原则：先关闭外层预览路由/授权，核对原首页，再仅停止独立预览进程、恢复经校验的项目配置与独立测试数据快照；不得停止现有站点或触碰其他数据库。实际回滚演练仍待。消费者APP最后开发，原图不变。B2需真实CI验证，不标完成。

## AD-PREVIEW-02B2 最终验收 / 02B3 预览发布包与路由回滚演练（待CI）
实际受测Commit `f3ae39367cff6f30e5256b716715d6c77299a433`，[Run 47473107530](https://github.com/2111854296/value-ecommerce/actions/runs/47473107530) completed/success，2/2 Job。isolated-preview 145526135913：原17项真实HTTP/浏览器、外层门禁15项、门禁下17项及验证服务停止后3个受保护请求拒绝，首页不变（2026-12-05T03:26:34Z）。origin-runtime-inventory 145526135706：10种候选库和4种工具检测到、HOME至少5GiB，精确apt安装权限仍未确认，非完整ABI验收。B2隔离门禁通过，不是正式身份服务。B3仅hosted演练：同一实际GITHUB_SHA的已构建admin静态资源、Git归档后端跟踪源码/SQL迁移、生成的npm和Composer锁文件组成候选包，不包含vendor、运行时二进制、数据库、凭据或测试夹具；严格文件清单与SHA256校验并测试篡改/额外文件/缺失/符号链接/版本不符拒绝，清单用于完整性并非发布签名。复制经校验包到独立目录，按Composer锁文件重新安装依赖并校验平台要求，从该目录运行真实Nginx/FPM/API及现有合成数据库测试；原构建物不变，成功才另上传候选包。保留既有门禁/浏览器全部断言；演练Nginx原子替换配置、语法检查并HUP重载后只允许首页，核验管理员页面、资源及API全部404且首页逐字节一致；不等于源站回滚或数据库恢复验收。没有业务/UI/数据库迁移/APP改动。实际源站安装授权、完整运行时供应链及ABI、正式身份服务和凭据安全交付、数据库备份恢复仍未满足，公网未开放，APP最后开发。B3待实际CI，不标完成。

## AD-PREVIEW-02B3 最终验收 / 02B4 数据库备份恢复演练（待CI）
AD-PREVIEW-02B3实际受测Commit `0f12497406d4fb38db8dce205a8584a10b4055b2`，[Run 47474583356](https://github.com/2111854296/value-ecommerce/actions/runs/47474583356) completed/success，2/2 Job。isolated-preview 145530899542：43文件完整性、5项负向拒绝、原17项、门禁15项、经门禁17项、停验证服务后3项拒绝、回滚5路由关闭且首页字节不变、内层健康（2026-12-05T03:42:22Z）；候选包15913376685已上传，381558字节，尚未在本批下载复核。origin-runtime-inventory 145530899187：精确安装权限仍未确认，未安装或连接源站数据库。B3仅隔离验收通过。
AD-PREVIEW-02B4：只在一次性GitHub hosted CI的既有MySQL5.7.44合成数据库容器内，插入一次性合成有效会话；对源合成库执行一致性逻辑备份、SHA256核验及篡改拒绝，恢复到同容器新建独立测试库而非覆盖源库，比较48表、89外键、全库结构及逐表排序数据导出的字节一致性。恢复后撤销所有未撤销历史会话（不删除业务记录），核验源库原会话仍有效、恢复库旧会话全部撤销，重新导出源库确认未变化；以恢复库和新生成最小权限账号运行既有Nginx/FPM/真实登录、列表、退出、外层门禁及回滚测试，额外确认备份中的有效旧token真实HTTP401。备份、校验数据、临时凭据不上传、不写仓库、不打印；清理临时目录，CI容器随Job销毁。仅合成数据静止快照的逻辑恢复验证，不代表真实生产备份加密、异地存储、恢复点/恢复时间、并发写入或灾备验收。源站安装授权、完整ABI与正式身份服务、安全凭据交付仍阻塞公网。部署前必须明确授权独立预览环境安装范围、选定身份服务及安全交付渠道；禁止自行提权或启用真实业务，APP最后。新CI待验。

## AD-PREVIEW-02B4 最终验收 / AD-PREVIEW-03 授权部署准备
AD-PREVIEW-02B4实际受测Commit `d410fc0131b9d9cca7424ef4f5cc6d898cfb6818`，[Run 47475181779](https://github.com/2111854296/value-ecommerce/actions/runs/47475181779) completed/success，2/2 Job。isolated-preview 145532813276 日志2026-12-05T03:48:55–03:49:03Z：备份校验及篡改拒绝、48表89外键恢复字节一致、源合成库不变、旧会话撤销、恢复库应用账号无法读取源库、真实API旧token返回401、恢复库原17项浏览器/HTTP、15项门禁、门禁下17项、回滚5条路由及首页不变均通过；候选包15914176148、338392字节前端构建物15913891647、截图15913576469已上传（本轮未重新下载核验）。origin-runtime-inventory 145532813569 completed/success。仅hosted合成数据验收，非源站安装、生产灾备或正式认证。
进入AD-PREVIEW-03授权部署准备，暂停重复隔离CI。已新增[源站部署执行清单](docs/development/admin-console/ORIGIN_RELEASE_GATE.md)，明确先确认项目专用非root运行时安装许可及实际管理者可执行范围、正式访问门禁和凭据交付渠道，再进行仅回环源站验证与公网受控发布。现有Homepage CI会整份重写项目Nginx配置，新增后台路由后可能被覆盖；且现有Nginx自编译未启用rewrite，auth_request及其他实际模块能力须核验，不可直接套用CI配置。需在发布前消除配置所有权冲突、验证原首页不变、准确校验依赖与包来源。不得自行提权、创建公开凭据或重配无关服务，不新增形式上的CI代替授权。后台目标 https://b.aikissgo.com/admin/ 未开通；消费者APP最后，原图不变。

## AD-PREVIEW-03A1 首页配置所有权防覆盖及源站模块预检（待CI）
AD-PREVIEW-03A1（待CI）：根据用户要求提交针对真实部署阻塞的新CI。修改既有Homepage CI的配置保护逻辑：对项目专用目录加flock，已存在配置和用户unit不覆盖；只有与原模板完全一致或配置SHA256与管理者单独创建的0600批准记录一致才允许继续，unit必须与原模板一致。缺管理标识、符号链接、不安全权限、未知差异、批准记录篡改或配置/服务文件缺一均拒绝；新配置先语法检查再安装，既有配置语法检查不重载。首次安装逻辑保留但本次不触发Homepage CI。新独立Origin Configuration Guard CI在hosted临时目录测试原首页先发布/管理员配置先发布、未审批差异、批准记录不符、配置/服务缺失、符号链接及权限异常，实际读取既有工作流模板；源站只读确认项目管理标识、现有自编译Nginx版本及auth_request/rewrite等模块编译选项、临时目录语法能力，核对原首页字节与配置哈希不变。不安装、不改配置、不启动或重载源站服务，不新增任何真实认证凭据。该记录仅防止意外覆盖，不是正式发布签名或用户级安全边界；实际管理者必须统一使用同一锁、确认批准记录及正式认证。源站安装授权仍待确认，公网后台未开放，APP最后。

## AD-PREVIEW-03B/C 测试环境实际部署（待CI）
AD-PREVIEW-03A1 受测Commit `7dc15ee8580babcceaf1a72ca1451eeb0d6c4aee`，[Run 47476027783](https://github.com/2111854296/value-ecommerce/actions/runs/47476027783) success 2/2，configuration-guard 145535576487 11项通过，origin-module-inventory 145535576262：源站nginx/1.30.8未启用auth_request且禁用rewrite，原首页与配置未变。用户2026-12-05明确要求测试环境直接启动后台，允许调整本项目首页；不再增加外层测试门禁或重复隔离批次。AD-PREVIEW-03B/C：新工作流在hosted构建已验收代码、签名APT来源PHP8.3和独立Nginx、MySQL5.7.44镜像来源原生运行时；经同Run候选tar SHA256与Revision校验，由已确认项目Runner非root在专用目录新装独立数据库与服务，初始化48表89外键及唯一随机初始管理员。只使用合成数据及后台自身认证，不启用真实业务，密码仅保存在源站0600文件供授权管理者安全获取；不输出凭据。启动后先回环验证真实登录/用户列表/退出/401，再更新本项目现有Nginx指定路由并核对HTTPS，外部Job独立验证公开登录页面、资产及未授权API。未实际成功不得标为上线；失败保留非敏感错误、回滚项目路由及新服务，不动其他项目或系统软件。首次部署仅限新目录，不覆盖已有数据库。MySQL5.7仅测试使用，非生产。APP不动。

## AD-PREVIEW-03B/C 首次源站启动失败与修复（待CI）
AD-PREVIEW-03B/C首轮实际部署失败：Commit `9eb3d84c39104976cea684120af6f2eee816a377`，[Run 47477137574](https://github.com/2111854296/value-ecommerce/actions/runs/47477137574) failure；build 145539180067 success，deploy 145539468194 failure，public 145539908217 skipped。2026-12-05T04:11:27Z源站原生PHP扩展通过，04:12:12Z MySQL初始化后socket未就绪（ERROR 2002，文件不存在），新服务/路由已进入清理分支；详细mysql错误日志未保留，不能断言确切根因。修复：显式禁用secure-file-priv文件导入导出、使用独立tmpdir、关闭原生AIO/名称解析及性能模式、限制独立测试实例内存、在启动时检测子进程退出并报告脱敏错误类别；初始化/持续服务一致参数，失败清理前输出不含凭据的诊断。不重复已通过的隔离批次，直接重触发实际源站部署及HTTPS登录验收。暂不将公开管理员密码设成易猜的账号同名值；当前仍随机生成且保存源站0600文件，未交付，用户要求的同名测试密码尚未执行。未通过不得称上线。APP不变。

## AD-PREVIEW-03B/C 第二轮源站通过、外部403与分离验收（待CI）
AD-PREVIEW-03B/C第二轮实际部署：受测Commit `108bd70e14e3a47690cd7da2f5d36b5a2d28ab93`，[Run 47477536667](https://github.com/2111854296/value-ecommerce/actions/runs/47477536667) failure。build 145540468578 success；deploy 145540737860 日志2026-12-05T04:15:55–04:15:59Z 原生MySQL/PHP/Nginx实际启动成功，私有18765及项目8080真实登录、用户查询、退出、401均通过，项目代理配置语法成功；04:16:02Z 外部HTTPS /admin/ 返回403，触发整个栈回滚；public 145541052141 skipped。第三轮调整：本项目源站服务与本地代理实际验收成功即保留运行，不因独立公网验收失败停止；另设源站发起HTTPS真实登录Job与hosted外部HTTPS访问Job，分别明确返回码，打印非敏感服务器类型、Cloudflare标识是否存在、首页/后台/health状态，不打印响应内容、密码、cookie或token，不绕过外层访问策略。公网403具体原因尚未核实，若仍失败须管理者检查域名/Tunnel/WAF策略。仅测试数据，随机管理员密码保存在私有文件，用户提出的同名密码未修改；APP不变。

## AD-PREVIEW-03C 8080转发实际核对（待CI）
AD-PREVIEW-03C：实际部署Commit `2f8c532b2d8d82d502b2d9cb8e78329d250c81a8`，[Run 47477907021](https://github.com/2111854296/value-ecommerce/actions/runs/47477907021) completed/failure（2/4）。build 145541642634、deploy 145541899936 success，04:19:55Z 私有18765及既有项目8080真实管理员登录/用户列表/退出/401成功，服务保留运行。public 145542177981、origin-https-login 145542177997 failure；04:20:03Z 公网首页、/admin/、/api/v1/health 均403并带Cloudflare响应标识，不能据此判定具体拦截原因或转发端口。用户要求直接核对8080转发，新增独立Origin 8080 Forwarding Check，只读实际源站监听、项目配置、Host域名请求与后台响应一致性、实际登录、指定域名可读Tunnel配置的本地目标端口（远程管理或不可读则明确未确认），对比本地和公网首页/后台/health/资产内容摘要；不修改配置、重启、重复部署或绕过外部访问策略。不输出Tunnel凭据、后台密码或token。公网路由未确认；已部署版本的密码仍为私有随机值，未改同名。APP不变。

## AD-PREVIEW-03C 公网转发失败及精确HTML差异复验（待CI）
AD-PREVIEW-03C公网转发实际验证：受测Commit `727d7439f35f402a511e3fc608eb6365e14c9f4a`，[Run 47478371203](https://github.com/2111854296/value-ecommerce/actions/runs/47478371203) completed/failure。origin-8080 145543131623 success，04:23:23–24Z本地8080、内层18765页面、health及资产均200且对应摘要一致，匿名API401，真实管理员登录/用户列表/退出通过。external-https 145543222877 failure，04:23:50Z经Cloudflare首页、后台、health及JS/CSS均200，匿名API401；health、JS、CSS摘要相同，仅两份HTML摘要不同，不能据此断言具体CDN变换。保留实际运行栈，不重复部署。
修复公网比较：保留原始SHA256、所有资产和API逐字节校验，新增极窄的Cloudflare Web Analytics beacon识别（仅官方HTTPS静态域名、精确允许属性、完整性属性格式和JSON元数据、单个空script，去除该节点及最多一个相邻换行后须恢复原始SHA256）。任何其他脚本、页面内容改动、非HTML差异、CDN拒绝或未授权API不符仍失败；记录exact/recognized-beacon-only/mismatch区别，报告CDN变换证据但不输出HTML、凭据、beacon元数据。新增正反例单元测试。若后台出现beacon，即使内容匹配也单独报告后台第三方脚本风险，完整安全验收仍需管理者审核/禁用；本次不修改Cloudflare、源站配置或账号，不将此校验等同于公网真实登录。若最新CI成功后仍须单独确认公网登录与随机初始凭据安全交付。APP不变。

## AD-PREVIEW-03C 公网白屏专项真实浏览器复验
AD-PREVIEW-03C白屏专项（待CI）：实际Run 47478671282 completed/failure，受测 e4b3fec63d9f03e8308cb5b46972d9715618992a。origin-8080 145544101263 success，external-https 145544195954：10项比较器测试通过，04:27:11Z公网首页/后台200且均有Cloudflare analytics marker，但严格HTML校验仍不一致；health、JS、CSS逐字节相同，匿名API401。用户反馈公网后台标题正确但白屏，此为P1阻塞，不能把HTTP200/后端登录成功当作浏览器成功。新增独立public-browser Job（不受HTML摘要失败阻断），真实公网Chromium无凭据验证登录表单、账号密码控件、资源状态/MIME、模块脚本和DOM root、错误分类、桌面与窄宽截图；保留严格原HTML/资产/API验收，无真实账户输入、无请求绕过、无服务重启或数据库改动。截图仅登录前页面，未人工查看、未测用户实际设备/完整UI矩阵，禁止宣称视觉或公网登录通过。依据实际浏览器结果定位白屏并最小修复，保持已批准设计、APP及业务不变。

## AD-LOGIN-TECH-01 科技登录界面源码还原
AD-LOGIN-TECH-01（待CI）：2026-12-05用户明确要求将上传深蓝科技登录参考图编码为平台管理后台真实登录页面，而非生成图片。沿用React/Ant Design及真实auth/login、auth/me、auth/logout内存会话；只改admin-console登录组件和独立样式，仪表盘及权限业务不变。原图构图：左上品牌、深蓝数字地球与地面、左侧购物车/包裹/数据浮窗/发光平台、右侧蓝色切角面板、双输入框、按钮及底部功能标签。装饰插画由独立原创SVG源代码重绘，不把整张参考图作为背景或按钮；像素级1:1尚未验收。记住登录状态改为明确的记住账号（默认不勾选，仅自愿保存账号字符串，不保存令牌、密码或认证状态）；忘记密码仅提示联系管理员，不虚构重置接口。窄宽改为可滚动单列，保留真实控件、键盘焦点和错误状态。已读UI Skill及参考规范；真实公网旧版Run47479122014 public-browser 145545581609 success，1440×900/640×900真实登录表单渲染，origin-8080 145545581225 success，但external-https 145545680185 failure，HTML一致性未解决，旧版白屏未在该Chromium复现。用户明确批准本界面改动；保留旧源站运行，不重新安装/覆盖数据库；新界面先用Admin Preview Acceptance真实API、浏览器、截图和窄宽回归，未人工对照前不称视觉1:1或上线，公网新版本发布待独立安全静态更新。UI-01已读规范并按参考实现；UI-02–07/09–10待实际渲染；UI-08不改权限/业务、会话仍内存；UI-11 APP不适用；未测真机、200%缩放及全对比度。

## AD-LOGIN-TECH-01 验收 / AD-LOGIN-TECH-02 静态预览更新（待CI）
AD-LOGIN-TECH-01实际受测Commit `928434437860d955445daf84bd8fc2af1bdc8580`，Admin Preview Acceptance 47479880903及Foundation CI 47479880905均completed/success，8/8 Job。isolated-preview 145548042335 日志04:42:04–14Z：44文件及5项负向校验、48表89外键恢复、18项真实浏览器/HTTP、15项门禁、门禁下18项、回滚5路由均通过。实际下载UI截图15915890712（3531000字节，SHA256 bae3fe2be5d5518da9d789ef1b4a4dc7d526b496e89f3b7e34318799d9e3d5bd）与前端构建物15915499347（344945字节，SHA256 3630851299f449f014d4a1274f89f9903fe1da21e75e439a1197d47b76ea7f8f），ZIP CRC及仓库记录摘要一致。实际人工查看admin-login.png 1440×900及admin-login-narrow.png 640×900：深蓝发光原创SVG购物车、右侧切角登录面板、两个输入框、底部功能区；窄宽单列无明显截断。已读UI Skill及相关4份reference；本窗口未取得批准原图进行直接像素对照，UI-10部分验证，UI-04/05/06/07未覆盖全矩阵、真机和200%缩放未测；不得称全部视觉验收。功能测试通过，用户要求进入下一阶段，允许测试预览资源更新，不是正式生产发布。
AD-LOGIN-TECH-02（待CI）：独立Admin Static Preview Update只下载已成功Run 47479880903的构建物15915499347，固定Revision和7文件SHA256及严格文件集合。先hosted验包；源站仅已确认Runner检查项目管理标识、服务活动、已有后端Revision 2f8c532b、原首页与Nginx配置、旧版index摘要，获取同一发布锁。仅在既有release/site/admin添加新哈希资产（保留旧资产）、私有备份旧index、原子切换；两层HTTP资源字节/MIME、首页和配置不变、本地真实登录/列表/退出/401通过才保留，否则恢复旧index。只更新静态文件，不安装、重启、修改Nginx、业务、数据库或密码。公网独立验证新资源及HTML严格摘要，Chromium验证新版登录并截图，任何CDN改写仍失败，禁止发送密码或token到公网验收。公网失败保留本地已验证预览，不标公网验收成功；第三方脚本待管理者处理；APP不变。

## AD-LOGIN-TECH-02 首轮失败及脚本传输修复（待CI）
AD-LOGIN-TECH-02 首轮部署失败：实际受测Commit `25c0c98f839ce841a5842bb97abafd747ddd972a`，[Run 47480769096](https://github.com/2111854296/value-ecommerce/actions/runs/47480769096) completed/failure。verify-package 145550897518 success；origin-static-update 145550954832 已成功下载固定构建物15915499347并核验ZIP摘要3630851299f449f014d4a1274f89f9903fe1da21e75e439a1197d47b76ea7f8f，04:51:43Z下载raw.githubusercontent.com发布脚本超时，curl退出28，未执行发布脚本/切换index；public-browser 145551189388、public-fidelity 145551189416 skipped。最小修复：在hosted已核验构建物的Job内从同一GITHUB_SHA checkout生成发布脚本、Revision和SHA256SUMS，上传同Run短期artifact；源站通过已实际成功的Actions artifact传输下载并核对Revision及SHA256再执行，取消源站单独raw网络下载。保持固定前端包、发布锁、源站所有权/摘要检查、本地真实登录、回滚及公网严格验收不变；无UI/后端/数据库/密码/APP修改。新CI待验，失败按真实日志修复，不重复运行。

## AD-LOGIN-TECH-02 部署结果 / AD-AUTH-RESET-01 测试管理员密码重置（待CI）
AD-LOGIN-TECH-02第二轮真实结果：Commit `ba5e0742a03920609f6ef58b3bb0d60a40cf0bf5`，[Run 47481050252](https://github.com/2111854296/value-ecommerce/actions/runs/47481050252) completed/failure 3/4；verify-package 145551824517、origin-static-update 145551893891 success（04:54:43Z新版源站18765/8080、真实管理员登录/列表/退出/401及首页配置不变）；public-browser 145551993425 success（04:55:48Z新版公网1440×900/640×900正常渲染，截图15916072782未在本轮人工查看）；public-fidelity 145551993394 failure（04:55:00Z新JS/CSS/SVG与MIME、入口引用和匿名401通过，HTML摘要不符）。新版实际发布，公网严格安全验收未完成，未提交公网凭据。
AD-AUTH-RESET-01（待CI/密钥）：用户明确要求修改测试管理员密码。当前源站admin为随机密码而非同名密码。新增独立Admin Test Password Reset工作流；仅从GitHub Actions Secret VALUE_ADMIN_RESET_PASSWORD读取新强密码，缺失或不符合长度/复杂度则不改数据；禁止在公开仓库、日志、artifact或workflow输入中传密码，不将admin设成弱密码。hosted执行PHP语法检查并将同Run脚本与Revision/校验和传送给指定项目Runner；原源站仅检查已部署独立预览环境、精确测试DB与用户id=1/public_id=preview-admin/login=admin/platform-admin，使用应用最小权限PDO事务更新bcrypt哈希、清除失败次数/锁定、撤销该用户历史会话；同步既有0600密码文件，不修改其他用户或业务记录。事务失败不改文件，若提交后本地文件同步或验收失败则报告实际阶段、不自动恢复旧密码；可用同一secret安全重试。完成后仅通过本地真实API验证登录/列表/退出/401，不传凭据至尚有额外脚本的公网。实际密码尚未修改；须由管理者在GitHub设置此secret并运行/重试指定Job，成功后删除临时secret。保留现有前端、数据库实例、服务和APP，不重复部署；公网第三方脚本问题仍待管理者关闭。

## AD-AUTH-RESET-01 一次性内部测试密码初始化（待CI）
AD-AUTH-RESET-01首轮Run 47481788626 completed/failure：prepare 145554181718 success；reset-test-admin 145554245702于05:03:19Z因缺secret退出，未修改密码。用户随后明确指定仅内部测试账号使用同名临时密码，不需要自行录入secret。按授权改为一次性独立合成预览库初始化：确认原源站/原release/精确DB/管理员身份，使用已有最小权限PDO事务设置测试管理员同名密码的bcrypt哈希、清锁、撤销该账号会话并同步私有密码文件；保持同Run脚本摘要/发布锁/本地真实登录验证。成功后在私有目录写一次性标记，重跑仅验收不再重置，正式管理员密码由用户自行改。该测试初始密码可猜测，公开仓库会暴露默认规则，外部域名当前可访问，因此禁止真实业务数据和生产使用，建议限制测试网络访问，正式上线前必须改强密码及解决外部第三方脚本。未执行实际公网登录，不重启、重装或改变其他账户和业务。手机登录页溢出另列待修，本批只按用户最后要求处理数据库测试密码。新CI待验，不虚报修改成功。

## AD-DASH-01 / AD-LOGIN-MOBILE-01 平台后台完善第一批（待CI）
AD-AUTH-RESET-01已验：Commit `03c3e1bf06ee44175447d52696242bf822c2581d`，[Run 47482382587](https://github.com/2111854296/value-ecommerce/actions/runs/47482382587) completed/success，prepare 145556097294、reset-test-admin 145556132414；05:10:03–04Z真实测试库密码哈希更新、历史会话撤销、私有凭据同步、本地真实登录/用户列表/退出/401通过。用户反馈已可登录；不重复重置，不记录密码。外部HTML严格一致性仍未解决；公开测试禁止真实业务数据，正式发布前需安全门禁和强密码。
AD-DASH-01 / AD-LOGIN-MOBILE-01（待CI）：用户同意优先完善平台后台、APP暂缓。现有17一级菜单、30真实只读列表；新增仪表盘8项来自现有授权分页API total的真实记录数（用户/商家/服务商/订单/库存/贡献值账户/代金券账户/风险案件），加载与失败不显示0，刷新、各列表快捷入口、全部子菜单按已接入只读/待开发/未授权区分。移除固定演示业绩与图表，不以订单记录冒充支付/消费额，未确认金额、收益、券生命周期和时间口径保留说明。移动登录取消嵌套overflow:auto，clip装饰、保持单一文档滚动、100dvh、紧凑插画/短屏隐藏装饰、安全区与48px控件，桌面品牌不变。已读AGENTS/UI Skill/适用4参考，新增单测、真实浏览器8项total对照、刷新、导航和320/360/375/390/414/430/640及短横屏检查与截图；尚未实际CI、人工查看新截图、真机、键盘/全对比度和200%缩放完整验收，不称已发布。仅前端与回归测试，不修改API/DB/密码或其他端。先验Foundation CI与Admin Preview Acceptance，通过后从新已验构建物独立静态更新（旧发布脚本固定首版，不可重跑）；公网严格一致性问题另行解决。随后按已批准功能矩阵逐步补空白菜单、读写管理与权限测试，未确认支付、激励和结算不开放。

## AD-DASH-01 / AD-LOGIN-MOBILE-01 实际回归及 AD-DASH-DEPLOY-01
AD-DASH-01 / AD-LOGIN-MOBILE-01实际受测Commit `8afae4d4edab49c370d0e764f5978c1fc670ca2b`，Foundation CI [47483202853](https://github.com/2111854296/value-ecommerce/actions/runs/47483202853) 6/6 success，Admin Preview Acceptance [47483202905](https://github.com/2111854296/value-ecommerce/actions/runs/47483202905) 2/2 success。isolated-preview 145558725921日志05:21:01–12Z：48表89外键恢复、44文件及5项负向校验、8项真实API统计与刷新、320×568/360×640/375×667/390×844/414×896/430×932/640×900/740×400登录尺寸检查、33项真实HTTP/浏览器、15项门禁、门禁下33项、回滚5路由通过；browser-integration 145558725746实际87项及服务商68项。实际下载构建物15916839284（342567字节，SHA256 f72e33787096bbcf622a0b1fd931bc8c091956cbeab8591cef09f2d550303e14）、UI证据15917217358（6854110字节，SHA256 2b97d794c3fcad7e24faa53742dd4fab5a2071959dedde6d3d6d4ffbda9c1546），ZIP CRC、已记录摘要与7文件逐一SHA256、Revision核验通过；本窗口实际查看11张无门禁截图缩略总览，登录表单未见明显截断、740×400为可滚动593px完整页面截图，仪表盘8张统计卡和功能目录、用户列表正常布局。UI-01已读AGENTS/Skill及4适用references，原批准图未取得直接对照；UI-02/03/06/10部分截图检查，UI-04/05/07未完整覆盖，UI-08真实权限/统计API回归，UI-09实际CI成功，UI-11非APP。未测真机、200%缩放、全对比度/键盘矩阵，不能称全部视觉验收。
AD-DASH-DEPLOY-01（待CI）：按已批准测试预览顺序，仅替换独立发布脚本的固定前端Revision、前一版index SHA、7文件SHA及两处下载Run ID；新构建物来自实际通过的47483202905，前一版已通过源站验收的index为f62b8f33986b2a2c8167995d1f4ca37db29cddbc8c87d3320e7f933c18099f5c。保留既有后端Revision、同Run脚本传递、发布锁、旧资产与备份、本地登录及失败回滚，公网严格HTML/资产及浏览器验证不降级。禁止重置密码、修改业务、数据库、服务配置或CDN；不提交公网凭据。旧公网HTML改写仍是阻塞；仅合成测试环境，弱临时密码必须在生产前更换。新CI待真实验收，APP保持原样。

## AD-DATA-01 真实API与丰富模拟测试库（待CI）
AD-DATA-01（待CI）：用户明确确认后台优先、功能真实API读写、数据库丰富合成测试数据、前端不硬编码业绩，APP最后。新增独立研发计划 docs/development/admin-console/REAL_API_DEMO_DATA_PLAN.md、40表合成数据生成器与真实API验证脚本、Admin Demo Data工作流，目标240用户24商家48门店120商品240SKU480库存360草稿订单等，完整数量见计划。仅已授权独立预览库，保留原管理员、其他记录和服务；先hosted MySQL5.7真实迁移/事务冲突回滚/重复执行测试，再源站共享锁下事务插入与30真实API列表分页及详情检查。未确认正式资金业务仅草稿/未验证；不新增登录凭据/角色，不接触真实业务。实际写入数量与验收尚待CI。上一批8afae4d基础及后台专项8/8成功；77574f0静态发布Run47483941925源站更新和公网浏览器成功，公网HTML严格校验失败，独立阻塞不放宽。不得重复部署或重置密码。

## AD-DATA-01 实际验收 / AD-CORE-01A 基础数据详情（待CI）
AD-DATA-01已实际验收：Commit `6495f63635b42e74bce846279a52419e185337a7`，[Run 47484538323](https://github.com/2111854296/value-ecommerce/actions/runs/47484538323) completed/success 2/2。verify-fixtures 145563017659：05:35:20Z冲突事务回滚、48表89FK、重复执行不插入、原凭据/角色不变。populate-preview 145563217878：05:35:37Z实际Synthetic fixture committed，40表4755条；05:35:39Z真实30个API列表总数、分页、订单/风险详情及本地会话通过。用户241（240新增），商家24、门店48、商品120、SKU240、库存480、订单360、服务商12、贡献值账户264/流水528、券账户264；原管理员保留。不得重复导入或重置密码。此前静态发布77574f0 Run47483941925 3/4，origin-static-update145561167094通过，public-fidelity145561269586因公网HTML改写失败，保持严格阻塞，暂不送真实数据/公网凭据。
AD-CORE-01A（待CI）：在已确认后台优先计划下拆分基础管理为先读、后写。新增平台admin-stores/admin-products独立权限与真实分页API、门店和商品菜单（32个只读入口，保留17一级菜单）；用户/商家/门店/商品四类详情采用固定投影、授权、参数边界、真实关联计数和商品SKU精确价格，最多100个SKU并提示截断；不返回密码、token、内部角色、联系方式；不扩商家/服务商权限，不修改既有列表契约。复用AntD列表/抽屉，加载、错误、重试、关闭，所有字段来自服务端。新增独立OpenAPI及真实HTTP拒绝、分页、404/422、详情、商家隔离测试，Foundation及隔离Nginx/FPM浏览器和截图回归。48表89FK无迁移，无真实库修改；下一步先验CI、人工截图，随后制定保留现有模拟数据和密码的后端+前端发布流程（旧静态更新仅能换前端，不可直接重跑重装），再AD-CORE-01B新增/编辑与审计。UI已读取AGENTS/Skill/四参考，现有风格保留，截图及缩放真机未验；未宣称UI通过或发布。公网严格安全阻塞独立待处置。

## AD-CORE-01A 实际回归及截图证据补验
AD-CORE-01A实际受测Commit `0c949fd3021166979ef4b39391be6119047b759b`，Foundation CI [47485074513](https://github.com/2111854296/value-ecommerce/actions/runs/47485074513) 6/6、Admin Preview Acceptance [47485074511](https://github.com/2111854296/value-ecommerce/actions/runs/47485074511) 2/2成功。backend-api 145564726253：449项认证/HTTP、174项服务商HTTP、144项契约响应、原事务专项均通过；browser-integration 145564726044：94项及68项服务商Chromium通过；isolated-preview 145564726342：48表89外键恢复、8尺寸登录、8项真实指标、37项真实浏览器/HTTP、15项门禁、门禁下37项、5路由回滚成功。已下载UI artifact15918595375（8052228字节，SHA256 7001f686c006f556caa92f21d03b7873ea3a59a3a1e53e26d1423b4c75fd3149），实际核对ZIP CRC和摘要，人工查看18张无门禁截图总览。登录、仪表盘及四类列表布局可见，但4张详情命名截图只呈现列表，抽屉未出现在画面；DOM文本waitFor不代表进入视口，疑似截取滑入前，不能将功能通过当详情视觉验收。原批准图直接对照、完整对比度/键盘/200%缩放/真机未验。
AD-CORE-01A-VIS（待CI）：最小修复隔离浏览器截图证据采集，不改业务/UI源码。等详情内容加载后检查AntD抽屉包围盒在实际视口、动画结束、详情内容真实命中测试，再截图（不取消CSS动效），对四类详情统一执行，保留既有HTTP/鉴权/门禁/关闭断言；不放宽任何验收。新CI通过后下载实际截图人工复核，失败按日志修复，方可准备前后端联合测试发布。现有部署的BASE_REVISION与前端Revision不同，原deploy.sh明确拒绝覆盖现有DB；联合更新须固定成功candidate、比对旧后端源码/依赖/迁移文件、先验证独立回滚，保留运行时、4,755条合成数据、原账号及配置，禁止重装数据库或重置密码。正式公网HTML安全阻塞未解决，APP保持不变。本批无源站写入。

## AD-CORE-01A-VIS 实际验收及联合更新准备（AD-CORE-DEPLOY-01A）
实际受测 Commit `1ee10906804a1eb2cff4da58e43c8d0cb66d4ef4`，[Admin Preview Acceptance 47486410412](https://github.com/2111854296/value-ecommerce/actions/runs/47486410412) completed/success 2/2，isolated-preview 145568980987、origin-runtime-inventory 145568981174。实际日志05:58:57–05:59:17Z：44文件及5项负向检查、48表89外键恢复、37项真实浏览器/HTTP、15项独立门禁、门禁下37项、5路由回滚及原首页字节不变通过。
实际下载[截图15918816645](https://github.com/2111854296/value-ecommerce/actions/runs/47486410412/artifacts/15918816645)，8110688字节，SHA256 b6a7dd2f3f1e9b26410b86d249513e0dc58bda49debb2879dd1fa8446fb4b5e8，ZIP CRC通过；人工查看四类无门禁1440×900详情截图总览，用户、商家、门店、商品抽屉均实际可见，商品SKU表可见，修复前的详情截图缺失问题得到验证。未完整验收批准原图、对比度、键盘、200%缩放、真机及门禁截图，不能标记全部UI验收。用户要求截图以URL提供。
实际下载[候选包15918558363](https://github.com/2111854296/value-ecommerce/actions/runs/47486410412/artifacts/15918558363)，387274字节，SHA256 3815640d33c4e91ece98da0e4fc898fae0fc3e99474be030fc7edb1e148bd925，ZIP CRC、文件集合、REVISION及44个MANIFEST SHA256逐项匹配。GitHub compare 已部署后端基线 2f8c532b2d8d82d502b2d9cb8e78329d250c81a8 至候选版：ahead 13 commits，40个变更文件；后端变更仅 src/app/AuthApi.php、src/route/app.php、admin-master-read.openapi.json 及两份测试，未改迁移、Composer依赖声明或其他运行时代码；生成的composer.lock与源站实际锁仍须核验，不据此假定依赖完全一致。
下一步 AD-CORE-DEPLOY-01A：仅准备独立联合更新与回滚验证，不复用初始化deploy.sh。固定成功Run及候选包SHA，核对已有release标识、实际旧PHP文件及依赖锁摘要、全部15个迁移文件、旧index与首页摘要、运行时和服务归属；任何差异或未知即停止，不输出凭据。先在隔离hosted环境证明同一后端与前端版本切换、旧版恢复、数据保留及真实权限/API测试。后续源站执行须共享发布锁、备份可恢复、保留4755条合成测试记录与原管理员/配置、只改批准文件、无DB初始化/迁移/密码重置；先确认旧版可恢复和候选版本地成功，公网严格完整性仍独立阻塞，禁止公网发送凭据。仅完成候选包/截图验收与仓库差异预检，未实现或执行联合发布脚本，未修改源站。通过后再进行AD-CORE-01B，APP保持不变。

## DB-V2-01 / UI-NAV-01（用户确认，待CI）
参考CRMEB业务覆盖、自主字段命名。可执行候选 `services/backend/database/upgrade-candidates/016_commerce_master_data.sql`：旧表新增160列、14张新表共110列，目标62表/571字段（源码估算）/113外键。保留原15份正式迁移和数据、既有部署包；Foundation数据库Job执行原迁移测试后验证候选、旧48表投影不变及新增约束；未修改源站、未开放API、未重置账号。详见 docs/development/DB_V2_MASTER_DATA.md。先核对新Run/Job/日志，失败修复；成功后继续逐模块字段差距、正式迁移与4755条合成数据备份恢复、API权限/前端联调。旧AD-CORE-DEPLOY-01A候选暂冻结，禁止重复发布。
UI-NAV-01：用户要求三后台复杂表单及长详情（特别是商品新增/编辑）走独立完整页面，优先新标签打开，禁止大型抽屉/弹窗；已更新AGENTS、UI Skill、后台参考及UI-12门槛，旧抽屉迁移待开发，APP最后。

## DB-V2-02（待CI）
DB-V2-01 已真实验收：Commit 8ae5a43c5ea11c078a3c2b2139b6def007b99e0e，Foundation CI [47489589694](https://github.com/2111854296/value-ecommerce/actions/runs/47489589694) completed/success 6/6。database-migration 145579027672 日志 2026-12-05T06:34:36.1320067Z：301→571字段、62表113外键、原48表投影完全一致、10项非法约束拒绝及合成写入通过。backend-api 145579027729：449项认证HTTP、174项服务商HTTP、144项契约检查、原订单库存/账本/审计专项通过；browser-integration 145579027378：94+68项真实Chromium通过；三端构建成功。注意API与浏览器仍使用原15份正式迁移，不是扩展结构联调，未修改源站。
本批新增29张运营/会员/评价收藏/仓储物流/支付退款/发票候选表，302列、56外键，目标91表873列169外键（源码统计，待实际验证）。文件 services/backend/database/upgrade-candidates/017_commerce_operations.sql；详细字段字典 docs/development/DB_V2_COMMERCE_OPERATIONS.md。真实数据库Job在016后测试全部62表历史数据迁移及新草稿写入前后不变、20项非法关联拒绝；现有API/浏览器仍用旧15份迁移。无自动支付、退款、开票、会员授予或库存扣减，无源站修改。核验新Run/Job和日志后再继续DB-V2-03；正式迁移/4755条合成数据备份恢复/新API及UI独立页联调仍待完成，旧联合发布冻结。APP最后。


## DB-V2-03（待CI）
DB-V2-02 真实验收：Commit 5da526ea1b28423db2290cafd76ab2539af16881，Foundation CI [47490433434](https://github.com/2111854296/value-ecommerce/actions/runs/47490433434) completed/success 6/6；database-migration 145581689536，06:44:29Z 62表571列113外键、48表原投影保留及10项拒绝，06:44:31.6539237Z 91表873列169外键、62表原投影不变、20项负向及29表合成写入通过；backend-api 145581689535：449项认证HTTP、174项服务商HTTP、144项契约、原10项事务专项通过；browser-integration 145581689577：94+68项真实Chromium通过；三端构建成功。API/浏览器仍原15份正式迁移。
本批候选新增25张表、266列、58外键，目标116表/1139列/227外键（源码统计，待真实MySQL核对）。文件 services/backend/database/upgrade-candidates/018_core_business_drafts.sql，字典 docs/development/DB_V2_CORE_BUSINESS.md。补贡献值/价值代金券政策及审核证据、职级、推荐关系、服务商入驻及区域服务关系、团队和门店员工、供应商资质/报价/采购、普通商城促销优惠券、对账审核。所有新增业务仅草稿或受控元数据，禁止实际授予权限、交易、资金及库存执行；不自定业务公式。仅在Foundation隔离数据库Job追加候选，保留91表原数据，25项负向约束、25表写入；原15份正式迁移及源站不变。待CI真实结果，再推进DB-V2-04（财务结算草稿、客服通知、RBAC与审计，补遗漏履约和营销结构）；之后全候选迁移/4755条合成数据备份恢复、新API、独立页面联调。APP最后。旧联合发布冻结。


## DB-V2-04（待CI）
DB-V2-03 真实验收：Commit 3ff52fc80260efeb9486dacd212b14a7835ede6f，Foundation CI [47491228983](https://github.com/2111854296/value-ecommerce/actions/runs/47491228983) completed/success 6/6，database-migration 145584192451 日志 2026-12-05T06:53:57.0154603Z：116表1139列227外键、原91表投影不变、25项负向及25表合成写入通过；backend-api 145584192277：449项认证HTTP、174项服务商HTTP、144项契约通过；browser-integration 145584192441：94+68项真实Chromium通过；三端构建成功。API/浏览器仍使用原15份正式迁移。
本批新增27张候选表/268列/52外键，目标143表/1407列/279外键（源码统计，待真实MySQL验证）。文件 services/backend/database/upgrade-candidates/019_platform_operations_drafts.sql，字段字典 docs/development/DB_V2_PLATFORM_OPERATIONS.md。新增财务结算/付款申请/审核/导出草稿、客服工单消息附件分配、通知模板投递和偏好、权限目录/角色变更草稿、平台与商家审计、系统配置版本、退货包裹、自提核验、普通券领取/使用意向。现有订单、库存、账本、角色与权限不变；不执行交易、发券、发通知或授权。隔离数据库Job比对116表全部原投影、逐表写入/负向约束、精确金额、默认草稿。未改正式迁移/部署/源站。新CI通过后优先DB-V2-05：在独立CI用原有4755条合成样本进行完整候选迁移、备份恢复和现有API/浏览器兼容性验证，再按剩余真实业务差距补充，明确升级门禁后方纳入正式迁移。UI独立页面、APP最后不变。


## DB-V2-05 / AD-DATA-V2-01（待CI）
DB-V2-04 已真实验收：Commit 4693459fa9dfdb8beea593ad90a0a268905f49fb，Foundation CI [47491989039](https://github.com/2111854296/value-ecommerce/actions/runs/47491989039) completed/success 6/6；database-migration 145586584782 日志 2026-12-05T07:03:15.0525652Z：143表1407列279外键、原116表投影不变、27项负向及27张表合成写入通过；backend-api 145586584817：449项认证HTTP、174项服务商HTTP、144项契约；browser-integration 145586584650：94+68项Chromium。此前API/浏览器仍旧15份迁移。
新增 GitHub-hosted 独立升级/恢复Job：真实MySQL5.7原15迁移→原40表4755条合成样本（另保留管理员）→原版备份校验及独立恢复→016至019候选迁移→48表旧字段逐行完整比较→V2独立备份恢复字节比较→恢复库最小权限账号运行现有30列表/详情/登录退出且源库不变。另增V2专用API与浏览器回归Job，在原脚本只增加显式隔离候选迁移开关，原6个回归Job保持。用户要求演示数据更真实，增加12一级、24二级、60末级（共96平台分类）与24自然名称商家/48店/120商品，60末级各2商品；240个自然中文虚构姓名（不采真实用户）。原样本迁移恢复核验完成后才在独立CI样本补充分类、名称、3张经公开授权/原SHA1验证的水果图片及6个SKU图片关联；图片生成本地CI artifact，未采集京东淘宝受限素材，不热链、不上传真实客户数据。仅3商品照片，其他商品照片及真实规格、价格展示完善后续任务；历史订单商品名/价格快照保留，现有API暂不投影姓名或图片，需后续授权API及UI接入。原15正式迁移、现有源站、账号、数据均未改变。详见 docs/development/DB_V2_UPGRADE_PROOF.md。待新CI实际成功后再推进V2升级门禁/数据完善/商品独立编辑页；APP最后。


## AD-DATA-V2-02 / AI-MEDIA-01（待CI及服务器上传核验）
DB-V2-05 已真实验收：Commit 8d656cebaac1eb044a9c4c17ab3981184b1a5350，Foundation CI [47493587755](https://github.com/2111854296/value-ecommerce/actions/runs/47493587755) completed/success 9/9；db-v2-upgrade-proof 145591574929，07:21:40.7156043Z 4755条与原管理员、48旧表投影完整保留，143表恢复dump逐字节一致；恢复库账号拒绝访问源库，30个真实API列表/详情/登录退出通过，源库dump不变；07:21:43.7216892Z 12一级/24二级/60末级/120商品、240虚构姓名/24商家/48门店/3图6SKU已验证。backend-api-v2 145591575094：449+174 HTTP、144契约通过；browser-integration-v2 145591575019：94+68真实Chromium通过；原6Job全部通过。上次图片为历史外部素材，用户本次明确改为AI生成，不继续采集。
用户要求10张AI图片直接上传服务器并绑定数据库。已实际生成、压缩为800×800 JPEG、通过Git对象SHA核验全部10份原始文件（总723821字节），写入 services/backend/tests/fixtures/ai-demo-products，真实商品/商家编号与SHA256见 SOURCES.json；替换原联网图片获取为离线校验/复制，不再下载第三方素材。隔离CI进行10主图、10商品媒体、20 SKU图逐条归属/对象键校验；原9Job全成功后，仅本次精确提交的origin-ai-photo-stage Job 在既有指定预览服务器共享锁下上传已验收图片至项目私有 media-staging/<revision>/demo-products，核对字节、只读实际预览数据库规模。未将暂存目录设为公网路径，不执行DDL/数据库绑定/服务重启；实际旧源站升级须确认原库、备份可恢复和运行时权限、正式迁移及新API资源投影、静态路径验证，后续事务写入10商品及20SKU路径并进行浏览器真实HTTP图片验证。禁止旧部署覆盖、原账号重置或真实业务数据更改。当前仅已提交，服务器Job结果需实时核对。APP最后。


AI-MEDIA-01-CI-FIX（待CI）：初次提交 46aa98110509ab9390f00f77f37a7f2d5bb3b959 的[Run 47494895269](https://github.com/2111854296/value-ecommerce/actions/runs/47494895269) completed/failure，0 Jobs，工作流解析阶段未进入测试；源码检查定位新增origin Job的if裸YAML标量含冒号加空格（未取得独立GitHub语法标注）。仅改为合法folded scalar且绑定本次精确修复提交消息，原9项测试及服务器防护保持；10个真实JPEG Git blob已通过树/大小/SHA核对，临时个人Library传输文本已移入垃圾箱。无源站写入证据，核对新Run/实际Job及日志后再确认图片暂存；DB仍需后续V2升级及事务绑定，不冒充完成。


## DB-V2-ORIGIN-01（待CI）
AI-MEDIA-01 实际成功：a59fdfd，Run 47495024124 10/10，服务器Job 145596687372 07:40:35Z 10张真实JPEG暂存成功，48表301列89FK，120合成商品；CI Job 145596074092 10主图/20SKU绑定及4755旧记录恢复通过。
独立专用Workflow .github/workflows/v2-preview-shadow.yml：从官方MySQL5.7.44镜像提取mysqldump，打包固定四份候选SQL与图片关联脚本；专用源站runner固定路径、锁、原release、原schema和已上传图片SHA校验。实际V1备份仅保留在服务器私有目录，恢复到独立value_ecommerce_preview_v2_candidate并比对dump，应用016-019及合成样本分类/名称/10主图/20SKU路径，原订单/账本/库存/账号投影比对。临时最小权限候选账号清理，失败仅删除本次新建候选库；绝不修改当前env、现有服务和路由，原库继续V1。候选完成后仍需源站停写窗口/新鲜备份、会话处理、真实API图片投影、静态资源访问及切换回滚验收，不将候选路径写入正在运行的旧库。若原库发生变化，禁止直接切换过期副本。旧部署包不含mysqldump，本次先补可验证客户端；真实执行结果待CI。APP最后。


DB-V2-ORIGIN-01-FIX（待复测）：Run [47496144952](https://github.com/2111854296/value-ecommerce/actions/runs/47496144952) failed，package Job 145599582700 2026-12-05T07:51:54.9316739Z awk 路径匹配转义语法错误，exit 1；origin-shadow 145599678664 skipped，无源站操作。PHP语法通过、官方MySQL5.7.44镜像下载成功。修复为substr($3,1,1)=="/"并独立保存ldd清单、校验非空及无缺失依赖；临时用户CREATE/GRANT分离保证授权失败可清理，新增候选账号拒绝访问现有库及图片清单精确匹配测试。保留旧库、原env及路由，仍不执行切换；等新CI实际结果。


## AD-CATALOG-V2-01（待CI）
DB-V2-ORIGIN-01-FIX 已真实验收：Commit de7e257e8074c8095540594cd7b81823325d824f，[Run 47496484594](https://github.com/2111854296/value-ecommerce/actions/runs/47496484594) 2/2成功；package 145600643769，origin-shadow 145600741386：07:56:43Z 实际服务器备份独立恢复逐字节一致，07:56:49Z V2候选143表1407列279FK、10主图20SKU图10媒体记录；旧库仍V1、原env不变，私有备份保留，未切换。
新增平台/商家商品V2分页与详情、平台用户姓名详情共5个只读路由，复用现有会话、权限及租户归属，原V1契约不变；三级分类、品牌、扩展商品资料、SKU价格规格、图片对象键固定投影。仅安全demo-products JPEG键，不返回任意路径或成本、联系方式等受限字段，不是已服务URL。旧库新路由503，原路由继续工作。新增OpenAPI services/backend/contracts/catalog-v2-read.openapi.json 和真实V1/V2 HTTP权限、租户、分页、路径过滤、敏感字段断言；待CI。后续独立商品页面、真实静态资源HTTP验收及新鲜备份、停写与回滚门禁。未改源站、未切换库或实际发布图片，过期独立副本不可直接切换。APP最后。


## AD-CATALOG-PAGE-01（待CI及视觉验收）
AD-CATALOG-V2-01 实际验收：Commit 4e95b7b7e5db03a1d0c08b4297e81174bd05033f，Foundation CI [47497351806](https://github.com/2111854296/value-ecommerce/actions/runs/47497351806) completed/success 9/9（专用origin-ai-photo-stage按条件skipped）；backend-api-v2 145603332394：466认证HTTP、174服务商HTTP、144契约；backend-api 145603332606：458认证HTTP、174服务商HTTP、144契约；browser-integration-v2 145603332461：94+68 Chromium。V2目录及旧库隔离/租户检查日志通过。
平台商品详情由大型Drawer迁移至独立完整hash路由（兼容/admin/固定静态路由），保留旧列表与分页，返回列表/浏览器前进后退、深链接及刷新重新登录。页面复用AntD白卡/深蓝后台框架，V2真实基础资料、三级分类、SKU、图片关联状态；旧库V2接口503时回退V1并明确提示。图片对象键不是URL，不显示假图或热链。令牌仍仅内存，同标签默认，新标签直接访问独立登录，无URL凭据；当前只读，不假装新增、编辑、保存可用。新增route单测、legacy/V2真实Chromium独立页、无Drawer、分页保留、前进后退、独立登录、刷新认证及1280/1440/1920截图，更新原隔离preview截图采集兼容独立路由。仅平台商品详情，其他旧抽屉、商家端、商品写API、长表单、实际图片HTTP、源站更新仍待做。尚未实际渲染/人工截图检查，UI-01源码/规范已读，批准图直接对照未做；UI-02~10及UI-12未完成实际验收，UI-11 N/A后台；新CI通过且截图人工核验后再进入新增/编辑及发布门禁。APP最后。

## AD-CATALOG-PAGE-01-FIX（待复测）
实际失败Commit 62fdf2b476fe82cb444c5c69e6fd2c44985d84dc；Foundation [47498577766](https://github.com/2111854296/value-ecommerce/actions/runs/47498577766) 7/9成功，browser-integration 145607193116、browser-integration-v2 145607193141 均在browser_auth.mjs:115 等待关闭基础详情button超时：新AntD Button带href渲染为link，选择器与语义不一致。Admin Preview Acceptance [47498577787](https://github.com/2111854296/value-ecommerce/actions/runs/47498577787) 1/2成功，isolated-preview 145607193001 在browser.mjs:138 等待SKU-A-DETAIL超时；源码定位隔离Nginx只允许admin/[a-z-]+(/detail)?，拦截新增V2路径为404，前端仅对503回退。修复：明确原生返回列表按钮及可见名称、键盘Enter测试与返回分页断言；仅扩隔离Nginx明确三个已授权平台V2路由，保持其他路径拒绝；增加401、未列明路径404、V1真实503回退及独立页无Drawer检查。未放宽后端404/401/403，也未改源站Nginx、数据库或部署。原API/迁移/构建通过，但UI验收尚未通过。等待两轮新CI及截图人工复核，不提前开启商品写入任务。

## AD-CATALOG-PAGE-01-FIX 实际验收与接续（2026-12-05）
实际受测Commit 0e781d17bb4361f8b5cd70dd177cd678d73418eb；Foundation CI [47499027795](https://github.com/2111854296/value-ecommerce/actions/runs/47499027795) completed/success 9/9，专用origin-ai-photo-stage按条件skipped；Admin Preview Acceptance [47499027814](https://github.com/2111854296/value-ecommerce/actions/runs/47499027814) completed/success 2/2。原版browser-integration 145608606363、V2 145608606278 各99项Chromium及68项服务商Chromium通过；V2 backend-api 145608606273 466认证HTTP、174服务商HTTP、144契约及既有10项事务专项通过；db-v2-upgrade-proof 145608606381 确认143表1407列279FK、原4755行合成数据及管理员、48旧表数据完整保留、143表备份恢复逐字节一致、30真实API列表/详情、源库未改、12/24/60三级分类、120商品、240虚构姓名、24商家48门店、10主图20SKU图片关联。isolated-preview 145608606110：44文件/5负向、48表89FK备份恢复、44项真实Nginx/FPM浏览器和HTTP、15项外层门禁、门禁下44项复测通过；origin-runtime-inventory 145608605906成功。原三个浏览器失败已全部修复复测通过。
实际下载V2[截图证据15923573435](https://github.com/2111854296/value-ecommerce/actions/runs/47499027795/artifacts/15923573435)，1481074字节，SHA256 0ce9c6c430053427a88bf5c0e9371783715f83e6e8a0d333507c3e8a52ee9574，ZIP CRC成功；人工查看1280×800、1440×900、1920×1080 viewport的三张全页商品详情截图（实际PNG 1280×1073、1440×1073、1920×1080），独立工作区、菜单选中、基础资料、三级分类、SKU、图片关联状态、返回列表按钮均可见；无大型Drawer、未见横向截断。图为隔离合成数据，并非当前公开服务器页面。旧版截图包[15923646921](https://github.com/2111854296/value-ecommerce/actions/runs/47499027795/artifacts/15923646921)及[预览截图15923931535](https://github.com/2111854296/value-ecommerce/actions/runs/47499027814/artifacts/15923931535)仅确认存在，本次未下载复核。UI-01规范/源码已读，批准图直接对照未完成；UI-02桌面样本可见、UI-03仅关联提示无实际图片HTTP、UI-04返回键盘Enter已验证但完整键盘/触控未验、UI-05完整对比度/200%缩放/深色未验、UI-06窄屏及完整重排未验、UI-07正常/旧库回退已验证但全部异常状态未验、UI-08真实只读权限回归通过、UI-09实际CI通过、UI-10三张V2桌面截图人工检查完成但批准图对照未验、UI-11 N/A后台、UI-12只读商品独立路由/前进后退/分页/独立登录/刷新及键盘返回通过，新增编辑/保存/取消/长表单及未保存提醒未实现。不得宣称全部UI通过。
接续 AD-CATALOG-WRITE-01：先明确商品新建/编辑草稿、租户授权、字段白名单、多规格及精确价格验证、幂等/并发/审计、真实HTTP负向测试与独立完整页面；不得自行设定上架、审核、库存、资金规则。后续静态图HTTP验证、最新备份/停写与回滚门禁、服务器V2切换另行验收；旧源站仍V1，已有独立候选可能过期，不直接切换。APP最后。本次同步仅文档，不变更业务源码/服务器或主动重跑CI；实际受测SHA仍为上述commit。


## AD-CATALOG-WRITE-01A（已启动，待CI）
用户确认开始下一阶段。本批新增商品草稿请求校验及专项单测，接入原V1/V2 API CI；详见 docs/development/admin-console/CATALOG_WRITE_01.md。只做输入白名单、商品/SKU字段类型与长度、精确金额、幂等键和编辑版本格式校验，不注册写路由，不修改现有商品、数据库、源站、审核/库存/资金规则或APP。CI未验证，先核对本批真实Run/Job及日志；成功后继续01B独立草稿事务、授权、归属、幂等/版本/审计与真实HTTP负向测试，再独立编辑页面。截图只给链接，不回传图像。


## AD-CATALOG-WRITE-01B（已提交，待CI）
01A实际验收：a08c6cf9c0b350dbd7cb8325a8f601453a98e3da，Foundation Run 47501509140 9个Job成功、1条件跳过；V2 backend-api 145616368510及V1 145616368568原始日志各65项商品输入断言通过，另466/458认证HTTP、各174服务商HTTP及144契约通过。01B新增020独立候选草稿/版本表、平台管理员专用POST保存边界、商家/分类/三级末级/品牌/SKU归属、原子事务、actor级幂等重放、草稿版本冲突、平台审计；原商品和库存/订单不改。明确draft_id+expected_version配对用于已保存草稿的更新，product_id可单独用于已有商品的新草稿；不再把草稿版本当现有正式商品版本。V1无候选表时503。独立CI在原V2回归后应用020并测试，原143表升级链、正式迁移及部署不变。未实现草稿详情/列表、选项组合、媒体、UI、发布规则及真实多连接并发压力测试。待实际CI和日志核验；通过后补草稿读取、表单选项与独立页面。只回传文字及链接，APP最后。


## AD-CATALOG-WRITE-01C-API（已提交，待CI）
01B实际验收：bb531cc2240100b904c4225cdeff13a202461a4b，Foundation Run 47508345241 9个Job成功、1条件跳过。V1 backend-api 145637670618：68输入、5草稿边界、458认证HTTP；V2 backend-api 145637670719：68输入、24草稿HTTP、466认证HTTP，2草稿/3版本/3审计，原商品SKU库存订单数据摘要不变；两套174服务商HTTP与144契约通过。01C-API先完成独立编辑页所需4个真实GET接口：/api/v1/admin/products/v2/drafts（分页列表、可按商家过滤）、/detail（商家公开ID+草稿ID）、/prepare（已有商品归属验证，优先返回已有草稿最新版本，否则读取正式商品允许的字段与SKU，超过100条标记truncated，不允许后续页面截断保存）、/options（分页商家、租户分类、品牌、平台三级末级分类选项）。统一平台管理员授权，V1/V2未应用020时503，固定返回字段，不返回审计hash、请求键、成本或媒体路径；拒绝任意查询字段和跨租户资源；扩展真实HTTP测试，维持原持久化和原表不变断言。仅后端；未改UI、部署、数据库候选链或业务规则。待真实CI成功后，01C-UI实现独立新增/编辑页面、表单分页选项、草稿恢复及版本冲突处理、保存取消未保存提醒与浏览器验收。真实多连接压力、完整规格组合/图片、正式发布仍待做。CI仅文字与链接，APP最后。


## AD-CATALOG-WRITE-01C-API-FIX（已提交，待CI）
失败证据：4ab0177e21dbfee2118070db21b539a09aaa34a9，Run 47509367303，backend-api-v2 Job 145640858004，catalog_draft_http.py:81，原断言把SKU 201当首条。此前同库order_draft.php已为商品101新增SKU 101/102/104，并将101售价更新为20.00；接口按id排序属正常行为。修复仅测试：精确断言完整有序SKU ID 101/102/104/201、每条固定字段、编码和精确价格及201规格标签；不跳过测试，不改接口、数据库、UI或业务权限。旧测试与持久化校验保留。真实CI须重新通过后进入01C-UI；未通过前不得宣称本批完成。APP最后，CI证据仅文字和链接。


## AD-CATALOG-WRITE-01C-UI（已提交，待CI及视觉）
01C-API-FIX 实际受测 b4d7856c3049b58fd1cf952bc75dec2b2da5f468，Foundation 47509657543 9个Job成功、1条件跳过；V2 Job 145641825023 68输入/38读取HTTP/24保存HTTP/466认证，V1 Job 145641825024 68输入/12读取/5写边界/458认证；均174服务商HTTP及144契约，2草稿3版本3审计、原表数据不变。平台管理后台新增独立hash路由new/edit/drafts/draft（内存会话同标签，深链接重新登录），复用现有AntD白卡深蓝框架；真实分页商家/三级末级/租户分类/品牌选项、已有商品预填、草稿恢复、基本资料/多SKU显示标签、精确金额字符串、防重复提交、保存版本、错误及未保存确认，V1服务不可用明确提示。仅草稿，未新增/修改正式商品，不开放图片、完整规格组合、审核发布；未改源站或正式迁移。UI-01读取AGENTS/Skill/后台/设计/交互/视觉门禁、现有源码及产品页档案；批准图直接对照未做。UI-02~10及UI-12实际浏览器/视觉待验（UI-11 N/A）；新增路由单测、真实浏览器新建/编辑/保存/取消/未保存/旧库异常及三尺寸截图，020仅隔离V2浏览器测试库应用，保留原CI截图；不得以生成截图冒充人工视觉验收。未实测浏览器后退取消后的历史栈细节、200%缩放、窄屏和触控、全部异常。APP最后。


## AD-CATALOG-WRITE-01C-UI-FIX（已提交，待复测）
实际失败SHA 10933d0c899eca20f0ed585cee84dc3d516a5c21；Admin Preview Acceptance 47510597795 2/2成功，isolated-preview 145644726044 44项真实Nginx/FPM浏览器HTTP、15外层门禁及44项复测通过（仅旧预览能力，不代表新商品写入验收）；Foundation 47510597833 8成功/1失败/1条件跳过，V1 browser-integration 145644725956 100项及68服务商Chromium通过，V2 browser-integration-v2 145644725893 在browser_auth.mjs:127 精确getByLabel('所属商家')超时，未执行新表单保存。源码检查：下拉控件原先仅用包裹label，包含选项文本，精确标签定位可能不稳定；日志不能单独证明根因。最小修复为全部选项明确aria-label并按combobox及精确名称定位；增加真实商家/分类/品牌选项HTTP状态及商家返回值断言，区分接口失败与控件定位失败；不跳过新旧测试、不改鉴权/数据库/业务规则。待新CI两轮成功及真实截图人工核验，UI-10/12不预先判通过。无正式发布，源站不变；仅文字及链接。


## AD-CATALOG-WRITE-01C-UI-FIX-02（已提交，待复测）
真实受测 dee74ff2bc7035a017957f2c61e4e0f6f777c9a0：Foundation 47513570812 8成功/1失败/1条件跳过，V2 browser Job 145654052187 在browser_auth.mjs:165 精确定位取消按钮超时；已执行并通过其前面的真实商家/分类/品牌请求、两SKU新建草稿POST 200、版本1和回读名称及最大金额断言。V1 Job 145654052199 100+68 Chromium通过。取消为AntD双汉字按钮，自动插空格可能使精确语义名称不匹配；日志未证明唯一根因。修复明确aria-label、关闭自动插空格、非提交按钮类型，重试按钮同样明确语义。Admin Preview 47513570851 isolated-preview Job 145654052257：44真实Nginx/FPM、15外层门禁、44复测和停止身份验证器后3路径拒绝均通过，但HUP后关闭路由最终断言 /admin/ 失败（日志未输出实际状态）。现有仅单个404即结束等待，可能处于新旧worker交替。改隔离测试为最多15秒等待五个路径全部连续四轮404，再逐路径复核；过渡期间若出现非403/404/500立即失败，不接受放行，保留首页字节一致及内层健康检查。未改任何生产网关配置、真实权限、业务、数据库或发布。两轮新CI成功且人工视觉复核前不进入下一阶段；只回传文字和链接。


## AD-CATALOG-WRITE-02A 商品扩展资料与参数草稿API（已提交，待CI）
01C-UI-FIX-02 实际受测2a85683d3ac6a57c7a98343b9a5a621e5cd4c2ca，Foundation 47514549350 9个Job成功/1条件跳过，V2 browser Job145657061818 109+68真实Chromium，V1 Job145657061856 100+68；Admin Preview 47514549339 2个Job成功，isolated-preview 145657061725 44真实Nginx/FPM、15外层门禁、44复测及5路由关闭证明。前两处失败复测通过。V2截图Artifact 15930252440，未人工查看、批准图对照及完整UI-02~10/12仍待验，不得称视觉或发布完成。用户要求继续，先做不改UI的后端独立小批，视觉门禁保留。依据016已有列宽，扩展可选attributes对象：SPU编码、条码（字符串保留前导0）、搜索关键词、生产商、两字母产地编码（仅格式）、保障摘要、最多50条结构化参数（名称120/值500，禁止未知键、控制字符和HTML，ASCII大小写及精确Unicode重复拒绝，正式发布需另核DB排序规则）。真实读写接口支持属性入草稿版本JSON及受控回读；省略attributes时原请求规范化/幂等hash保持不变，已含扩展字段的草稿禁止旧客户端省略覆盖，409 ATTRIBUTES_REQUIRED；SPU校验当前租户正式商品冲突，不预占草稿SPU或代表已发布；真实HTTP增加负向、扩展回读、旧客户端保护、幂等冲突，并扩大原数据快照至规格/参数/媒体表。未改正式表、原候选迁移、UI或生产；旧UI不能编辑扩展草稿，前端扩展及明确保留/清空交互、已有商品扩展预填、完整规格选项组合、图像资源上传/审核发布及并发压力仍待做。需新CI通过后继续02B规格组合与SKU重量尺寸等；不得跳过人工视觉门禁或提前部署。CI仅文字及链接，APP最后。


## AD-CATALOG-WRITE-02A-FIX（已提交，待CI）
真实受测 acfca3ad65dd99487b0dc0a2fe702d7313c2984d，Foundation 47515257633：7成功/2失败/1条件跳过，V1 backend-api 145659242830及V2 backend-api-v2 145659242708 均在Catalog draft input validation阶段，catalog_draft_input.php:73严格数组相等断言失败，尚未运行本轮HTTP专项；其余构建、迁移、两套浏览器Job成功。源码确认PHP数组===同时要求键顺序：测试输入origin_country_code在warranty_summary前，规范化输出相反；属性值与类型断言应独立于调用者键顺序。仅修正专项测试：保留每个字段严格值/类型、精确字段数量，独立断言固定规范化键序，并验证逆序输入生成完全相同结果（幂等hash稳定）；不改业务解析、接口、权限或数据库，不跳过旧测试。待真实CI通过再继续02B；人工视觉验收仍待，源站不动，仅文字链接。


## AD-CATALOG-WRITE-02A-FIX-02（已提交，待CI）
真实受测0689289b73d71ed92db3b6f933084378f6a11d05，Foundation 47516234390 8成功/1失败/1条件跳过。V1 backend-api 145662292327 117输入断言、458认证、12草稿读及5写边界通过；V2 backend-api-v2 145662292330 117输入、466认证、174服务商HTTP及144契约通过，真实草稿HTTP在catalog_draft_http.py:103 SPU_CODE_CONFLICT断言失败。源码确认测试在成功创建后继续复用catalog-ci-create-001，服务按原设计先返回IDEMPOTENCY_CONFLICT而非正式商品SPU冲突。保留并明确测试该优先级，再用未使用的独立幂等键验证SPU_CODE_CONFLICT；失败响应不新增草稿版本审计，原持久化检查保持。仅修正HTTP测试及研发记录，不改变业务、鉴权、幂等顺序或数据库。未完成本轮后续HTTP及快照断言，必须等实际CI成功再继续02B。人工视觉验收仍待，源站不改，仅文字及链接。


## AD-CATALOG-WRITE-02B SKU规格组合及物理属性草稿（已提交，待CI）
02A-FIX-02 实际受测1f5b0c9e18593613d244c9db4518674c1fbe84b3，Foundation 47517064750 9成功/1条件跳过；V2 backend-api 145664869497 117输入、39草稿读取、30草稿写入、466认证、174服务商HTTP、144契约，2草稿3版本3审计及原表快照不变；V1 backend-api 145664869589 117输入、12草稿读取、5写入边界、458认证、174服务商HTTP、144契约。两次失败已复测通过。02B依据016表字段宽度及无符号INT，独立可选specifications对象，options有序（最多8组、每组1~50值、组名100/值120字符），sku_details完整覆盖请求内每一SKU、条码64字符保留前导0、重量克及长宽高毫米为0~4294967295精确十进制字符串或null。每个SKU每组恰选一个已声明值，禁止重复组合、未知/重复组和值、未知SKU、重复或缺失SKU、外部数据库ID、媒体键和受限字段；无规格组允许仅物理属性，草稿可为部分笛卡尔组合，不自动生成全部SKU。规范化组合选择按组顺序、明细按SKU顺序，旧请求未含扩展时hash不变；旧客户端不能省略已有specifications（409 SPECIFICATIONS_REQUIRED），显式完整替换才允许修改，保留attributes独立保护。扩展JSON持久化及受控回读、真实HTTP负向/重放/冲突/原表快照与专项单测，未改正式表及业务规则；ASCII大小写及精确Unicode重复规则最终发布前仍需DB排序规则核验。未做已有正式商品扩展/规格预填、UI表单、图片上传、发布/库存/运费规则及多连接压力；当前旧UI不可编辑含扩展的草稿，后续02C接入并验证。人工视觉验收仍待，APP最后，源站不改，CI仅文字链接。


## AD-CATALOG-WRITE-02C 商品扩展与规格独立编辑页（已提交，待CI）
02B实际受测b48662fcda17669037e1c9a6b823e77e3465aadf，Foundation 47517888675 9成功/1条件跳过；V2 backend-api 145667410341：176输入、39草稿读取、37草稿写入、466认证、174服务商HTTP、144契约，2草稿3版本3审计及原表快照不变；V1 backend-api 145667410410：176输入、12草稿读、5写边界、458认证、174服务商HTTP、144契约。02C复用现有独立hash商品工作区和深蓝白卡，新增可显式启用的扩展资料/参数、规格组/值及各SKU条码、重量克、长宽高毫米、组合选择；未启用则省略扩展兼容旧草稿，已有扩展必须完整回填/提交，禁止静默删除，显式移除组/值/参数需确认，移除值清除受影响选择并要求重选，编辑SKU编码和规格值保留对应关系。前端完整校验、明确单位与错误；后端最终校验不改。新增纯映射单测及真实浏览器新建、重复组合拒绝、保存读取、前导零和极值、编辑编码/规格值及版本2的请求断言；原截图三桌面尺寸继续保留。UI-01已读AGENTS、UI Skill、设计/后台/交互/视觉、状态、技术栈及现有源码，批准图未直接查看；UI-02/04/05/06/07/08/09/10/12均待实际运行或人工核验，UI-03此批无媒体新增、UI-11 N/A，前次视觉未验仍保留；不宣称完整视觉通过。已有正式商品扩展及规格组仍未自动预填（页面明示，仅草稿）；图片上传、发布、库存、运费、自动组合生成、真实并发、完整长表单缩放/窄屏/触屏验收仍待。CI纯文字和链接，源站不改，APP最后。


## AD-CATALOG-WRITE-03C-2A 正式商品图片关联预填（提交后待CI）
03C-1-FIX-02实际受测927d52ecfffff4bac50003610a13486bfc8f42ff，Foundation [47528713430](https://github.com/2111854296/value-ecommerce/actions/runs/47528713430) completed/success，9成功1条件跳过；V2 browser 145700909150 118+68，V2 backend 145700909193 215输入、41草稿读、50草稿写、37图片HTTP、466认证、174服务商、144契约，2路径2审计零二进制DB字段。03C-2A首次正式商品预填按商家+商品读取cover、通用image按sort_order,id稳定顺序映射gallery、SKU image按原SKU码映射；现有表无详情图分类，不假定detail，非image媒体不在本次草稿范围。采用既有媒体校验器，非法路径、重复、超限及未登记/损坏上传文件拒绝PREFILL_INCOMPLETE；demo历史键仅证明归属关联，不证明文件可访问。首次草稿不能省略已有media（MEDIA_REQUIRED），原正式表不变。现有编辑器复用hydrateMedia并更新提示；新增HTTP非法历史行拒绝探针（保留原负向读测试后才清理专用合成夹具）、合法预填、旧客户端保护及浏览器真实保存请求断言。未完成旧草稿补齐、历史demo真实预览、详情图历史分类、并发发布校验、人工视觉和生产发布。UI-01已读规范及源码，批准图未直接查看；UI-02至10及12待验、UI-11 N/A。CI待实际Run/Job，不宣称通过，APP最后，源站不改，CI仅文字链接。


## AD-CATALOG-WRITE-03C-2A-FIX-01 上传按钮稳定可访问名称（待CI）
实际受测75b8f8635c7bec7376a349b283dc102e486f3b67，Foundation 47529716667 completed/failure（8成功1失败1条件跳过），browser-integration-v2 145703960402于2026-12-05T14:20:19Z在第二次JPEG上传 browser_auth.mjs:210/226 等待精确名称上传按钮30秒超时；首次PNG上传及资源列表断言已过，第二次请求和后续断言未完成。V2 backend 145703960315成功：215输入、非法历史图片预填拒绝、41草稿读、51草稿写、37图片HTTP。Admin Preview 47529716677 2/2成功。为上传按钮设置明确aria-label及关闭自动中文插空格，浏览器等待可见后使用正常click（仍需可操作且非强制），不放宽真实HTTP、文件、预览、排序、保存、回读与截图断言。不确定名称变化是否唯一根因，待CI验证。仅当前批修复，未进入下一阶段；历史详情分类、旧草稿补齐、人工视觉及正式发布待完成。UI规范已读，批准图未直接核对，视觉未验。APP最后，源站不改，CI仅文字链接。


## AD-CATALOG-WRITE-03C-2B 旧草稿图片补齐（待CI）
前批实际受测2dccc767af02185176662d8c5798ea3d5df4fa3c，Foundation 47530221751 9成功1条件跳过，V2 browser 145705502051 118+68、V2 backend 145705502069 41草稿读/51写/37图片HTTP、非法历史路径拒绝、2路径2审计零二进制字段、正式表快照不变；Admin Preview 47530221780 2成功，isolated-preview 145705501920 44+15+44。新批针对已有正式商品且旧草稿缺media字段：读取时仅补齐投影，不修改历史版本；按正式SKU ID映射草稿当前编码，缺失图片对应SKU拒绝，不猜测；已有media包括显式空对象保持原样，新商品草稿不变。保存时在原版本校验和商家/商品锁内重新读取旧版本并要求显式提交media，保持幂等与审计；不改正式表。新增隔离CI旧版本模拟及真实HTTP回读、越权、遗漏、保存、重放、过期版本验证。此批无新UI源码，复用已有hydrateMedia；人工视觉、历史图真实访问、详情分类及正式发布仍待；CI仅文字链接，APP最后，源站不改。未实测前不标完成。


## AD-CATALOG-WRITE-03C-2C 历史演示图片授权预览（提交后待CI）
03C-2B真实受测fb6ca53810523998c8abc6650ef955d3d7cc761f，Foundation 47533642615 9成功1条件跳过；V2 backend 145716172375 215输入/41读/51写/37图片HTTP，旧草稿补齐、越权、遗漏、重放与版本保护通过，3草稿6版本6审计，原正式表快照不变、2上传路径2审计零二进制字段；V2 browser 145716172400 118+68。03C-2C复用平台管理员图片内容API；历史demo键必须提供商品ID、商家ID并与正式商品主图/轮播/SKU的精确关系一致，不支持任意路径或跨商品读取；单独配置0700私有VALUE_CATALOG_LEGACY_IMAGE_ROOT，SOURCES.json登记原始JPEG的文件名、字节数及SHA256，限制2MiB/2048边长、校验真实MIME及解码、拒绝符号链接/缺失/篡改，原字节不重新编码、不写入数据库、不暴露静态URL。UI沿用授权Blob预览及错误提示。CI在隔离目录复制仓库已有原图和清单，不重造或压缩；新增真实HTTP权限/路径/原字节/损坏与恢复检查、Chromium 800x800解码及Artifact截图。生产环境未配置该目录，未改源站；无人工视觉，批准图未直接核对，UI-01规范已读但部分待验，UI-02至10及12待实际结果，UI-11 N/A。历史详情分类、生产存储及发布仍待；不得宣称全部完成。APP最后，CI仅文字链接。


## AD-CATALOG-WRITE-03C-3A 历史图片保存完整性门禁（提交后待CI）
03C-2C实际受测eb2a077f99a21b926e9644a2d74b5bb5cad88cfb，Foundation 47540120011 9成功1条件跳过，V2 backend 145736268155、V2 browser 145736267917；Admin Preview 47540120122 2成功，isolated-preview 145736268221。新批在既有商家/正式商品/媒体行锁及归属验证后复用历史原图授权读取校验，缺失、损坏、清单不匹配或目录不可用时拒绝新增草稿版本；保留旧幂等重放及显式移除，不改原始图片字节，不修改正式表和生产环境。新增真实HTTP缺文件和篡改负向检查、版本与完整载荷不变及恢复后原字节验证；原持久化计数不变。正式发布接口尚未开放，历史详情分类、生产私有目录及人工视觉仍待；本批无UI修改。CI待实际结果，APP最后，CI仅文字链接。


## AD-CATALOG-WRITE-03C-3A-FIX-01 独立草稿基线修复（待CI）
实际受测3f0f937e94bf028bb20cb138f6d9d597f149cfb5，Foundation 47557943364 completed/failure，8成功1失败1条件跳过；backend-api-v2 145792382892 于2026-12-05T19:10:22Z catalog_image_http.py:148 完整回读相等断言失败，此前215输入、41读、51写、历史原图读取及两个异常保存503断言已过。源码确认测试用dict浅拷贝旧payload，随后修改嵌套media.cover_key同时污染旧基线；改为copy.deepcopy独立基线，保留完整载荷、版本、异常拒绝、原图恢复及原持久化计数断言，不放宽测试或改变业务逻辑。真实复测前不宣称通过。后续历史详情分类、正式发布、生产存储与人工视觉待完成；源站未改，APP最后，CI仅文字链接。


## AD-CATALOG-WRITE-03C-3B 图片分类候选（待CI）
前批实测71afa58cb3b2e614e9a25abe22fe0938e3264dfb，Foundation 47559608120 9成功1条件跳过；backend-api-v2 145797585362：215输入、41读取、51写入、53图片HTTP，3草稿6版本6审计，正式数据不变；browser-integration-v2 145797585488：120平台商家、68服务商检查通过。新批新增可选022候选，product_media.image_role ENUM gallery/detail nullable，历史NULL不自动分类；读接口保持NULL轮播兼容投影，显式详情独立排序与上限，上传键含详情统一字节校验，旧021无列时兼容。真实HTTP隔离验证迁移历史NULL、显式详情分类、主图SKU和跨商家拒绝；恢复合成分类后执行原完整回归，不开放正式写入或发布、不改正式迁移和源站。分类写入、正式发布、生产存储和人工视觉待验，APP最后。CI仅文字链接，待实际结果。


## AD-CATALOG-WRITE-03C-3C 草稿图片分类写入及SKU关联保护（提交后待CI）
03C-3B实际受测 `90713a6f28f7e2daf775cbac8e86065742140240`，[Foundation 47578746936](https://github.com/2111854296/value-ecommerce/actions/runs/47578746936) completed/success，9成功1条件跳过。backend-api-v2 145858070094 实际日志：分类候选历史NULL、显式detail及租户隔离通过；41草稿读、51草稿写、53图片HTTP、466认证、174服务商、144契约；3草稿6版本6审计、2图片路径2审计零二进制字段、原商品/SKU/库存/订单/媒体快照不变。browser-integration-v2 145858069971：120平台商家及68服务商检查通过；db-v2-upgrade-proof 145858069989：恢复登录、30列表及详情、源快照不变。
本批仅草稿层，不开放正式发布/删除SKU或正式表写入。保存事务内锁定当前商品具备正式图片关联的SKU ID，拒绝遗漏（409 PREFILL_INCOMPLETE），仍允许明确移除草稿图片；沿用现有角色、归属、完整性、幂等、版本和审计规则。新增真实MySQL 5.7隔离HTTP分类写入探针：在022候选和既有草稿回归后，独立保存gallery排序和detail顺序，保留主图和SKU图，拒绝未授权、跨租户、遗漏SKU、重复图片、遗漏media、缺失/篡改历史详情原图，验证失败后完整回读不变、恢复后保存、重放及版本冲突；目标3草稿7版本7审计，正式表快照仍需一致（仅预期，待CI）。不新增迁移，不改UI、生产库或源站，不合并B线，APP最后。人工视觉仍待验，未完成正式媒体分类落表及发布前关联/并发门禁。下一步先核验本批真实Run/Job及日志；失败修复，成功后推进内部正式媒体写入候选及安全发布前置设计，不开放正式发布。


## AD-CATALOG-WRITE-03C-4A 正式媒体内部分类事务候选（提交后待CI）
03C-3C实际受测 `ca3b8963651890d93eeaa55f8513a2aa73013a97`，[Foundation 47590128545](https://github.com/2111854296/value-ecommerce/actions/runs/47590128545) completed/success，9成功1条件跳过。backend-api-v2 145894312257：41草稿读、51草稿写、53图片HTTP，新增分类写入15 HTTP请求/6回读检查通过；3草稿7版本7审计、2图片路径2审计零二进制字段、原表快照不变；browser-integration-v2 145894312459：120平台商家及68服务商检查；db-v2-upgrade-proof 145894312466：恢复登录、30列表及详情、源快照不变。
本批新增独立内部 CatalogMediaRoleCandidate（无HTTP入口、调用方负责授权及事务），仅在022候选存在时以商家/商品/SKU/媒体行锁取得当前SHA256状态指纹，明确按现有媒体ID提交完整gallery/detail分组与各自顺序；拒绝过期指纹、跨租户、重复、遗漏、超限，校验原图路径、SHA256、MIME及实际解码，保留原媒体ID/路径/alt_text、主图/SKU关联及非图片行。不推断历史NULL分类，不新增或删除正式媒体行，不授予DELETE权限、不自动发布、不变更生产。新增隔离MySQL 5.7事务测试，检查分类、顺序、损坏图拒绝、旧指纹冲突、当前计划稳定、真实回滚与完整原表快照一致；待实际CI。该指纹不是持久化幂等记录，不替代完整发布授权、审计、草稿版本绑定与多连接并发测试；新增/移除正式媒体、提交事务和正式发布仍待后续门禁。无UI变化，人工视觉待验；不合并B线，APP最后。下一步先核验本批真实Run/Job及日志，失败修复，成功后推进草稿版本绑定及并发门禁。


## AD-CATALOG-WRITE-03C-4B 草稿版本绑定及双连接并发保护（提交后待CI）
03C-4A实际受测 `7634aecb42d0c97f02455f3763d947d906074ab8`，[Foundation 47592020591](https://github.com/2111854296/value-ecommerce/actions/runs/47592020591) completed/success，9成功1条件跳过。backend-api-v2 145900358240：215输入、41草稿读、51草稿写、53图片HTTP、分类写入15请求/6回读、正式媒体分类17项真实MySQL检查通过，3草稿7版本7审计、2图片路径2审计零二进制字段、原表快照不变；browser-integration-v2 145900358241：120平台商家及68服务商检查；db-v2-upgrade-proof 145900358227：恢复登录、30列表及详情、源快照不变。
本批新增内部applyDraft：按商家/商品/草稿ID锁定最新版本、验证正式媒体状态指纹，直接读取已保存草稿派生完整分类顺序；拒绝旧版本、外商家、非唯一媒体匹配、新增/删除行、alt_text、主图、SKU集合/编码/图片关联变化，不猜测映射，不接收任意调用方分类。保留04A内部分类原语；调用方仍负责授权及事务，无HTTP入口。新增真实MySQL测试：实际HTTP草稿不兼容拒绝、通过既有服务保存新版本、旧版本与旧指纹拒绝、分类回读、两独立PDO会话争用（预期1205锁等待超时）、未提交行不可见、回滚后释放锁、媒体/草稿/版本/审计快照恢复；全部仅隔离CI事务，待实际验收。该测试不等于高并发压测或无死锁保证。未新增迁移、不授予DELETE、不开放正式发布、不改UI、生产及B线，APP最后。完整发布授权、持久化幂等及审计、正式媒体新增/移除、主图与SKU写入、实际提交事务仍待后续。下一步先核验本批真实Run/Job及日志，失败修复，成功后推进受限正式媒体写入审计/幂等候选；人工视觉待验。


## AD-CATALOG-WRITE-03C-4C 正式媒体受限事务提交及持久化审计候选（提交后待CI）
03C-4B实际受测 `5ec8ff270eb3f2c0b4130d4d960ba38e4daa849a`，[Foundation 47593250194](https://github.com/2111854296/value-ecommerce/actions/runs/47593250194) completed/success，9成功1条件跳过。backend-api-v2 145904279664：215输入、41草稿读、51草稿写、53图片HTTP、分类写入15请求/6回读、正式分类17项及草稿绑定双连接19项真实MySQL检查通过；3草稿7版本7审计、2图片路径2审计零二进制字段、原表快照不变。browser-integration-v2 145904279678：120平台商家及68服务商检查；db-v2-upgrade-proof 145904279730：恢复登录、30列表及详情、源快照不变。
本批新增可选023候选表 catalog_media_role_operations，按操作者+请求键唯一、记录范围/草稿版本、请求及前后SHA256指纹，外键关联商品、草稿版本及操作者，不存图片二进制。内部 CatalogMediaRoleOperation 拥有事务，锁定有效平台角色操作者与商家，校验请求及最新草稿/媒体指纹，复用分类候选，仅更新既有行分类排序，分类、操作记录及平台审计原子提交；重放返回原操作结果、不同请求冲突。无HTTP入口，可信调用方仍须认证和取得发布审批，平台角色本身不代表正式发布授权。新增隔离MySQL真实提交、独立连接持久化重放、越权/旧版本/指纹拒绝、审计唯一键故障触发事务全回滚及非目标行不变测试。原有回滚快照验收保持在新增提交测试之前；后续提交仅发生于隔离CI数据库，正式媒体目标行允许发生预期变化，不宣称本批所有媒体行不变。未执行生产迁移，不授予DELETE，不开放商品发布，不变更UI、源站或B线，APP最后。完整发布审批、会话鉴权接入、媒体新增/移除、主图/SKU写入、并发提交重放和生产迁移尚待后续；人工视觉待验。先核验本批真实Run/Job及日志，失败修复，成功后推进正式媒体新增与关联写入候选。


## AD-CATALOG-WRITE-03C-4D 正式媒体新增及关联写入候选（提交后待CI）
03C-4C实际受测 `4322c095b253c127e47ea917f4cd5605b475b33d`，[Foundation 47594665460](https://github.com/2111854296/value-ecommerce/actions/runs/47594665460) completed/success，9成功1条件跳过。backend-api-v2 145908743610：215输入、41草稿读、51草稿写、53图片HTTP、分类写入15请求/6回读、正式分类17项、草稿绑定19项、持久化操作24项真实MySQL检查通过；原回滚阶段3草稿7版本7审计及原表快照不变，随后隔离CI提交分类、重放及审计原子性通过。browser-integration-v2 145908743606：120平台商家、68服务商；db-v2-upgrade-proof 145908743629：恢复登录、30列表及详情、源快照不变。
本批保留023分类操作原行为和请求哈希，新增内部executeAdditive模式，绑定最新草稿及原指纹，允许新增本商家已登记且字节SHA256完整的图片行、明确替换/新增主图及现有SKU图片引用（仅已登记上传键），保留全部原媒体行及其ID/alt_text，禁止删除、清空已有主图/SKU引用、SKU集合/编码变更、模糊匹配及跨租户引用；旧关联也先验完整性。复用事务、角色锁、持久化幂等及审计，模式纳入请求指纹，独立apply_additive审计动作；无新迁移及HTTP入口，无正式发布授权。真实MySQL隔离测试基于前批已提交分类及真实上传记录，新增草稿版本6、损坏和外租户拒绝、删除/清空拒绝、故障审计回滚、正式目标行提交、独立会话回读、重放和模式冲突、其他业务表不变、正式预填角色/顺序/主图/SKU回读，待实际CI。仅隔离数据库允许目标行及关联预期变化，不宣称原正式媒体表全部不变；未部署或改生产、未授予DELETE、不改UI/B线，APP最后。正式媒体移除、清空策略、会话鉴权/发布审批、并发提交重放及人工视觉待验。下一步核验真实CI，失败修复，成功后推进正式媒体移除/清空保护设计及并发提交验证，不开放正式发布。


## AD-CATALOG-WRITE-03C-4E 移除清空范围预检及并发提交重放（提交后待CI）
03C-4D实际受测 `d246978147e7164d20d2973e5d6b65ee6144feec`，[Foundation 47595897628](https://github.com/2111854296/value-ecommerce/actions/runs/47595897628) completed/success，9成功1条件跳过。backend-api-v2 145912698397：215输入、41草稿读、51草稿写、53图片HTTP、分类15请求/6回读、正式分类17项、草稿绑定19项、持久化操作24项、新增媒体及关联33项真实MySQL检查通过；隔离提交目标行预期变化，非目标业务表不变。browser-integration-v2 145912698523：120平台商家、68服务商检查通过；db-v2-upgrade-proof 145912698244：恢复登录、30列表及详情、源快照不变。
本批新增内部只读previewRemoval，在事务锁内绑定最新草稿及正式媒体指纹，完整SKU集合/编码保持一致，仅允许推导移除已有媒体行及清空已有主图/SKU引用的明确范围，不混入新增、替换、重排、重新分类或alt修改；要求精确确认媒体ID集合、SKU ID集合及主图布尔值，拒绝缺项、重复、跨商家、旧版本、旧指纹。返回execution_allowed=false，不执行删除/清空、不删除磁盘原图、不新增DELETE权限、不开放HTTP。预检只核对引用范围，不等于文件完整性检查或发布审批，执行阶段仍须重新验证。新增隔离MySQL测试：明确移除草稿及预检无修改、回滚、两独立PHP进程在同一操作者锁持有期间启动并用同一幂等键真实提交排序草稿，预期一个新操作一个重放、同一回执、仅新增一条操作及审计、无重复媒体；待实际CI。未改生产、UI、B线，APP最后。真实移除/清空执行及权限、完整发布审批/会话鉴权、人工视觉待验；下一步先核验本批真实Run/Job及日志，失败修复，成功后推进正式媒体移除执行方案与发布审批安全门禁，不擅自开放正式发布。


## AD-CATALOG-WRITE-03C-4F 受审批回执约束的媒体移除事务候选（提交后待CI）
03C-4E实际受测 `0c30b17795f6e98d1c94b4070e241f22acb99d7d`，[Foundation 47597194682](https://github.com/2111854296/value-ecommerce/actions/runs/47597194682) completed/success，9成功1条件跳过。backend-api-v2 145916853514：215输入、41草稿读、51草稿写、53图片HTTP、分类15请求/6回读、正式分类17项、草稿绑定19项、持久化操作24项、新增媒体及关联33项、移除预检及双进程并发重放20项真实MySQL检查通过。browser-integration-v2 145916853470：120平台商家、68服务商通过；db-v2-upgrade-proof 145916853487：恢复登录、30列表及详情、源快照不变。
本批新增可选024候选审批回执表及内部 CatalogMediaRemovalOperation：回执哈希绑定操作者、商家、商品、最新草稿版本、正式媒体指纹、请求键、明确移除媒体ID/SKU ID及主图清空范围；有效期、撤销、一次性消费与持久化幂等门禁，复用预检，重新校验全部旧图片路径及字节完整性。仅在明确范围内移除图片关联行及清空引用，保留原始文件、登记记录、其他媒体排序及非目标业务数据；业务写入、操作记录、审计及回执消费原子提交。无HTTP入口、无实际审批签发服务；可信审批流程、会话鉴权及生产权限方案尚未确认，回执持有本身不是认证，不开放正式商品发布。CI仅在隔离合成库对product_media临时授予表级DELETE并撤销，用合成审批回执验证缺失/过期/撤销/范围冲突/版本冲突、损坏图片、审计故障完整回滚、真实移除、原图SHA256保留、独立会话重放及回读；结果待CI，不修改生产或B线、不改UI，APP最后。下一步核验真实CI，失败修复；成功后推进商品发布完整范围一致性与审批接入候选，正式审批政策待确认，人工视觉待验。


## AD-CATALOG-WRITE-03C-5A 商品发布范围双指纹预检（提交后待CI）
03C-4F实际受测 `bb197514e61536019b58536c0f732c713fe9db54`，[Foundation 47598561446](https://github.com/2111854296/value-ecommerce/actions/runs/47598561446) completed/success，9成功1条件跳过。backend-api-v2 145921253721：215输入、41草稿读、51草稿写、53图片HTTP、分类15请求/6回读、正式分类17项、草稿绑定19项、持久化操作24项、新增媒体33项、移除预检并发20项、审批移除25项真实MySQL通过；隔离数据库指定关联移除、原图保留、审计原子性与重放通过。browser-integration-v2 145921253672：120平台商家、68服务商；db-v2-upgrade-proof 145921253757：恢复登录、30列表及详情、源快照不变。
本批新增内部只读 CatalogPublicationScope，绑定既有商品最新草稿及完整SKU身份集合，在事务内锁定商品、SKU、分类/品牌关联、参数、规格及选项、规格关联、媒体等固定范围，限制行数防截断，重新验证草稿输入及分类层级和图片引用字节；返回正式目录及草稿内容双SHA256指纹，不返回原始数据、成本字段或图片字节。重新核验时任一指纹不符拒绝。仅覆盖支持的目录范围，不包含库存、订单、未纳入的业务配置、全部外部资源和业务审批；不代表完整发布授权或可执行发布，execution_allowed=false。隔离MySQL测试覆盖价格/成本/名称/规格/媒体/分类变更、草稿内容篡改、跨租户及过期版本、回滚后指纹稳定；待实际CI。无迁移、无写入、无HTTP入口、不改UI或生产、不合并B线，APP最后。正式审批政策、签发服务、会话鉴权、完整发布事务、人工视觉待完成。下一步先核验真实CI，失败修复，成功后推进审批范围与实际可写字段的绑定候选，不擅自开放发布。


## AD-CATALOG-WRITE-03C-5B 既有商品统一受控写入事务（提交后待CI）
03C-5A实际受测 `0a597f631e7d49d9871b09d8c625a54a8b33f27a`，[Foundation 47599815705](https://github.com/2111854296/value-ecommerce/actions/runs/47599815705) completed/success，9成功1条件跳过。backend-api-v2 145925205686：审批移除25项、商品目录和草稿双指纹29项真实MySQL检查通过。此前媒体专项及必要构建、浏览器、数据库Job均成功。
按用户要求加快模块闭环，本批合并既有商品基本资料/商家分类/平台末级分类/品牌、价格、属性及参数新增更新、SKU物理规格和媒体新增/分类/关联的内部事务，新增可选025审批回执，绑定双指纹、最新草稿、操作者和幂等键，验证有效期撤销及消费状态，统一审计、回读和回滚。保留现有SKU身份/编码/规格选项结构及选择关系，不支持参数删除、混合媒体移除、SKU增删、新商品创建、正式上下架、库存/订单/成本等变化；媒体移除仍由04F候选独立处理。审批签发政策与会话接入未确认，无HTTP入口、不修改生产或B线。隔离CI新增联合真实提交、精确金额、扩展资料/参数/物理规格/主图回读、无权限/无回执/过期/冲突、审计失败回滚及跨租户不变、非目标业务不变、持久化重放测试，结果待CI。下一步集中完成新商品及规格增删/正式审批接入的需求允许范围，尽快交付管理后台可验收闭环，保留视觉和部署门槛，不将候选视为生产功能，不擅自定义业务政策。


## AD-CATALOG-WRITE-03C-5C 新商品完整创建候选（提交后待CI）
03C-5B 实际受测 `e4562007268c62d68bcfc1bd0fa0346b189c76e4`，[Foundation 47600978215](https://github.com/2111854296/value-ecommerce/actions/runs/47600978215) completed/success，9成功1条件跳过；backend-api-v2 145928901675：联合编辑28项真实MySQL检查通过，正式商品基本资料、精确金额、参数、SKU物理规格、图片、审批回执、事务回滚和持久化重放通过；此前媒体及发布范围专项均通过。
本批新增可选026创建回执及草稿创建关联表、内部 CatalogProductCreation。锁定新商品草稿最新版本与所属商家，重新验证输入、分类三级末级、品牌、SPU/SKU唯一性及上传图片原始字节，绑定预检指纹与操作者、请求键、审批回执；原子创建商品、分类/品牌关联、参数、规格选项/值/组合、多SKU、物理属性及媒体关联，正式回读后写入操作审计与一次性回执消费记录。保持默认未上架状态，不生成库存/订单、不设置成本、奖励、审核通过或上架时间；保留原草稿历史，独立关联表保证同一草稿不重复创建。CI隔离测试合成数据，覆盖审批拒绝、故障回滚、真实创建、精确价格/条码、规格和媒体回读、非目标行不变及持久重放。正式审批签发、会话鉴权、已创建草稿后续编辑阻断/转换接口、既有SKU增删、上下架政策与生产部署仍待完成。无HTTP入口，不改生产、UI及B线，人工视觉仍待验。下一步实际CI验证，失败修复；成功后集中推进商品管理接口与正式审批/状态门禁，未确认规则不擅自上线。


## AD-CATALOG-WRITE-03C-5D 发布预检 HTTP 与创建草稿保护（提交后待CI）
03C-5C 实际受测 `175a519975009464914460bfe4fe63c6e87c6e83`，[Foundation 47602366969](https://github.com/2111854296/value-ecommerce/actions/runs/47602366969) completed/success，9成功1条件跳过；backend-api-v2 145933254155：联合编辑28项、新商品创建27项真实MySQL检查通过；完整规格/参数/SKU/媒体关联、默认未上架、事务回滚及重放均通过。
本批接入只读 GET /api/v1/admin/products/v2/publication/preflight（merchant_public_id、draft_id、revision），同事务锁定活跃管理员会话、平台角色、商家与草稿；区分既有编辑、新商品创建、已创建三态，返回仅受控ID及指纹，始终 execution_allowed=false，不签发审批回执或执行发布；缺少026等候选表时拒绝503。已创建原草稿禁止再保存新版本，返回409 CATALOG_ALREADY_CREATED，保留旧请求精确幂等重放；旧库兼容。新增真实HTTP测试覆盖无会话/商家角色、未知参数、旧版本、跨商家、缺表、三态、指纹稳定、历史草稿不变、注销拒绝，待CI。未开放执行写接口、未改UI、生产或B线；正式审批规则、上下架状态与SKU变更业务约束、执行接口及后台操作闭环仍待完成。下一步先核验真实CI，失败修复；成功后优先完成正式执行接口的会话绑定和审批门禁，避免无审批绕行；未确认政策保持关闭。人工视觉待验，APP最后。


## AD-CATALOG-WRITE-03C-5E 商品创建/编辑执行 HTTP 隔离验收候选（提交后待CI）
03C-5D 实际受测 `a685e15ffe8def6107904ea8efd22f48c88ae71c`，[Foundation 47603827970](https://github.com/2111854296/value-ecommerce/actions/runs/47603827970) completed/success，9成功1条件跳过；backend-api-v2 145937836609：创建27项、联合编辑28项真实MySQL及发布预检22项真实HTTP检查通过，旧库缺候选表拒绝503。
本批接入 POST /api/v1/admin/products/v2/publication/execute，默认关闭，仅隔离 GitHub hosted CI、value_ecommerce_ci、V2且显式测试开关同时满足时允许执行。严格请求字段与哈希格式，不接受客户端操作者；执行事务内重验管理员会话、角色、租户、审批回执、指纹与重放。审批回执仍独立预登记，禁止自行签发或以角色替代审批。CI新增默认关闭验证、独立启动测试服务、合成审批回执、真实新建与编辑、精确重放、无审批/越权/额外字段/指纹变化/注销拒绝测试。保持未上架状态及业务边界，不改生产迁移、权限、UI、B线，不部署。正式审批政策及上线授权仍未确认，生产执行开关保持关闭；下一步核验CI，失败修复，成功后优先完成商品管理后台可验收操作闭环及规格增删、生命周期方案，不擅自启用生产执行。人工视觉待验，APP最后。


## AD-CATALOG-WRITE-03C-5F 管理后台商品预检及隔离执行 UI（提交后待CI）
03C-5E实际受测 `2bf371bbe01eecdcd3a0342727e4323008499839`，[Foundation 47605159819](https://github.com/2111854296/value-ecommerce/actions/runs/47605159819) completed/success，9成功1条件跳过；backend-api-v2 145941989086：联合编辑28项、新建27项、预检22项、默认关闭检查、回执执行19项真实HTTP通过。
本批复用现有独立商品编辑页面、AntD白卡深蓝主题；已保存版本才可预检，未保存修改禁用，三态显示，生产默认无执行控件；仅服务端明确返回隔离测试能力才展示预登记请求键及掩码回执输入、确认执行、结果回读、已创建草稿禁止保存、请求不确定原键重试。未自行签发回执或启用生产；不传URL凭据、不存储回执。新增V2原浏览器回归之后的独立真实Chromium创建测试，CI隔离库应用022–026、预登记合成回执、取消确认无创建、成功创建且未上架、草稿保护和三种桌面宽度截图，待CI。UI-01已读取AGENTS、UI Skill 1.1.0、后台/设计/交互/验收/来源 references、现有源码、产品页档案；批准图直接对照未做。UI-02–10及UI-12均待实际验收，UI-11 N/A；三尺寸截图仅留Artifact，不将图片或二进制带入对话，人工视觉待验。既有商品编辑UI执行及错误/窄屏/200%/键盘全矩阵未实测。正式审批政策、上下架、SKU增删、发布授权和部署尚未完成；不改其他端或B线。下一步核验真实CI，失败修复，成功后补齐必要验收并集中推进商家工作台，不继续无止境拆分商品安全子任务。


## MW-CATALOG-01 商家商品列表与独立详情（提交后待CI）
03C-5F实际受测 `3df7957f20738c695c79ee38ff09a9f671319989`，[Foundation 47606758232](https://github.com/2111854296/value-ecommerce/actions/runs/47606758232) 9成功1条件跳过，[Admin Preview 47606758197](https://github.com/2111854296/value-ecommerce/actions/runs/47606758197) 2成功；browser-integration-v2 145947010410：120平台商家Chromium、68服务商Chromium及商品真实预检、取消确认、审批回执创建、未上架、已创建草稿保护专项通过。平台生产审批政策、上下架、既有SKU变更及人工视觉仍未验收，不擅自开放执行或宣称完整上线。
按计划集中转商家工作台：保留14一级菜单、深蓝侧栏及白卡；商家列表接入V2分类/SPU/品牌，旧库503才回退基础列表；独立商品详情hash路由、返回保留页码/每页数量，真实SKU精确金额及受支持历史图片关联说明。新增GET /api/v1/merchant/products/detail?record_id=，从会话限定租户，固定字段及最多100条SKU，不返回成本等敏感数据；V2失败503回退，404/403不绕过；不新增写权限。新增真实HTTP双租户及权限、路由单测、真实Chromium双商家、越权深链、分页、独立页与三尺寸截图检查。UI-01读取AGENTS、UI Skill v1.1.0及后台/设计/交互/视觉门禁、当前商家页面和平台商品页档案；批准图直接对照待验，UI-02–10/12尚待真实验收，UI-11 N/A。截图仅留Artifact；人工视觉、窄屏/200%/触屏、完整键盘及刷新深链仍待验。未改生产、B线或消费者端。下一步真实CI成功后集中推进商家经营管理、订单独立详情与商家商品草稿权限设计；不得擅自赋予平台审批权限。


## MW-002B 商家真实经营总览及订单独立详情（提交后待CI）
MW-CATALOG-01 实际受测 `3165a7f0e5314648e38fa35650da7a5e4615a282`，[Foundation 47608134692](https://github.com/2111854296/value-ecommerce/actions/runs/47608134692) completed/success，9成功1条件跳过。backend-api-v2 145951358327：474认证HTTP，商品投影、旧库及租户隔离通过；browser-integration 145951358132：108项真实Chromium；browser-integration-v2 145951358270：128项真实Chromium、68项服务商、平台商品隔离创建专项通过。人工视觉待验。
本轮删除商家仪表盘固定演示金额、趋势及占比；复用现有授权API分页总数，按会话权限显示门店/商品/订单/库存/贡献值账户/代金券账户/广告内容草稿/视频内容草稿八项记录统计；店员仅授权两项，空/失败/加载区分，不计算未确认收入或奖励，不新增API权限。订单详情从大型Drawer迁移独立同标签路由，保留分页、返回、真实订单快照/商品明细/库存预占/状态记录，跨租户拒绝、无URL凭据；原列表/菜单不变。新增单测并将商家npm test扩大至全部*.test.mjs；双商家真实仪表盘/订单/跨租户及店员权限Chromium，三种桌面宽度仪表盘截图待CI。UI-01 已读取AGENTS、UI Skill v1.1.0及后台、设计、交互、视觉、来源 references、现有源码；批准图直接对照待验，UI-02–10/12 未完成真实验收，UI-11 N/A。订单截图、窄屏/200%/键盘/完整刷新深链、人工视觉仍待验；不修改生产、平台角色、B线及APP。下一步真实CI失败修复，成功继续商家商品草稿与经营管理权限范围内研发，正式金额统计及支付结算规则未确认不实施。


## MW-CATALOG-02 商家商品独立草稿候选（提交后待CI）
MW-002B 实际受测 `cfaab10f6cf41d0c19186f1a995acb3f6bb29ffd`，[Foundation 47610618635](https://github.com/2111854296/value-ecommerce/actions/runs/47610618635) completed/success，9成功1条件跳过；backend-api-v2 145959211156 474认证HTTP通过，browser-integration 145959211266 123项Chromium，browser-integration-v2 145959211169 143项Chromium及68项服务商、平台隔离商品创建专项通过；merchant-build 145959211200 4项单测通过。真实仪表盘与订单独立详情自动化通过，人工视觉仍待验。
本批新增可选027 merchant_catalog_drafts / merchant_catalog_draft_revisions 两表，与平台草稿及审批执行命名空间隔离。GET /api/v1/merchant/products/v2/drafts、detail、prepare、options 与 POST /save，默认关闭；仅GitHub hosted隔离V2测试库和显式VALUE_CI_MERCHANT_DRAFTS开关同时满足时开启候选。事务内锁定活跃会话、用户、商家、merchant-owner成员角色；店员/平台/他租户拒绝，商家来源只信任会话，商家选择器仅本商家，分类品牌SKU及图片所有权沿用原严格校验。共享验证代码固定选择两个独立表名，禁止客户端选择命名空间，精确金额/扩展属性/规格/媒体、版本与幂等、不可变历史和独立审计。商家草稿不是正式商品，不同步平台草稿或进入发布/审批；没有新商家生产写权限，无图片上传接口变更。新增真实HTTP验证默认关闭、双租户、店员、越权字段、保存重放版本冲突、正式商品预填、平台草稿不变、原商品/SKU/库存/订单/媒体快照不变、注销；待CI。隔离测试在既有回归完成后恢复合成B账号和店员角色用于新测试，不改生产。此批纯后端，无UI/生产/其他线路修改；正式商家草稿权限及提审流程仍需确认，下一步通过后集中接入商家独立新增/编辑界面及必要图片候选，保留正式执行关闭与视觉门禁。


## MW-CATALOG-03A 商家独立商品草稿工作区（提交后待CI）
MW-CATALOG-02 实际受测 `737ede27fed9fd70b77e67e37c73ef0f66aca66a`，[Foundation 47612344016](https://github.com/2111854296/value-ecommerce/actions/runs/47612344016) completed/success，9成功1条件跳过；backend-api-v2 145964623336 原始日志：474认证HTTP、39商家独立草稿HTTP（默认关闭另验）、平台草稿51写/41读、174服务商HTTP、144契约；browser-integration-v2 145964623331 143两后台/68服务商及隔离平台创建；db-v2-upgrade-proof 145964623048 143表1407列279外键。人工视觉待验。
本批商家工作台独立新增/编辑/草稿列表/恢复路由，保留14一级菜单、原订单路由及分页；仅本商家会话与服务端能力探测，未启用时按钮禁用；复用平台草稿纯映射与表单组件的商家独立副本，不引用平台接口；精确SKU价格、扩展属性/规格、已有图片关联完整保留（不开放上传/删除/预览），保存版本/幂等、未保存离开确认及请求中禁止导航。正式商品/上架/库存/平台草稿不修改。CI在原回归和平台隔离创建之后另启027及商家候选开关，测试默认关闭、真实浏览器新建/编辑/恢复/跨商家/原正式商品不变及三桌面截图；未执行新CI前不得宣称通过。UI-01读取AGENTS、UI Skill v1.1.0、后台/设计/交互/视觉/来源及现有源码，未直接比对批准图；UI-02–10及12待实际测试/人工验收，UI-11 N/A。不修改公共业务服务、数据库迁移、A以外分支或消费者API/生产。下一步核验真实CI，失败修复，成功后推进商家图片资源独立权限及提审/平台审核边界；正式审批政策未确认保持关闭。CI纯文字链接。


## MW-CATALOG-03B1 商家图片独立候选接口（提交后待CI）
03A实际受测 `2f3d167787e742d67c5fc642fd4aa14d279b2eb9`，[Foundation 47632277921](https://github.com/2111854296/value-ecommerce/actions/runs/47632277921) completed/success，9成功1条件跳过。backend-api-v2 146027318386：474认证HTTP、39商家草稿HTTP及默认关闭通过；browser-integration-v2 146027318407：143平台/商家Chromium、68服务商，商家独立新增、版本、取消离开、草稿恢复、正式预填、租户拒绝及正式记录不变专项通过；merchant-build 146027318521：6/6单测。[截图Artifact](https://github.com/2111854296/value-ecommerce/actions/runs/47632277921/artifacts/15980386655)仍待人工视觉复核，不宣称UI-10通过。
本批纯后端：GET /api/v1/merchant/products/v2/images、GET /content?object_key=...（历史demo图片须同时提供本商家product_id）、POST /upload（raw image/jpeg或image/png，不接受merchant_public_id、role或其他查询参数）。独立merchant-owner会话/租户锁，默认关闭，仅GitHub hosted V2隔离库、VALUE_CI_MERCHANT_DRAFTS及VALUE_CI_MERCHANT_IMAGES同时显式启用。复用021 catalog_image_assets同商家资源注册、019 merchant_audit_event_records记录新上传审计；不新增迁移、不复制文件库，原管理员上传路径/审计不变。沿用现有2MiB、2048边长、4194304像素、每商家100资源/100MiB技术限额、类型解码重编码、私有路径/摘要校验、同商家内容去重；DB无二进制，跨租户同图独立key。资源仅候选，非正式发布、删除或审批；不能借用管理端接口。新增真实HTTP/私有文件/摘要/越权/默认关闭/草稿关联/审计及原商品快照回归，在原测试后运行。未做UI改动，03A人工视觉仍待；本批新CI尚未执行。下一步CI成功后接入商家独立图片选择、上传和授权预览UI，再处理提审边界；未批准生产权限保持关闭，不修改C/B分支、消费者路由及生产数据库。


## MW-CATALOG-03B2 商家商品图片工作区（提交后待CI）
03B1实际受测 `e82f7f3df49821452fe36fabd018c0c72929a93f`，[Foundation 47633352419](https://github.com/2111854296/value-ecommerce/actions/runs/47633352419) completed/success，9成功1条件跳过；backend-api-v2 146030755044 474认证HTTP、39商家草稿HTTP、46商家图片专项HTTP及默认关闭、两资源两商家审计、正式商品不变通过；browser-integration-v2 146030754948 143两后台、68服务商及商家草稿专项；merchant-build 146030755129 6/6。03A人工视觉仍待验。
本批在商家独立商品草稿工作区接入专属图片列表、raw JPEG/PNG上传、主图/轮播/详情/SKU选择、排序、替代文字及受权blob预览，沿用2MiB与资源限额；仅移除草稿关联，不删除资源文件。服务端归属，不传商家参数、不调用管理端图片路由；接口关闭/失败时保留原关联，禁止无授权选择，允许重试；上传中锁定编辑、保存和导航，复用资源库去重；历史正式图片未预填不开放覆盖。CI仅在独立V2商家候选阶段开启图片门禁，新增真实浏览器上传、解码预览、四类关联、草稿读回和请求路径检查，保留既有回归/三尺寸截图。UI-01已读AGENTS、Skill v1.1.0及适用references、原平台图片组件和商家现有源码，未直接对照批准图；UI-02–10/12待实际测试及人工验收，UI-11 N/A。未改SQL、公共业务、B/C或生产；图片UI及新测试尚未实际CI。下一步CI成功后推进商家提审与平台审核边界，未确认正式政策保持关闭。


### MW-CATALOG-03B2-R1 真实CI失败修复（待重测）
受测 `0e6eaabdb909d9652b9a4452f2f6b1d3b868514b`，[Foundation 47633972590](https://github.com/2111854296/value-ecommerce/actions/runs/47633972590) completed/failure，8成功1失败1条件跳过。失败Job [146032684602](https://github.com/2111854296/value-ecommerce/actions/runs/47633972590/job/146032684602) 的真实日志：browser_merchant_drafts.mjs:48 response.json: Protocol error (Network.getResponseBody): Request content was evicted from inspector cache；此前真实Chromium 143+68以及平台隔离发布专项通过，商家上传HTTP状态200断言已通过，但尚未验证后续预览/关联。本次仅修复测试证据读取：独立37×29合成PNG，上传前数据库零匹配、真实HTTP200、应用成功提示、提交后唯一归属资源与商家审计、解码宽高、四类关联、草稿回读和原正式数据不变仍验；避免读取已逐出的调试响应体，不跳过或放宽业务断言。原产品代码、数据库和权限均不变，UI人工视觉仍待验。新CI成功后才推进04提审边界，不重复提交运行任务。未改B/C及生产。


## MW-CATALOG-04A 商家提审候选及平台只读审核队列（提交后待CI）
03B2-R1实际受测 `3460c8c1e4a2405618204f912e0cc33c533dd7f0`，[Foundation 47635736470](https://github.com/2111854296/value-ecommerce/actions/runs/47635736470) completed/success，9成功1条件跳过。browser-integration-v2 146038345952原日志：143两后台Chromium、68服务商，商家真实上传/解码预览/主图轮播详情SKU关联/商家专属传输及独立草稿回归通过；backend-api-v2 146038346100：39草稿HTTP、46图片HTTP、两商家资源/审计与正式商品不变。人工视觉仍待核查，未改生产。
本批新增可选028 merchant_catalog_review_candidates（1表、2外键，未实测总表数），以复合外键关联027不可变商家草稿版本、记录payload SHA256及商家审计，按商家锁+版本+幂等键防重复/跨租户；旧版本历史提审候选只读且标记is_current=false，不授权自动审批。GET /api/v1/{merchant|admin}/products/v2/review-candidates、GET /detail?candidate_id=...、POST /api/v1/merchant/products/v2/review-candidates/submit（draft_id、revision、idempotency_key字符串）。仅商家owner/平台admin各自会话，默认关闭，GitHub hosted隔离V2且VALUE_CI_MERCHANT_DRAFTS和VALUE_CI_MERCHANT_REVIEWS显式启用。状态review_candidate不是正式提审成功/审核通过；不判断业务合格、不签发发布回执、不改正式商品/SKU/库存/订单、平台草稿及消费者可见状态。CI真实HTTP覆盖默认关闭、角色/租户、分页、不可变版本、重复/冲突、更新后过期及正式快照；新增可选迁移仅在原回归后CI应用。纯后端，本批不改UI、C/B分支、消费者路由及生产；04A技术候选策略为研发隔离设计，正式审核标准、是否可撤回/重提、审批角色及发布规则待用户确认，正式功能保持关闭。下一步新CI通过后接入商家候选提交与平台审核只读工作区，人工视觉按规范验收。


## MW-CATALOG-04A-R1 修复后端V2及用户确认调整A线优先级（待重测）
受测 `026f8a9899f9b3326d278a47c07871955fabc5fb`，[Foundation 47637785041](https://github.com/2111854296/value-ecommerce/actions/runs/47637785041) completed/failure，8成功1失败1条件跳过；backend-api-v2 [146044874107](https://github.com/2111854296/value-ecommerce/actions/runs/47637785041/job/146044874107) 日志：默认关闭通过，merchant_catalog_review_http.py:72 请求 drafts/save 返回422 INVALID_REQUEST。源码核对：CatalogDraftRead投影包含新建商品product_id:null，CatalogDraftInput禁止显式null而接受省略；原测试将读取对象直接回写，仅清理SKU空id，遗漏product_id。本次仅修复测试序列化，并新增显式null仍422及版本未变化断言；不放宽输入、审核历史、租户、事务、快照或发布门禁。新CI未完成。
用户明确要求先修复CI、优先完善管理员后台，特别是用户及商品字段显示不足、功能缺失。此要求覆盖原下一批04B优先顺序：04A修复通过后立即转入 [AD-COMPLETE 优先补全计划](admin-console/ADMIN_COMPLETION_PLAN.md)（相对路径以总计划所在目录为准），先用户及商品数据/独立详情/检索/管理权限，再逐一补平台17个一级菜单现有可实现功能；04B商家提审UI延后或仅按平台商品审核依赖并入，不抢先继续商家其它模块。用户字段、商品字段核对真实SQL/API，不造字段值、虚假交易或敏感隐私泄露；未确认的业务规则/正式审批权限继续关闭。A共享数据库/API为C唯一来源，任何兼容变更必须记录并通知C同步；本次未改业务源码、SQL、UI、C/B分支或生产。人工视觉仍待验。


## AD-COMPLETE-01A 平台用户完整只读接口（提交后待CI）
04A-R1实际受测 `94da2dbda7d489a42e18196c0b514dc7a99b69e6`，[Foundation 47639235748](https://github.com/2111854296/value-ecommerce/actions/runs/47639235748) completed/success，9成功1条件跳过。backend-api-v2 146049535842实际39提审/39草稿/46图片HTTP及候选审计/正式数据不变；browser-integration-v2 146049535900真实143+68及商家图片/草稿通过。正式审核规则未确认、人工视觉待验。
按用户优先补全管理员后台，新增GET /api/v1/admin/users/v2（page/page_size/keyword/status）与GET /api/v1/admin/users/v2/profile?public_id=...，原users、users/detail、users/v2/detail结构不变。016/017现有SQL读取真实昵称/展示姓名、头像存在标志（不返原路径）、手机末四位掩码（非法形态仅掩码）、邮箱全掩码、验证/注册/登录/资料更新/注销、语言时区、订单记录数、会员记录/标签计数、最新记录名称与原状态；扩展详情会员历史、标签、安全事件受限投影，每类最多100且明确截断。无记录为null/真实计数，不推断有效会员等级、成交额或资产；不返出生日期、后台备注、原始联系信息、凭据、事件键、操作者/原因。精确编号或字面昵称/展示姓名检索、参数化查询、同过滤分页计数、旧库503、平台权限及no-store。新增OpenAPI和隔离真实HTTP合成夹具，含原契约、越权、隐私及历史状态。尚未运行新CI；纯后端，不改SQL、消费者API、B/C或生产；未新增授权写操作，完整用户界面、资产/订单关联、头像授权预览及人工视觉待01B及后续专项。下一步CI成功后AD-COMPLETE-01B独立用户页面，失败先修复。


### AD-COMPLETE-01A-R1 修复用户读接口专项测试（待重测）
受测 `c2e8083db561b6704bbe6f069aac9d3f574f45de`，[Foundation 47640065107](https://github.com/2111854296/value-ecommerce/actions/runs/47640065107) backend-api-v2 [146052180415](https://github.com/2111854296/value-ecommerce/actions/runs/47640065107/job/146052180415) 失败，真实日志 admin_user_read_http.py:45 AssertionError，先前字段与脱敏断言已通过，原提审39项HTTP通过。第45行为订单/会员/标签联合断言，日志未分别打印值；源码确认旧订单夹具两条之后order_draft.php及order_stock.php以同一buyer_id=104创建更多持久记录，固定订单2条预期不成立。本次仅修正专项测试：独立MySQL查询该测试买家实际订单数量，要求大于2且精确匹配API，会员2条及标签1条断言分别保留并提供非敏感诊断；原权限/隐私/分页/历史/旧库回归均不删减。不改业务API、SQL、UI、B/C分支及生产。新CI未验证，先确认完整成功再进入01B用户独立页面，人工视觉仍待验。


### AD-COMPLETE-01A-R2 用户详情SQL修复（提交后待CI）
实际受测 `fa28b55b28e5e24cc097b0ce4e4dc339e4ca3c9c`，[Foundation 47640455880](https://github.com/2111854296/value-ecommerce/actions/runs/47640455880) completed/failure，8成功1失败1条件跳过。backend-api-v2 [146053411925](https://github.com/2111854296/value-ecommerce/actions/runs/47640455880/job/146053411925) 实际日志：admin_user_read_http.py:64 GET admin/users/v2/profile?public_id=ci-no-role 返回503 SERVICE_UNAVAILABLE，前序订单真实计数、会员标签、搜索与分页断言均已通过；原商家提审39项也通过。源码与001/017 SQL核对：AdminUserRead安全事件JOIN两表均有created_at却未限定，构成MySQL列歧义；服务端实际SQL异常未在日志公开，根因以源码确认，待CI实证。修复查询全部事件字段使用e.限定，新增固定合成事件时间、完整事件投影、用户注册时间不混入、空关联用户详情真实HTTP断言；保留原测试、权限、隐私、合同及数据库计数。未改表结构、其它业务、B/C、生产；无UI变更，人工视觉待验。新CI成功才进入01B独立用户列表/详情页面，不提前叠加。


## AD-COMPLETE-01B1 管理员用户列表及独立资料详情（提交后待CI）
01A-R2实际受测 `beed537afa21701703291d341de0191206e782b9`，[Foundation 47640901183](https://github.com/2111854296/value-ecommerce/actions/runs/47640901183) completed/success，9成功1条件跳过，backend-api-v2 146054820077实际36用户扩展HTTP、39商家提审HTTP通过；browser-integration-v2 146054820174成功。此前R1失败SQL歧义已实证修复。
本批接入完整用户列表与独立#/users/:public_id详情（同标签，内存会话安全，不传令牌或搜索词至地址栏），真实用户字段、状态筛选、分页、重置/刷新、脱敏联系方式、最新会员记录明确非有效等级；详情按基础资料、关联计数、会员历史、标签、安全事件分区。V1仅在无筛选时503回退旧列表/详情并提示扩展不可用；加载/空/错/重试/失效清理，返回保留会话内筛选和分页，刷新后内存筛选清除。未实现资产/订单明细、用户关系、头像授权预览或管理写入，不展示虚构余额。沿用17一级菜单和现有主题；UI-01已读AGENTS、Skill v1.1.0、5适用references、源码，未直接比对批准图；UI-02–10/12待实际CI和人工视觉，UI-11 N/A。真实浏览器V1/V2回归补独立路由、前进后退、筛选恢复、脱敏/会员/标签/安全记录及三尺寸截图，新增route单测；未运行新CI，未改后端/数据库/消费者API、B/C或生产。下一批01B2补资产/消费/关系授权读取及界面（规则确认前不开放写入），再商品完整化。


### AD-COMPLETE-01B1-R1 管理员用户页面回归修复（提交后待CI）
实际受测 `7ade446e5f673bc5eab5d6e3639eff77a2c34ccc`，[Foundation 47641573284](https://github.com/2111854296/value-ecommerce/actions/runs/47641573284) completed/failure，7成功2失败1条件跳过；[Admin Preview Acceptance 47641573400](https://github.com/2111854296/value-ecommerce/actions/runs/47641573400) completed/failure，origin-runtime-inventory成功、isolated-preview失败。实际日志：admin-build 146056913718及isolated-preview 146056914360的user-route.test.mjs:5深度比较遗漏有效详情路由invalid:false；browser-integration-v2 146056913792 browser_auth.mjs:67 strict mode violation，概览及会员历史各自显示Browser Draft Tier，未限定定位范围。backend-api-v2 146056913843实际36用户扩展HTTP及39商家提审HTTP通过。原01A-R2 Run 47640901183已成功，非再次SQL错误。本批仅修正测试：保持路由返回契约，增加合法36字符/非法37字符及路径穿越完整断言；按真实会员编码BROWSER-TIER限定历史行、按概览标签限定概览行，分别验证同等级及唯一行，不用first()绕过重复、不删浏览器/隐私/权限/回退/截图等断言。业务源码/UI/SQL不变；预览验收不等于生产发布，人工视觉仍待复核。未改B/C或生产。新CI及预览均待验证，成功后按计划01B2资产/消费/关系授权读取，随后商品完善；失败继续修复，不叠加新功能。


### AD-COMPLETE-01B1-R2 独立管理员预览路由同步（提交后待CI）
受测 `c1250cb18856b38ba299e7b71cb35dd06b858df1`，[Foundation 47642162060](https://github.com/2111854296/value-ecommerce/actions/runs/47642162060) completed/success，9成功1条件跳过；browser-integration-v2 146058774368实际独立用户详情、列表恢复、筛选及143+68浏览器回归通过。独立[Admin Preview Acceptance 47642162048](https://github.com/2111854296/value-ecommerce/actions/runs/47642162048) completed/failure，origin-runtime-inventory 146058774712成功，isolated-preview [146058774449](https://github.com/2111854296/value-ecommerce/actions/runs/47642162048/job/146058774449)失败。日志登录多尺寸与仪表盘8真实API计数已通过，deploy/admin-preview/browser.mjs:119 等待旧users列表响应30秒超时。源码核对：预览Nginx只放行旧users和users/v2/detail，未放行新users/v2与users/v2/profile；旧浏览器脚本仍等待旧列表及Drawer关闭。修复仅CI loopback模板精确开放新增两个只读路径（未知子路径继续404），预览脚本分别要求真实V2旧库503和旧API200回退、独立详情URL与返回列表、无Drawer、未授权401及注销401；外层合成身份门禁扩展拒绝、fail-closed及回滚断言。预览仍仅应用正式基线迁移，不能因此声称V2完整字段已在预览或公网发布；V2真实数据专项由Foundation覆盖。保留原截图/门禁/回滚/权限断言，不修改UI业务源码、数据库、生产配置或B/C线路。人工视觉仍待验；新Foundation与Admin Preview Acceptance均须成功再推进01B2。


## AD-COMPLETE-01B2A 用户关联业务授权查询（提交后待CI）
01B1-R1 Foundation实际受测 c1250cb18856b38ba299e7b71cb35dd06b858df1，[47642162060](https://github.com/2111854296/value-ecommerce/actions/runs/47642162060) 9成功1条件跳过；browser-integration-v2 146058774368实际用户独立详情/筛选恢复及143+68 Chromium通过，backend-api-v2 146058774377实际36用户HTTP通过。预览R2实际受测 5cc6681d418f416a6f7ba57f06c2ec3c89a07f4a，[47642846026](https://github.com/2111854296/value-ecommerce/actions/runs/47642846026) 2/2成功，isolated-preview 146060931716实际Nginx/FPM 52项（两轮）、门禁20项通过；[UI Artifact](https://github.com/2111854296/value-ecommerce/actions/runs/47642846026/artifacts/15985275216)人工视觉仍待，基线旧库预览非生产发布。两受测版本之间仅预览配置/测试/文档差异。
新增GET /api/v1/admin/users/v2/business?public_id=...&section=overview|orders|contribution_entries|voucher_intents|referral_requests|team_memberships，分页仅明细。现有平台管理员权限、参数化SQL、同事务、no-store；只按用户真实归属且财务排除商家/混合主体。账户不存在null而非零；金额/整数单位保持字符串；订单原状态及金额不推断成交/消费额，代金券计划与推荐申请草稿不视为已执行，团队仅直接成员关系及服务商原状态、不推断有效服务范围或区域。无业务写入、不提供隐私、事件键、操作者、凭据；原用户接口不改。基线缺018时overview安全503，明细按现有表实际可用。新增OpenAPI、独立合成用户/另一用户隔离/大整数/分页/缺库/权限真实HTTP，预览精确路由及门禁负例同步。不改数据库迁移、UI、B/C、生产。新CI和预览均待验；下一批01B2B接入独立用户详情关联分区，待实际视觉验收，未确认资金/会员/推荐规则仍关闭。


## AD-COMPLETE-01B2B 用户资产及业务记录独立详情接入（提交后待CI）
实际受测e0ee5d3050f78814d67b0ddff4b34e957cad576c，Foundation [47643479050](https://github.com/2111854296/value-ecommerce/actions/runs/47643479050) 9成功1条件跳过，backend-api-v2 146062927048真实36基础用户+29业务HTTP，browser-integration-v2 146062926974真实143+68；Admin Preview [47643478968](https://github.com/2111854296/value-ecommerce/actions/runs/47643478968) 2成功，isolated-preview 146062926590真实53两轮及22门禁/7回滚。新增UserBusiness同页分区、贡献值/代金券原始单位与账户不存在区分、五类记录独立查询分页、真实状态、取消过期请求、加载/空/错误/重试/授权失效；不推算成交、收益、有效关系，金额/大整数保持字符串。旧基线详情提示扩展不可用；独立预览未升级V2。新增后置合成浏览器阶段覆盖大整数、零/无账户、两用户隔离、五类明细及三尺寸证据，不改原浏览器夹具统计；旧库预览脚本同步提示检查。UI-01读AGENTS、Skill及5适用references、源码；沿用AntD主题与独立页，不调整全局设计。原批准图未直接比对，UI-02–10/12待CI和人工视觉，UI-11 N/A。尚未验证新代码、未改后端/迁移/生产/B/C。正式管理写入、头像预览、已支付消费统计与服务区域等尚待规则或权限，不能声称用户模块整体完成。下一批02A商品管理V2列表字段/检索/价格库存补全，须先通过本批两组CI。

## AD-COMPLETE-01B2B-FIX-01 用户业务详情浏览器定位修复（待CI）
实际受测 240fe4f4263b83883fb82d8c6f995870b05ef2b7，Foundation [47644465585](https://github.com/2111854296/value-ecommerce/actions/runs/47644465585) 8成功1失败1条件跳过；browser-integration-v2 [146066088058](https://github.com/2111854296/value-ecommerce/actions/runs/47644465585/job/146066088058) 原真实143+68通过，2026-12-06T11:37:11Z browser_user_business.mjs:16 代金券账户余额定位超时，后续专项未完成。Admin Preview [47644465599](https://github.com/2111854296/value-ecommerce/actions/runs/47644465599) 2成功。源码发现 Playwright filter(has) 内部定位器相对外部卡片解析，原 panel.getByText 额外要求卡片包含外层 user-business 容器，故改为 page.getByText 精确标题作为相对定位器；保留余额0严格断言、原五类记录/账户缺失/隔离/截图全部检查。不修改生产UI、后端、数据库、部署或B/C线；未验证修复效果。已读AGENTS、UI Skill、设计变量、交互、后台和视觉门禁；批准图未直接对照，视觉人工验收仍待。新CI两组通过前不进入02A商品管理V2列表字段、检索、价格库存补全。

## AD-COMPLETE-02A1 商品扩展列表只读API（已提交待CI）
01B2B-FIX-01 实际受测 5a65507f3cd85a110b5b996c4bdf605a0b912f29，Foundation [47648515321](https://github.com/2111854296/value-ecommerce/actions/runs/47648515321) 9成功1条件跳过；browser-integration-v2 146078966766 真实143+68回归及大整数、零/无账户、五类业务、隔离、桌面截图专项通过，backend-api-v2 146078966745 36用户+29用户业务HTTP通过。上次Admin Preview [47644465599](https://github.com/2111854296/value-ecommerce/actions/runs/47644465599) 2成功，随后5a65507仅测试定位及文档变更，按工作流paths未触发预览。人工视觉仍待。
本批将02A拆为API与UI，新增平台管理员GET /api/v1/admin/products/v2/expanded，原V1/V2及商家路由不变。真实编号/SPU精确或商品名字面检索，商家公开ID、租户分类ID、平台分类ID、品牌ID、审核原状态、商品状态组合筛选；严格参数白名单、分页、同事务计数、租户关联、参数化SQL。返回分类品牌、日期、SKU数量及全SKU目录价格区间（精确字符串），库存记录行数/有记录SKU数及记录数量和预留数量汇总，缺记录NULL与已记录0区分，明确非可售库存、不推算价格/状态；仅主图键存在标志，不返回私有路径、不代表资源可读。新增独立OpenAPI、合成HTTP夹具（双商家、无SKU、部分SKU有库存、真实0、大额精度、字面搜索、过滤、权限、隐私及旧库503/原接口）。未改SQL迁移、UI、B/C、生产；未执行本批新CI，授权图预览、前端筛选分页、库存详情及人工视觉待02A2/后续，预览网关仍未开放新路由。通过后继续02A2，不先进入02B或APP。

## AD-COMPLETE-02A1-FIX-01 商品列表读取类加载修复（提交后待CI）
实际受测 12e8488e95c881d4409fcd73661a5b3950357510，[Foundation 47650766341](https://github.com/2111854296/value-ecommerce/actions/runs/47650766341) 7成功2失败1条件跳过。V1 backend-api [146086038119](https://github.com/2111854296/value-ecommerce/actions/runs/47650766341/job/146086038119) 与V2 backend-api-v2 [146086038354](https://github.com/2111854296/value-ecommerce/actions/runs/47650766341/job/146086038354) 均在admin_catalog_read_http.py:27首个page=0负向请求得到500而非422，未执行后续新接口专项；V2原36用户及29业务HTTP已通过。源码发现新增AdminCatalogRead类未在route/app.php按现有AdminUserRead等方式require_once，composer.json无项目app自动加载映射；这是明确的加载遗漏，日志未输出PHP异常细节，复测才确认是否为唯一根因。补齐显式加载，认证HTTP测试入口增加新类与路由PHP语法检查，保留全部原断言、权限、字段和精度口径，不改SQL、UI、生产或B/C线。新CI待验，人工视觉仍待；成功后才继续02A2商品列表UI。

## AD-COMPLETE-02A2 商品扩展列表及组合筛选（已提交待CI）
02A1-FIX-01实际受测 233ca751948de40fe158d9f00d0af98c72d96eb3，[Foundation 47652156938](https://github.com/2111854296/value-ecommerce/actions/runs/47652156938) 9成功1条件跳过，backend-api-v2 146090442615真实38商品扩展HTTP、36用户及29业务HTTP；V1 146090442880旧库503且原列表可用，原500修复复测成功。本批以独立ProductList接入扩展API，保留新增/草稿/详情独立路由，支持关键词、商家公开ID、分类/平台分类/品牌精确编号、商品/审核原状态组合查询、分页、重置、刷新、空/错/加载/授权失效。筛选会话内保留，返回详情/编辑保持分页，不将搜索词放URL，注销清除。真实SPU、类别品牌、日期、价格字符串、SKU数及库存覆盖/记录总量，区分未知和0；非可售库存，主图仅登记状态。未采用未确认状态映射、未增写入；选择精确编号输入作为第一版，不声称完整字典下拉或图片预览完成。旧库仅无筛选时503回退V1、明确提示，筛选失败不静默扩大范围。新增模型单测、真实V1/V2 Chromium筛选/空/返回/桌面三尺寸截图，旧预览精确开放只读路径，扩展身份门禁、未知路径及回滚负例；不改生产网关、后端、数据库、B/C线。UI-01已读AGENTS、Skill v1.1.0、5适用references、技术栈、商品页档案及源码，未直接比对批准图；UI-02/04/05/06/07/08/09/10/12待CI及人工验收，UI-03无新媒体渲染，UI-11 N/A。尚未执行新CI/真实视觉检查，200%缩放、窄屏/触控、全异常及授权图预览待验；通过两套CI后继续02B商品独立详情及图像资源/库存关联完善，不提前APP或正式发布。

## AD-COMPLETE-02B1 商品独立详情扩展只读API（已提交待CI）
02A2实际受测 e6fc563db833b9c1751062efb1febfa4f3ed8ba0，Foundation [47653206444](https://github.com/2111854296/value-ecommerce/actions/runs/47653206444) 9成功1条件跳过，backend-api-v2 146093671667 38商品扩展HTTP、36用户及29业务HTTP；browser-integration-v2 146093671709 真实143+68及商品列表筛选、空态、返回恢复通过。Admin Preview [47653206385](https://github.com/2111854296/value-ecommerce/actions/runs/47653206385) 2成功，isolated-preview 146093671687 实际55浏览器/HTTP、25门禁、7阻断及9路由回滚。人工视觉待验。
02B拆为后端与UI，新增平台管理员GET /api/v1/admin/products/v2/expanded/detail，原V1/V2与商家接口不变。按真实商品与租户关联返回条码、品牌分类、生产商、保障摘要、规格组/值及SKU关联、参数、SKU原始价格和物理单位字符串、门店库存记录（不把门店归为仓库或推算可售库存）、实际运费模板链接（不计算运费）、媒体登记状态；不返回私有资源键、成本/会员价、操作者、地址电话。独立上限及截断标志，空关联保持空列表/null，权限/参数/404/旧库503、合成夹具与HTTP回归。新增初步OpenAPI结构草案，细项合同校验和截断边界专项仍待完善；未改迁移、UI、B/C或生产。新CI未运行，授权图片真实读取、仓库明确关联、运费规则详情、页面接入及视觉仍待，不宣称02B完整。先验证02B1后继续独立详情UI，APP最后。

## AD-COMPLETE-02B2 商品独立详情扩展页面（提交后待CI）
02B1实际受测 9ec57cb5a7d8bf25fd953e41afa4bed29f43e797，Foundation [47654013123](https://github.com/2111854296/value-ecommerce/actions/runs/47654013123) 9成功1条件跳过；backend-api-v2 146096185566 21详情HTTP、38列表HTTP、29用户业务HTTP通过；V1 146096185321 扩展详情安全503原详情可用。02A2预览此前成功；02B1纯后端未触发预览。
本批独立详情先请求扩展API，仅503逐级回退基础V2/V1，明确提示、不隐藏其他错误；保留独立路由、返回、编辑入口、认证及取消过期请求。真实商品条码、生产商、规格模式、日期等；参数表、规格组/值及SKU组合、SKU物理字段、门店库存、运费模板关联、媒体登记状态；精确字符串、缺失及截断提示，不推算可售/运费、未显示规格明确提示，不暴露私有路径。沿用现有AntD卡片、表格内横滚；新增真实V2浏览器字段及模板夹具检查、原三尺寸截图保留；隔离预览精确允许新只读路由，增加旧库503、门禁和回滚断言。UI-01读取AGENTS/Skill v1.1.0及适用references、技术栈、商品页源码与档案；未直接比对批准图。UI-02/04/05/06/07/08/09/10/12待实际CI及人工检查，UI-03无新图片渲染，UI-11 N/A。新CI未验证，仓库/运费规则详细关联及授权图片真实预览、窄屏/缩放/触控/完整视觉仍待；不改生产、迁移、B/C或交易规则。CI通过后继续02B媒体授权与候选详情等剩余事项，不直接宣称商品模块完成。

## AD-COMPLETE-02B3A 正式商品关联图片授权读取（提交后待CI）
02B2实际受测 f5bf0ddd479bc100fd1c55c3cd019011c551db78，Foundation [47655847973](https://github.com/2111854296/value-ecommerce/actions/runs/47655847973) 9成功1条件跳过，backend-api-v2 146101933791 实际38列表及21详情HTTP，browser-integration-v2 146101933921 真实143+68及条码/物理属性/参数/规格组合/库存/运费模板浏览器专项通过。Admin Preview [47655848017](https://github.com/2111854296/value-ecommerce/actions/runs/47655848017) 2成功，isolated-preview 146101933532 实际57浏览器HTTP两轮、28门禁、8阻断、10路由回滚。人工视觉仍待。
本批纯后端新增GET /api/v1/admin/products/v2/expanded/image，以商品编号、cover/sku/media和必要关联编号选择当前正式关联，由服务端核对活跃商家、商品/SKU/媒体归属及图片类型，拒绝客户端路径/商家覆盖，复用现有实时管理员会话/角色检查和私有资源完整性校验，旧JPEG保持原字节、登记JPEG/PNG核验存储字节与SHA；不返回任意路径，不改原上传和草稿API。缺关联404、非法选择422、缺库/损坏503、无缓存及固定MIME安全响应。新增OpenAPI及隔离真实HTTP合成夹具，验证旧库、非法输入、跨商品/租户、非图片、原字节、登记SHA、缺失/损坏恢复及注销。未修改UI、数据库迁移、生产网关、B/C；本批新CI未验证。下一批02B3B才接入授权Blob预览和隔离预览白名单/截图；尚无真实视觉验收，不宣称图片UI完成。其后继续商品审核候选、仓库/运费规则剩余关联；禁止擅自启用正式审批/发布。

## AD-COMPLETE-02B3B 商品正式关联图片按需预览（提交后待CI）
02B3A实际受测 00083181c7061ec88ec599da89dc028e7996ac11，Foundation [47657689675](https://github.com/2111854296/value-ecommerce/actions/runs/47657689675) 9成功1条件跳过，backend-api-v2 146107800930 33项正式关联图片HTTP、21详情HTTP通过，V1 146107800756旧库安全503；browser-integration-v2 146107800732真实143+68及详情专项成功。此前02B2预览47655848017成功，02B3A纯后端未触发。
本批独立商品详情内按需预览主图、SKU、图片媒体，一次仅选择一个，不自动批量取图；通过当前Bearer和商品/关联ID调用正式图片API，不传路径/商家覆盖或URL凭据，校验MIME与大小、Blob显示，切换/关闭/卸载取消请求及释放临时URL，明确缺关联、权限/资源/解码异常及重试。非图片只显示登记状态，旧库保留原回退。复用AntD白卡和原页面，比例保持，预览区位于详情底部；未实现图库自动缩略图/放大器或列表图片。真实浏览器新增主图/SKU/媒体授权响应及解码、Blob、关闭、模拟503后真实重试检查与截图；隔离Nginx精确开放新只读路径，旧库503、门禁、非法子路径、回滚检查扩展。UI-01已读取AGENTS/Skill v1.1.0、适用references、技术栈、现有商品详情/媒体源码和档案，批准图未直接比对；UI-02/03/04/05/06/07/08/09/10/12待CI及人工检查（特别键盘返回焦点、200%缩放、窄宽及异常状态），UI-11 N/A。新CI尚未验收，未修改后端/SQL/生产或B/C。两组CI成功后继续审核候选读取及仓库/运费规则剩余关联，正式审批/发布仍不得自行启用。

## ORIGIN-DIRECT-TEST-01 现有服务器直接验收更新（用户确认，2026-12-06；预检待CI）
用户明确现有服务器是测试环境，要求以后直接在该测试服务器升级并亲自看效果，不另建隔离验收环境。调整A线优先级：暂缓新增业务模块，先同步现有测试库、后端API及管理后台；以后CI通过后按同一测试环境增量更新供用户检查。仍保留原有CI、鉴权、数据保留、备份/回滚及真实验收门禁，不是正式生产上线，不改其他项目、B/C线、原首页或现有测试账号。
最后实际成功应用Commit 8afb32c91815353134eaf11425e9f2140b1e18cb；Foundation [47659500993](https://github.com/2111854296/value-ecommerce/actions/runs/47659500993) 9成功1条件跳过；Admin Preview [47659501021](https://github.com/2111854296/value-ecommerce/actions/runs/47659501021) 2成功，正式关联图片HTTP33项、真实浏览器主图/SKU/媒体/失败重试通过；isolated-preview 146113535292 59项两轮、31权限、9阻断、11回滚。已核验候选artifact 15991847698元数据、未过期；原V2源站候选143表曾创建但未切换，旧V1最后确认48表，实际当前状态须重新读取。
新增独立源站更新预检工作流，以已成功两Run与固定应用SHA校验候选构建包、打包016–028迁移及MySQL5.7.44备份客户端。指定现有项目非root Runner获取统一发布锁，验证原数据库名/服务/真实活动表、字段、FK、当前版本、PHP模块及匿名401，私有目录读取一致性备份并校验，不将数据/密码写入日志/Artifact。只读现有数据库，无新库、不切候选、不重置密码、不覆盖原库。预检不是已部署；取得实际现状后制定同库维护窗口、DDL逐步核验、最新前后端同步与回滚（须在真实切换前重新停写并备份）。之前公网第三方脚本问题须独立核实，不能将真实凭据提交公网验收。以现有测试地址为验收目标，不把过期候选当当前版本。新工作流尚未运行，待实际Run证据。

## ORIGIN-DIRECT-TEST-02 现有测试库原地升级及前后端联合发布（提交后待CI）
预检实际受测 5c71e5dda62935da19acbc26bd7fe94ca63de267，[47661749543](https://github.com/2111854296/value-ecommerce/actions/runs/47661749543) 2/2成功，origin-inventory-backup 146120732615 真实源站后端2f8c532b、前端index 206bab2d…、MySQL5.7.44/48表301列89FK、GD缺失、旧V2候选存在但非活动；599138字节私有逻辑备份已校验、健康200匿名401。按用户最新直接测试服务器要求，本批新增独立发布工作流：固定已通过两套CI的应用8afb32c及候选15991847698，验证预检构建物、现有依赖与13份016–028迁移；hosted完整MySQL5.7.44迁移及表/列/索引清单验证，打包GD及其非核心依赖、最新前端/后端vendor和精确只读/草稿/图片路由。源站只在确认原版本、原库、目标运行时、私有媒体根及发布锁后暂停该测试服务，验证冷备份及新鲜逻辑备份，原数据库名不变、离线执行13迁移、逐表比较48张旧表原字段数据及完整schema，再同步前后端与PHP GD、真实本地登录/扩展详情/退出/权限、原首页与外层配置摘要验证。失败保留私有备份和失败现场、尝试恢复原datadir及发布版本，明确报告恢复结果；公网无凭据验证HTML/资产及401独立于本地。禁止清空/重新初始化原数据库、切换过期V2候选、发布正式商品写入或修改其他项目。已验证十张源站暂存图片的代码门禁，未覆盖原演示数据/自动绑定图片，图片显示效果需后续按实际关联补验。此提交尚未实际部署完成，等待真实Run/Job证据；后续继续原测试地址验收，不提前业务研发。

## ORIGIN-DIRECT-TEST-02-FIX1 服务器完整升级预演启动修复（待CI）
实际受测 85c6757453929966bfff9c2b3978b08ab4bd9ae1，[Origin Existing Test Release 47662988567](https://github.com/2111854296/value-ecommerce/actions/runs/47662988567) 失败：package Job 146124523222 在迁移预演开始时 MySQL ERROR 2002（本地socket不存在）；origin-update 146124761461、public-test 146124762284 均跳过，源站未执行升级。现有 readiness 用 socket SELECT 1，可能命中官方 MySQL 镜像初始化临时服务，随后正式服务重启期间 socket 消失。修复为仅通过TCP 127.0.0.1探测最终监听，连续两次成功、90次有界等待及容器存活检查；所有迁移及结构查询统一用TCP，完整链表数必须154。另核对既有原地更新流程，服务在正式验收前必须隔绝外部后台访问，避免公开访问产生新数据后自动回滚丢失：在同一现有测试服务先用独立临时回环监听18767验收（不新建库/服务/环境），外部原入口在维护期间不通；成功后改回18765并重新启动，开放后不再自动回滚数据库，最终检查若失败明确保留新库及证据。原外层配置、首页、账号、候选库和生产均不改。新CI待实际执行；尚不能称服务器已升级或154表已真实验收。

## ORIGIN-DIRECT-TEST-02-FIX1 实际源站成功 / 公网访问复验（待CI）
实际受测 73d8d1ce23a5e70fd429c74fc1f09f3127dde458，[Origin Existing Test Release 47663716635](https://github.com/2111854296/value-ecommerce/actions/runs/47663716635) 总体failure，但package 146126834027 success，真实MySQL完整迁移154表1491列305FK；origin-update [146127108843](https://github.com/2111854296/value-ecommerce/actions/runs/47663716635/job/146127108843) success，14:56:53Z离线物理备份校验、14:56:56–59Z现有测试库016–028全部执行、14:57:00Z原48表旧投影完全相同且完整列索引匹配；实际活动库154表1491列305FK。GD及原PHP模块通过、10张暂存照片SHA验证（未自动关联）；14:57:05–11Z 18767/18765/8080实际管理员登录、用户、扩展商品与详情、商家门店库存订单、静态资源、匿名拒绝和退出通过，已实际发布应用8afb32c91815353134eaf11425e9f2140b1e18cb，原首页/外层配置/账号保留，私有备份和原版本保留。public-test 146127434824 failure：首个公网首页请求403，后续路由未执行，未证实具体CDN/网络规则，也未确认后台公网不可用。严禁重复迁移/回滚已成功且可写的原库。提交独立只读公网复验，固定已成功源站Job及候选SHA，核对现有版本和服务，在源站回环18765/8080、源站向公网、hosted向公网分别检查首页、后台、全部前端资产、health、匿名401；逐条输出状态、响应服务器类别、CF标志/挑战标记、严格字节校验，无凭据/响应体/绕过挑战，不把第三方脚本注入当通过。若公网仍403，由实际结果确定需管理者检查的访问策略；不变更Cloudflare、原库、服务或其他项目。本次未确认人工视觉，暂缓新增功能直到可交付实际验收。

## AD-UX-01 用户实机反馈：商品编辑与两个用户菜单（提交后待CI）
用户2026-12-06实际看到现有测试服务器，明确公网自动403暂不阻塞；要求直接在原测试服务器修整商品新增/编辑，参考CRMEB富文本与多规格友好操作，并补会员等级、账户详情等无API菜单。原服务器已成功154表1491列305FK，现有应用8afb32c，Run47663716635源站Job146127108843成功，禁止重复016–028或创建另一验收环境。继续必要CI，后续只做同一现有服务器增量发布，不以公网自动403阻塞用户验收。
本批参考CRMEB官方 https://doc.crmeb.com/single/v55/17229 与 https://doc.crmeb.com/mer/mer3/15148 的分区、规格组合、批量维护，不复制源码/素材；沿用React/AntD与原深蓝主题。独立商品编辑增加分区导航与保存栏、横向可滚动紧凑SKU表格、选择行批量目录价格/标价/整数物理属性、一键追加缺少规格组合（最多100，拒绝未选齐、重复、超量，原编号/价格/图片保持，未填编码仍须用户填写；正式SKU不删）。不猜测库存、不改现有草稿保存/发布门禁，不新增表。会员等级GET admin/users/v2/tiers沿用admin-users授权、参数化严格分页/字面搜索、返回等级配置与关联历史记录数量，不推断有效会员，不开放修改；账户详情菜单复用真实用户选择及既有贡献值/代金券/关联记录API，不显示假数据。账户选择在当前独立工作区内，未新增深链接。新增SKU单测、既有真实浏览器批量/保留数据检查、会员真实HTTP及旧库安全503测试。UI-01已读AGENTS/Skill及适用references、现有源码及CRMEB文档，批准原图未直接比对；UI-02–10/12待实际CI和用户人工验收。富文本详情需新增真实草稿保存、清洗与发布范围门禁，库存门店/仓库、安全模板和批量图片等仍未完成；不能把当前分区布局当最终版。后续优先完成富文本、其它未接通菜单与增量发布现有154表测试库，未批准会员权益及资金规则不执行，不改B/C及生产。新CI尚未验证，现有服务器尚未更新本批。

## AD-UX-01-FIX1 会员等级测试口径修复（待CI）
实际受测 b2f49c87a954f1aef3839c7adca1882ef022acf2，[Foundation 47666019418](https://github.com/2111854296/value-ecommerce/actions/runs/47666019418) 8成功1失败1条件跳过，backend-api-v2 Job146134041831 在 admin_user_read_http.py:73 断言单一等级关联记录数=2失败；browser-integration-v2 Job146134041768成功，[Admin Preview 47666019458](https://github.com/2111854296/value-ecommerce/actions/runs/47666019458) 2/2成功。源码核对 auth_http.sh:234–235 的合成夹具：同一用户分别关联CI-OLD-TIER及CI-DRAFT-TIER各1条，用户历史记录总数2与单等级关联数1不能混淆。修复测试为两等级分别精确断言1、状态draft、编码及总和与用户记录数匹配，保留原隐私/权限/分页/旧库/HTTP回归。未修改真实API、前端、SQL或业务规则。当前现有测试服务器仍以最后已确认应用8afb32c及154表1491列305FK运行，AD-UX-01尚未发布；新CI通过后优先准备原服务器增量发布（不重复迁移、不新建验收环境），富文本与其他功能后续。人工视觉待用户验收。

## AD-UX-01-FIX1 真实CI成功 / ORIGIN-INCREMENTAL-01 原测试服务器增量发布（提交后待CI）
实际受测4d7cbf9c8fdf524d0207067a3a66284e43d70de9，[Foundation 47667048817](https://github.com/2111854296/value-ecommerce/actions/runs/47667048817) completed/success，9成功1条件跳过；backend-api-v2 Job146137320390真实47项用户扩展HTTP（含会员等级逐等级计数）、33项关联图片HTTP；browser-integration-v2 Job146137320306真实143+68 Chromium及原草稿/商品/用户业务回归成功。应用源码版本b2f49c87a954f1aef3839c7adca1882ef022acf2已通过[Admin Preview 47666019458](https://github.com/2111854296/value-ecommerce/actions/runs/47666019458) 2/2，候选artifact15995310046未过期；GitHub compare证实b2f49c8到4d7cbf9仅测试断言与文档，应用相同。遵照用户直接在原测试服务器验收，暂缓新功能，新增专用应用增量发布流程，固定真实成功Run/Job、旧已部署8afb32c及原发布包15993529333、候选清单SHA；精确检查数据库迁移文件及依赖无变化、后端只有AdminUserRead.php/AuthApi.php/route/app.php三文件变化，校验实际服务器旧文件/资产、原数据库154表1491列305FK及完整列索引。现有数据库一致性私有备份SHA验证后，仅暂停同一项目测试服务、替换前端和三PHP、精确增加会员等级GET路由、更新应用版本；保留原GD/运行时/vendor/原配置/原账号、首页及数据库；不执行DDL、业务DML或重复迁移，不新建验收环境，失败仅恢复旧应用而不回滚数据库新增数据。实际18765/8080校验新HTML与资产字节、管理员登录、会员等级真实响应、账户关联、草稿选项、旧商品详情、401/422及禁止发布/商家路由、注销后401；公网自动403按用户确认非阻塞，不改Cloudflare。当前仅提交部署流程，真实源站更新结果仍待Run；人工视觉、富文本详情保存、库存编辑及其余缺失菜单仍待后续，不能声称全部完成。


## AD-UI-00 后台全面升级 / AD-UI-01 接续（2026-12-07）
用户确认按 CRMEB V6 交互参考全面优化平台后台，完整要求、AD-UI-00～09 任务及门禁见仓库 docs/development/admin-console/ADMIN_UI_UPGRADE.md。先统一公共布局、导航及组件，再商品六区独立编辑/SKU、富文本及其余菜单；保留深蓝品牌、React/AntD、ThinkPHP 8.1、MySQL 5.7、真实 API 及既有权限/业务门禁。上次实际部署 Run 47669222662、package 146144187001、origin-update 146144262000 均成功，应用 b2f49c87a954f1aef3839c7adca1882ef022acf2，154表1491列305FK不变，无迁移。规范已归档 f29170a、AGENTS 已更新 49a4d8e；当前文档同步，不代表业务实现或视觉验收。AD-UI-01 待查实际源码和参考、制定公共组件及真实测试；CRMEB 登录后页面未核验。CI 通过后增量部署原测试服务器，不另建验收服务器、不重复迁移；只操作 A 线，APP 最后。截图留 Artifact，仅回传精简文字链接。


## 2026-12-11 A-MSG-01 / C07依赖优先（待CI）
用户确认A优先补消息基础能力，暂缓AD-UI-01后续。新增[消息模型与交接](DB_APP_MESSAGING.md)、029六表及真实MySQL 5.7候选测试；旧019草稿不冒充正式消息。前置实际受测77b2abc8c3d501f431a5d037370f1cae2589b4e3，Foundation [47745540432](https://github.com/2111854296/value-ecommerce/actions/runs/47745540432) 9成功1条件跳过，backend-api-v2 146386365908日志已复核；Admin Preview 47745540447 2成功。新CI未验，不迁移原服务器、不改B/C、不开通私信或通知接口。下一步真实CI，成功后A-MSG-02公共服务及契约；C07仍阻塞，未确认发送资格/保留/管理员私信读取等保持关闭。


## 2026-12-11 A-MSG-01 已验 / A-MSG-02A 已提交待CI
实际受测6c9623681d96d64bb8cbba445ced3bf386beb844，[Foundation 48708543108](https://github.com/2111854296/value-ecommerce/actions/runs/48708543108) 9成功1条件跳过；数据库149725758569真实6表29列9FK、143旧表不变、11项拒绝、隔离与回滚通过；浏览器V2 149725758497真实143+68 Chromium。新增内部AppMessagingService：调用方必须从已验证消费者会话取得actor，事务内复核活动用户；本人通知分页/详情/未读筛选/幂等已读、成员会话列表/未读数、历史公开ID游标及本人已读回执；按加入时间排除历史、本人发送不计未读、无内部ID或其他用户回执。采用保守工程默认（加入前历史不可见、本人消息不可标已读、会话按创建ID倒序）；待用户确认的发送资格、会话创建、群聊、发布权限、保留/删除、管理员私信读取均不开放。新增真实PDO/MySQL服务测试并在现有V2 028之后追加029执行，测试合成数据回滚；未增加HTTP路由、未完成真实消费者鉴权联调、并发专项或部署，C07尚不能解除。下一步CI成功后补组合迁移与并发/安全契约，向C交接。仅A分支。


## 2026-12-11 A-MSG-02A-FIX1（待重测）
实际受测e8824b057c274435901b6f4dfe6b347fe24f0353，[Foundation 48709505084](https://github.com/2111854296/value-ecommerce/actions/runs/48709505084) completed/failure，8成功1失败1条件跳过。backend-api-v2 Job149728942404，2026-12-11T03:57:25Z：MySQL 5.7 SQLSTATE[42S22] 1054 Unknown column 'p.user_id' in 'on clause'，AppMessagingService.php:19，测试app_messaging_service.php:44 conversations。根因是相关子查询 JOIN ON 引用外层p别名，MySQL 5.7不可见。修复为绑定已认证actor作为内层回执user_id，同时外层成员WHERE继续绑定同一actor；保留加入时间、发送者排除、成员授权与公开字段。新增A、C会话未读和隔离断言，不降低原测试。029迁移及其他回归仍通过。新CI待验证，不开放路由/发送、不部署、不改B/C；C07仍待服务验收与契约交接，成功后再推进。


## 2026-12-11 A-MSG-02A 已验 / A-MSG-02B 写入候选待CI
实际受测2c960ca9d9be356cbfda1f7ecd81d0c682160985，[Foundation 48711893469](https://github.com/2111854296/value-ecommerce/actions/runs/48711893469) 9成功1条件跳过，backend-api-v2 Job149736965241日志04:16:42Z：41项真实MySQL消息读取服务通过。A-MSG-02B新增内部AppMessagingWrite，明确受众的站内通知原子入库、已有双人会话纯文本发送、活动用户/成员校验、请求键重复返回原公开ID、不同内容/受众冲突拒绝、调用方事务回滚。默认无授权策略即关闭，策略必须是可信服务端回调并对精确目标授权，不能从HTTP请求构造；CI合成策略不是生产授权。保守技术上限：单次100收件人、标题200/通知10000/私信4000字符（待产品确认），非广播，不发外部渠道，未创建会话、未开放路由、未新增生产权限、未接真实消费者/管理员鉴权或限流。测试为真实MySQL及读写集成，尚待CI；并发专项、组合迁移、完整HTTP、发送对象及保留规则仍待。C07未解除全部阻塞，后续先验收本批，再补并发及读侧交付；仅A分支，不部署。


## 2026-12-11 A-MSG-02B 已验 / A-MSG-03 综合候选待CI
实际受测74c2e3746367109a6fcc0f7633204390e0e8607b，[Foundation 48716018056](https://github.com/2111854296/value-ecommerce/actions/runs/48716018056) 9成功1条件跳过，backend-api-v2 Job149750629096日志04:49:47Z确认41项读取+32项写入真实MySQL通过。A-MSG-03新增独立PHP/PDO连接竞争测试：同一actor锁真实竞争（SHOW FULL PROCESSLIST观察）、同键发送/通知/已读、不同内容冲突、唯一持久化及第三用户隔离；随后在同一完整V2合成库上备份恢复，核验全部SQL dump逐字节一致、表字段外键总数、消息持久化及源库不变。仅测试环境，未改部署脚本、生产数据或B/C；未证明所有不同actor交叉锁死锁场景、真实HTTP鉴权、生产授权与限流。待本轮CI真实通过后优先A-MSG-04向C提供已验读取和已读契约，写入继续默认禁止，生产迁移及开放权限另验。未确认会话创建、发送对象、保留及管理员读取私信规则不擅定。


## 2026-12-11 A-MSG-03-FIX1（待CI）
受测f84d41685744d427c0da6ac91d3b9143db8ef4f5，[Run 48717078886](https://github.com/2111854296/value-ecommerce/actions/runs/48717078886) failure，8成功1失败1跳过；backend-api-v2 Job149754137565 04:58:26Z真实41+32项读写通过，04:58:29Z并发测试失败于 independent transaction reached actor lock，尚未执行后续恢复。原SHOW PROCESSLIST仅接受Query及SQL文本匹配，native PDO可能显示Execute，不能据此判断业务锁失效；本批改用独立连接ID与MySQL5.7 INNODB_LOCK_WAITS/INNODB_TRX直接核验等待事务和阻塞事务确切关系，CI容器root仅观察元数据，不扩大应用账户权限，不删减并发断言。连接ID通过原子文件传递，保留四组竞争、唯一持久化、冲突、备份恢复；延长观察及锁等待界限。业务代码不变，新CI待证实，C07仍待交付，不部署、不改B/C。


## 2026-12-11 A-MSG-03 已验 / A-MSG-04 契约归档
实际受测f31c802e558479c942e293a41e0363b05d116757，[Run 48718177166](https://github.com/2111854296/value-ecommerce/actions/runs/48718177166) 9成功1条件跳过；backend-api-v2 Job149757774348 真实日志05:07:30–34Z确认41读取+32写入+4组独立连接锁竞争，160表1520列314外键完整候选库dump逐字节恢复、源库不变。A-MSG-04 [C07交付契约](C07_MESSAGING_HANDOFF.md) 已归档；C读取及已读服务可开始隔离接入，C07全项未完成，真实HTTP鉴权/会话创建/生产发送授权/限流/迁移/保留规则仍待。不改C/B，未部署。仅文档提交不新增CI需求，实际受测基线仍为上述SHA。下一步A-MSG-05平台通知管理候选，按AGENTS与UI技能执行，默认禁止发布、不得开放私信内容管理。


## 2026-12-11 A-MSG-05A 平台通知读取候选（待CI）
上次实际受测f31c802e558479c942e293a41e0363b05d116757，Foundation 48718177166 9成功1跳过；C07契约198dd24已归档。新增 GET /api/v1/admin/notifications 与 /detail（public_id），现有platform-admin活动会话及实时角色锁门禁、no-store；真实029正式通知列表/详情、标题字面搜索、分页、发布者公开ID、收件箱实际收件/已读/未读计数（十进制字符串）；不显示收件人名单、不查询私信或019草稿、不开放写入。旧库缺029安全503，非平台角色403、无会话401、非法参数422、未知404。新增V1/V2真实HTTP测试，V2在原并发及恢复验收后追加合成数据；本批待CI，未部署、未改B/C。下一步CI通过后A-MSG-05B后台列表及详情UI，按AGENTS/UI规范和真实截图门禁。发布权限、模板修改、审计仍待后续，不扩大现有角色定义。


### A-MSG-05A-FIX1（待CI，2026-12-11）
59d2f12 / Foundation 48755359405：7成功、2失败、1跳过。backend-api-v2 149881288918、backend-api 149881288939 均真实HTTP page=0预期422实际503；PHP语法通过，V2 A-MSG-03锁竞争与全量恢复仍通过（160/1520/314）。检查路由发现 AdminNotificationRead 未按现有模式 require_once，补显式类加载；不放宽权限、参数校验、测试断言或生产能力。下一轮完整CI验证后才能进入05B，未部署。


## 2026-12-11 A-CATALOG-01A（Issue #1，优先解除C线阻塞，待CI）
A-MSG-05A-FIX1实际受测697569f9306b2741e9661e742ea754feec612e2f / Foundation 48756066306 9成功1跳过；backend-api 149883706905 19项、backend-api-v2 149883706992 27项通知HTTP通过。按用户新优先级暂缓05B及非紧急后台UI。新增ConsumerCatalogRead内部只读候选，复用016正式商品/商家/门店/分类/SKU/库存字段，严格正向审核、上架、可售SKU、有效门店及未预留库存过滤，排除未知/草稿/未启用/归档/预售，金额精确字符串、真实分页、字面搜索、SKU门店组合，不暴露成本/私有图片键。此为保守候选谓词：approved、visibility=1、sale_status=1须业务确认，未开启生产或对外路由、未自动审核或上架、未假定币种/成交价/配送资格。新增隔离MySQL专项；CI待验。下一批01B受控HTTP/图片及OpenAPI，成功后向C交付受测SHA，紧接分类店铺、购物车、订单结算、正式券实例；不改B/C，不部署，不把本批候选称为Issue #1完成。


## 2026-12-11 A-CATALOG-01B（Issue #1，待CI）
01A实际受测771cc18450ff45267fe2f08dd33a04733ff55b8e / Foundation 48765477611 9成功1条件跳过，backend-api-v2 Job149915965428 10:38:57Z 真实MySQL 28项通过。新增匿名候选GET /api/v1/public/catalog/products、/detail?id=、/cover?id=；VALUE_PUBLIC_CATALOG_ENABLED严格默认关闭，隔离CI才开启，旧库503、字面搜索分页、同一可售谓词、下架后详情及图片404；仅当前正式商品主图关联+同商家注册原始JPEG/PNG校验，拒绝历史demo、私有路径及直接对象键，不公开SKU/图库图片。列表与详情cover_url为空或同源注册关联路径（不保证文件可用，读取时校验原字节）；金额原始DECIMAL字符串、不声明币种或最终成交价，不开放交易。OpenAPI consumer-public-catalog.openapi.json；保守审核枚举仍待业务确认，公开生产启用、限流、性能、C实际路由映射与部署尚待；本批CI验证后交接C，分类店铺为下一优先，不改B/C或生产。

## 2026-12-11 A-CATALOG-01B 已验 / A-CATALOG-02 公开目录候选（待CI）
实际受测3f3cef2d5cd8e81011a6aa293262edf46d2c05e3，Foundation [48769700419](https://github.com/2111854296/value-ecommerce/actions/runs/48769700419) 9成功1条件跳过；backend-api Job149930374044 真实12项旧库HTTP，backend-api-v2 Job149930374451 11:06:09–11Z 真实MySQL28项、匿名HTTP关闭3/开启13/撤销3项通过。C可按此受测SHA隔离接入，生产仍关闭。02新增同一可售谓词的商家分类平铺、商家列表/详情、门店列表/详情、store_id商品筛选且价格限定该门店有效SKU，真实商品数量、分页、无敏感资料；只展示存在可售货品的目录实体，不承诺配送。暂不推断平台分类树层级/父类展示政策、不公开门店地址/图片/联系方式。新增匿名HTTP测试及OpenAPI，待CI，未部署，不改B/C。下一步CI成功后归档交付、购物车；失败修复。

## 2026-12-11 A-CATALOG-02 已验 / A-CATALOG-03A 购物车候选（待CI）
实际受测e33292a381c875da34e36dd134d421cbe6ad40dc，Foundation [48776117430](https://github.com/2111854296/value-ecommerce/actions/runs/48776117430) 9成功1跳过，backend-api 149952308619 真实目录HTTP16项，backend-api-v2 149952308889 真实目录HTTP24项通过。03A复用016 shopping_cart_items，新增ConsumerCart内部服务及ConsumerCatalogRead::offer精确SKU/门店锁定，真实购物车分页/绝对数量写入/勾选/删除/当前可用性/存储价格，用户行锁及所有权隔离，下架后隐藏商品信息但允许删除/取消选中；技术数量1–1000，绝对数量非累加，待产品确认。购物车不预留库存、不生成订单、不承诺成交价、无货币或奖励推断。调用方须用已验证消费者会话actor及事务，未开放HTTP写入，未部署，不改B/C。真实MySQL专项待CI，下一步03B消费者鉴权集成及契约、随后下单结算。

## 2026-12-11 A-CATALOG-03A-FIX1（待CI）
实际受测71f9f2201789a9ebe0602c12b6a916c414086443，Foundation [48779257144](https://github.com/2111854296/value-ecommerce/actions/runs/48779257144) 8成功1失败1条件跳过。backend-api-v2 Job149963055761 12:07:37Z：前置商品及目录专项通过，购物车执行本人删除时 MySQL 1142 DELETE command denied for shopping_cart_items（ConsumerCart.php:85，consumer_cart.php:44）。根因CI应用账户仅SELECT/INSERT/UPDATE，非购物车所有权断言失败。仅在隔离V2测试子shell中授予shopping_cart_items表DELETE并EXIT撤销，沿用product_media已有最小授权测试模式；新增users DELETE权限拒绝断言，不删除真实用户、不放宽其他表权限、不跳过原删除/隔离/回滚测试。业务服务未改，生产未授权或部署。下一步完整CI重测，成功后03B消费者鉴权HTTP及最小权限契约。

## 2026-12-14 A-CATALOG-03A-FIX1 已验 / A-CATALOG-03B 接续
实际受测 `cb66d27ad53a33212943bae5d76c11c47a64c790`，[Foundation 48780781358](https://github.com/2111854296/value-ecommerce/actions/runs/48780781358) completed/success，9成功1条件跳过；backend-api-v2 [149968323997](https://github.com/2111854296/value-ecommerce/actions/runs/48780781358/job/149968323997) 2026-12-11T12:17:26Z 真实MySQL 25项通过：购物车所有权、绝对数量、库存、权限撤销、回滚。修复仅隔离测试DELETE最小权限，不表示生产授权。后续3个提交仅文档。A内部服务可按受测SHA交付C隔离接入，C负责消费者鉴权和HTTP；A继续最小权限/事务契约及正式商品发布、审核、库存缺口核对（R1-01/02）。生产购物车、真实消费者HTTP、支付及部署未验。


## 2026-12-14 R1-02A 库存维护内部候选（待CI）
基线 cb66d27ad53a33212943bae5d76c11c47a64c790 / Foundation 48780781358 / backend-api-v2 149968323997，购物车25项已验。新增 InventoryMaintenance 内部服务及真实MySQL测试，复用现有库存表，商家优先锁、活动用户及同商家owner复核、门店/SKU归属、归档拒绝、预期数量冲突、预占下限、事务回滚；只维护现有库存行，不改预占、不创建订单、不开放HTTP、不改正式发布门禁。owner是保守候选限制，不授予生产写权限；数量比较不是完整版本号，ABA、审计流水、独立并发、真实鉴权HTTP及首次库存登记待后续。新CI未验；下一步先查真实CI，失败修复，成功补授权、审计及正式商品发布。未部署、不改B/C。


## 2026-12-14 R1-02A 已验 / R1-02B 库存审计与会话授权候选（待CI）
实际受测 `0af36517184bc7bb29fc47598d41591bc9de9015`，[Foundation 49230545531](https://github.com/2111854296/value-ecommerce/actions/runs/49230545531) completed/success，9成功1条件跳过；backend-api-v2 [151453208949](https://github.com/2111854296/value-ecommerce/actions/runs/49230545531/job/151453208949) 日志2026-12-14T06:53:52Z真实库存18项、购物车25项通过。R1-02B复用017 inventory_movement_records，无新增迁移；新增内部InventoryAdjustment，要求可信服务端授权回调（默认禁止，非角色自动授予）、真实merchant会话及实时owner复核，商家优先锁，按merchant/store/sku/请求键幂等，精确核对actor/原新数量/原因，重复返回历史流水而不覆盖当前库存；库存与有符号差额审计同一事务，调用方异常必须回滚。技术候选状态recorded及kind manual_quantity_candidate，不假设仓库或支付规则；零变化保留独立审计。CI合成授权不是生产授权；无HTTP、无生产开放、无新表、不改B/C及部署。真实MySQL新专项待CI。仍待独立并发、全局库存版本/ABA、最小DB权限及审计不可篡改策略、首次库存登记、正式发布及审核。下一步先核验本轮CI，成功后按R1-02继续正式商品审核发布。


## 2026-12-14 R1-02B 已验 / R1-02C 审核决策证据候选（待CI）
R1-02B实际受测8418005e6c28aca1be11a20192224db0b77db9e6，Foundation 49233845771 completed/success，9成功1条件跳过；backend-api-v2 151463864570真实日志库存审计26项、库存维护18项、购物车25项通过。R1-02C新增MerchantCatalogReviewDecision内部服务，真实平台admin会话、可信策略默认拒绝、商家/申请/当前版本/原始payload哈希绑定、每申请一次不可覆盖的决策证据及精确重放；复用platform_audit_event_records，测试包含越权、过期版本、冲突、撤销、回滚及不发布。accept_candidate/reject_candidate仅技术候选，不代表正式审批，不签发凭证、不改正式商品、不开放HTTP，不修改B/C或生产。下一步查真实CI，失败修复，成功补平台草稿转换与凭证绑定；正式审核政策、审计DB不可篡改、独立并发仍待验。


## 2026-12-14 R1-02C 已验 / R1-02D 商家审核转平台草稿候选（待CI）
实测461dfa91282d693219804319541f22bf945cf047，Foundation 49245118078 success，9成功1条件跳过；backend-api-v2 151500985461 审核14项、库存审计26项、库存18项通过。R1-02D新增MerchantCatalogDraftTransfer：真实admin会话、默认拒绝的可信转换策略、重验接受决策哈希、当前商家版本、归属及内容；复用CatalogDraftInput/CatalogDraftService重新验证并转换新商品草稿，唯一事件及内容哈希防重复，源/目标变更拒绝；真实MySQL测试待验。不开放HTTP、不发正式凭证、不发布商品、不改B/C或生产。仅支持新商品，已有商品编辑转换、正式凭证签发与消费时源版本原子复核、正式审核策略仍待后续；审计数据库防篡改、独立并发亦未验。下一步先核验本轮CI，成功后补正式发布凭证绑定。


## 2026-12-14 R1-02D 已验 / R1-02E1 创建来源复核（待CI）
实测5a0887dab7dabe20263d057d634d98230b0848be，Foundation 49253928407 success，backend-api-v2 151530679757，9成功1条件跳过；真实草稿转换16、审核14、库存审计26、库存18、购物车25项通过。新增CatalogTransferProvenance，正式商品创建预检与首次凭证消费事务内重新检查已转换草稿的当前来源版本、审核与转换哈希；旧平台独立草稿仍走既有凭证流程。新增真实MySQL来源变更拒绝与预检测试，待CI。此为来源复核子批，不签发新凭证、不开放正式发布、不修改B/C或生产；尚需凭证签发策略、已转草稿不可绕过来源标记的持久化约束、独立并发与实际执行失败路径测试。下一步查真实CI，成功后补凭证签发及消费绑定。


## 2026-12-14 R1-02E1 已验 / R1-02E2 审核来源凭证签发候选（待CI）
实测c276ea47412628732feead3a639ba588d132fe45，Foundation 49262104582 success，backend-api-v2 151558408869，9成功1条件跳过；真实转换/来源22、审核14、库存审计26、库存18、购物车25项，共105项通过。新增CatalogCreationReceiptIssuer，复用现有creation receipt表及执行requestHash，真实admin会话、默认拒绝的可信策略、当前审核来源及指纹复核、确定性请求绑定、短期凭证与审计同事务、重复签发及撤销拒绝；真实MySQL新增签发测试待验。仅内部新商品创建候选，5分钟是技术测试期限非已确认业务规则；不开放HTTP、不改变商品可售状态、不修改B/C及生产。仍待独立事务真实消费/撤销竞态测试、不可绕过来源持久约束、正式授权策略及上线验收。下一步核验新CI，成功后补端到端凭证消费测试及正式状态控制。


## 2026-12-14 R1-02E2 已验 / R1-02E3 凭证消费端到端候选（待CI）
实测558262f65d5288721599122ec891c5c7e68db06e，Foundation 49263484789 success，backend-api-v2 151563132722，9成功1条件跳过；转换/来源/签发30、审核14、库存审计26、库存18、购物车25项，共113项通过。新增独立真实MySQL端到端测试 merchant_catalog_creation_e2e.php，复用已验合成申请/审核/转换/签发，提交隔离测试数据后调用真实创建执行服务的自有事务，验证错会话、错请求、源及目标版本变更、撤销、过期、审计冲突回滚、消费及重放、未发布状态/价格/无库存。只在github-hosted disposable CI库末尾运行，无生产数据、无新增生产权限、无B/C变更；新测试待验，人工视觉及正式上架未验。下一步先核验CI，失败修复，成功后补正式状态控制与HTTP授权接入，来源持久约束和正式业务授权仍待落实。


## 2026-12-14 R1-02E3-FIX1 端到端测试编译修复（待CI）
实际失败提交552417a707592d35f1cd868f8a5761922791219d，Foundation 49271384226 completed/failure，backend-api-v2 Job 151590246074；8成功1失败1条件跳过。日志11:04:24Z PHP Fatal error: Constant expression contains invalid operations，merchant_catalog_creation_e2e.php:76，变量作为默认参数不符合PHP语法。改为null常量默认值并在闭包内使用空合并运算符读取捕获的变量，保留测试覆盖、生产安全门禁及既有服务不变。前序专项113项通过；新端到端尚未执行成功。下一步核验修复CI，失败继续修复，成功进入R1-02F正式商品状态控制。未修改B/C、生产或数据库部署。


## 2026-12-14 R1-02E3-FIX2 补齐端到端测试类加载（待CI）
实测5582e833004eacfaf0172ad55e3965523eff73fe，Foundation 49273113385 failure，backend-api-v2 151596202402，8成功1失败1条件跳过。日志11:14:17Z CatalogProductCreation.php:152 Class app\\CatalogDraftRead not found，前序113项通过，端到端执行缺少显式类加载。按原catalog_product_creation.php测试依赖补CatalogDraftRead、CatalogImageUpload，不改业务服务或测试断言。新CI待验；成功后进入R1-02F正式商品状态控制；失败继续修复。未改B/C及生产。


## 2026-12-14 R1-02E3 已验 / R1-02F1 正式商品状态候选（待CI）
实测a86ac7238751af9c568852bdb0b16966b31e6c6a，Foundation 49274904719 success，backend-api-v2 151602413492，9成功1条件跳过；端到端45、转换/来源/签发30、审核14、库存26+18、购物车25，共158项检查（含重复setup）。新增CatalogProductStatus事务内正式审核/上架/下架候选，复用消费者现有approved/status/published_at门禁，锁商家、商品、分类、SKU、库存，默认拒绝可信策略、真实平台会话、指纹与审计；新增真实MySQL拒绝、正式审核不自动上架、缺库存、审计回滚测试。仅内部候选，暂未启用HTTP/生产；上架/下架成功、独立并发、完整商品内容指纹、已审核商品编辑后审核失效、拒绝/撤回业务规则仍需后续补齐。下一步查CI，成功补真实上架/下架及消费者可见性测试；失败修复。无B/C或生产变更。


## 2026-12-14 R1-02F1 已验 / R1-02F2 上下架与消费者可见性（待CI）
实测ffee0d045996c4459585af1e6c126af890d7b7bf，Foundation 49281807836 success，backend-api-v2 151626287397，9成功1条件跳过；购物车25、库存18+26、审核14、转换签发30、创建44、正式状态13，共170项检查（含复用setup）。R1-02F2 新增真实MySQL事务内商品上架、消费者真实read/offer、下架隐藏、旧版本/重复请求拒绝、重新上架、门店关闭/库存占满/商家关闭、审计及回滚测试。未改消费者接口或生产权限。下一步核验CI，失败修复，成功后补商品编辑导致正式审核失效及完整内容指纹；独立并发及正式授权仍待验。


## 2026-12-14 R1-02F2 已验 / R1-02F3 内容修改失效保护（待CI）
实测486eacc0ae3f8e2cac06065aef7b904f4f497728，Foundation 49283562291 success，backend-api-v2 151632290376，9成功1条件跳过；上下架19、状态11、创建44、转换签发30、审核14、库存26+18、购物车25，共187项检查（含复用setup）。本批扩展CatalogProductStatus锁定内容指纹：正式商品、SKU、参数、选项/值/关联、媒体关联、品牌和平台分类链；CatalogPublicationOperation已批准商品编辑成功后同事务置为下架且review_status=NULL，保留发布时间历史，既有操作审计绑定更新后指纹。新增真实MySQL参数变化/旧指纹拒绝测试。待CI；尚需独立真实编辑后失效及回滚验收、图片资产字节与其他写入路径完整覆盖、独立并发和正式授权；保守失效策略为内部安全候选，不声称客户已确认全部重审规则。未开放生产接口，未修改B/C。下一步核验CI，成功补编辑端到端与授权门禁。


## 2026-12-14 R1-02F3 已验 / R1-02F4 已审核商品编辑端到端（待CI）
实测7d54d2df75ab3dd3d0684830ae30675098b97f3b，Foundation 49287157067 success，backend-api-v2 151644764297，9成功1条件跳过；上下架22、状态11、创建44、转换签发30、审核14、库存26+18、购物车25，共190项检查（含复用setup）。本批扩展既有真实MySQL商品编辑测试，明确在隔离CI合成商品已审核上架状态下执行正式编辑，检查审计失败时完整回滚、成功时下架并清除审核、历史发布时间保留、消费者详情不可见、重放不重复修改及跨租户隔离；测试末恢复原合成数据状态以兼容后续测试。未开放生产接口，未改B/C。新测试待CI；仍需授权门禁、其他媒体/商品写路径与独立并发覆盖，保守重审规则待正式确认。下一步核验CI，失败修复，成功推进正式授权门禁和其他写路径复核。


## 2026-12-14 R1-02F4 已验 / R1-02F5 媒体修改审核失效（待CI）
实测0a65751fef9bb298930211e2960b5105d181e5ae，Foundation 49288943006 success，backend-api-v2 151650975000，9成功1条件跳过；综合编辑32、上下架22、状态11、创建44、转换签发30、审核14、库存26+18、购物车25，共222项检查（含复用setup）。本批将独立媒体分类/新增及移除服务的正式审核失效和下架置于同一事务，保留发布时间、媒体文件及原审计和重放机制；移除专项测试明确构造已审核商品并核对完整回滚、下架、清除审核及恢复隔离合成数据。待CI；分类/新增已审核分支专项和其他写路径、正式授权仍待验。未开放生产接口，不改B/C。下一步核验CI，失败修复，成功补分类/新增正式状态专项及授权门禁。


## 2026-12-14 R1-02F5 已验 / R1-02F6A 媒体分类新增审核失效专项（待CI）
实测e2007654c5b4ed31d63af10a80400d496bb503a0，Foundation 49294453120 success，backend-api-v2 151670041559，9成功1条件跳过；分类24、新增33、移除27、并发重放20、综合编辑32、上下架22项通过。本批在隔离CI的既有真实MySQL分类及新增测试中分别构造已审核上架商品，核验同事务失效、历史发布时间不变、审计失败时生命周期完整回滚及租户隔离，新增前重新计算指纹，末尾恢复原测试生命周期。待CI；未改生产逻辑或开放权限。下一步核验CI，失败修复，成功推进R1-02F6B正式授权门禁与剩余写路径检查。不得将内部测试许可当正式授权。


## 2026-12-15 R1-02F6B-1 媒体独立写入默认拒绝（待CI）
R1-02F6A 实际受测 23f8df3b130d97e459be2bc8fcfebe47df646f24，Foundation [49302122157](https://github.com/2111854296/value-ecommerce/actions/runs/49302122157) 9成功1条件跳过，backend-api-v2 Job 151696885956。R1-02F6B-1 分类/新增入口要求显式可信服务端策略，默认关闭，按精确请求上下文授权且重放重新授权；隔离CI fixture 显式注入测试许可，补缺省、拒绝、拒绝重放及无副作用检查，保留独立进程并发测试。未提供正式生产策略、未开放HTTP或生产权限。新CI待验；下一步核验并继续其他写入路径、正式凭证及独立并发缺口。R1-02未完成，不修改B/C。


## 2026-12-15 R1-02F6B-1 已验 / R1-02F6B-2 媒体移除双重授权（待CI）
实测 aad691efc58507cbfe2f8cc846041549bda7d0f9，Foundation [49453856846](https://github.com/2111854296/value-ecommerce/actions/runs/49453856846) 9成功1条件跳过，backend-api-v2 152233790785 分类29、新增33、并发20项通过。本批媒体移除入口默认关闭，要求可信调用方按精确请求授权并保留独立审批凭证校验，重放同样重新授权。隔离测试补缺省、拒绝及重放拒绝；未接入生产身份策略、未开放权限，移除独立并发仍待补。待新CI；继续剩余路径、正式身份凭证和并发。R1-02未完成，不改B/C。


## 2026-12-15 R1-02F6B-2 已验 / R1-02F6B-3 独立媒体移除并发（待CI）
实测 ccac7a4fd4d1fe7a48358e661bb600061268804c，Foundation [49455150634](https://github.com/2111854296/value-ecommerce/actions/runs/49455150634) 9成功1条件跳过，backend-api-v2 152238185199 分类29、新增33、并发20、移除30项通过。本批将原成功移除测试扩展为两个独立PHP进程争用同一审批凭证和请求键，主连接持有actor锁，检查释放前无副作用、一次提交一次重放、相同凭证与指纹，保留原事务/文件/审计断言。仅隔离CI测试，生产权限未开放；新CI待验，继续正式授权及剩余路径检查。R1-02未完成，不改B/C。


## 2026-12-15 R1-02F6B-3 已验 / R1-02F6B-4 商品创建编辑强制会话（待CI）
实测 51672ba0afbe6665f65227905c138634be3ab728，Foundation [49457993248](https://github.com/2111854296/value-ecommerce/actions/runs/49457993248) 9成功1条件跳过，backend-api-v2 152247739924 分类29、新增33、并发20、移除34项通过。本批正式商品创建和综合编辑服务关闭缺省会话旁路，强制有效管理员会话与actor匹配，保留既有审批凭证及权限校验；隔离测试增加无会话、错会话、撤销后重放拒绝，并清理合成会话。待CI；未开放生产权限，剩余媒体/库存入口及正式策略继续复核，不改B/C。


## 2026-12-15 R1-02F6B-4-FIX1 会话测试最小权限修复（待CI）
受测 2576e288be1f87649421644f9fe2baf810431dbc，Foundation [49460363388](https://github.com/2111854296/value-ecommerce/actions/runs/49460363388) 8成功1失败1条件跳过，backend-api-v2 152255623143 原始日志确认 catalog_publication_operation.php:112 SQLSTATE 42000/1142，ci_app无auth_sessions DELETE权限。两份专项测试末尾改为撤销合成会话而非删除，不改变授权门禁、不增加数据库权限。待新CI验证；R1-02未完成，不改B/C或生产。


## 2026-12-15 R1-02F6B-4-FIX1 已验 / R1-02F6B-5 媒体管理员会话门禁（待CI）
实测 c6ad6c64525ee8cdc4b778be48289d949058a92e，Foundation [49460868355](https://github.com/2111854296/value-ecommerce/actions/runs/49460868355) 9成功1条件跳过，backend-api-v2 152257304657 综合编辑35、新建30、审核创建44、媒体移除34项通过。本批分类、新增和移除入口在原可信策略/审批检查外要求有效admin会话及actor一致，重放亦检查撤销；隔离测试补缺省、错会话、撤销重放，独立进程使用同一合成会话，结束撤销不删除。待新CI。生产权限未开放；库存低层写入门禁及正式策略仍待复核，不改B/C。


## 2026-12-15 R1-02F6B-5 已验 / R1-02F6B-6 库存底层写入门禁（待CI）
实测 c423dcdf69d68c49cb26687c033d011507c63543，Foundation [49463488555](https://github.com/2111854296/value-ecommerce/actions/runs/49463488555) 9成功1条件跳过，backend-api-v2 152266124816 分类32、新增33、并发20、移除37、库存维护18、调整26项通过。本批库存底层候选默认拒绝，要求有效商家会话及actor/租户匹配、显式可信策略；上层审计调整仅传递已核准的精确范围。隔离测试补无策略、无会话、错租户、拒绝策略、撤销及无副作用。未改变库存公式、订单预占、生产权限或B/C；待CI，仍需复核直接调用路径与独立库存并发及正式策略。


## R1-02F6B-6 已验 / R1-02F6B-7 独立库存并发（待CI）
实际受测 246e44bb5039ca1cf55b499aced76246f44873f0，Foundation [49464891978](https://github.com/2111854296/value-ecommerce/actions/runs/49464891978) 9成功1条件跳过；backend-api-v2 152270794691 库存维护24、调整26项通过。本批新增独立进程真实MySQL库存竞争测试，覆盖同键一次提交/一次重放、异键版本冲突、预占底线与租户隔离，保留审计记录并撤销合成会话，仅限一次性CI库。待新CI，正式授权与商品闭环验收未完成；不改B/C和生产权限。


## 2026-12-16 R1-02F6B-7 已验 / R1-03A 内部交易入口（待CI）
实测 33eee18741ad17d0f2da60eb4c8b2b9e33b047a7，Foundation [49694622840](https://github.com/2111854296/value-ecommerce/actions/runs/49694622840) 9成功1条件跳过，backend-api-v2 153076649223 库存并发14、维护24、调整26通过。按用户指示进入R1-03；R1-02正式生产授权及最终验收仍为待办。本批复用ConsumerCatalogRead::offer在订单事务内核验当前正式商品/商家/门店/SKU可售与库存，新增内部ConsumerOrderCheckout默认关闭，要求可信身份解析及显式策略，重放前核验买家归属；保持旧内部候选兼容（其调用方仍须鉴权，不得直接作为公开接口）。合成CI验证拒绝、精确价格、预占、下架取消及重放；不改生产、B/C、不执行支付。真实消费者会话适配、金额变动时预占前确认、订单快照扩展及正式授权待后续。新CI待验。


## 2026-12-16 R1-03A 已验 / R1-03B-1 预占价格及金额快照（待CI）
实际受测 3f120d0e52921c1b379297c26a75ad5c495785c2，Foundation [49710724930](https://github.com/2111854296/value-ecommerce/actions/runs/49710724930) 9成功1条件跳过，backend-api-v2 153130345381，旧订单草稿18、库存30、新交易入口21项通过。本批在严格V2预占事务中对比当前SKU价格与已保存行价格，以整数分重新核算行金额并检查订单头金额一致性，价格变动或快照不符拒绝并回滚预占，既有成功重放不重新计价。新增真实MySQL价变、金额不符回滚及已预占重放检查；保留旧内部候选兼容，未引入运费、优惠、币种、资金或权益规则，不开放生产或支付，不改B/C。待CI；后续补完整结算报价与真实消费者会话契约、快照字段及R1-03C/D。R1-02正式生产授权及最终验收仍待办。


## 2026-12-16 R1-03B-1 已验 / R1-03B-2 商品结算报价确认（待CI）
实际受测 962bab4286bb5e3002bbe4f91508092bf9788dd8，Foundation [49712007460](https://github.com/2111854296/value-ecommerce/actions/runs/49712007460) 9成功1条件跳过，backend-api-v2 153134562873，旧订单草稿18、库存30、交易入口27项通过。本批新增内部只读商品小计报价及报价指纹确认创建入口，绑定买家、商家、门店、SKU、数量、精确价格及名称规格快照；创建事务内重新报价，过期价格拒绝且不写订单；请求键绑定指纹，成功重放不重新计价。合成专项补授权、无副作用、旧报价冲突及重放。报价不是最终应付金额，不假设运费、券、积分、币种或支付规则；旧内部入口保留兼容，不开放生产HTTP，不改B/C。待新CI；下一批实际消费者认证契约、订单快照扩展及并发/取消闭环，R1-02正式生产授权仍待验。


## 2026-12-16 R1-03B-2 已验 / R1-03B-3a 订单快照读取（待CI）
实际受测 b47ce938dd12d1c740a1248ca82e5cf08872a0dc，Foundation [49714927701](https://github.com/2111854296/value-ecommerce/actions/runs/49714927701) 9成功1条件跳过，backend-api-v2 153144221851，草稿18、库存30、交易39项通过。本批新增默认关闭的内部订单快照读取服务，事务内核验可信身份与策略、买家及商家归属，读取已保存名称数量单价及商品小计，不依赖当前目录；整数金额一致性校验，拒绝越权和异常快照。新增真实MySQL专项。实际消费者会话适配及更多快照字段仍待后续，不开放HTTP/生产，不改B/C，不假设支付或权益公式。R1-02正式生产授权待验。


## 2026-12-16 R1-03B-3a 已验 / R1-03B-3b-1 资源级消费者授权契约（待CI）
实际受测 8d16c3a2deae96655d98507100f171409129eca6，Foundation [49719663545](https://github.com/2111854296/value-ecommerce/actions/runs/49719663545) 9成功1条件跳过，backend-api-v2 153159867454，草稿18、库存30、交易47项通过。本批内部策略授权上下文绑定具体订单、门店、商品数量、确认报价、请求幂等键和预占期限，授权发生在事务内及重放前，新增资源隔离和授权重放真实MySQL专项。现有A线管理认证文档仅平台/商家/服务商会话，不能假设消费者portal或复用后台会话；C线实际会话解析适配及完整规格/地址快照仍待契约核实，不改C或开放HTTP/生产，不执行支付。R1-02正式生产授权待验。


## 2026-12-16 R1-03B-3b-1 已验 / R1-03B-3b-2 消费者会话适配（待CI）
实际受测 ac6250823565d845bfa2810923cc7c4ee6a6737e，Foundation [49720804612](https://github.com/2111854296/value-ecommerce/actions/runs/49720804612) 9成功1条件跳过，backend-api-v2 153163622533，草稿18、库存30、交易55项通过。只读核对C线 dce99e48db5b6e369431b079e7d0b03bdd708c7d 的STATUS/NEXT_TASKS/APP_API_COVERAGE，明确CONSUMER_AUTH_ENABLED默认关闭、64位小写十六进制bearer、SHA256哈希、portal=consumer。新增ConsumerCheckoutSession内部解析适配，事务内锁定当前会话及有效用户、拒绝后台/过期/撤销/禁用/非本人会话，独立资源策略仍必需；合成MySQL测试含撤销后重放。未新增公开HTTP、未签发会话、未改C/B或生产，真实C集成及正式交易授权待验。下一批规格/地址快照与并发取消闭环；R1-02正式生产授权仍待。


## 2026-12-16 R1-03B-3b-2 已验 / R1-03B-3c-1 商品规格快照（待CI）
实际受测 a7e4ef85c6a955b332a659b09f7d6fed25bf290b，Foundation [49723071420](https://github.com/2111854296/value-ecommerce/actions/runs/49723071420) 9成功1条件跳过，backend-api-v2 153171022533，草稿18、库存30、交易68项通过。本批复用016已有order_items快照字段，在严格V2订单创建事务内保存商品名、SKU编码、规格组合、行商品金额及创建时间；读取历史快照不依赖当前目录，校验已存行金额；旧内部调用保留原写入兼容，旧行空快照不伪造。新增真实MySQL专项4项待验。未填充未知运费、优惠、币种、图片或权益字段，不修改生产/B/C。下一批收货地址快照、授权和隐私边界，随后并发及取消；R1-02正式生产授权仍待。


## 2026-12-16 R1-03B-3c-1 已验 / R1-03B-3c-2 收货地址快照（待CI）
实际受测 46a3d03cf1e8e26db99a9ff90621e559d6aa334f，Foundation [49731178165](https://github.com/2111854296/value-ecommerce/actions/runs/49731178165) 9成功1条件跳过，backend-api-v2 153197380696，草稿18、库存30、交易72项通过。本批复用016 user_addresses及order_delivery_snapshots，确认报价绑定本人未归档地址及快照，订单事务内重验并原子保存，幂等键绑定地址，历史地址不受修改归档影响；地址PII读取额外显式delivery_snapshot策略，普通订单读取不返回。新增合成真实MySQL断言，未引入配送资格、运费、应付金额或支付规则。旧无地址内部入口兼容，不开放HTTP/生产，不改B/C。正式隐私保留策略、真实C集成、生产授权仍待；下一批并发下单与取消闭环，R1-02正式授权待验。


## 2026-12-16 R1-03B-3c-2 已验 / R1-03C-1 未预占草稿取消（待CI）
实际受测 8ce683393e9d71193e3584ea62d7a807fe5af6f4，Foundation [49733549000](https://github.com/2111854296/value-ecommerce/actions/runs/49733549000) 9成功1条件跳过，backend-api-v2 153205101229，草稿18、库存30、交易83项通过。本批严格消费者内部入口允许未预占draft取消，事务内授权、检查无预占记录、只写订单状态及一次审计事件，不修改库存；成功重放保留原事件来源，取消后拒绝预占及异键再次取消，历史地址快照保留。旧无策略内部入口行为不变。新增11项合成MySQL断言待验；草稿取消为内部技术候选，不宣称正式业务授权或对外路由。下一批独立进程并发下单/预占/取消竞争及回滚；未改B/C或生产、不执行支付。R1-02正式生产授权、隐私保留政策、C真实集成仍待。


## 2026-12-16 R1-03C-1 已验 / R1-03C-2 独立进程交易并发（待CI）
实际受测 9ae3164339fc83f1b0d017fd215f6d170211cc22，Foundation [49734772459](https://github.com/2111854296/value-ecommerce/actions/runs/49734772459) 首轮仅browser-integration-v2 153209102312因Microsoft apt源403安装失败，重测成功（153212822252），最终9成功1条件跳过；backend-api-v2 153212823980 草稿18、库存30、交易94项通过。本批新增独立进程+真实MySQL消费者会话并发测试，商家锁屏障、同键创建、双买家争抢库存、同键取消、预占与取消竞争；核验订单/行/审计/预占数量与释放底线。仅隔离合成数据，令牌临时文件0600并清理，会话撤销。待CI，不修改生产/B/C，不执行支付。下一批完整交易策略、C交接及支付前置核验；R1-02正式授权、隐私保留政策仍待。


## 2026-12-16 R1-03C-2 已验 / R1-03D-1 权限契约隔离（待CI）
实际受测 `4777d3b165681b64dd1388c722ac63302bb48ff6`，Foundation [49737525759](https://github.com/2111854296/value-ecommerce/actions/runs/49737525759) 9成功1条件跳过；backend-api-v2 153218105515，交易94、独立交易并发18、库存并发14项通过。本批旧未确认报价创建使用独立 create_unconfirmed_internal 权限，确认报价创建保留 create 权限；隔离专项测试及并发fixture适配，验证确认权限不能调用未确认入口且无写入。新CI待验；此为内部契约，不开放生产HTTP、不执行支付、不改B/C。正式授权、C集成、隐私保留及支付渠道待验。下一步核验新CI，失败修复，成功继续R1-03D交易契约。


## 2026-12-16 R1-03D-1 已验 / R1-03D-2A 预占释放一致性（待CI）
实际受测 e99c27b2c559bc6643fbf181054d87a444cae259，Foundation [49754266792](https://github.com/2111854296/value-ecommerce/actions/runs/49754266792) 9成功1条件跳过，backend-api-v2 153273018646，订单草稿18、库存30、交易96、独立交易并发18、库存并发14项通过。本批严格交易取消释放前在同事务锁定并逐项核对订单行和全部预占记录的SKU及数量，异常拒绝且不释放其他订单库存；隔离真实MySQL专项新增篡改数量、无副作用、状态保留及恢复后正常取消检查，旧内部候选兼容。新CI待验；未改生产权限、B/C或支付规则。下一步核验CI，成功补其余一致性和交付契约，失败修复。正式授权、隐私策略、真实C集成和支付仍待。


## 2026-12-16 R1-03D-2A 已验 / R1-03D-2B 预占前明细一致性（待CI）
实际受测 5741f59e7a63f859e2ee0ab8292b07bd4b1fc36d，Foundation [49755450269](https://github.com/2111854296/value-ecommerce/actions/runs/49755450269) 9成功1条件跳过，backend-api-v2 153277012978，订单草稿18、库存30、交易99、独立交易并发18、库存并发14项通过。本批严格预占前拒绝草稿残留预占记录，校验已保存非空行金额与单价数量一致，保持旧内部V1查询兼容及事务回滚；新增行金额篡改拒绝和无副作用专项。新CI待验；残留记录专项及正式授权、C集成、隐私和支付仍待，不改B/C及生产。下一步查CI，失败修复，成功继续交易交付契约。


## 2026-12-16 R1-03D-2B 已验 / R1-03D-2C 残留预占专项（待CI）
实际受测 fbf6b2046c0e567714f35e39c1b462d2ab5e3729，Foundation [49756916027](https://github.com/2111854296/value-ecommerce/actions/runs/49756916027) 9成功1条件跳过，backend-api-v2 153281905159，订单草稿18、库存30、交易101、独立交易并发18、库存并发14项通过。本批新增独立合成草稿残留预占真实MySQL专项，检查reserve/cancel均拒绝、预占记录/库存/审计/订单状态不变；仅一次性CI库，无DELETE授权扩张，不新增生产逻辑或修复异常数据入口。新CI待验，成功继续R1-03D-3 C线交付契约，失败修复。正式交易授权、真实C集成、隐私及支付仍待，不改B/C及生产。


## 2026-12-16 R1-03D-2C 已验 / R1-03D-3A C线调用契约（待CI）
实际受测 61874a0cbf03b1f6b54b7ca5ca98ac5c85feca0f，[Run 49760860973 / Job 153295136717](https://github.com/2111854296/value-ecommerce/actions/runs/49760860973/job/153295136717)，9成功1条件跳过；订单草稿18、库存30、交易107、独立交易并发18、库存并发14项通过。新增 integrationPolicy 调用契约，显式服务端策略、只允许已列交易动作、禁止旧未确认创建入口；真实MySQL专项验证缺策略拒绝、旧入口拒绝、资源范围及幂等。详见 docs/development/C04_CHECKOUT_HANDOFF.md。新CI待验；不开放HTTP、不授权生产、不修改B/C。正式策略、C独立HTTP集成、隐私和真实支付仍待。


## 2026-12-16 R1-03D-3A 已验 / R1-04A 支付单候选核心（待CI）
实际受测 496a81c93ef62e435c2358ebdd0c9ee92cd9d482，[Run 49764937869 / Job 153308845108](https://github.com/2111854296/value-ecommerce/actions/runs/49764937869/job/153308845108)，9成功1条件跳过，交易113、独立交易并发18项通过。复用017 order_payment_intents，新增事务内认证及独立资源授权、锁定已预占订单、服务端明细金额核验、单订单单候选及同键重放；不发起支付、不写支付成功、不变更订单或库存。新增真实MySQL专项；新CI待验。渠道、币种由可信策略确认，测试CNY/wechat仅合成样本，不假定正式收款规则；正式支付前须处理取消/到期与支付互斥、确认渠道授权和实际应付金额。未改B/C及生产。下一步核验CI、推进渠道签名及状态联动。


## 2026-12-16 R1-04A-FIX1 支付专项语法修复（待CI）
受测 53c2bf28231c892fb9b0d0a063b7ad31e67e90a6，[Run 49768592379 / Job 153321256386](https://github.com/2111854296/value-ecommerce/actions/runs/49768592379/job/153321256386) 后端V2失败，PHP Parse error line 274 unexpected identifier checks，退出255；查询时7成功1失败1运行中。根因追加专项时遗留旧echo尾部，删除残缺语句，保留两个完整测试计数日志及全部支付断言，不修改业务代码或门禁。新修复提交触发独立CI，非重复旧任务；旧浏览器运行结果尚未最终确认。下一步核验新CI及真实支付专项日志，失败修复，成功继续R1-04支付渠道与互斥。未改B/C及生产。


## 2026-12-16 R1-04A 已验 / R1-04B1 支付与库存释放互斥（待CI）
实际受测 0b7531cceeed1ff1e8c4c5372f775a698ebd08e0，[Run 49769210803 / Job 153323358345](https://github.com/2111854296/value-ecommerce/actions/runs/49769210803/job/153323358345)，9成功1条件跳过，交易113、支付12、独立交易并发18项通过。本批在订单锁内核对可选017支付表，任何已存在支付单均阻止取消和到期释放（包含旧内部路径），保留V1兼容，新增7项真实MySQL断言。此为保守技术门禁，不代表正式支付关闭政策；后续必须实现受信渠道关闭/核验及安全释放，不能直接删除支付单或绕过门禁。新CI待验，不改B/C及生产，不发起真实支付。下一步核验CI，继续渠道签名、回调及关闭生命周期。


## 2026-12-16 R1-04B1 已验 / R1-04B2 未发送支付候选关闭（待CI）
实际受测 9533876cf8e5ac9b188c9a940fa0ad8e3d0d7cc1，[Run 49770373244 / Job 153327310054](https://github.com/2111854296/value-ecommerce/actions/runs/49770373244/job/153327310054)，9成功1条件跳过，交易113、支付19、独立交易并发18项通过。新增独立授权closeUnsent，仅允许无渠道引用、无核验及无观察事件的内部draft关闭；幂等保留支付记录，只有无渠道证据的internal_closed允许取消/到期释放；真实渠道未知状态保持阻断。新增真实MySQL专项10项，待CI。此为尚未接入渠道的内部技术状态，未来渠道发送前必须持久化发送状态并与关闭互斥，禁止将此方法当微信关单或用于已发送支付。未改B/C及生产。下一步核验CI，继续支付渠道请求签名、验签及观察事件。


## 2026-12-16 R1-04B2 已验 / R1-04B3 发送前持久化门禁（待CI）
实际受测 `d9ae295e9de634c4294420a4d0b331fe5656a600`，[Run 49771074521 / Job 153329705911](https://github.com/2111854296/value-ecommerce/actions/runs/49771074521/job/153329705911)，9成功1条件跳过；订单草稿18、库存30、支付19、未发送关闭10、独立交易并发18、库存并发14项通过。本批新增独立授权claimDispatch，事务锁定订单及支付单，复用017 state字段持久化dispatch_pending，拒绝重复领取、过期及已存在渠道证据的候选；既有关闭与库存释放门禁继续阻断待发送状态。新增真实MySQL专项，待CI；不执行外部请求，不标记已支付，不开放HTTP，不改B/C及生产。正式发送前仍需核验完整金额/库存快照、受信渠道请求及恢复契约，真实授权与渠道验签仍待。下一步核验CI，失败修复，成功补充发送前快照校验与并发专项。


## 2026-12-16 R1-04B3 已验 / R1-04B4A 发送前快照一致性（待CI）
实际受测 `7f99cdc83306530c0f9ab427b6ccad5bacaa9c31`，[Run 49776165166 / Job 153347208054](https://github.com/2111854296/value-ecommerce/actions/runs/49776165166/job/153347208054)，9成功1条件跳过；订单草稿18、库存30、交易113、支付19、关闭10、发送领取11、交易并发18项通过。本批复用创建阶段已验金额及预占校验，在发送领取同一事务重新锁定核对全部订单行、预占SKU/门店/数量/释放状态及精确金额，并拒绝多支付候选；新增合成金额/预占篡改拒绝、状态保持和恢复后领取专项。新CI待验；不执行渠道请求、不写支付成功、不改B/C及生产。下一步核验CI，失败修复，成功继续发送领取与关闭竞争专项及受信渠道契约。真实支付授权及签名、验签、异常恢复、正式规则仍待。


## 2026-12-16 R1-04B4A 已验 / R1-04B4B 支付发送与关闭并发（待CI）
实际受测 `078ca14c226d897259469a772a56b9d6cb997618`，[Run 49777488657 / Job 153351793181](https://github.com/2111854296/value-ecommerce/actions/runs/49777488657/job/153351793181)，9成功1条件跳过；交易113、支付19、关闭10、发送领取及快照16、交易并发18项通过。本批扩展独立PHP进程和真实MySQL商家锁屏障，使用合成确认报价订单及真实消费者会话竞争发送领取/未发送关闭，验证唯一胜方、持久状态、重复调用、取消与库存安全；仅测试文件变更，不扩大生产权限或执行渠道请求。新CI待验，未改B/C及生产；真实支付授权、签名、验签及恢复仍待。下一步核验CI，失败修复，成功继续双领取及渠道契约。


## 2026-12-16 R1-04B4B 已验 / R1-04B4C 双发送领取并发（待CI）
实际受测 `e49b24d46e2153d5a7c9a21129cbaa2ac1795748`，[Run 49778414625 / Job 153354971512](https://github.com/2111854296/value-ecommerce/actions/runs/49778414625/job/153354971512)，9成功1条件跳过；交易113、支付19、关闭10、发送领取及快照16、独立交易与支付并发32项通过。本批新增全新确认订单的两个独立PHP进程同时领取同一支付候选，核对唯一胜方、重复领取拒绝、单一持久支付单、无渠道成功证据、重试与取消互斥及库存不变；只修改隔离测试与研发文档。新CI待验，未改B/C或生产，无真实扣款。下一步核验CI，成功推进受信渠道请求契约、签名及验签；失败修复。真实支付授权、异常恢复及正式资金规则仍待。


## 2026-12-16 R1-04B4C 已验 / R1-04C1 内部渠道请求数据契约（待CI）
实际受测 `72133c7d9b3789dc517434462afe816efb3e459a`，[Run 49779478415 / Job 153362031958](https://github.com/2111854296/value-ecommerce/actions/runs/49779478415/job/153362031958)，第二次运行9成功1条件跳过；交易113、支付19、关闭10、发送领取16、交易及支付并发44项通过。首次浏览器依赖安装遭遇外部apt 403，重跑通过。本批在成功领取并提交事务后返回已锁定核验的商家、付款人、订单、支付单、金额、币种及渠道内部数据契约，新增3项真实MySQL断言；不新增HTTP接口，不执行渠道请求，不自动重发，不标记已支付。新CI待验；下一步签名、验签与异常恢复契约，真实渠道授权及正式资金规则仍待。不改B/C及生产。


## 2026-12-16 R1-04C1 已验 / R1-04C2 离线请求签名（待CI）
实际受测 `d12e3ab529d0f45f70f3d19421875004378e8b9f`，[Run 49789072381 / Job 153391653500](https://github.com/2111854296/value-ecommerce/actions/runs/49789072381/job/153391653500)，9成功1条件跳过；交易113、支付19、关闭10、领取19、并发44项通过。本批新增微信API v3离线RSA2048/SHA256签名原语，签名原始请求字节、路径及查询，校验头部字段及密钥类型；使用临时生成密钥独立验签、篡改及无效输入测试。参考 https://pay.wechatpay.cn/doc/v3/merchant/4012365336 。仅内部原语，不接入传输、真实凭据、HTTP接口、支付状态或生产。新CI待验；后续受信配置绑定、回调验签、异常恢复及真实授权仍待。不改B/C。


## 2026-12-16 R1-04C2 已验 / R1-04C3 离线回调验签（待CI）
实际受测 `8a970e4d59b7466e57a4df1b1b239545cee880b6`，[Run 49790483590 / Job 153396477420](https://github.com/2111854296/value-ecommerce/actions/runs/49790483590/job/153396477420)，9成功1条件跳过；交易113、支付19、关闭10、领取19、签名10、并发44项通过。本批新增离线回调验签原语：外部预置可信公钥映射、原始报文签名、序列号、时间戳及严格编码检查，最大300秒为内部保守技术门禁（正式接入时复核），12项临时密钥测试。参考 https://pay.wechatpay.cn/doc/v3/partner/4012085801 。验签不等于支付成功，不开放HTTP、不解密、不写资金或订单、不自动重发。后续可信配置、解密、业务身份金额匹配、事件去重及异常恢复、正式授权仍待。新CI待验，不改B/C及生产。


## 2026-12-16 R1-04C3 已验 / R1-04C4A 回调认证解密（待CI）
实际受测 `f179928a18e637d5dc8a79a1bf8cf6bbeae3554a`，[Run 49791320786 / Job 153399393395](https://github.com/2111854296/value-ecommerce/actions/runs/49791320786/job/153399393395)，9成功1条件跳过；交易113、支付19、关闭10、领取19、签名10、验签12、并发43项通过。并发43/44差异已核对源码：发送领取胜方时取消拒绝两项断言，关闭胜方时合并为一项，均核对库存。本批新增离线验签后AES-256-GCM认证解密、严格32字节密钥/12字节nonce/16字节tag及编码和JSON校验，保留原始报文SHA256；13项合成测试。不得将解密结果直接视为支付成功，不接入HTTP、不写订单资金、不保存密钥或真实报文。后续可信配置、业务身份金额匹配、事件去重、恢复及真实授权仍待，新CI待验。不改B/C及生产。


## 2026-12-16 R1-04C4A 已验 / R1-04C4B 回调身份金额匹配（待CI）
实际受测 `33475fac3a8fd266d414ce2577838d5f4f86c587`，[Run 49793796820 / Job 153407876948](https://github.com/2111854296/value-ecommerce/actions/runs/49793796820/job/153407876948)，9成功1条件跳过；交易113、支付19、关闭10、领取19、签名10、验签12、解密13、并发44项通过。本批新增离线直连商户候选匹配，仅接受显式可信预期appid/mchid/out_trade_no及待发送意向金额、币种、渠道、状态，认证解密后核对成功事件和渠道交易编号，整数分精确比较；16项合成断言。直连模式仅为技术候选，不认定正式收款主体或模式；服务商模式暂拒绝。预期绑定尚须来自持久化发送记录及授权配置；未接HTTP、未写支付成功、未执行资金或库存变动。下一步可信绑定持久化、事件去重及异常恢复；真实授权仍待。新CI待验，不改B/C及生产。


## 2026-12-17 R1-04C4B 已验 / R1-04C4C1 原子支付绑定承诺（待CI）
实际受测 `808b6e1dd283342e8510fc01acfdc6f1c3b06028`，[Run 49795840739](https://github.com/2111854296/value-ecommerce/actions/runs/49795840739)，第二次运行9成功1条件跳过；首次后端[Job 153414942635](https://github.com/2111854296/value-ecommerce/actions/runs/49795840739/job/153414942635)交易113、支付19、关闭10、领取19、签名10、验签12、解密13、匹配16、并发44项通过。首次浏览器依赖微软apt 403，重跑通过。本批新增可选可信服务端解析器，在领取事务内校验直连候选身份并使用017既有观察表唯一键保存版本化SHA256绑定承诺；无密钥、无报文、无渠道成功或外发；新增5项MySQL断言。承诺不是完整身份存储，后续须从授权配置/持久化身份记录重建并校验；无绑定的旧领取仍仅为内部不确定状态，不得发送。下一步可信身份恢复与回调事件原子去重，真实授权仍待。不改B/C或生产，新CI待验。


## 2026-12-17 R1-04C4C1 测试契约修正（待重测）
实际受测 `8a7938358e79470664278a42a4dd5a5398a30611`，[Run 49956968747 / Job 153982471840](https://github.com/2111854296/value-ecommerce/actions/runs/49956968747/job/153982471840)，8成功1失败1条件跳过。失败在 consumer_order_checkout.php:344：新增持久绑定观察记录触发既有 closeUnsent 证据优先门禁 PAYMENT_REQUIRES_RECONCILIATION，而旧断言仍期待 INVALID_STATE。修正专项断言为更严格的既有证据门禁，不修改业务安全逻辑、不跳过测试；保留取消、库存及单一持久承诺断言。新CI待验；通过后推进 R1-04C4C2 可信身份恢复与事件去重。真实授权仍待，不改B/C及生产。


## 2026-12-17 R1-04C4C1 已验 / R1-04C4C2 认证回调观察与去重（待CI）
实际受测 `707e919cb371d6a3f4e0566cb2e929f93cf3ff60`，[Run 49958419107 / Job 153987325776](https://github.com/2111854296/value-ecommerce/actions/runs/49958419107/job/153987325776)，9成功1条件跳过，交易113、支付19、关闭10、领取与绑定24、签名10、验签12、解密13、匹配16、并发44，共261项。本批新增内部 observeWechat：同序锁定订单及意向，可信服务端授权/重建绑定、校验持久承诺和金额、原始签名解密核对、通知及交易编号SHA256双承诺原子写入、同报文幂等、冲突拒绝；12项真实MySQL候选断言。仅意向范围去重，不代表全商户渠道交易唯一性，跨意向唯一约束及真实支付状态/库存结转仍待；不同加密报文保守转对账，不对外HTTP应答、不标支付成功、不动资金库存、不保存原报文。下一批支付状态与异常恢复，同时推进独立履约/售后业务；正式渠道授权仍待。新CI待验，不改B/C及生产。


## 2026-12-17 R1-04C4C2 已验 / R1-04C4D 恢复分类（待CI）
实际受测 `2e1d2ab57e763842bf63615d37edff67ec31ea08`，[Run 49964300174 / Job 154006834847](https://github.com/2111854296/value-ecommerce/actions/runs/49964300174/job/154006834847)，9成功1条件跳过，交易113、支付19、关闭10、领取绑定24、签名10、验签12、解密13、匹配16、认证回调12、并发43，共272项；并发分支差异沿用既有说明。本批新增授权内部恢复状态查询，按锁定意向及持久证据区分未发送、已关闭、需渠道查询、已核验待应用及人工对账；默认禁止重发，无超时推断支付失败，不改订单库存资金；6项MySQL专项待验。跨意向交易唯一性及正式支付状态结转仍待实现，正式收款模式及渠道授权仍待。优先推进独立履约售后，不改B/C及生产。


## 2026-12-17 R1-04C4D 已验 / R1-04E 内部支付应用与库存结转（待CI）
实际受测 `c0ece411d5a286379ca5e24adae9be472e8c5107`，[Run 49966128912 / Job 154012865223](https://github.com/2111854296/value-ecommerce/actions/runs/49966128912/job/154012865223)，9成功1条件跳过，交易113、支付19、关闭10、领取24、签名10、验签12、解密13、匹配16、回调12、恢复6、并发43，共278项。本批新增授权内部支付应用：核对三条持久证据及渠道交易承诺、强制同事务全局交易归属门禁契约、原子支付状态/订单paid/库存实际与预占同步扣减/状态事件、重复应用不重复扣减。新增真实MySQL专项；门禁仅合成fixture实现，正式持久全局唯一性尚未实现，禁止接入真实渠道或公开路由。正式收款授权、库存流水审计及已支付回调重放适配、履约售后仍待；不改B/C与生产，不发放权益或结算。下一批优先完整全局交易门禁与商家履约。


## 2026-12-17 R1-04E 已验 / R1-04F 全局渠道交易唯一性（待CI）
实际受测 `b4e9fb33dc1f5712365f59ae49df17d39ae17329`，[Run 49970414534 / Job 154027012212](https://github.com/2111854296/value-ecommerce/actions/runs/49970414534/job/154027012212)，9成功1条件跳过，交易113、支付19、关闭10、领取24、签名10、验签12、解密13、匹配16、回调12、恢复6、支付应用11、并发43，共289项。新增独立显式加法迁移 database/payment-gates/001_global_provider_reference.sql，渠道+交易号全局唯一索引，支付应用强制核查索引完整且同事务核验归属，缺索引默认拒绝；隔离专项测试执行迁移，验证不同意向拒绝与数据库重复键。未纳入正式升级链，生产迁移前须预检历史重复及备份；无真实支付授权、不改生产/B/C。下一批商家发货、物流及收货内部执行；真实支付HTTP及回调终态适配仍待。


## 2026-12-17 R1-04F-FIX CI迁移权限修复（待复测）
实际受测 `aeb13b2bb2d32e9b000f1cc2b29f2577da840929`，[Run 49971776920 / Job 154031535166](https://github.com/2111854296/value-ecommerce/actions/runs/49971776920/job/154031535166)，8成功1失败1条件跳过。真实日志显示 consumer_order_checkout.php:515 执行ALTER被ci_app拒绝（MySQL 1142）；此前交易113、支付19、关闭10、领取24、签名10、验签12、解密13、匹配16、观察12、恢复6通过，后续支付应用与全局唯一性未完成。本批将显式迁移移至V2隔离CI的auth_http.sh，在原有root迁移容器中执行，限定github-hosted及mysql:5.7.44，业务测试继续以原最小权限ci_app运行。移除PHP测试内DDL，保留所有业务断言及唯一索引，不扩大权限、不改生产迁移链或B/C。复测成功后继续商家履约；正式支付授权及上线仍待。


## 2026-12-17 R1-04F 已验 / R1-06A 商家内部发货（待CI）
实际受测 a0d3fe16d11f879118e03db42ebba44f1a68ef97，[Run 49986619862 / Job 154080103586](https://github.com/2111854296/value-ecommerce/actions/runs/49986619862/job/154080103586)，9成功1条件跳过；支付应用11、全局唯一4、交易113、并发44均通过。本批复用017发货、明细、物流事件表，新增内部整单快递发货服务：活跃商家owner、可信身份及资源授权、已核验支付、配送快照、订单锁、幂等冲突、事务写入发货明细及状态审计；不重复扣库存，不伪造快递核验。新增真实MySQL专项，待CI。仅内部整单候选，拆单、物流外部接口、确认收货、售后、正式授权及生产上线仍待；不改B/C或生产。


## 2026-12-17 R1-06A 已验 / R1-06B 确认收货与物流（待CI）
实际受测 f606b0e7bf540b7be92dd13eec57ee697a7ab9ce，[Run 49993493777 / Job 154102503824](https://github.com/2111854296/value-ecommerce/actions/runs/49993493777/job/154102503824)，9成功1条件跳过，商家发货14项、支付唯一性4项真实MySQL通过。本批新增内部买家确认收货及物流查询：可信身份、资源授权、订单归属、整单发货明细校验、事务与幂等、订单received及独立买家收货事件；不伪造承运商签收，不扣库存、不触发结算或权益。新增真实MySQL专项；待CI。内部状态received为候选，公开API、C线路状态映射、售后及资金权限仍待，不改B/C/生产。


## 2026-12-17 R1-06B 已验 / R1-06C 售后申请受理（待CI）
实际受测 7d4800e5044bbec76e2d02886bcb7c1607ae81e8，[Run 49995872612 / Job 154110258596](https://github.com/2111854296/value-ecommerce/actions/runs/49995872612/job/154110258596)，9成功1条件跳过，发货14、确认收货与物流13项通过。本批新增内部整单售后申请受理，复用017退款申请、明细及事件表，可信买家身份与精确资源授权、已核验支付、服务端金额明细核对、事务与幂等、重复申请拒绝。仅记录submitted申请，不代表退款资格、审批或退款成功；整单候选须由可信策略显式授权，部分退款、退货规则、审核与渠道执行仍待确认。无库存/资金/权益变更，不改B/C/生产；真实MySQL专项待CI。


## 2026-12-17 R1-06C 已验 / R1-06D 售后审核候选（待CI）
实际受测 b0d21d0faca4eacd2637c8e809b57c84bd75f83f，[Run 49997420959 / Job 154115297918](https://github.com/2111854296/value-ecommerce/actions/runs/49997420959/job/154115297918)，9成功1条件跳过，发货14、收货13、售后受理13项真实MySQL通过。本批新增内部商家owner售后审核候选，可信身份与资源授权、付款及金额明细一致性、批准/拒绝决策、事务及重复冲突防护、独立审核事件。批准仅记录内部意见，不授权或执行退款，不改变订单库存支付权益；正式审核权限、退货规则、资金执行及公开API仍待确认。新增真实MySQL专项待CI，不改B/C/生产。


## 2026-12-17 R1-06D 已验 / R1-06E 退款执行前置门禁（待CI）
实际受测 3039d6790debe93159fd8cc36e643df03a4a565a，[Run 49999141312 / Job 154120903551](https://github.com/2111854296/value-ecommerce/actions/runs/49999141312/job/154120903551)，9成功1条件跳过，发货14、收货13、售后受理13、审核13项通过。本批新增独立资金授权门禁、已核验微信支付归属/金额/币种、审核事件与退款明细校验、事务内单一退款领取及dispatch_pending持久事件；重复领取拒绝并要求对账，不允许重发。不调用渠道、不执行退款、不改变支付/库存/订单；可信策略必须显式授权资金操作，商家审核权限不能代替资金权限。渠道退款标识绑定、请求签名、回调/查询核验及正式授权仍待；真实MySQL专项待CI，不改B/C/生产。

## 2026-12-18 R1-06G 已验 / R1-06H 观察证据内部应用（待CI）
实际受测 006d7c650530be2c4346f74cff895f74c8823ff2，[Run 50205038248](https://github.com/2111854296/value-ecommerce/actions/runs/50205038248) 9成功1条件跳过；R1-06G 专项通过。R1-06H：已观察退款证据内部应用为 `verified_refunded`（无库存/订单/支付变更）；待本轮 CI。

## 2026-12-18 R1-06F-FIX（待CI）
前置 6730881 / Run 50082036129。补强退款 out_refund_no 全局唯一、支付渠道绑定核对、签名凭据门禁与操作员分离；保留 06G/06H。

## 2026-12-18 进度同步（A-FULFILL 已验 → A-ORDER 已验 → A-LEDGER 进行中）
- A-FULFILL-OPS-01：受测 `58551f8` / Run 50230372311，认可交付，不重复开发。
- A-ORDER-OPS-01：受测 `462e347` / Run 50232307277，订单/物流/售后运营闭环与 C 交接已交付。
- A-LEDGER-OPS-01（本批）：贡献值/代金券/未验证对账独立工作区与详情 API；不假定奖励比例、结算打款、权益执行；R1-06I 继续隔离。
- C 交接：`C_ORDER_FULFILLMENT_HANDOFF.md`、`C_LEDGER_SETTLEMENT_HANDOFF.md`（不改 C 分支）。
- 人工视觉验收仍待；Artifact 截图不等于视觉通过；未改 B/C/生产。
### A-LEDGER-OPS-01 CI 核验（2026-12-18）
实际受测 `2f1d75505de107101fff57436a787bb04648fb2b`，[Run 50233777722](https://github.com/2111854296/value-ecommerce/actions/runs/50233777722) 9成功1条件跳过；backend-api-v2 / browser-integration-v2 通过。Artifact 含贡献值/代金券/对账截图；**不等于人工视觉通过**。未部署生产；未改 B/C。奖励比例与结算打款继续隔离。

## 2026-12-18 A-MERCHANT-OPS-01（待 CI）
- 商家入驻正式审核（提交/通过/拒绝）+ 平台独立工作区；商品提审 decide HTTP（不发布）。
- 待确认规则清单：`docs/development/V1.1_PENDING_RULES_CHECKLIST.md`；C 交接 `C_MERCHANT_ONBOARDING_HANDOFF.md`。
- 不重做订单/售后/物流/账本；服务商分佣/会员权益/结算打款/R1-06I 继续隔离；不改 B/C/生产。
### A-MERCHANT-OPS-01 CI 核验（2026-12-18）
实际受测 `644f752c221d5bb5ce64b94152b7dd86115957e6`，[Run 50236881436](https://github.com/2111854296/value-ecommerce/actions/runs/50236881436) 9成功1条件跳过；Auth HTTP 597、Chromium 166、服务商 HTTP 174/Chromium 68。Artifact 截图不等于人工视觉通过；未改 B/C/生产。
### A-PROVIDER-OPS-01 CI 核验（2026-12-18）
实际受测 `8a3147ad7ac569f445b4293bdc3c2b1d6f9cd746`，[Run 50238198176](https://github.com/2111854296/value-ecommerce/actions/runs/50238198176) 9成功1条件跳过；Auth HTTP 611、Chromium 167。服务商启用/停用已交付；分佣/结算仍隔离。证据 `8073e7d` 已同步；用户确认阶段性交付。

## 2026-12-18 A-CATALOG-STATUS-01（待 CI）
正式商品审核/上架/下架 HTTP + 详情状态面板；保留 SALE_NOT_READY；上线前技术准备清单（不部署）。会员权益写入、库存调整 HTTP、角色权限写、未确认资金公式继续阻塞/候选。不改 B/C/生产。
### A-CATALOG-STATUS-01 CI 核验（2026-12-18）
实际受测 `99c35fc` / [Run 50245065552](https://github.com/2111854296/value-ecommerce/actions/runs/50245065552) 9成功1条件跳过；status HTTP 19、Chromium 167。Artifact ≠ 人工视觉通过；未改 B/C/生产。

## 2026-12-18 A-C-DEP-01..04（CI 通过）
发票 issue/cancel 互斥、正式工单 032、浏览记录、店铺收藏已交付。受测 `f99c0ef` / [Run 50259908059](https://github.com/2111854296/value-ecommerce/actions/runs/50259908059)；backend-api-v2 155015705802（发票9+并发5+C-dep23）。交接 `C_DEP_INVOICE_SUPPORT_BROWSE_STORE_HANDOFF.md`。不改 B/C/生产。

## 2026-12-18 A-C-DEP-05/06 + 审核（CI 通过）
视频播放、本地生活公开投影、任务证据/评价审核已交付。受测 `9045b7f` / [Run 50264053743](https://github.com/2111854296/value-ecommerce/actions/runs/50264053743)；backend-api-v2 155029536916（video/local/review 19）。交接 `C_DEP_VIDEO_LOCAL_LIFE_REVIEW_HANDOFF.md`。无 signed URL / 距离 / 奖励。不改 B/C/生产。A-C-DEP-07/08 仍门禁。
### A-line private video HTTP acceptance
Verified baseline: 9ae8a54
CI run: 50270948503
Backend API V2 job: 155052877175
Verified results:
- Private video storage: 25 checks passed.
- Stream response: 12 checks passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch adds generated MP4 HTTP acceptance, full and
partial byte comparison, invalid ranges, merchant isolation,
tamper rejection, logout revocation and publication-state checks.
New HTTP checks remain pending CI verification.
Production deployment and browser playback acceptance are pending.
No consumer branch changes, reward grants or real funds execution.
### A-line private video ingestion
Verified baseline: 1ed3b79
CI run: 50274781301
Backend API V2 job: 155065832777
Verified:
- Private storage: 25 checks passed.
- Stream response: 12 checks passed.
- Real video HTTP: 29 checks passed.
- Unpublished and republished HTTP checks passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch:
- Internal bounded streaming video writer.
- SHA256 verification and server-side MIME detection.
- Content-addressed private objects without overwrite.
- Temporary file cleanup and public-root rejection.
- Writer acceptance tests registered in CI.
Pending:
- Writer CI verification.
- Merchant upload authorization and ownership binding.
- Configured upload size and production storage policy.
- Management UI and actual browser playback acceptance.
No public upload route, automatic publication or reward execution.
### A-line merchant video draft asset binding
Verified baseline: 4d1c373
CI run: 50276046767
Backend API V2 job: 155070118571
Verified:
- Private video storage: 25 checks passed.
- Stream response: 12 checks passed.
- Real video HTTP: 29 checks passed.
- Private video writer: 21 checks passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch:
- Migration candidate 034 for private draft asset ownership.
- Merchant-owner authorization before and after file ingestion.
- Merchant and draft-version isolation.
- Content hash binding and idempotent asset registration.
- Rejection after review submission.
- Real MySQL acceptance tests registered in CI.
Pending:
- Migration and asset binding CI verification.
- HTTP session authorization and upload route.
- Confirmation of version content_hash semantics.
- Confirmed upload policy and role permissions.
- Safe orphan object reconciliation.
- Review, publication and management UI acceptance.
No public upload route, production migration, automatic
publication, consumer branch changes or reward execution.
### A-line authenticated merchant video upload HTTP
Verified baseline: 012be12
CI run: 50278365545
Backend API V2 job: 155078011908
Verified:
- Private storage: 25 checks passed.
- Stream response: 12 checks passed.
- Real playback HTTP: 29 checks passed.
- Private writer: 21 checks passed.
- Draft asset binding real MySQL: 21 checks passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch:
- POST /api/v1/merchant/video-assets/upload.
- Multipart video ingestion using PHP upload temporary files.
- Session-derived actor and merchant identity.
- Merchant-owner authorization and transaction rechecks.
- Explicit feature gate disabled by default.
- Real HTTP acceptance for upload, replay, scope,
  integrity, disabled state and logout.
Pending:
- New HTTP CI verification.
- Confirmed production upload policy and quotas.
- Request size limits and server-side rate controls.
- Review and publication integration.
- Browser UI acceptance and production deployment.
No production migration, public playback grant,
automatic publication or reward execution.
### A-line authenticated video review submission
Verified baseline: 9c8cbcb
CI run: 50279886990
Backend API V2 job: 155083193853
Verified:
- Private video storage: 25 checks passed.
- Stream response: 12 checks passed.
- Real playback HTTP: 29 checks passed.
- Private writer: 21 checks passed.
- Draft asset binding: 21 checks passed.
- Upload disabled HTTP: 4 checks passed.
- Real upload HTTP: 40 checks passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch:
- Authenticated merchant video review submission service.
- Merchant-owner and draft-version authorization.
- Required uploaded media and SHA256 integrity verification.
- Idempotent submission and duplicate review prevention.
- Real MySQL acceptance tests registered in CI.
Pending:
- Review submission CI verification.
- Authenticated review HTTP transport.
- Platform review decision and audit records.
- Publication and unpublication lifecycle.
- Production upload policy and storage configuration.
- Management UI and browser playback acceptance.
Submission does not approve, publish or grant playback.
No reward execution, production migration or B/C changes.
### A-line platform video review decision
Verified baseline: 37e2ec6
CI run: 50456147213
Backend API V2 job: 155685035477
Verified:
- Video review submission: 19 real MySQL checks passed.
- Cumulative video checks: 171 passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch:
- Migration candidate 035 for review decision audit.
- Platform administrator and trusted policy authorization.
- Approval and rejection with immutable decision records.
- Reviewer, reason and media SHA256 binding.
- Media integrity checks before approval.
- Transactional state changes and idempotent replay.
- Real MySQL decision acceptance tests.
Pending:
- New CI verification.
- Concurrent decision and audit failure injection tests.
- Authenticated review HTTP transport.
- Explicit publication and unpublication services.
- Confirmed production review policy and UI acceptance.
Approval does not publish or execute rewards.
No production migration or B/C branch changes.
### A-line video publication and unpublication lifecycle
Verified baseline: 553ac89
CI run: 50457630804
Backend API V2 job: 155689660866
Verified:
- Platform review decision: 30 real MySQL checks passed.
- Cumulative video checks: 201 passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch:
- Internal VideoPublication lifecycle service.
- Approved review and media SHA256 verification.
- Platform administrator and trusted policy authorization.
- Atomic playback asset binding and publication state.
- Unpublication and controlled republication.
- Migration candidate 036 for publication audit events.
- Idempotent lifecycle transitions.
- Real MySQL publication and playback resolution tests.
Pending:
- New publication CI verification.
- Trusted media duration inspection.
- Concurrent lifecycle and audit failure injection tests.
- Authenticated review and publication HTTP endpoints.
- Actual HTTP playback after publication.
- Confirmed production publication policy.
- Management UI and browser visual acceptance.
Unpublication blocks new playback resolution.
Existing active streams are not forcibly terminated.
No reward execution, production migration or B/C changes.
### A-line trusted video media inspection
Verified baseline: 41cb914
CI run: 50461908394
Backend API V2 job: 155703187717
Verified:
- MySQL 5.7 reserved SQL alias repaired.
- Publication lifecycle: 37 real MySQL checks passed.
- Cumulative video checks: 238 passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch:
- Server-side FFprobe media metadata inspection.
- Verified private file SHA256 and size.
- Container, video stream, codec and resolution checks.
- Server-measured duration verification before publication.
- Bounded process output and inspection timeout.
- Restricted input protocol and shell-free invocation.
- Real FFprobe tests and publication regression tests.
- Duration mismatch rejection without asset creation.
Pending:
- New CI verification.
- Seek-dependent container compatibility.
- Full decode and production process resource isolation.
- Authenticated review and publication HTTP transport.
- Production authorization and upload policy.
- Management UI and visual acceptance.
Metadata inspection is not full decode verification.
No production migration, reward execution or B/C changes.
### A-line authenticated video lifecycle HTTP
Verified baseline: 19463a1
CI run: 50485322080
Backend API V2 job: 155775988664
Verified:
- Trusted media inspection: 16 checks passed.
- Publication lifecycle: 40 real MySQL checks passed.
- Cumulative video checks: 257 passed.
- Foundation CI: 9 successful jobs, 1 conditional skip.
Current batch:
- POST /api/v1/merchant/video-reviews/submit.
- POST /api/v1/admin/video-reviews/decide.
- POST /api/v1/admin/video-publication/publish.
- POST /api/v1/admin/video-publication/unpublish.
- Session-derived identity and role authorization.
- Independent feature gates disabled by default.
- Server-measured publication duration.
- Admin decision and publication policy restricted to CI.
- Real HTTP upload-to-publication lifecycle tests.
- Full and partial playback byte verification.
- Unpublication, republication and revoked session checks.
Pending:
- New lifecycle HTTP CI verification.
- Disabled feature gate regression coverage.
- Production review and publication authorization.
- Rejected review HTTP lifecycle acceptance.
- Emergency unpublication and concurrency coverage.
- Merchant and platform management UI.
- Browser playback and visual acceptance.
- Production migration and deployment.
No reward execution, production authorization,
production migration or B/C changes.
### A-line emergency video unpublication resilience
Baseline: 471bddb
Previous CI: 50490110762
Previous video lifecycle HTTP: 78 checks passed.
Current changes:
- Emergency unpublication no longer depends on draft object availability.
- Existing playback asset and review linkage are used for withdrawal.
- Unpublication bypasses FFprobe and draft media inspection.
- HTTP regression covers temporarily unavailable private media.
- Republish is tested after private media recovery.
- Client-supplied actor and duration fields are rejected.
Pending:
- New CI verification.
- Concurrent emergency withdrawal tests.
- Rejected-review HTTP lifecycle coverage.
- Production authorization and operations policy.
- Browser visual acceptance and deployment.
No production migration, reward execution or B/C changes.
