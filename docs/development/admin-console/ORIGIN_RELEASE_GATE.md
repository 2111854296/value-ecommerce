# AD-PREVIEW-03 源站部署执行清单
状态：授权部署准备，尚未部署。仅预览合成数据，不是生产上线。
依据：02B4实际CI 47475181779，受测 d410fc0131b9d9cca7424ef4f5cc6d898cfb6818，候选包15914176148。所有授权证据与凭据保存在受控渠道，本公开仓库只记录非敏感状态。

## A. 必须先落实的管理条件
- [ ] 源站管理者批准仅本项目的非root独立目录内安装/运行PHP8.3、MySQL5.7.44、独立Nginx/API及必要依赖，明确实际可执行身份。若须系统级安装，由管理者明确提供最小权限或完成安装；不得绕过sudo限制。
- [ ] 选定正式外层身份门禁与获准访问人员；管理者通过受控渠道配置，不能沿用CI随机cookie验证器。
- [ ] 确定管理员初始凭据的安全交付及轮换方式，禁止写入公开仓库、工作流参数、日志、截图或构建物。不得使用CI夹具密码。
- [ ] 确定独立预览存储、备份保留/加密要求、责任人以及MySQL5.7停止常规维护的风险接受范围（仅隔离预览）。

## B. 防止影响已有网站
已知 .github/workflows/homepage-ci.yml 会完整生成并覆盖项目Nginx配置；若直接加入后台路由，后续首页发布可能覆盖门禁或路由。既有自编译Nginx configure带 --without-http_rewrite_module，其他模块未完全核实。
- [ ] 管理者确认配置归属；在发布前调整本项目首页部署流程，使其不覆盖经过审核的管理员路由配置，验证无管理标识/配置冲突时拒绝修改，实际测试两种发布顺序，保持原首页字节一致。
- [ ] 核验实际Nginx模块、配置语法、独立私有监听及代理边界；不可假设hosted发行版Nginx配置可直接运行。
- [ ] 只修改本项目管理目录及对应用户服务；不得占用其他服务端口、停止无关服务、改动现有系统级Nginx或其他数据库。
- [ ] 保存配置、首页及对应服务状态的校验快照，明确回滚责任人；未通过回环验收不改公开路由。

## C. 经授权后的源站仅回环部署
- [ ] 复核准确主机及项目Runner标识、账号、磁盘、独立监听端口与目录所有权；核对签名软件来源、版本、ABI及所需扩展；仅部署批准的运行时。
- [ ] 核验已成功CI的候选包来源、Revision、文件清单、完整性和锁文件；若包过期或源码变更，重新构建并实际测试。
- [ ] 使用新建隔离MySQL预览库、随机强凭据、最小权限和私有连接；应用15个现有迁移，校验48表89外键。只合成数据；禁止连接生产库。
- [ ] 以受控用户服务启动PHP-FPM/独立预览服务；验证私有socket、回环监听、真实健康、登录/查询/退出、历史会话拒绝、跨端/配置文件拒绝、门禁故障关闭。记录非敏感结果。
- [ ] 完成源站独立备份/恢复和实际回滚核验，确保原首页及无关服务未受影响。

## D. AD-PREVIEW-03C/04 受控公网验收
- [ ] 只有B、C通过且正式身份门禁和安全凭据交付完成，才按批准范围启用 /admin/、资源和 /api/v1/ 路由。
- [ ] 从外部HTTPS浏览器验证未授权拒绝、授权登录、静态资源与真实API、退出、无缓存泄露、源站不可绕过门禁，原首页字节一致；核查实际UI及未完成菜单标记。
- [ ] 出现错误先关闭预览入口，恢复经校验的原配置并检查原首页，仅停止本项目新增预览服务。禁止覆盖既有数据库。
- [ ] 记录真实Commit/Run/Job/截图及不足；通过后交付 https://b.aikissgo.com/admin/ 与安全凭据渠道，而非仅给目标链接。

当前下一步：A项授权确认。不得把已通过的hosted测试当作源站部署证明。没有新代码测试任务时不重复CI。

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

## AD-DASH-01 / AD-LOGIN-MOBILE-01 实际回归及 AD-DASH-DEPLOY-01
AD-DASH-01 / AD-LOGIN-MOBILE-01实际受测Commit `8afae4d4edab49c370d0e764f5978c1fc670ca2b`，Foundation CI [47483202853](https://github.com/2111854296/value-ecommerce/actions/runs/47483202853) 6/6 success，Admin Preview Acceptance [47483202905](https://github.com/2111854296/value-ecommerce/actions/runs/47483202905) 2/2 success。isolated-preview 145558725921日志05:21:01–12Z：48表89外键恢复、44文件及5项负向校验、8项真实API统计与刷新、320×568/360×640/375×667/390×844/414×896/430×932/640×900/740×400登录尺寸检查、33项真实HTTP/浏览器、15项门禁、门禁下33项、回滚5路由通过；browser-integration 145558725746实际87项及服务商68项。实际下载构建物15916839284（342567字节，SHA256 f72e33787096bbcf622a0b1fd931bc8c091956cbeab8591cef09f2d550303e14）、UI证据15917217358（6854110字节，SHA256 2b97d794c3fcad7e24faa53742dd4fab5a2071959dedde6d3d6d4ffbda9c1546），ZIP CRC、已记录摘要与7文件逐一SHA256、Revision核验通过；本窗口实际查看11张无门禁截图缩略总览，登录表单未见明显截断、740×400为可滚动593px完整页面截图，仪表盘8张统计卡和功能目录、用户列表正常布局。UI-01已读AGENTS/Skill及4适用references，原批准图未取得直接对照；UI-02/03/06/10部分截图检查，UI-04/05/07未完整覆盖，UI-08真实权限/统计API回归，UI-09实际CI成功，UI-11非APP。未测真机、200%缩放、全对比度/键盘矩阵，不能称全部视觉验收。
AD-DASH-DEPLOY-01（待CI）：按已批准测试预览顺序，仅替换独立发布脚本的固定前端Revision、前一版index SHA、7文件SHA及两处下载Run ID；新构建物来自实际通过的47483202905，前一版已通过源站验收的index为f62b8f33986b2a2c8167995d1f4ca37db29cddbc8c87d3320e7f933c18099f5c。保留既有后端Revision、同Run脚本传递、发布锁、旧资产与备份、本地登录及失败回滚，公网严格HTML/资产及浏览器验证不降级。禁止重置密码、修改业务、数据库、服务配置或CDN；不提交公网凭据。旧公网HTML改写仍是阻塞；仅合成测试环境，弱临时密码必须在生产前更换。新CI待真实验收，APP保持原样。
