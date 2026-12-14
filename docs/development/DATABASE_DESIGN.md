# 数据库设计 V0.1（草案）

## 2026-12-14 当前交付基准
按 [V1.1交付路线](RELEASE_ROADMAP_V1.1.md) 优先核对正式商品/库存、订单、支付退款幂等、商家结算、独立权益账本与迁移兼容。先复用已验结构，缺口再迁移；不推定业务公式，不执行生产DDL。

目标：MySQL 5.7，InnoDB，utf8mb4，UTC 时间，版本化迁移。初始 SQL： [001_identity_tenant.sql](../../services/backend/database/migrations/001_identity_tenant.sql)。尚不是生产结构。

## ER 与数据字典（首批）
```mermaid
erDiagram
  users ||--o{ user_roles : has
  roles ||--o{ user_roles : grants
  merchants ||--o{ stores : owns
  merchants ||--o{ merchant_members : scopes
  users ||--o{ merchant_members : joins
  roles ||--o{ merchant_members : grants
```

| 表 | 主要字段及约束 |
|---|---|
| users | id, public_id 唯一, status, created_at；无真实个人数据 |
| roles | id, code 唯一；平台与租户角色区分 |
| user_roles | user_id, role_id 联合主键；仅平台范围授权，由后端校验 |
| merchants | id, public_id 唯一, name, status |
| stores | id, merchant_id FK, name, status, merchant_id/id 复合唯一键 |
| merchant_members | merchant_id/user_id/role_id 复合主键；限定商家数据范围 |

后续按任务 DB-04–18 分模块设计商品、订单、支付、贡献值、券、内容、供应链、审计、区域团队及结算。先确认规则和权限，再冻结表结构。精确数量/金额用 DECIMAL 或明确定义整数单位；重要变更事务、唯一业务键幂等、不可任意修改审计流水；不使用 MySQL 8 专属语法。无生产数据库连接或迁移授权，本次只测试隔离数据库。

## 验收
在真实 MySQL 5.7 测试容器创建空库、执行迁移，验证表数量、外键、唯一性、非法关联拒绝。后续增加迁移回滚、并发、事务、安全与备份恢复测试。任何历史静态首页测试不得算作数据库通过。

## 首批迁移证据
已验证研发 Commit `f4a22af1b8203a90a2dd0ec36e1a0c47e68b8fa7`，[Foundation CI Run 47362247985](https://github.com/2111854296/value-ecommerce/actions/runs/47362247985)，2026-12-04 15:13 UTC，completed/success（3/3 Job）。
Job 145142614323：真实 MySQL 5.7.44、六表及六外键、合法数据插入、无效外键/唯一键负向测试通过。后续完整设计、迁移回滚、并发、权限测试仍待开展；未连接生产库。

## V0.2 — 区域、团队及商品库存草案
新增 002_catalog_grid.sql：regions（三级区域父子关系）、service_providers、provider_regions、teams、team_members、product_categories、products、product_skus、inventory。共新增 9 表，累计 15 表。团队与商品、SKU、库存采用复合归属外键，防止错误跨主体关联。价格 DECIMAL(14,2)，库存非负整数；层级、环路、人员关系及授权须另由服务端检查。测试计划：合法关联、六种跨范围关联拒绝、库存事务回滚；修复 CI 样本 ID 后真实 MySQL 5.7.44 验证通过，不代表 API 授权测试。未实现业务计算或接入真实数据。

## V0.2 测试结果
已验证研发 Commit `101736f62e133df37f6d4dd7949129cd8ea520c4`，[Foundation CI Run 47363873000](https://github.com/2111854296/value-ecommerce/actions/runs/47363873000)，2026-12-04 15:21 UTC，completed/success（4/4 Job）。
Job 145148300217：15 表、21 外键、六种跨范围关联拒绝、库存事务回滚和基线约束通过。后续订单设计及完整业务表继续；没有生产连接，区域/团队层级和权限服务仍需实现。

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

## 第二十批最终验收 CI-20
已验证代码 Commit `5c11b42e14501b5ead5b3a8a72f0b942214a2ae0`，[Run 47409611550](https://github.com/2111854296/value-ecommerce/actions/runs/47409611550) completed/success，5/5 Job。backend-api 145309283730：305项HTTP、18项订单草稿、30项库存、26项贡献值账务、30项代金券计划、30项职级审核草稿、32项任务广告草稿、30项视频草稿、26项风险审核真实检查通过；browser-integration 145309283967：71项真实Chromium通过；database-migration 145309283516：43表78外键；admin-build 145309283004、merchant-build 145309283489 成功。2026-12-04T19:36:21.7136876Z Real Chromium login/list/logout/tenant checks passed: 71。平台风险案件及操作审计只读管理验收通过。历史 pending 记录为当时观察，不代表最终状态。

## 第二十一批 DB-15A 供应链数据库基础（待 CI）
新增013迁移：supply_suppliers、supply_sku_mappings、supply_sync_drafts，目标46表85外键。供应商按商家归属，外部SKU键按商家与供应商区分，内部SKU使用租户复合外键；同步草稿仅保存请求键、输入指纹和操作人，不保存第三方凭据、真实响应或客户数据，不表示实际同步成功。CI 专项检查跨商家引用、未知操作人、唯一业务键、同一外部键跨供应商隔离、事务回滚及现有库存/订单不变。ASCII区分大小写键及草稿状态为暂定技术设计；唯一约束不是完整幂等服务，调用方认证、授权、有效状态、重放冲突校验、追加审计、真实同步适配器仍待 DB-15B。无HTTP写入、采购、支付、库存变动、网络请求、定时任务及生产迁移。CI 未验前不得标完成。
接续：以开发分支最新非文档提交查询 push Foundation CI，确认 Run ID、5个 Job及实际日志；失败修复重测，成功后记录证据并继续 DB-15B 服务层。APP最后。

## 第二十一批最终验收 CI-21
已验证 Commit `4d57f95a0a3cfbe6a742ce17409fdf053502c75b`，[Run 47446469279](https://github.com/2111854296/value-ecommerce/actions/runs/47446469279) completed/success，5/5 Job。database-migration 145437089698：46表85外键、10类拒绝、作用域、回滚和订单商品库存不变；backend-api 145437089628：305项HTTP、18项订单、30项库存、26项贡献值、30项券计划、30项职级、32项任务广告、30项视频、26项风险审核回归通过；browser-integration 145437089438：71项真实Chromium通过；admin-build 145437089740、merchant-build 145437089913 成功。2026-12-04T23:26:22.7383200Z Real Chromium login/list/logout/tenant checks passed: 71。DB-15A验收通过。

## 第二十二批 DB-15B 内部供应链服务（待CI）
新增014迁移 supply_audit_events（目标47表87外键）、SupplyDraftService：仅当前启用商家的启用 merchant-owner（可信调用方先认证）创建供应商草稿、不可变SKU映射、同步请求草稿和停用供应商。锁定商家及权限后事务内写入，作用域、有效状态、指纹冲突、并发重放、追加审计与失败回滚专项测试。ASCII键字符集和长度、仅owner、停用后不再写入、不可变映射均为暂定最小权限及技术规则，不是正式采购授权；同步输入哈希仅标识调用方草稿，不验证外部数据。审计仅服务追加，非防篡改存储；未开放HTTP写入、真实同步/采购/支付、库存变更、自动调度或生产部署。CI须核验后才标完成。下一步：通过后推进供应链只读API、平台及商家联调，APP最后。

## 第二十三批最终验收 CI-23
已验证代码 Commit `c8b6d337a3d5e4459ae4da98efce352b4476b0bb`，[Run 47448448486](https://github.com/2111854296/value-ecommerce/actions/runs/47448448486) completed/success，5/5 Job。backend-api 145443805641：365项HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险审核、33项供应链专项通过；browser-integration 145443805588：83项真实Chromium；database-migration 145443805472：47表87外键；admin-build 145443805147、merchant-build 145443805422 成功。2026-12-04T23:40:43.4130892Z Real Chromium login/list/logout/tenant checks passed: 83。DB-15C两端只读管理验收通过。

## 第二十四批 结算与对账基础（暂定 DB-18A，待CI）
总计划包含结算及对账，现有两端财务菜单仍占位。本批仅新增015迁移 reconciliation_drafts 和内部 ReconciliationDraftService：平台管理员在可信调用方认证后记录订单金额快照、未验证报告金额、输入证据哈希、操作人、请求键，商家复合外键、精确DECIMAL字符串、作用域、并发重放和冲突检查。无状态审批、差额计算、费用分摊、实际到账确认、支付、退款、结算、券/账务变更或第三方访问；金额同订单单位为调用方前置约束，币种、对账匹配规则、渠道核验及正式结算授权尚未确认。报告金额不等于实收金额。内部记录只追加，非防篡改存储；仅平台角色是暂定最小权限。目标48表89外键，迁移负向、回滚和内部服务专项CI待验。下一步通过后可做两端未验证对账草稿只读查询；原结算菜单不得冒充实际资金业务，APP最后。

## AD-DATA-01 真实API与丰富模拟测试库（待CI）
AD-DATA-01（待CI）：用户明确确认后台优先、功能真实API读写、数据库丰富合成测试数据、前端不硬编码业绩，APP最后。新增独立研发计划 docs/development/admin-console/REAL_API_DEMO_DATA_PLAN.md、40表合成数据生成器与真实API验证脚本、Admin Demo Data工作流，目标240用户24商家48门店120商品240SKU480库存360草稿订单等，完整数量见计划。仅已授权独立预览库，保留原管理员、其他记录和服务；先hosted MySQL5.7真实迁移/事务冲突回滚/重复执行测试，再源站共享锁下事务插入与30真实API列表分页及详情检查。未确认正式资金业务仅草稿/未验证；不新增登录凭据/角色，不接触真实业务。实际写入数量与验收尚待CI。上一批8afae4d基础及后台专项8/8成功；77574f0静态发布Run47483941925源站更新和公网浏览器成功，公网HTML严格校验失败，独立阻塞不放宽。不得重复部署或重置密码。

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


## MW-CATALOG-02 商家商品独立草稿候选（提交后待CI）
MW-002B 实际受测 `cfaab10f6cf41d0c19186f1a995acb3f6bb29ffd`，[Foundation 47610618635](https://github.com/2111854296/value-ecommerce/actions/runs/47610618635) completed/success，9成功1条件跳过；backend-api-v2 145959211156 474认证HTTP通过，browser-integration 145959211266 123项Chromium，browser-integration-v2 145959211169 143项Chromium及68项服务商、平台隔离商品创建专项通过；merchant-build 145959211200 4项单测通过。真实仪表盘与订单独立详情自动化通过，人工视觉仍待验。
本批新增可选027 merchant_catalog_drafts / merchant_catalog_draft_revisions 两表，与平台草稿及审批执行命名空间隔离。GET /api/v1/merchant/products/v2/drafts、detail、prepare、options 与 POST /save，默认关闭；仅GitHub hosted隔离V2测试库和显式VALUE_CI_MERCHANT_DRAFTS开关同时满足时开启候选。事务内锁定活跃会话、用户、商家、merchant-owner成员角色；店员/平台/他租户拒绝，商家来源只信任会话，商家选择器仅本商家，分类品牌SKU及图片所有权沿用原严格校验。共享验证代码固定选择两个独立表名，禁止客户端选择命名空间，精确金额/扩展属性/规格/媒体、版本与幂等、不可变历史和独立审计。商家草稿不是正式商品，不同步平台草稿或进入发布/审批；没有新商家生产写权限，无图片上传接口变更。新增真实HTTP验证默认关闭、双租户、店员、越权字段、保存重放版本冲突、正式商品预填、平台草稿不变、原商品/SKU/库存/订单/媒体快照不变、注销；待CI。隔离测试在既有回归完成后恢复合成B账号和店员角色用于新测试，不改生产。此批纯后端，无UI/生产/其他线路修改；正式商家草稿权限及提审流程仍需确认，下一步通过后集中接入商家独立新增/编辑界面及必要图片候选，保留正式执行关闭与视觉门禁。


## MW-CATALOG-03B1 商家图片独立候选接口（提交后待CI）
03A实际受测 `2f3d167787e742d67c5fc642fd4aa14d279b2eb9`，[Foundation 47632277921](https://github.com/2111854296/value-ecommerce/actions/runs/47632277921) completed/success，9成功1条件跳过。backend-api-v2 146027318386：474认证HTTP、39商家草稿HTTP及默认关闭通过；browser-integration-v2 146027318407：143平台/商家Chromium、68服务商，商家独立新增、版本、取消离开、草稿恢复、正式预填、租户拒绝及正式记录不变专项通过；merchant-build 146027318521：6/6单测。[截图Artifact](https://github.com/2111854296/value-ecommerce/actions/runs/47632277921/artifacts/15980386655)仍待人工视觉复核，不宣称UI-10通过。
本批纯后端：GET /api/v1/merchant/products/v2/images、GET /content?object_key=...（历史demo图片须同时提供本商家product_id）、POST /upload（raw image/jpeg或image/png，不接受merchant_public_id、role或其他查询参数）。独立merchant-owner会话/租户锁，默认关闭，仅GitHub hosted V2隔离库、VALUE_CI_MERCHANT_DRAFTS及VALUE_CI_MERCHANT_IMAGES同时显式启用。复用021 catalog_image_assets同商家资源注册、019 merchant_audit_event_records记录新上传审计；不新增迁移、不复制文件库，原管理员上传路径/审计不变。沿用现有2MiB、2048边长、4194304像素、每商家100资源/100MiB技术限额、类型解码重编码、私有路径/摘要校验、同商家内容去重；DB无二进制，跨租户同图独立key。资源仅候选，非正式发布、删除或审批；不能借用管理端接口。新增真实HTTP/私有文件/摘要/越权/默认关闭/草稿关联/审计及原商品快照回归，在原测试后运行。未做UI改动，03A人工视觉仍待；本批新CI尚未执行。下一步CI成功后接入商家独立图片选择、上传和授权预览UI，再处理提审边界；未批准生产权限保持关闭，不修改C/B分支、消费者路由及生产数据库。


## MW-CATALOG-04A 商家提审候选及平台只读审核队列（提交后待CI）
03B2-R1实际受测 `3460c8c1e4a2405618204f912e0cc33c533dd7f0`，[Foundation 47635736470](https://github.com/2111854296/value-ecommerce/actions/runs/47635736470) completed/success，9成功1条件跳过。browser-integration-v2 146038345952原日志：143两后台Chromium、68服务商，商家真实上传/解码预览/主图轮播详情SKU关联/商家专属传输及独立草稿回归通过；backend-api-v2 146038346100：39草稿HTTP、46图片HTTP、两商家资源/审计与正式商品不变。人工视觉仍待核查，未改生产。
本批新增可选028 merchant_catalog_review_candidates（1表、2外键，未实测总表数），以复合外键关联027不可变商家草稿版本、记录payload SHA256及商家审计，按商家锁+版本+幂等键防重复/跨租户；旧版本历史提审候选只读且标记is_current=false，不授权自动审批。GET /api/v1/{merchant|admin}/products/v2/review-candidates、GET /detail?candidate_id=...、POST /api/v1/merchant/products/v2/review-candidates/submit（draft_id、revision、idempotency_key字符串）。仅商家owner/平台admin各自会话，默认关闭，GitHub hosted隔离V2且VALUE_CI_MERCHANT_DRAFTS和VALUE_CI_MERCHANT_REVIEWS显式启用。状态review_candidate不是正式提审成功/审核通过；不判断业务合格、不签发发布回执、不改正式商品/SKU/库存/订单、平台草稿及消费者可见状态。CI真实HTTP覆盖默认关闭、角色/租户、分页、不可变版本、重复/冲突、更新后过期及正式快照；新增可选迁移仅在原回归后CI应用。纯后端，本批不改UI、C/B分支、消费者路由及生产；04A技术候选策略为研发隔离设计，正式审核标准、是否可撤回/重提、审批角色及发布规则待用户确认，正式功能保持关闭。下一步新CI通过后接入商家候选提交与平台审核只读工作区，人工视觉按规范验收。


## 2026-12-11 A-MSG-01 / C07依赖优先（待CI）
用户确认A优先补消息基础能力，暂缓AD-UI-01后续。新增[消息模型与交接](DB_APP_MESSAGING.md)、029六表及真实MySQL 5.7候选测试；旧019草稿不冒充正式消息。前置实际受测77b2abc8c3d501f431a5d037370f1cae2589b4e3，Foundation [47745540432](https://github.com/2111854296/value-ecommerce/actions/runs/47745540432) 9成功1条件跳过，backend-api-v2 146386365908日志已复核；Admin Preview 47745540447 2成功。新CI未验，不迁移原服务器、不改B/C、不开通私信或通知接口。下一步真实CI，成功后A-MSG-02公共服务及契约；C07仍阻塞，未确认发送资格/保留/管理员私信读取等保持关闭。


## 2026-12-11 A-MSG-02B 已验 / A-MSG-03 综合候选待CI
实际受测74c2e3746367109a6fcc0f7633204390e0e8607b，[Foundation 48716018056](https://github.com/2111854296/value-ecommerce/actions/runs/48716018056) 9成功1条件跳过，backend-api-v2 Job149750629096日志04:49:47Z确认41项读取+32项写入真实MySQL通过。A-MSG-03新增独立PHP/PDO连接竞争测试：同一actor锁真实竞争（SHOW FULL PROCESSLIST观察）、同键发送/通知/已读、不同内容冲突、唯一持久化及第三用户隔离；随后在同一完整V2合成库上备份恢复，核验全部SQL dump逐字节一致、表字段外键总数、消息持久化及源库不变。仅测试环境，未改部署脚本、生产数据或B/C；未证明所有不同actor交叉锁死锁场景、真实HTTP鉴权、生产授权与限流。待本轮CI真实通过后优先A-MSG-04向C提供已验读取和已读契约，写入继续默认禁止，生产迁移及开放权限另验。未确认会话创建、发送对象、保留及管理员读取私信规则不擅定。


## 2026-12-11 A-MSG-03 已验 / A-MSG-04 契约归档
实际受测f31c802e558479c942e293a41e0363b05d116757，[Run 48718177166](https://github.com/2111854296/value-ecommerce/actions/runs/48718177166) 9成功1条件跳过；backend-api-v2 Job149757774348 真实日志05:07:30–34Z确认41读取+32写入+4组独立连接锁竞争，160表1520列314外键完整候选库dump逐字节恢复、源库不变。A-MSG-04 [C07交付契约](C07_MESSAGING_HANDOFF.md) 已归档；C读取及已读服务可开始隔离接入，C07全项未完成，真实HTTP鉴权/会话创建/生产发送授权/限流/迁移/保留规则仍待。不改C/B，未部署。仅文档提交不新增CI需求，实际受测基线仍为上述SHA。下一步A-MSG-05平台通知管理候选，按AGENTS与UI技能执行，默认禁止发布、不得开放私信内容管理。
