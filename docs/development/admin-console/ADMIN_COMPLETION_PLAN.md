# AD-COMPLETE 平台管理员后台优先完善计划
用户于2026-12-06明确要求先修复CI，优先完善平台管理员后台，特别是用户与商品字段太少、功能不足。以下为工程拆批，不代表用户批准新的交易、审批、会员奖励规则。以前总计划顺序仍有效，当前执行优先级以本页为准。

## 真实现状（基于026f8a9899f9b3326d278a47c07871955fabc5fb）
- `apps/admin-console/src/master-detail.jsx`：用户列表仅编号、创建时间及通用状态；详情另有订单记录数，用户详情仍在Drawer。
- `AuthApi::catalogV2` 已有用户V2 detail，仅public_id/status/display_name/nickname；没有V2用户列表。016 SQL已有昵称、展示姓名、头像资源键、手机/邮箱及核验时间、出生日期、语言地区/时区、注册渠道、最近登录、更新时间、注销时间、受限后台备注。017已有customer_labels、membership_tiers、membership_records、account_security_events等。不得直接把受限个人数据完整暴露，不把无记录显示成零或虚构等级。
- 平台商品列表当前主要商品编号、商家编号/名称、分类、名称及状态；虽然商品V2详情有SPU、三级分类、品牌、类型、单位、副标题、摘要、审核、SKU价格/重量和媒体关联，列表未用完整V2字段，详情仍缺部分实际字段和关联。已有独立编辑草稿、图片候选及隔离创建流程，但不是生产发布。
- `api.mjs` 部分菜单无真实接口，已映射的菜单多数只读或草稿；不以菜单数量或CI绿色认定功能完工。

## 研发批次与验收
| 任务 | 内容 | 状态 |
|---|---|---|
| AD-COMPLETE-01A | 用户V2分页、精确编号/昵称/展示姓名检索、状态筛选；真实昵称/注册渠道/最近登录、会员记录与订单计数等按权限投影；手机号、邮箱默认脱敏，敏感字段不直接出现在列表；明确空值与旧库兼容；HTTP契约、分页、权限、隐私与V1回归 | 01A-R2 CI成功 |
| AD-COMPLETE-01B | 用户列表完整列、筛选、独立详情路由及分页回退；基础资料、会员等级/标签、订单及贡献值/代金券关联只读；账户状态、备注、等级变更等需核对写权限及规则，单独候选验收；无真实数据不展示假值 | 01B1已提交待CI；01B2待后续 |
| AD-COMPLETE-02A | 商品V2列表检索筛选（编号/SPU、名称、商家、分类、品牌、审核/状态）、真实SKU数量/目录价格范围/库存汇总；精确金额、无SKU/库存未知区别、授权图片预览；兼容原API，合同及HTTP回归 | 待01 |
| AD-COMPLETE-02B | 商品独立详情完善条码、参数、多规格、物理属性、品牌分类、图片、库存/仓库、运费模板及真实关联字段；表格列管理与筛选，保留独立编辑；待审核候选列表/详情（04B平台侧），正式审核、上架和审批规则另确认 | 待02A |
| AD-COMPLETE-03 | 平台商家/入驻/门店资料、真实关联与独立详情；平台管理员、角色权限、操作日志，最小权限与审计 | 待02 |
| AD-COMPLETE-04 | 订单/库存/供应链/售后/物流独立详情及实际可用操作；补缺失查询和状态，支付/退款执行受审批约束 | 待03 |
| AD-COMPLETE-05 | 贡献值/代金券/任务/广告/短视频/服务商/网格/风控/结算等现有菜单逐个核对字段、真实接口和写入门禁；未确认业务规则只做已授权查询/候选 | 待04 |
| AD-COMPLETE-06 | 平台APP运营管理需求核对、全菜单覆盖、权限与异常、真实UI验收及独立预览部署；生产发布另审批 | 待05 |
每批必须实际查表、字段、现有接口与规范；不任意增加业务字段；涉及SQL变更须先核对C兼容性并由A唯一维护迁移。所有复杂详情/编辑采用独立页面，不用大型Drawer。开始UI任务前读取AGENTS/UI Skill及references、原UI档案；截图只存Artifact，人工视觉未实际复核则标记待验。旧接口兼容、实际CI成功、真实浏览器、权限负例与数据一致性是完成条件。平台范围完善后再恢复商家工作台其它任务，B/C独立研发不暂停。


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
