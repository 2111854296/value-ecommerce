# APP API 覆盖清单（2026-12-10 初版）
基于 C 实际路由及源码核验；不把 UI fixture 或设计图当真实 API。前缀 /api/app/v1。正式已实现接口参数/字段见 [OpenAPI](../../../services/backend/contracts/consumer-app.openapi.json)。下表是初步覆盖，未实现项仅为需求，不能据此调用；A 最新模型和每页字段仍需逐项核实。
状态：R=真实实现（隔离测试，不代表生产可用）；F=fixture 非正式；M=缺路由；B=依赖业务/A；D=安全关闭。
| 页面/编号 | 方法及路径（相对前缀） | 数据/权限/分页/缺口 | 状态 |
|---|---|---|---|
| 首页、商城、搜索、B9-03 SKU、商品详情 | GET /products, /products/{id} | 静态 fixture，不是真实商品/SKU，待 A 可售谓词与价格库存媒体；搜索排序非数据库 | F/B |
| 分类 | GET /categories | 静态分类树，待公开分类契约 | F/B |
| 视频 | GET /videos, /videos/{id}, /videos/{id}/products | fixture 数组分页，需发布及媒体模型 | F/B |
| 任务 | 无 | 发布及奖励规则待 A；真实分页待做 | M/B |
| 我的、登录注册、设置退出 | POST /auth/register, /auth/login, /auth/logout; GET /auth/me | users/auth_credentials/auth_sessions，消费者会话，默认关闭，协议待确认 | R/B |
| 个人资料、设置 | 无专用 | 本人资料及偏好字段/隐私政策待确认 | M/B |
| B9-01/02 地址 | GET/POST /addresses; PATCH/DELETE /addresses/{id}; POST /addresses/{id}/default | user_addresses/defaults，认证本人，已验 CRUD/默认/归档；见 OpenAPI | R |
| 购物车、确认订单 | GET /cart; PATCH/DELETE /cart/items/{id}; POST /cart/stores/{store_id}/select, /cart/select-all, /cart/checkout-preview; DELETE /cart/selected | fixture，非持久、非真实金额，待商品及购物车权限 | F/B |
| 支付、支付结果 | GET /payments/preview, /payments/result; POST /payments/select-method, /payments/attempt | 固定503 CAPABILITY_DISABLED，无支付/成功/资金变更，5 HTTP已过 | D/B |
| 我的订单、详情 | GET /orders, /orders/{id} | orders/order_items/merchants/stores，认证 buyer_id，列表本批新增 page/page_size/total/truncated，排序 created_at/id DESC；详情 UUID；金额字符串；筛选日期待做；本批CI待验 | R |
| B9-04 订单代金券选择 | 无 | 核销及抵扣规则待 A | M/B |
| B9-05 物流详情 | 无 | 本人订单归属、物流来源待核实 | M/B |
| B9-06/07 评价/发表 | 无 | 公开评价与本人订单写入规则、审核及图片待 A | M/B |
| B9-08/09 售后记录/进度；申请售后 | 无 | 本人订单、真实退款状态、分页，禁止未批准退款 | M/B |
| B10-01 商品收藏 | 无 | 本人收藏、真实商品公开契约、唯一键与分页 | M/B |
| B10-02 店铺收藏 | 无 | 本人收藏、店铺公开契约、分页 | M/B |
| B10-03 浏览记录 | 无 | 本人记录、保留政策、真实日期分页 | M/B |
| B11-01/02 消息/通知 | 无 | 本人收件箱、已读权限、分页筛选 | M/B |
| B11-03/04 私信 | 无 | 会话成员权限、历史游标、发送规则 | M/B |
| B12-01/02/03/04 店铺首页/商品/分类/详情 | 无 | 公开店铺与商品投影、真实分页 | M/B |
| 贡献值总览/明细/规则 | 无 | 自身账户及账本、真实分页，不自定公式 | M/B |
| 代金券列表/详情/使用记录 | 无 | 真实实例及核销记录、分页，不读意向冒充余额 | M/B |
| 交易记录 | 无 | 自身真实资金记录，分页、日期范围 | M/B |
| 大牌点餐 | GET /food/categories, /food/stores, /food/menu/{id} | fixture，无正式渠道 | F/B |
| 本地生活 | GET /local-life/categories, /local-life/services | fixture，无正式公开服务 | F/B |
| 激励视频/扫码支付/商家入驻/礼包/客服 | 无 | 渠道资格政策及本人权限待 A | M/B |
| 功能预览 | 无 | 不得伪造成功 | B |
Cursor：支付接口处理503，禁止将状态参数视为成功；订单读取使用 page/page_size，total 为真实本人记录数，truncated 表示后续仍有记录。所有未实现接口不可显示正式成功。长列表统一服务端分页，后续补充已确认筛选及日期范围。当前清单并非完整逐字段验收。
