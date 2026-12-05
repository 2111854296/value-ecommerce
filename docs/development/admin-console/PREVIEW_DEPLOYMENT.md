# 平台管理员后台预览部署（用户确认交付要求）
## 目的与现状
2026-12-05 用户要求在消费者APP完成之前配置好管理员后台并提供可访问网址。CI-33已全部通过，代码与隔离CI验证不等于公网部署。现有目标域名 b.aikissgo.com，既有Nginx独立8080源站曾本机验收，公网TLS/Tunnel仍待确认；当前管理端未部署、仪表盘仍标记演示、部分菜单只读草稿或占位。拟使用 https://b.aikissgo.com/admin/，实际地址以公网测试为准。
## 交付顺序
1. AD-PREVIEW-01：只读预检已有项目Runner、用户级Nginx、8080首页、运行时工具及公网HTTPS。记录可用性，不改服务器配置；公网失败则报告Tunnel/DNS授权阻塞。
2. AD-PREVIEW-02：在隔离环境准备经CI验证的后台构建及独立API配置；构建路径适配/admin/，同源/api/v1；核验Nginx前端静态资源、PHP运行方式及MySQL5.7兼容性，明确最小权限、数据库隔离、独立安全配置、依赖锁定、访问控制及回滚。不得用PHP开发服务器/Vite预览服务器作为公网正式服务。
3. AD-PREVIEW-03：经授权部署预览（不是生产），仅合成数据；使用受控管理员账户及随机强凭据，通过安全渠道交付，禁止在仓库或日志记录凭据；若无法建立安全访问控制则停止公网开放。已实现菜单可操作，未完成模块标注，演示数据明确标识。
4. AD-PREVIEW-04：实际外网HTTPS验证、管理员页面HTTP200、静态资源加载、真实API健康检查、未授权401/403、登录/退出、页面查询与异常态、现有首页保持不变、回滚步骤；在真实浏览器中检查UI Skill，保存实际SHA/Run/Job和证据，只有通过后提供可访问网址。此为阶段预览验收，不代表全业务、生产或APP验收。
## 边界
保持React+Ant Design、ThinkPHP8.1、MySQL5.7；不变更已批准视觉方向；不启用真实支付、奖励、结算、外部接口或生产用户数据；不得向无授权外部服务发送凭据。管理员后台预览是APP完成前的明确交付项，不延后至P9。完整权限矩阵、业务规则、第三方授权、生产安全/性能/备份恢复、APP开发仍按原计划进行。
## 当前状态
AD-PREVIEW-01和02A隔离验收已通过；AD-PREVIEW-02B1用户级运行时可行性待CI，02B后续及03–04待实施。源站运行环境未就绪。尚未发布可访问管理员后台网址。

## AD-PREVIEW-01 环境预检实际结果
被测Commit `4ed65bcc3b76222774ddd743964527b70ad0430b`，[Run 47467575064](https://github.com/2111854296/value-ecommerce/actions/runs/47467575064) completed/success，2/2 Job。public-homepage 145508080048 日志2026-12-05T02:26:54.4964540Z：公网 https://b.aikissgo.com/ TLS验证、HTTP200、价值电商品牌标记通过；source-readiness 145508080301 日志2026-12-05T02:26:56.0108807Z：已有项目Nginx active、本机8080 HTTP200且与部署文件一致。Runner PATH未检测到node/npm/php/composer/docker/mysql/php-fpm/php-fpm8.3；不是证明整台服务器没有这些软件，不能标记后端环境可用。下一步AD-PREVIEW-02：在GitHub hosted CI构建前端，核对独立受控PHP-FPM及MySQL5.7运行环境安装权限和安全隔离方案；若缺安装/管理授权先报告，不擅自提权。只读检查已完成，不重复运行；后台目标 /admin/ 仍未部署、未通过登录验收。不得将首页公网200等同后台上线。

## AD-PREVIEW-02A 管理员后台 /admin/ 构建与独立运行栈验收（待CI）
依据用户要求优先推进管理员后台预览交付。新增独立 Admin Preview Acceptance 工作流，不修改原 Foundation CI、Homepage CI、正式源码和既有站点。GitHub hosted Ubuntu 24.04 中安装 Nginx/PHP8.3-FPM（仅一次性测试Runner），以 Vite --base=/admin/ 构建平台后台；MySQL5.7.44 隔离容器应用现有全部迁移，使用独立随机CI凭据、最小SELECT/INSERT/UPDATE授权和合成数据。新增 deploy/admin-preview/ 下Nginx/FPM模板及验收脚本；仅监听127.0.0.1:18765，FPM Unix socket 0600，仅将选定同源API路由转发到固定入口，不直接暴露PHP源码、配置、商家/服务商列表路由；不使用Vite/PHP开发服务器作为本次验收入口。保留首页内容逐字节一致断言，真实HTTP检查资源路径/MIME、健康接口、未授权401、拒绝源码/跨端路径、真实Chromium登录/用户列表/退出及令牌撤销；截图使用合成数据且不拍摄凭据，CI成功才打包前端构建物、生成的npm/Composer锁文件与SHA256清单（锁文件未固化进源码，构建物非完整生产安装包）。独立自托管Runner只读清点OS/架构、常用运行时绝对路径、Docker socket是否存在、精确sudo apt安装策略及磁盘空间门槛，不实际执行安装、不连接现有数据库、不调整任何服务或开放端口。仅在hosted临时Runner运行模拟部署，既有公网首页/APP原图不变。已读取AGENTS、UI Skill及设计/交互/视觉/管理后台reference；不改变UI或菜单，UI-01规范已读，UI-08/09待真实测试，UI-10待截图人工复核，其他完整视觉检查仍待完成。正式环境运行时、安装管理授权、独立访问控制、管理员安全凭据交付和公网登录验收仍为AD-PREVIEW-02B/03/04门槛，未经验证不得宣称https://b.aikissgo.com/admin/已开通。

## AD-PREVIEW-02A 独立部署实际验收
受测Commit `e766f49a7b4863be56c4aad4bd40eeab7ad60864`，[Run 47468508534](https://github.com/2111854296/value-ecommerce/actions/runs/47468508534) completed/success，2/2 Job。isolated-preview 145511120725：Nginx、PHP-FPM配置语法通过，首页字节一致，真实MySQL5.7、同源/admin/资源与真实登录、查询、退出、撤销等17项检查通过（2026-12-05T02:37:56.7024961Z）。[构建物15911115508](https://github.com/2111854296/value-ecommerce/actions/runs/47468508534/artifacts/15911115508) 338390字节，ZIP SHA256 db207682266625db01c30d3b0b5ab1bd4148084b2b37392a8bc8fb44c453fca5；实际下载、CRC、REVISION及6项SHA256SUMS逐项核验通过。[截图15910741912](https://github.com/2111854296/value-ecommerce/actions/runs/47468508534/artifacts/15910741912) 282459字节，SHA256 73986efeb4fb896d8ecd1c7311e77c5d599bb50b8aa12ba7fd22253074ad4cad；实际下载、CRC与三张1440×900截图查看通过：登录、演示仪表盘、真实用户列表可见；仪表盘不是经营数据，完整对比度、其他宽度及业务验收未完成。origin-runtime-inventory 145511121021：Ubuntu24.04 x86_64、HOME可用至少5GiB，未检测到常用PHP/FPM、mysql、Docker/Podman路径及Docker socket，精确非交互apt安装授权未确认。该Job成功表示检查执行成功，不表示运行环境已安装。未改源站。

## AD-PREVIEW-02B1 用户级独立运行时可行性验证（待CI）
在明确未确认sudo安装策略的情况下，先验证无需在项目源站执行系统级安装的备选方案；只在一次性GitHub hosted Ubuntu24.04 x86_64进行，不是规避管理权限，不部署源站。新增独立Admin Preview Runtime Proof：使用签名APT索引下载并解包PHP8.3 CLI/FPM/common/mysql/mbstring及libonig5包，不在源站安装；使用已用于既有CI的MySQL5.7.44 Docker镜像作为测试Runner内的文件来源，记录镜像digest，抽取原生mysqld/mysql及所需非glibc库、share/plugin，以非root用户和私有目录测试。首次数据库只开放Unix socket，设置随机凭据、最小应用权限后再绑定127.0.0.1:18766，执行全部既有迁移、48表校验、PDO查询、DDL拒绝及FPM私有socket真实FastCGI测试。使用私有临时目录并清理进程；无真实数据，无外部端口，无部署凭据输出。此试验只验证hosted环境可行性，不证明源站依赖兼容/授权、软件再分发或安全发布条件满足，不产出可直接安装的正式包；MySQL5.7已结束常规维护，维持用户指定版本仅隔离测试，生产安全风险仍待处理。新脚本处于deploy/admin-preview路径，既有Admin Preview Acceptance工作流可能同时正常触发回归；只检查实际Run，不额外重跑。无业务/UI/数据库迁移或APP原图改动；实际源站安装或用户级部署仍须核验管理授权和安全访问门禁。若可行性失败先修复，成功后才评估目标机依赖清点、受控构建物及访问控制/管理员凭据交付、回滚；未完成不得对外开放。目标https://b.aikissgo.com/admin/尚未开通。

## AD-PREVIEW-02B1 首轮失败与最小修复
受测Commit `3c877aa9207d89cb75765113ee58c4811349358a`，[Runtime Proof Run 47469986049](https://github.com/2111854296/value-ecommerce/actions/runs/47469986049) completed/failure，Job 145515957102。APT包完整下载及解包成功（PHP8.3.6-0ubuntu0.24.04.14）；2026-12-05T02:52:08.7341481Z，PHP Startup pdo_mysql.so undefined symbol mysqlnd_get_client_info，退出码2。自定义php.ini缺少mysqlnd加载项，尚未进入MySQL原生程序测试。最小修复：检查mysqlnd.so存在，在PDO/MySQL前加载mysqlnd，并显式核验mysqlnd、PDO和pdo_mysql均已加载；不放宽其余数据库/FPM验收断言，不触碰业务或服务器。上次独立部署2/2成功及截图证据有效；本次并行回归Run 47469985989必须另行实时核对。不重复触发仍运行中的回归，修复提交后查询新Run和Job；源站未安装、管理授权未确认，公网后台尚未开通。
