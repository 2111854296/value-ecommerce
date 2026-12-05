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

## CI-29 首轮失败与修复重测
实际受测 Commit `9c41e48a7b9f2b9ffd08b0e4b085b65ebf11e433`，[Run 47458907652](https://github.com/2111854296/value-ecommerce/actions/runs/47458907652) completed/failure，5/6 Job通过。admin-build 145479262194、provider-build 145479262200、merchant-build 145479262335、database-migration 145479262387、backend-api 145479262299成功；backend-api 真实387项原HTTP、174项服务商HTTP及既有专项通过。browser-integration 145479262013：原两端86项通过，2026-12-05T01:07:01.5096749Z locator.waitFor: Timeout 30000ms exceeded；等待 getByRole('dialog', { name: '区域详情' }).getByText('暂无授权直接下级', { exact: true }) 可见，browser_provider.mjs:48:56。
源码分析：Ant Design 5.27.6 Drawer 的 title 用于可见头部；rc-drawer 对话框通过 aria 属性提供名称。已查阅 Ant Design 5.27.6 components/drawer/index.tsx（rest 转发）和 rc-drawer v7.3.0 src/DrawerPopup.tsx / DrawerPanel.tsx（aria 转发、role=dialog）。最可能的原因是未显式提供可访问名称，首轮日志未含实际DOM/截图，根因需重测证实。修复：区域/团队 Drawer 可见标题及 aria-label 使用同一值，保持角色、范围、样式与数据逻辑；浏览器 helper 先验证真实详情 GET 200、record.id/name、children.id及truncated，再要求命名dialog和可见详情、原有空状态/隔离/关闭检查；不增加超时、不跳过、不弱化断言，不改后端/数据库/CI配置。通过完整6项CI再进入下一批。
UI Skill v1.0 执行记录：已读取 AGENTS、Skill、设计变量、交互可访问性、后台及验收规范和服务商源码；UI-01/04：源码保持既有视觉/导航并补齐语义名称，实际可访问性待CI；UI-02/03/05/06/07/08：无主题/媒体/布局/业务变更，旧页面全量适配与视觉证据仍待验收，不能宣称通过；UI-09待完整重测；UI-10实际截图与人工对照未完成；UI-11不适用本次后台修复，消费者APP最后。

## 第二十九批最终验收 CI-29（修复后）
实际受测 Commit `9ba6c4530b72fb251ddde39a62dac5cc7613c7b3`，[Run 47460315067](https://github.com/2111854296/value-ecommerce/actions/runs/47460315067) completed/success，6/6 Job。backend-api 145483959271：387项原HTTP、174项服务商HTTP，既有专项全部通过；browser-integration 145483958931：原两端86项、服务商25项真实Chromium（2026-12-05T01:19:32.0014366Z Provider Chromium login/scope/revocation/logout checks passed: 25）；database-migration 145483958993：48表89外键；provider-build 145483958955、merchant-build 145483958971、admin-build 145483959247成功。明确可访问名称及真实详情响应回归通过，PW-002B最小只读功能验收通过，不等于服务商全部功能或视觉通过。

## 第三十批 PW-003A 服务商异常状态及桌面渲染证据（待CI）
先行实施PW-003已有功能的测试加固，不将PW-001/PW-002整体勾为完成，不新增未批准业务。保留原浏览器及HTTP断言；独立CI夹具暂时把区域A的归属移至无服务商角色的用户404所对应服务商，原列表过期后从真实API得到404、抽屉不显示记录及其他区域，再恢复原夹具并复测真实200、键盘Escape关闭；独立B会话在服务商被禁用后真实详情403、清除会话及数据，保留原列表403。只调整测试夹具、测试及CI证据上传，无业务代码/数据库迁移、角色扩权、APP改动。截图使用隔离合成数据，登录空表单、概览、区域空下级、团队有下级，在1280×800、1440×900、1920×1080检查非预期页面横向溢出并截图；404状态另截图。CI artifact provider-ui-evidence保留7天，人工查看仍待完成；不得将截图生成当视觉验收。已读取仓库AGENTS、UI Skill v1.0、设计变量、交互及管理后台、验收门禁和现有服务商源码。UI-01：已读规范且不改变原设计；UI-02/05/06/10：待渲染证据和人工查看（200%缩放、窄屏、真实对比、字体及焦点恢复未覆盖）；UI-03：无新媒体；UI-04/07/08：新增局部键盘、真实404/403、隔离及恢复验证待CI；UI-09：本批CI待完成；UI-11：后台不适用。完整权限、成员管理、收益规则及第三方授权仍未确认；正式发布和APP开发不得提前。

- [x] PW-002B 区域及团队授权详情，CI-29修复重测通过。
- [ ] PW-003A 服务商异常状态及桌面渲染证据，待CI-30及人工视觉验收。

## 第三十批最终验收 CI-30
实际受测 Commit `8057901a07a3ef9051a1b6388897e525b1ea2a47`，[Run 47462200035](https://github.com/2111854296/value-ecommerce/actions/runs/47462200035) completed/success，6/6 Job。backend-api 145490208564：387项原HTTP、174项服务商HTTP及既有专项通过；browser-integration 145490208585：原两端86项、服务商42项真实Chromium（2026-12-05T01:36:47.0470092Z）；database-migration 145490208309：48表89外键；admin-build 145490208627、merchant-build 145490208577、provider-build 145490208527成功。[截图artifact 15908490053](https://github.com/2111854296/value-ecommerce/actions/runs/47462200035/artifacts/15908490053)，ZIP 735954字节；实际下载、完整解压检查通过，13张合成数据PNG尺寸与日志相符，逐张查看缩略总览并对1440×900登录、概览及404截图检查像素。三种桌面宽度下登录、概览、区域空下级及团队有下级截图保留深蓝侧栏、浅灰/白卡视觉，无明显截断；404截图未显示已通过DOM/API断言的错误抽屉，推定截图时仍处于进入动画，不能作为错误态视觉通过证据。登录按钮实际底色RGB(22,119,255)与白字的对比约4.10:1，低于小字4.5:1要求。功能CI通过，UI-05/10仍不满足完整视觉验收；需修复后重新取证。

## 第三十一批 PW-003B 服务商可访问性及窄宽适配（待CI）
在现有UI Skill v1.0基础上修正实际截图发现的错误态证据和登录按钮对比问题：使用Drawer afterOpenChange区分进入/关闭动画，截图前等待打开完成；关闭后恢复触发按钮焦点；保持撤权清会话逻辑。服务商局部CSS将登录主按钮、选中菜单、详情链接深蓝加深至#0958d9，空态、统计标题、详情标签及辅助说明提高文本可读性，保持既有品牌/布局；新增计算实际DOM前景/背景色对比的登录、选中菜单、详情链接断言，阈值4.5:1；其他组合颜色待全面检查。Sider在lg断点响应收起，顶部和卡片标题操作区在窄宽换行；真实Chromium新增720×450、640×400 CSS viewport重排/无整体横向溢出/退出和抽屉关闭可达及截图、键盘Escape/按钮关闭后的焦点恢复，保留原有所有测试。此为200%缩放等效布局宽度检查，不等于真实浏览器200%缩放/触屏/深色/屏幕阅读器验收。继续上传截图产物，错误态待实际复核。无新业务接口、权限或数据库迁移，消费者APP及原图不变。UI-01 已核对实际规范和源码、CI-30截图；UI-02/04/05/06/07/10 本批改动待CI真实复测及人工截图复核；UI-03 无新增媒体；UI-08 业务范围不变，原测试通过且继续回归；UI-09 待CI；UI-11 后台不适用。正式业务权限及收益、完整视觉验收仍阻塞发布；不提前APP，不部署生产。

- [x] PW-003A 异常状态及桌面自动化回归、截图产物生成，CI-30通过；完整视觉验收待后续。
- [ ] PW-003B 对比、焦点恢复、窄宽与稳定截图，待CI-31及视觉复核。

## 第三十一批最终验收 CI-31
实际受测 Commit `1d502f580a0a3cc6fc2c7033d2f40a998cb44cd4`，[Run 47464002636](https://github.com/2111854296/value-ecommerce/actions/runs/47464002636) completed/success，6/6 Job。backend-api 145496148477：387项原HTTP、174项服务商HTTP及既有专项通过；browser-integration 145496148352：原两端86项、服务商55项真实Chromium（2026-12-05T01:54:00.7034750Z），登录按钮、选中菜单、区域详情链接实际DOM对比均6.16:1；database-migration 145496148385：48表89外键；admin-build 145496148319、merchant-build 145496148074、provider-build 145496148540成功。[截图artifact 15907303537](https://github.com/2111854296/value-ecommerce/actions/runs/47464002636/artifacts/15907303537)，ZIP 954260字节，实际下载解压完整性检查通过，19张PNG尺寸逐张核对并查看总览，404异常抽屉已完整显示，窄宽概览正常重排、窄宽详情关闭按钮可见。原CI-30两项已发现问题复测通过；未覆盖全部页面组合色、实际浏览器200%缩放、实体触屏、暗色设置/屏幕阅读器等，不宣称全端视觉验收完成。PW-003B本批测试通过。

## 第三十二批 PW-003C 服务商长列表、分页与触屏仿真（待CI）
基于现有只读区域与团队列表，不扩大权限、不增接口或迁移。将列表横向溢出限制在带可访问名称且可键盘聚焦的内部滚动区（最小表格宽640 CSS px，固定表布局，长名称可断行），保留全部字段和详情入口；coarse pointer 下服务商按钮、菜单、分页控件及登录输入扩大触控区域，继续保持既有深蓝/浅灰/白卡及路由。隔离CI数据库仅在原有测试完成后新增12条分配给A的合成长区域名称记录；独立640×400 Chromium touch emulation会话检查真实API第一页10条、第二页3条、上一页、每页20条与13条真实总数、另一服务商区域排除、长名称详情GET 200及返回ID、内部滚动区键盘滚动、48 CSS px目标尺寸、触控点击和焦点恢复，截图存档。保留原六个Job与全部既有测试。UI-01已核对AGENTS、UI Skill v1.0及后台/交互/设计/视觉规范、现有源码和CI-31截图；UI-02/04/06/07/10本批真实复测及截图复核待完成；UI-03无新增媒体；UI-05前批三项已通过但全面对比及真实缩放仍待；UI-08原权限不变、真实隔离待回归；UI-09本批待CI；UI-11后台不适用。仅Chromium触屏仿真，不等于实体触屏或消费者APP真机。正式功能矩阵、成员及收益规则、第三方授权仍待确认，不实施生产发布、消费者APP继续最后开发。

- [x] PW-003B 对比、焦点恢复、窄宽及稳定截图，本批CI-31及截图总览复核通过，完整视觉验收仍有余项。
- [ ] PW-003C 长列表、分页、触屏仿真及内部滚动，待CI-32及截图复核。

## 第三十二批最终验收 CI-32
实际受测 Commit `f69118c278c4972a3c89b6b5882a3ff95fd717d4`，[Run 47465458672](https://github.com/2111854296/value-ecommerce/actions/runs/47465458672) completed/success，6/6 Job。backend-api 145501002035：387项原HTTP、174项服务商HTTP及既有专项回归通过；browser-integration 145501001811：原两端86项、服务商68项真实Chromium（2026-12-05T02:08:15.4972738Z），触屏仿真分页、键盘内部滚动及长记录通过，三项DOM对比均6.16:1；database-migration 145501001933：48表89外键；admin-build 145501001995、merchant-build 145501002043、provider-build 145501002119成功。[截图artifact 15909441075](https://github.com/2111854296/value-ecommerce/actions/runs/47465458672/artifacts/15909441075)，ZIP 1020568字节，实际下载及ZIP CRC检查通过，22张PNG尺寸与日志一致，已查看总览及640×400长名称详情，长名称换行、列表内部横滚及关闭按钮可见。长列表截图显示可滚动内容局部，不代表全页或真实设备全面视觉通过。PW-003C本批功能及证据通过；真实浏览器200%缩放、实体触屏、全部组合色、暗色/屏幕阅读器等仍未覆盖。

## 第三十三批 PW-001C / API-02 服务商契约一致性验收（待CI）
继续已授权的服务商范围内基础契约与真实联调任务，不扩大业务权限。provider-overview.openapi.json从0.1.0更新0.2.0，补齐GET /api/v1/provider/regions列表、统一五个已实现读接口的成功和401/403/422/503错误结构及详情404、Cache-Control no-store、分页默认值/范围、字符串ID/数量、区域层级与名称边界。契约忠实于当前AuthApi返回，未实现的request_id不虚构。新增标准库Python测试专用严格schema子集校验器（非通用OpenAPI语义校验器），拒绝未知schema关键字、额外字段、缺字段、错误类型、超出无符号BIGINT/分页上限和错误缓存头；12项负向变异测试验证拒绝，原provider_auth.py每次真实provider HTTP响应执行契约检查并输出独立计数，保留所有现有权限/隔离/字段/撤权断言。未增加外部依赖、业务代码、API路由、迁移、UI或生产调用；数据库仍目标48表89外键，完整全系统契约及正式业务权限、成员/收益规则、第三方授权待确认。只做已有接口的一致性验收，P1–P5不标整体完成。消费者APP仍最后开发，原图与专属UI Skill保持不变。UI本批无改动，沿用CI-32局部视觉证据，不宣称未测项通过。

- [x] PW-003C 长列表、分页与触屏仿真，CI-32及截图总览复核通过；完整视觉验收仍有余项。
- [ ] PW-001C 服务商五个只读接口契约及真实响应一致性校验，待CI-33。

## 第三十三批最终验收 CI-33
实际受测 Commit `33e33e6584a2729f77440116f1afd8648e95c273`，[Run 47466953193](https://github.com/2111854296/value-ecommerce/actions/runs/47466953193) completed/success，6/6 Job。backend-api 145506000280：387项原HTTP、174项服务商HTTP、12项负向变异拒绝、144项真实HTTP契约检查通过（2026-12-05T02:21:27.1120959Z），原订单、库存、贡献值、券、职级、任务广告、视频、风控、供应链及对账专项通过；browser-integration 145506000227：原两端86项、服务商68项；database-migration 145506000090：48表89外键；admin-build 145505999927、merchant-build 145506000138、provider-build 145506000213成功。仅现有服务商只读API契约子集验收通过，非全部OpenAPI/完整业务验收。

## 2026-12-05 用户确认新增交付门槛：管理员后台预览
在消费者APP完成之前，优先完成平台管理员后台的独立可访问预览环境及交付网址；不得等APP整体完成才提供。按现有授权范围先做只读部署环境预检，核实此前配置的目标域名 b.aikissgo.com 及隔离Nginx 8080源站；拟定预览路径 https://b.aikissgo.com/admin/（待TLS、路由及实际浏览器验收，非已开通地址）。详细计划见 docs/development/admin-console/PREVIEW_DEPLOYMENT.md。使用独立测试数据库及合成数据，真实API与授权登录，管理员凭据通过安全渠道设置，不在公开仓库/日志/聊天交接文件暴露；禁止公开已知测试口令、生产资金及未授权接口。保留现有首页、站点服务及APP原图，不擅自停止服务、修改其他项目或绕过外部管理授权。暂不发布生产版本；APP仍最后开发。
