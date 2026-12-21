# 商家工作台 — STATUS

## 2026-12-14 当前交付优先级（文档调整，不代表功能验收）
以 [V1.1交付路线](../RELEASE_ROADMAP_V1.1.md) 为准。优先入驻审核协作、商品发布、库存、接单发货、售后及结算对账；复用已验候选，补正式权限与执行。 以下历史记录保留，旧排期不再支配当前顺序。

更新：2026-12-04（UTC）。

- 已完成：建立独立源码与测试目录、静态入口骨架及研发档案。
- 未完成：正式 UI、依赖版本确认及框架初始化、业务实现、接口联调、认证授权和端到端测试。
- 本骨架未执行 CI、未部署，未宣称功能通过。最近已验证的现有测试首页 Commit 为 30106dfb64c681d934c3f86591eea5a59c4ea5b0，CI Run 47356530532，Job 145122432433；该测试不覆盖本目录。
- 当前 HEAD 实时查询；本次目录提交不作为功能测试证据。
- 源码：../../../apps/merchant-workbench/；下一步见 [NEXT_TASKS](NEXT_TASKS.md)。

## 2026-12-04 技术栈确认
React + Ant Design 管理界面，前后端分离，通过统一 API 对接 ThinkPHP 8.1.x；数据库由服务端使用 MySQL 5.7。详见 [TECH_STACK](../TECH_STACK.md)。仅完成技术选型记录，正式工程未初始化、未运行新 CI。

## 正式启动批次
已提交 React + Ant Design 独立工程、菜单、仪表盘演示 UI；业务页面为占位，未连接真实 API，未实现认证授权。
Foundation CI 首轮已通过，见下列证据。不得当作已验收业务。

## 首轮 CI 结果
已验证研发 Commit `f4a22af1b8203a90a2dd0ec36e1a0c47e68b8fa7`，[Foundation CI Run 47362247985](https://github.com/2111854296/value-ecommerce/actions/runs/47362247985)，2026-12-04 15:13 UTC，completed/success（3/3 Job）。
Job `145142614964`：14 个一级菜单、1 项结构测试通过，Vite 构建成功（JS 906.24 kB，gzip 285.84 kB）。尚未完成依赖 lockfile、真实浏览器视觉/交互、角色权限及 API 联调；有分包和 actions Node 20 弃用警告。未部署。

## 第二批回归测试
已验证研发 Commit `101736f62e133df37f6d4dd7949129cd8ea520c4`，[Foundation CI Run 47363873000](https://github.com/2111854296/value-ecommerce/actions/runs/47363873000)，2026-12-04 15:21 UTC，completed/success（4/4 Job）。
Job 145148299550：菜单结构测试与构建通过。尚未浏览器视觉验收、登录、真实数据或权限联调；未部署。

## 第三批回归
已验证研发 Commit `7d799a2f7522ce635787a91c6a75c17bebac547a`，[Foundation CI Run 47364919613](https://github.com/2111854296/value-ecommerce/actions/runs/47364919613)，2026-12-04 15:27 UTC，completed/success（4/4 Job）。
Job 145151988397 前端菜单结构与构建通过；后端认证与只读API基础通过29项HTTP检查，但本端仍未接入真实API，未完成浏览器测试或部署。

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

## 第二十二批最终验收 CI-22
已验证 Commit `49e477d8038a07665bc81c72e1ef0b12c1b8fef9`，[Run 47447380495](https://github.com/2111854296/value-ecommerce/actions/runs/47447380495) completed/success，5/5 Job。database-migration 145440180505：47表87外键；backend-api 145440180418：305项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险审核、33项供应链真实MySQL专项；browser-integration 145440180459：71项真实Chromium；admin-build 145440180117、merchant-build 145440180532 成功。2026-12-04T23:31:59.6080591Z Supply drafts real MySQL: 33 checks passed (authorization, scope, replay, concurrency, audit, rollback, no execution)。DB-15B内部服务通过。

## 第二十三批 DB-15C 供应链两端只读联调（待CI）
平台与商家各4个GET分页接口：supply-suppliers、supply-mappings、supply-sync-drafts、supply-audit-events，统一/api/v1/{admin|merchant}/前缀。保留原17/14一级菜单及供应链订单占位；两端商品管理新增4个真实只读子入口。管理员跨商家查询，merchant-owner限定会话商家，店员默认拒绝；不返回内部操作键、请求指纹、操作人身份或凭据，外部SKU键仅授权范围内显示。商品及供应商状态为当前目录数据；同步草稿不是成功同步，不做采购、交易、支付、网络请求或生产部署。真实合成夹具、HTTP权限/分页/隔离、Chromium双商家与店员检查、既有事务专项回归；无新增表，目标仍47表87外键。独立OpenAPI草案仅JSON语法检查，完整契约验证待完善。CI成功后记录实际结果，再依原计划核对后续核心业务任务；APP最后。

## 第二十三批最终验收 CI-23
已验证代码 Commit `c8b6d337a3d5e4459ae4da98efce352b4476b0bb`，[Run 47448448486](https://github.com/2111854296/value-ecommerce/actions/runs/47448448486) completed/success，5/5 Job。backend-api 145443805641：365项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险审核、33项供应链专项通过；browser-integration 145443805588：83项真实Chromium；database-migration 145443805472：47表87外键；admin-build 145443805147、merchant-build 145443805422 成功。2026-12-04T23:40:43.4130892Z Real Chromium login/list/logout/tenant checks passed: 83。DB-15C两端只读管理验收通过。

## 第二十四批最终验收 CI-24
重测代码 Commit `fdd8e108c8e81953f822f695c266add6de078b23`，[Run 47451443812](https://github.com/2111854296/value-ecommerce/actions/runs/47451443812) completed/success，5/5 Job。database-migration 145453957706：48表89外键、负向约束、回滚与原数据不变；backend-api 145453957791：365项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险、33项供应链、27项对账专项真实MySQL通过；browser-integration 145453957729：83项真实Chromium；admin-build 145453957455、merchant-build 145453957812 成功。2026-12-05T00:03:29.1504771Z Reconciliation drafts real MySQL: 27 checks passed (authorization, tenant scope, decimal exactness, replay, concurrency, no payment or settlement)。原测试计数读取错误已修复验证，DB-18A（暂定编号）内部对账草稿验收通过。

## 第二十五批 DB-18B（暂定）对账草稿两端只读联调（待CI）
新增 GET /api/v1/admin/reconciliation-drafts 与 /api/v1/merchant/reconciliation-drafts，统一服务端分页、权限、租户范围；两端财务原对账子入口改为“未验证对账草稿”，一级菜单17/14不变。仅平台管理员或本商家owner查询，店员默认拒绝；返回记录/商家/订单公开编号、订单金额快照与未验证报告金额（精确十进制字符串）、草稿状态及时间，不返回内部操作人、证据哈希、请求键。金额相同不代表已到账，未核验币种或渠道，不执行差额确认、付款、退款、结算、奖励、提现或外部请求；结算记录仍占位。合成夹具测试金额相同、零报告及不一致记录、HTTP分页与双商家隔离、店员拒绝、Chromium实际菜单联调；无新增数据库表，预计仍48表89外键。独立OpenAPI草案仅JSON语法检查，完整契约验证待完善。CI成功后按原45天计划核对剩余后端及后台基础任务，继续服务商工作台前置准备，APP最后。

## 第二十五批最终验收 CI-25
已验证 Commit `e1f47c3f44d59d1f83320bc1756f0461d4ed251a`，[Run 47452524605](https://github.com/2111854296/value-ecommerce/actions/runs/47452524605) completed/success，5/5 Job。backend-api 145457670744：387项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险、33项供应链、27项对账专项通过；browser-integration 145457670789：86项真实Chromium；database-migration 145457670697：48表89外键；admin-build 145457670452、merchant-build 145457670751 成功。2026-12-05T00:12:53.2796062Z Real Chromium login/list/logout/tenant checks passed: 86。DB-18B对账草稿两端只读联调通过。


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


## 2026-12-18 A-FULFILL-OPS-01 ������������������CI)
�̼ҡ��������� / ����������������ʵ merchant/shipments �б�/������ǼǷ�����������̼Ҹ��룻��Ա��Ȩ�ޡ��˹��Ӿ��� Artifact������ B/C/������


## 2026-12-18 A-ORDER-OPS-01 商家订单/发货闭环（待 CI）
订单详情含物流；已支付可「去发货」预填登记表；订单/售后/发货状态筛选；审核与发货操作反馈保留。不改 B/C/生产。
### A-ORDER-OPS-01 CI 核验（2026-12-18）
实际受测 `462e3475ed2448a97bfce4fe9815e80c562c4fb3`，[Run 50232307277](https://github.com/2111854296/value-ecommerce/actions/runs/50232307277) 9成功1条件跳过；backend-api-v2 / browser-integration-v2 通过。Artifact 含订单/售后/发货截图；**不等于人工视觉通过**。未部署生产；未改 B/C。
## 2026-12-18 A-LEDGER-OPS-01 权益账本/对账运营（待 CI）
贡献值/代金券账户与对账草稿：详情 API、独立路由工作区、主体/状态筛选；恒否定资金可执行与结算就绪。未开放奖励公式与结算打款。C 交接见 C_LEDGER_SETTLEMENT_HANDOFF.md。
### A-LEDGER-OPS-01 CI 核验（2026-12-18）
实际受测 `2f1d75505de107101fff57436a787bb04648fb2b`，[Run 50233777722](https://github.com/2111854296/value-ecommerce/actions/runs/50233777722) 9成功1条件跳过；backend-api-v2 / browser-integration-v2 通过。Artifact 含贡献值/代金券/对账截图；**不等于人工视觉通过**。未部署生产；未改 B/C。奖励比例与结算打款继续隔离。

## 2026-12-21 商家视频管理工作区（未提交，待 CI）
`video-3` 历史版本改为独立路由 `#/videos`：生命周期列表/详情、MP4 私有草稿上传、提交审核。不自动发布、不执行奖励。售后详情展示申请类型。本地 `node --test tests` 7/7、Vite build 通过。人工视觉与真实登录联调待验。