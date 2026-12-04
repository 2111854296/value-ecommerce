# 商家工作台 — NEXT_TASKS

- [x] MW-000：建立独立源码、测试目录和研发档案（骨架，不代表功能完成）。
- [ ] MW-001：核对商家角色、经营页面及权限；确认工作台入口和 React + Ant Design 依赖版本；建立独立工程、接口契约和角色隔离测试。
- [ ] MW-002：依已批准功能矩阵开发商家端页面、交互及接口联调。
- [ ] MW-003：测试角色权限、错误状态、适配与端到端流程；真实测试后才勾选完成。
- [ ] MW-004：经批准后构建、发布与验收。

每次研发完成后更新本文件、STATUS.md 及 MASTER_PLAN.md；记录真实 Commit、CI Run/Job、测试证据、阻塞与下一步。未获授权的接口或保密需求不写入公开仓库。

## 2026-12-04 技术栈确认
React + Ant Design 管理界面，前后端分离，通过统一 API 对接 ThinkPHP 8.1.x；数据库由服务端使用 MySQL 5.7。详见 [TECH_STACK](../TECH_STACK.md)。下一阶段：按 React + Ant Design 初始化前核实并锁定兼容依赖版本，初始化独立商家工作台，统一 API 客户端及角色权限测试。

## 当前优先任务
- [ ] MW-001A：首批原型 CI 构建、菜单测试，锁定依赖并补浏览器交互测试。
- [ ] 实际 UI 对照验收及 API/权限实现。

## 已验收的首批子任务与下一步
已验证研发 Commit `f4a22af1b8203a90a2dd0ec36e1a0c47e68b8fa7`，[Foundation CI Run 47362247985](https://github.com/2111854296/value-ecommerce/actions/runs/47362247985)，2026-12-04 15:13 UTC，completed/success（3/3 Job）。
- [x] MW-001A-build：首版菜单结构与编译测试。
- [ ] 固化 package-lock.json，改 npm ci，补浏览器测试、分包、API 客户端与真实鉴权，按已确认 UI 做视觉验收。

## 最新回归与接续
已验证研发 Commit `101736f62e133df37f6d4dd7949129cd8ea520c4`，[Foundation CI Run 47363873000](https://github.com/2111854296/value-ecommerce/actions/runs/47363873000)，2026-12-04 15:21 UTC，completed/success（4/4 Job）。
Job 145148299550 成功；继续 lockfile、浏览器验收、分包及实际认证/只读 API 对接（等待后端真实授权接口）。

## 第三批之后的接续任务
已验证研发 Commit `7d799a2f7522ce635787a91c6a75c17bebac547a`，[Foundation CI Run 47364919613](https://github.com/2111854296/value-ecommerce/actions/runs/47364919613)，2026-12-04 15:27 UTC，completed/success（4/4 Job）。
- [ ] MW-002A：真实登录、退出、服务端权限拒绝处理及门店/商品只读列表；同源API客户端、令牌不持久化、演示指标明确标注；浏览器端到端测试与依赖锁定。

## 第四批 AD/MW-002A（待 CI）
两个 React 管理端新增真实登录、退出、同源 API 客户端及内存会话；平台用户/商家列表与商家门店/商品列表接入已验证 API。列表只读，最多100条；其他菜单仍占位，仪表盘仍明确演示。新增 Chromium 与真实 ThinkPHP/MySQL 集成测试，覆盖双商家隔离、登录退出和刷新后内存令牌清除。新增 browser-integration Job。Vite proxy 仅开发/CI 使用，不修改生产 Nginx；依赖锁定和细粒度 RBAC 待后续。未通过 CI 前不得标完成。

## 第四批修复后 CI 状态
研发 Commit `fdf3bcc941baf950a498cb6f277ff339c866ee93`，[Run 47366336306](https://github.com/2111854296/value-ecommerce/actions/runs/47366336306)：in_progress/pending。
- admin-build Job 145157015688: completed/success
- merchant-build Job 145157016141: completed/success
- database-migration Job 145157016220: completed/success
- browser-integration Job 145157016382: in_progress/pending
- backend-api Job 145157016491: completed/success
两端构建与菜单测试通过；数据库20表/30外键回归、后端29项HTTP认证回归通过。浏览器 Job 尚未完成，不能标记端到端验收通过。
第一次浏览器失败 Run 47366017164 已通过固定 Ubuntu 24.04 发起重测。接续窗口必须先查询 Run 47366336306 最终状态及浏览器日志，失败修复重测，成功才进入下一阶段；勿重复触发运行中的 CI。 仪表盘仍为演示，其余菜单功能尚未实现。未部署、未连接生产数据库，消费者APP最后开发。

## CI-04 第二次修复后检查
被测 Commit `7edd8b52fba24d92675096167dc00e9b684d5c60`，[Foundation CI 47368689431](https://github.com/2111854296/value-ecommerce/actions/runs/47368689431)：in_progress/pending。
- database-migration Job 145165388870: completed/success
- browser-integration Job 145165389348: in_progress/pending
- backend-api Job 145165389368: completed/success
- merchant-build Job 145165389547: completed/success
- admin-build Job 145165389578: completed/success
已检查构建与菜单测试、20表30外键和29项认证HTTP回归日志，均通过。浏览器仍待最终验收。 上轮 Run 47366336306 的浏览器失败在登录按钮定位，修复显式 aria-label、关闭中文自动插空格，增加真实HTTP 200断言。先检查本Run真实浏览器结果，失败继续修复重测，成功才进入下一批。禁止重复提交正在运行的任务。 未部署；仪表盘仍为演示，完整业务与权限尚未完成，APP最后研发。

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

- [x] 第四批真实登录及四个只读列表浏览器联调子任务（CI-04 12项）。
- [x] 第五批初始权限矩阵及订单只读查询：CI-05 验收通过。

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

- [ ] DB-06B3b1：订单详情、状态日志、库存只读API及页面联调。
- [ ] DB-06B3b2：确认买家授权、库存过期与完整状态规则，再开放写入；完整分页、依赖锁定及安全验收仍待开发。
