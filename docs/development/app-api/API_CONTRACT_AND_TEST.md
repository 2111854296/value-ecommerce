# 独立 APP API 规范、联调及 CI 验收

## 2026-12-06 消费者订单只读接口增补

- `GET /api/app/v1/orders`：需要消费者 Bearer 会话；所有者仅从服务端 session 推导，拒绝 query/body；只返回本人的订单 public_id、状态、金额、时间、商户/门店名和商品数，最多返回 100 项。
- `GET /api/app/v1/orders/{uuid}`：需要消费者 Bearer 会话；仅当 public UUID 属于当前消费者时返回金额/时间、商户/门店和 SKU 名称/数量/下单单价快照。其他用户订单及无效编号均为 404，避免枚举。响应 no-store。
- 本批真实 CI [Run 47643845461 / Job 146064124971](https://github.com/2111854296/value-ecommerce/actions/runs/47643845461/job/146064124971) 成功。使用合成消费者会话和订单，在隔离 MySQL 5.7.44 通过真实 ThinkPHP HTTP 验证：未登录 401、所有者列表/详情成功、另一账号看不到/不能读详情、查询参数拒绝、默认关闭 503；PHP/OpenAPI lint、现有地址/鉴权及 A 边界回归同时通过。该接口仍未部署生产。
- H5 请求层在浏览器端缺少 `uni.request` 时使用 `fetch`，令浏览器版 H5 可调用独立 C API。Node 9 项测试、H5 构建由 APP CI Job 146064125178 通过。公网当前 API path 未部署，所以本地/H5 可用不能推导生产可登录。

当前实现并真实验证的 C 契约见 services/backend/contracts/consumer-app.openapi.json。健康 GET /api/app/v1/health 返回 {"data":{"status":"ok","service":"consumer-api"}} + Cache-Control: no-store；查询参数返回 422 VALIDATION_ERROR。注册 POST /auth/register 接受严格 JSON login/password（注册密码 8–72 字节），只创建普通 users/auth_credentials，不赋角色；重复 login 返回 409。POST /auth/login 返回 8 小时随机 Bearer token；数据库只存 token SHA-256、portal=consumer。GET /auth/me 仅返回 session 对应 public_id；POST /auth/logout 撤销当前 session。账户和个人地址接口默认由 CONSUMER_AUTH_ENABLED 关闭，未启用返回 503 CAPABILITY_DISABLED。未认证/错误 portal/过期/撤销 token 返回 401，注入查询参数或字段返回 422，限流返回 429。账号自助注册已获用户确认，但服务协议/隐私政策版本和同意存证尚未实现，因此功能保持默认关闭。A 的 /api/v1/health 与 /api/v1/auth/me 只用于旧路由及 token 隔离回归，不属于 C API。未知 C 路径由 A miss 返回 404。

## 已实现：个人收货地址（C-03 子项）
- `GET/POST /api/app/v1/addresses`：查询当前用户未归档地址、创建地址；默认每页最多 100 条并返回 truncated 标记。`PATCH/DELETE /api/app/v1/addresses/{id}`：部分更新、软归档；`POST /api/app/v1/addresses/{id}/default`：切换默认地址。资源所有者只从 consumer session 推导，所有 SQL 同时按 user_id 限定；无 user_id 请求字段，不返回其他用户的存在性，未知字段拒绝。地址响应包含必要收件信息，调用端需按个人数据处理。
- 使用 A 候选迁移 016 的 `user_addresses` 与 `user_address_defaults`，本次 CI 在一次性 MySQL 5.7.44 测试库完整执行既有迁移 001–015 后再执行候选 016；不代表这些候选已在生产应用。默认切换与编辑/归档通过锁定用户行和事务串行化；删除采用 `archived_at` 软归档并移除默认指针，因没有获批的数据保留/物理删除政策，代码不擅自物理擦除。
- C 地址实现提交 `b160ed2fce0efc0027f321e5580fa271d84e2efb`，[最终修正 SHA 52d7043ec9975dabe5e7a1bc310c26720af617f5 的 Run 47634063139 / Job 146032973778](https://github.com/2111854296/value-ecommerce/actions/runs/47634063139/job/146032973778) 成功。上游同步文档期间 Run 47633932358 揭示测试断言未考虑两个并发默认切换中任一个都可能获胜；修正后按实际赢家校验软归档语义。最终真实 HTTP：健康 5、认证默认关闭 4、认证/地址启用 58 次；覆盖双账号隔离、越权更新/删除、字段校验、并发默认切换、软归档和默认指针清理。数据库检查确认 2 条地址归档保留且无默认记录；OpenAPI 3 校验、PHP lint、ThinkPHP 8.1.4、MySQL 5.7.44 通过。

## 1. HTTP 与字段
- 公开 GET 仅健康、已批准首页/商品/内容；其他默认需要 consumer token。HTTPS Authorization: Bearer <token>，不在 URL 或日志传递；token 高熵、仅 hash 存储、有效期与撤销、重新查询当前用户及消费者权限。管理员/商家/服务商会话在 C 一律拒绝，C token 在 A 也拒绝。登录、注册、找回密码、敏感变更限流/防枚举；安全哈希与密码策略核实 A 技术规范。验证码/外部身份、账户规则未批准时关闭对应功能；不自动创建特权角色。
- GET 分页可参考 A 的 page/page_size，C 在 OpenAPI 明确默认、上限、稳定排序、total/空列表等字段；参数、请求体严格白名单，未知字段 422。所有 ID 和大整数在 JSON 使用字符串（内部转换前严格范围检查），金额定点字符串，UTC ISO 时间；不将贡献值当金额；空、未知、未登录、不可用分别表达。
- 401 未认证/无效 token，403 权限拒绝，404 未找到或外租户资源（不要泄露存在性），409 幂等/版本/状态冲突，422 请求校验，429 限流，503 模型/能力未启用或依赖不可用，500 内部异常不回传 SQL/堆栈。实际 code、状态、可重试规则按每个接口在 OpenAPI 固化。
- POST 关键写入（订单、任务候选等）使用明确幂等键、服务端请求指纹、作用域；同键不同内容冲突，原请求结果可重放，不能重复账务或库存。请求幂等头/body 统一约定并由服务端验证，若 A 已有 key 形态需适配而非绕开。 

## 2. 联调交付物
每个接口提供 method/path、匿名/认证、参数与 body schema、返回字段/示例、枚举、错误码、分页、所需表/最小迁移、服务调用与授权、幂等、未完成门禁、实际测试编号。OpenAPI 真实响应逐条校验，不能只做 JSON 语法。用合成用户 A/B 与不同商家、门店、SKU、订单、过期/撤销会话构造测试；不上传客户数据或凭据。B/APP 通过公开契约及环境配置对接，不直接读数据库，不借管理员登录；未完成按钮明确不可用。禁止把 UI 预览/静态图当联调成功。

## 3. 最小 CI 门禁
已建立独立 C workflow .github/workflows/consumer-api.yml，仅触发 C 分支与 API/迁移相关路径。Run 47633131992 / Job 146030029538 对 OpenAPI 3、ThinkPHP 真实 HTTP 与隔离 MySQL 5.7.44 做验证：实际创建独立库，顺序执行 A 的迁移 001–015 和候选 016，CI 账号仅获得所需表权限，测试 C 认证、地址所有者隔离、默认并发、归档、token portal 隔离及 session 存储。C-01A HTTP 5 请求；默认关闭 4 请求；认证/地址启用态 58 请求；另验凭证/会话仅存哈希、撤销写入、无角色分配、地址归档和默认指针。其他迁移/候选仍未覆盖；本次加载候选仅限隔离 CI 库，不表示生产升级。不修改 A 原回归 Job，不在 C 调用源站 runner、生产部署/密钥。
- 鉴权（C-01B 已通过）：双消费者、跨 portal token、未登录、错误密码、过期/退出、撤权、限流、并发会话、请求体角色注入。
- 资源与商品：匿名合法读取、未上架/草稿拒绝、跨租户/跨用户、分页、参数边界、精确金额、大 ID、图片路径、空态/503。
- 写入：地址默认、购物车/收藏唯一性、重放与冲突、独立 DB 连接并发、回滚前后快照；订单库存/支付/账本门禁不得绕过；其他用户和 A 数据不受影响。支付、奖励、真实第三方默认关闭；测试只用隔离合成回执/数据，不假造正式审批。
- 安全：SQL 参数绑定、越权、请求大小、字段泄露、CORS/缓存及重放、日志脱敏；压测需记录实际环境/数据规模/并发/结果，不设虚构 TPS。
- 每批必须提供实际受测 SHA、Run/Job ID、结果数量与真实日志摘要、失败原因、未验证项；截图等仅留 Artifact 链接；不得宣称 UI、真机、生产发布验收。

