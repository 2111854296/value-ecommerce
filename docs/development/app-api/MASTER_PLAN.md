# C 线路：消费者 APP API 总体研发计划

## 2026-12-14 当前交付基准（仅文档调整）
以 [V1.1交付路线](../RELEASE_ROADMAP_V1.1.md) 为准。优先小程序商城真实交易API：实时检查CI，核对A-CATALOG-01B/02与03A实际受测契约，优先真实目录及购物车、结算下单、支付回调和履约退款；复用已有个人地址、订单、物流、售后等接口，缺失能力保持安全关闭。权益依正式规则与合规门禁；外部生态及非必要IM后置。Cursor负责消费者前端及授权发布。 历史记录保留；旧“APP最后开发”顺序不再适用。未改变实现或测试状态。

## C 线首页还原最新验收记录

2026-12-07 C-HOME-UI-01–03：已测提交 `b4556069659935648aeb6dbfbc0a17ac6db10e62`，[CI 47793122596](https://github.com/2111854296/value-ecommerce/actions/runs/47793122596)，APP Job 146540092067、API Job 146540092477 均成功。10 张独立参考稿裁切 WebP 已接入且仓库 Blob SHA 全部匹配；九种 Chromium 尺寸布局断言通过，[截图证据 Artifact 16047827802](https://github.com/2111854296/value-ecommerce/actions/runs/47793122596/artifacts/16047827802)。人工视觉对比、真实商品方图验收、独立 SHA-256 回读尚待完成；不得宣称像素一致。最新候选尚未发布；现有发布工作流仅 workflow_dispatch，当前连接器不提供 dispatch，保留权限及回滚。旧线上已验证版本 67f5d63 / Run 47644133744；生产商品 API 仍待 A 线 #1，不用假数据。下一步审查截图后经授权手动发布 C 分支，再核验公网版本及页面。


## 1. 来源与范围
用户要求 APP 请求路由不与后台混用，Codex 单独实施。以 A 737ede27fed9fd70b77e67e37c73ef0f66aca66a 的数据库/业务源码与 B 8a4bb80c781f27b3dee273e4c2584a3489424223 的 UI 需求为同步基准（详见 README）。A 负责统一 SQL、公共业务和管理端；B 负责 UI；C 负责消费者 API、契约、接口自动化。消费者 UI 与 C API 后续联调由项目负责人统一安排，不将预览数据当真实数据。

技术：ThinkPHP 8.1.x / PHP 以仓库 composer.lock 与 CI 为准；MySQL 5.7.44 兼容，InnoDB、utf8mb4、UTC、严格 SQL，前后端分离。APP uni-app 通过 HTTPS JSON 请求。现有 A 端 API 仍 /api/v1/admin、merchant、provider 及 auth，不修改其权限或路径。

## 2. 结构（C 设计约定，待实现验证）
- services/backend/src/route/consumer.php：独立 route 声明，仅 /api/app/v1/；先阅读实际 ThinkPHP 加载机制，避免重复自动加载；若必须挂载，仅在原入口增加一次明确 include，并保留所有旧路由、miss 及访问控制。
- services/backend/src/app/consumer/：按 Auth、Home、Catalog、Cart、Order、Account、Engagement、Support 模块拆分控制器、校验、消费者会话中间层及适配器；按项目真实 autoload 配置决定命名空间，禁止未经验证宣称可用。
- services/backend/contracts/consumer-app.openapi.json（或可分模块并有总入口）：C 自有 OpenAPI；services/backend/tests/consumer/：独立测试。
- 共享 A 的 PDO/配置、商品订单库存和账本领域服务，不能通过 HTTP 调用管理端、模拟管理员或从 APP 直连数据库。A 仅内部服务的技术操作不是已获消费者调用授权。
- 建议独立部署入口/网关路由及最小 DB 账号；可以共用 ThinkPHP 工程和同一业务数据库。生产域名、运行进程分离策略及权限需要另行批准和部署验收，当前只确认 URL/代码/鉴权边界，不承诺已上线。
- 消费者凭证和会话仅消费者上下文有效；不接受 A 三端 token。用户确认账号密码自助注册；C-01B 已复用现有 users/auth_credentials/auth_sessions，无 schema 变更、无角色赋权，且默认通过 CONSUMER_AUTH_ENABLED=0 关闭。密码重置、短信/邮箱验证及跨多机共享限流仍未实现。今后公共表变更仍须 A 审定。

## 3. 功能交付
完整页面矩阵见 FUNCTION_API_MATRIX；数据库实际表见 DATABASE_SYNC；代码现有语义及业务阻塞见 BUSINESS_LOGIC。先只读/认证基础，再消费者自有资料和购物流程，再核心业务。所有未确认支付、贡献值、券、职级、激励、礼包、外部渠道只可交付安全关闭、真实只读或有明确边界的候选，不自行定义公式或承诺收益。

## 4. 阶段与验收
C-01 独立路由/会话与隔离；C-02 首页/商品；C-03 账户/地址/收藏/购物车；C-04 订单草稿及履约查询；C-05 支付与售后（政策/授权门禁；售后申请/撤回、评价、发票申请/取消已交付候选；确认收货复用 A receive 默认关闭，`5d10d4e` CI 已通过）；C-06 贡献值、券（账户/draft 意向候选）、会员职级；C-07 任务（只读+未核验提交）、短视频元数据（播放地址关闭）和激励；C-08 消息/私信（读+成员发送候选）、点餐、本地生活、扫码、入驻、礼包、客服；C-09 OpenAPI、全量安全、并发、性能、联调移交。A 依赖见 A_LINE_DEPENDENCIES。具体任务见 NEXT_TASKS。每批真实 CI 通过后记录证据，失败修复重测，正在运行不重复提交。不要把 45 天总目标改成新的承诺。C 不标记 A/B 或整体项目完成。

最新功能矩阵见 FUNCTION_API_MATRIX / CAPABILITY_MATRIX（111 路由；Vite 放行 `32934f5` / Run 50280562524 success）。A 对照 HEAD：`012be12`。支付/奖励/CDN 签名仍门禁。无阻塞 C 收口见 FINAL_ACCEPTANCE_C。

## 5. 未获授权
基础账号密码自助注册已由用户于 2026-12-06 确认并在 C-01B 实现；短信/邮箱验证、密码找回/改密、服务协议与隐私政策版本及同意存证尚未确认或实现。正式公开商品状态/投影需要 A 给出已验证来源。订单跨店拆单、配送及运费、支付渠道/币种、优惠/退货、券核销/转赠、贡献值计量与政策、职级升级、推荐分佣、广告有效观看及发放、短视频审核发布及版权、合作点餐渠道、地理位置权限、商家准入材料、礼包资格、客服渠道：必须由负责人在受控渠道确认。公开仓库仅存功能边界与脱敏技术文档，不存保密政策正文、真实客户数据或凭据。待确认场景不得产生真实资金、账务、发放或外部请求。
