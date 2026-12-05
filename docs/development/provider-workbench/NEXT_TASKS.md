# 服务商工作台 — NEXT_TASKS

- [x] PW-000：建立独立源码、测试目录和研发档案（骨架，不代表功能完成）。
- [ ] PW-001：核对服务商角色、区域和团队权限；确认独立工作台页面；建立工程、接口契约和数据权限测试。
- [ ] PW-002：依已批准功能矩阵开发服务商端页面、交互及接口联调。
- [ ] PW-003：测试角色权限、错误状态、适配与端到端流程；真实测试后才勾选完成。
- [ ] PW-004：经批准后构建、发布与验收。

每次研发完成后更新本文件、STATUS.md 及 MASTER_PLAN.md；记录真实 Commit、CI Run/Job、测试证据、阻塞与下一步。未获授权的接口或保密需求不写入公开仓库。

## 2026-12-04 技术栈确认
React + Ant Design 管理界面，前后端分离，通过统一 API 对接 ThinkPHP 8.1.x；数据库由服务端使用 MySQL 5.7。详见 [TECH_STACK](../TECH_STACK.md)。下一阶段：按 React + Ant Design 初始化前核实并锁定兼容依赖版本，初始化独立服务商工作台，统一 API 客户端及数据权限测试。

## 已确认阶段顺序
服务商工作台在平台/商家基础之后开展（第16–23天目标）。

## 第二十六批 PW-001A 服务商认证和数据范围基础（待CI）
进入P5前置任务，P1–P4尚未完整验收。暂定最小权限角色 provider-owner/scope provider，服务商独立portal=provider，必须同时有当前有效角色及启用的service_providers记录，复用哈希会话但不绑定商家、不接受客户端provider_id或role。新增GET /api/v1/provider/regions、/provider/teams，查询由会话用户ID、当前有效服务商记录和角色约束，仅明确分配区域及该服务商自身团队，不自动扩大至区域下级、其他团队或成员个人资料。分页、禁用、角色撤销、跨portal、越权参数、退出测试独立夹具，原两端回归不降低。无新表，仍48表89外键；未为真实用户授予新角色，生产角色配置、正式角色矩阵、UI页面及收益权限仍待确认，不执行奖励、结算或真实第三方调用。服务商React+Ant Design工程下一批初始化并联调；消费者APP最后。

- [ ] PW-001A 服务商认证与区域团队数据权限，待CI-26。
- [ ] PW-001B 独立React/Ant Design工作台初始化与真实登录联调。

## 第二十六批最终验收 CI-26
已验证代码 Commit `3ddd321728e7e86654aef9fd638cb94f6828e0c9`，[Run 47453492513](https://github.com/2111854296/value-ecommerce/actions/runs/47453492513) completed/success，5/5 Job。backend-api 145460970884：387项HTTP、77项服务商认证HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险、33项供应链、27项对账专项通过；browser-integration 145460971239：86项原两端真实Chromium；database-migration 145460971235：48表89外键；admin-build 145460971344、merchant-build 145460971275 成功。2026-12-05T00:19:57.7029070Z Provider auth HTTP: 77 checks passed (portal, active role, provider scope, pagination, revocation, logout)。PW-001A认证及明确区域团队范围基础验收通过。

## 第二十七批 PW-001B 服务商独立工作台与真实联调（待CI）
新增apps/provider-workbench React 18.3.1 + Ant Design 5.27.6 + Vite 6.4.1独立工程，复用既有管理端视觉方向、独立登录portal=provider、内存令牌、退出、授权菜单、区域团队只读分页和错误状态。仅三项初始菜单（概览、区域、团队），为暂定功能最小集，不是客户完整确认的正式菜单；不展示虚构指标、不开放收益、成员资料、写入、奖励、支付或部署。新增provider-build独立Job与双服务商Chromium专项；原两端浏览器测试先运行以保留原数据断言，再加载独立服务商夹具。数据库仍48表89外键；直接依赖版本与既有端一致，传递依赖锁文件尚未固化。正式UI/功能矩阵、收益及角色审批、成员权限、完整业务规则待确认，P1–P4仍有未完成项。CI通过后按PW-002及剩余优先级继续，不提前消费者APP或正式生产发布。

- [x] PW-001A 服务商认证及数据范围，CI-26通过。
- [ ] PW-001B 服务商独立工作台真实联调，待CI-27。

## 第二十七批最终验收 CI-27
已验证代码 Commit `8e3d2e50541ddc108ec5dbc90fd1a195050d431c`，[Run 47455317164](https://github.com/2111854296/value-ecommerce/actions/runs/47455317164) completed/success，6/6 Job。provider-build 145467183125：1项菜单单测及Vite生产构建通过；browser-integration 145467183322：原两端86项、服务商18项真实Chromium通过；backend-api 145467183334：387项原HTTP、77项服务商HTTP、18项订单、30项库存、26项贡献值、30项券、30项职级、32项任务广告、30项视频、26项风险、33项供应链、27项对账专项通过；database-migration 145467183437：48表89外键；merchant-build 145467183350、admin-build 145467183369成功。2026-12-05T00:35:58.2668415Z Provider Chromium login/scope/revocation/logout checks passed: 18。PW-001B独立工作台基础及真实联调通过。

## 第二十八批 PW-002A 服务商真实概览与团队汇总（待CI）
新增GET /api/v1/provider/overview及provider-overview权限，按当前会话用户、启用服务商、有效角色限制查询；只返回明确分配区域数、所属团队数、成员关联记录数（十进制整数字符串）。团队列表新增直接成员关联数，不递归汇总下级。同一人员跨团队可重复计数，包含关联记录而非独立或有效人数，不推断业绩、等级、佣金及收益；不公开个人资料。服务商概览增加真实API指标卡、刷新、加载及失败状态；无数据/失败不假造零值。新增独立OpenAPI草案JSON检查及双服务商HTTP/Chromium范围、零关联、跨团队重复计数、越权、撤权、退出检查，保留既有回归。原三项初始菜单不变；数据库仍48表89外键。统计口径是最小技术基础，正式成员管理、区域层级扩权、业务权限和收益规则仍待确认，未部署生产。通过后按PW-002及原计划继续，APP最后。

- [x] PW-001B 服务商独立工作台基础联调，CI-27通过。
- [ ] PW-002A 服务商真实概览与团队汇总，待CI-28。

## 第二十八批最终验收 CI-28
已验证代码 Commit `7d43e650b6c15b37d651b254ba12d4cf089c0afb`，[Run 47457127780](https://github.com/2111854296/value-ecommerce/actions/runs/47457127780) completed/success，6/6 Job。backend-api 145473302123：387项原HTTP、95项服务商HTTP及原有订单、库存、贡献值、券、职级、任务广告、视频、风险、供应链、对账专项全部通过；browser-integration 145473302284：原两端86项、服务商22项真实Chromium；database-migration 145473302079：48表89外键；merchant-build 145473301968、provider-build 145473302012、admin-build 145473302032成功。2026-12-05T00:51:47.2376481Z Provider Chromium login/scope/revocation/logout checks passed: 22。PW-002A概览及团队汇总通过。

## 第二十九批 PW-002B 服务商区域及团队详情（待CI）
新增GET /api/v1/provider/region-detail 与 /api/v1/provider/team-detail，沿用provider-regions/provider-teams授权，record_id为严格正整数十进制字符串（无符号BIGINT边界）；查询与同一会话用户、有效角色和启用服务商绑定，外部或不存在记录统一404，拒绝伪造角色及作用域参数。详情仅展示已授权记录、明确分配区域或本人团队的直接下级（最多100条并返回truncated），不因区域层级扩大授权，不返回成员个人资料。详情和直接下级查询使用同一事务，团队仅统计直接成员关联记录，不是独立人数或收益。React列表新增详情抽屉、加载、空数据、错误和关闭状态，撤权清理会话；新增HTTP及真实Chromium隔离回归。区域B设为A的下级但仅分配给服务商B，用于验证不跨服务商扩权。无新增表，目标仍48表89外键。OpenAPI更新，依赖和完整契约校验仍待完善。暂定只读最小技术功能，正式服务商完整功能矩阵、成员管理、收益/分佣规则仍未确认，未实施写入和生产部署。APP原图及首页需求保持原样，消费者APP最后开发。

- [x] PW-002A 服务商真实概览与团队汇总，CI-28通过。
- [ ] PW-002B 区域及团队授权详情，待CI-29。
