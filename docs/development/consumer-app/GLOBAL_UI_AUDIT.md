# 消费者 APP 全站 UI 审计表（GLOBAL-UI-02）

分支：`dev/c-app-api`。状态：`pending` 待改 / `in_progress` 整改中 / `done` 本批已验 / `blocked` 接口或政策阻塞 / `na` 不适用。

图例：Tab=全局五栏；Nav=顶栏固定；Sticky=分类/筛选固定；Pager=记录分页；More=触底加载；ScrollRestore=返回恢复滚动。

| 路由 | 页面 | Tab | Nav固定 | Sticky | 分页 | 列表状态 | 整改 | 证据 |
|---|---|---|---|---|---|---|---|---|
| pages/home/index | 首页 | Y | Y 品牌顶在 #nav | 搜索随顶栏 | — | 部分 | in_progress | 布局已迁 AppPageLayout；视觉未验收 |
| pages/mall/index | 商城 | Y | Y 品牌顶+搜索 | — | 缺口：无 has_more，未做假分页 | AppListState | in_progress | 布局已迁，视觉未验收 |
| pages/video/index | 视频 | Y | Y 品牌顶 | Y 频道 | More | AppListState | done | `.visual-evidence/global-ui-02/video-*` |
| pages/tasks/index | 任务 | Y | Y 品牌顶 | Y 分段 | na 静态任务 | AppListState 已完成空态 | in_progress | 布局已迁，视觉未验收 |
| pages/mine/index | 我的 | Y | Y 品牌顶在 #nav | — | — | — | in_progress | 布局已迁 AppPageLayout；视觉未验收 |
| pages/category/index | 分类 | N | Y AppNavBar | — | 缺口：类目树无 has_more | AppListState | in_progress | 布局已迁；左右栏仍内滚；视觉未验收 |
| pages/search/index | 搜索 | N | Y 检索条在 AppNavBar | Y 排序 | More（total，无 has_more 字段） | AppListState | in_progress | 布局已迁；视觉未验收 |
| pages/detail/index | 商品详情 | N | Y AppNavBar | — | — | 原状态文案 | in_progress | #footer 购买；视觉未验收 |
| pages/reviews/index | 评价 | N | Y AppNavBar | 筛选在摘要卡内 | More（原 has_more） | 原空/错态 | in_progress | 触底沿用原分页；视觉未验收 |
| pages/write-review/index | 发表评价 | N | Y AppNavBar | — | — | AppListState | in_progress | #footer 提交；视觉未验收 |
| pages/cart/index | 购物车 | N | Y AppNavBar | — | — | AppListState | in_progress | #footer 结算；视觉未验收 |
| pages/confirm/index | 确认订单 | N | Y AppNavBar | — | — | AppListState | in_progress | #footer 提交；视觉未验收 |
| pages/order-voucher/index | 选券 | N | Y AppNavBar | — | — | 原空/错态 | in_progress | #footer 确认；视觉未验收 |
| pages/pay/index | 支付 | N | Y AppNavBar | — | — | AppListState | in_progress | #footer 支付；视觉未验收 |
| pages/result/index | 支付结果 | N | Y AppNavBar | — | — | 原核验态 | in_progress | 成功图标仍只看服务端确认；视觉未验收 |
| pages/orders/index | 订单列表 | N | Y AppNavBar | Y 状态/搜索 | More（truncated，无 has_more） | AppListState | done | 布局已迁 AppPageLayout |
| pages/order/index | 订单详情 | N | Y AppNavBar | — | — | 原加载/失败 | in_progress | #footer 仅有操作时出现；视觉未验收 |
| pages/logistics/index | 物流 | N | Y AppNavBar | — | Pager（shipments/events） | 原空/错态 | done | B9-05 真实 API；多包裹；证据 `.visual-evidence/logistics/b9-05-logistics-real.png` |
| pages/after/index | 申请售后 | N | Y AppNavBar | — | — | 原资格态 | in_progress | #footer 提交；视觉未验收 |
| pages/after-sales-records/index | 售后记录 | N | Y AppNavBar | Y state | Pager（total） | AppListState 首屏 | done | B9-08 真实 API；金额字符串；证据 `.visual-evidence/after-sales-records/b9-08-after-sales-records-real.png` |
| pages/after-sales-progress/index | 售后进度 | N | Y AppNavBar | — | Pager（events） | 原查询态 | done | B9-09 真实 API；不解释到账；证据 `.visual-evidence/after-sales-progress/b9-09-after-sales-progress-real.png` |
| pages/favorites/index | 商品收藏 | N | Y AppNavBar | Y 商品/店铺 | More | AppListState | done | 布局已迁 AppPageLayout |
| pages/store-favorites/index | 店铺收藏 | N | Y AppNavBar | Y 商品/店铺 | More | AppListState | done | 布局已迁 AppPageLayout；进入店铺接通 B12-01 |
| pages/store/index | 店铺首页 | N | Y AppNavBar | 搜索分类吸顶 | More | AppListState | done | B12-01；收藏同源 B10-02；联系店铺 B11；分类→B12-03；信息→B12-04 |
| pages/store-products/index | 店铺商品列表 | N | Y AppNavBar | 搜索/分类/排序固定 | More | AppListState | done | B12-02；复用 StoreProductGrid；支持 category_id |
| pages/store-categories/index | 店铺分类 | N | Y AppNavBar | Y 全部商品 | 树完整无伪分页 | AppListState | done | B12-03；左右独立滚动；证据 `.visual-evidence/store-categories/` |
| pages/store-info/index | 店铺信息 | N | Y AppNavBar | — | 单店无强制分页 | AppListState | done | B12-04；#footer 联系店铺；证据 `.visual-evidence/store-info/` |
| pages/faq/index | 常见问题 | N | Y AppNavBar | Y 搜索/分类 | More | AppListState | done | B13-02；入口 B7-03；证据 `.visual-evidence/faq/` |
| pages/video-detail/index | 视频详情 | N | Y AppNavBar | — | — | AppListState | done | B14-01；16:9；无奖励伪造；证据 `.visual-evidence/b14-core/` |
| pages/task-detail/index | 任务详情 | N | Y AppNavBar | — | — | AppListState | done | B14-02；#footer 按权限；不推断奖励 |
| pages/task-records/index | 任务完成记录 | N | Y AppNavBar | Y 状态 | Pager（total） | AppListState | done | B14-03；提交≠完成 |
| pages/transaction-records/index | 交易记录 | N | Y AppNavBar | Y 状态 | Pager（total） | AppListState | done | B14-04；支付/退款分栏 |
| pages/transaction-detail/index | 交易详情 | N | Y AppNavBar | — | — | AppListState | done | B14-05；未确认不显示支付成功 |
| pages/merchant-progress/index | 入驻进度 | N | Y AppNavBar | — | — | AppListState | done | B14-06；身份脱敏；不推断审核结论 |
| pages/forgot-password/index | 找回密码 | N | Y AppNavBar | — | — | AppListState | done | B15-02；#footer；写禁用；证据 `.visual-evidence/b15-account/` |
| pages/change-password/index | 修改密码 | N | Y AppNavBar | — | — | AppListState | done | B15-03；#footer；写禁用；不回显密码 |
| pages/change-phone/index | 更换手机号 | N | Y AppNavBar | — | — | AppListState | done | B15-04；#footer；脱敏；写禁用 |
| pages/security/index | 账户与安全 | N | Y AppNavBar | — | — | AppListState | done | B15-05；入口改密/换绑/注销 |
| pages/delete-account/index | 账号注销 | N | Y AppNavBar | — | — | AppListState | done | B15-06；#footer；写禁用；禁止伪造成功 |
| pages/agreement/index | 用户协议 | N | Y AppNavBar | — | — | AppListState | done | B15-07；未发布空正文 |
| pages/privacy/index | 隐私政策 | N | Y AppNavBar | — | — | AppListState | done | B15-08；未发布空正文 |
| pages/about/index | 关于我们 | N | Y AppNavBar | — | — | AppListState | done | B15-09；版本对齐；协议入口 |
| pages/food-brand/index | 大牌点餐品牌详情 | N | Y AppNavBar | — | — | AppListState | done | B16-01；#footer 下单禁用；证据 `.visual-evidence/b16-home/` |
| pages/local-merchant/index | 本地生活商家详情 | N | Y AppNavBar | — | — | AppListState | done | B16-02；无虚构评分距离；预约禁用 |
| pages/local-service/index | 本地生活服务详情 | N | Y AppNavBar | — | — | AppListState | done | B16-03；购买/预约/核销禁用 |
| pages/reward-records/index | 激励视频观看记录 | N | Y AppNavBar | Y 状态 | Pager（total） | AppListState | done | B16-04；观看≠奖励 |
| pages/gift-detail/index | 礼包详情 | N | Y AppNavBar | — | — | AppListState | done | B16-06；领取禁用 |
| pages/gift-records/index | 我的礼包记录 | N | Y AppNavBar | Y 状态 | Pager（total） | AppListState | done | B16-07；禁模拟领取 |
| pages/faq-detail/index | 问题详情 | N | Y AppNavBar | — | 单篇 | AppListState | done | B13-03；纯文本；证据 `.visual-evidence/b13-support/` |
| pages/feedback/index | 意见反馈 | N | Y AppNavBar | — | — | AppListState | done | B13-04；#footer 提交；adaptKeyboard；预览写入 confirmed=false |
| pages/feedback-records/index | 我的反馈 | N | Y AppNavBar | Y 状态 | Pager（total） | AppListState | done | B13-05；可见 AppPagination |
| pages/feedback-detail/index | 反馈详情 | N | Y AppNavBar | — | 时间线接口字段 | AppListState | done | B13-06；#footer 返回；回复标 preview |
| pages/browsing-history/index | 浏览记录 | N | Y AppNavBar | — | More | AppListState | done | 布局已迁 AppPageLayout |
| pages/messages/index | 消息中心 | N | Y AppNavBar | Y 分类 | More | AppListState | done | Batch2 迁 AppPageLayout |
| pages/notification/index | 通知详情 | N | Y AppNavBar | — | — | AppListState | done | 布局已迁 AppPageLayout |
| pages/message-chats/index | 私信会话 | N | Y AppNavBar | Y 筛选 | More | AppListState | done | Batch2 迁 AppPageLayout |
| pages/message-chat/index | 私信聊天详情 | N | Y AppNavBar | N | 向上历史 | AppListState | done | B11-04；footer 输入栏；adaptKeyboard |
| pages/contribution/index | 贡献值 | N | Y AppNavBar | — | — | AppListState | in_progress | 顶栏固定，余额随正文滚；视觉未验收 |
| pages/ledger/index | 贡献明细 | N | Y AppNavBar | Y 分类 | Pager（total/truncated） | AppListState | in_progress | 页码替换当前页；视觉未验收 |
| pages/rules/index | 规则说明 | N | Y AppNavBar | — | — | 原加载/失败 | in_progress | 说明随正文滚；视觉未验收 |
| pages/coupons/index | 代金券 | N | Y 特殊顶+AppNavBar | Y 状态 | More（truncated） | AppListState | in_progress | 浏览型仍触底；视觉未验收 |
| pages/coupon/index | 券详情 | N | Y AppNavBar | — | — | 原加载/失败 | in_progress | 券面随正文滚；视觉未验收 |
| pages/usage/index | 券使用记录 | N | Y AppNavBar | Y 状态 | Pager（total/truncated） | AppListState | in_progress | 页码替换当前页；视觉未验收 |
| pages/account/index | 注册登录 | N | Y AppNavBar | — | — | — | done | B15-01 复用 B8；#footer；协议未发布不可注册；证据 `.visual-evidence/b15-account/` |
| pages/profile/index | 个人资料 | N | Y AppNavBar | — | — | — | in_progress | 固定顶+滚动正文；视觉未验收 |
| pages/settings/index | 设置 | N | Y AppNavBar | — | — | — | done | B15 接通安全/隐私/关于；无 TabBar |
| pages/addresses/index | 地址列表 | N | Y AppNavBar | — | 缺口：无分页字段 | AppListState | in_progress | #footer 新增；视觉未验收 |
| pages/addresses/edit | 地址编辑 | N | Y AppNavBar | — | — | AppListState | in_progress | #footer 保存；视觉未验收 |
| pages/food/index | 大牌点餐 | N | Y AppNavBar+搜索 | 分类随列表 | More（truncated） | 原空/错态 | in_progress | 已隐藏 TabBar；未假分页；视觉未验收 |
| pages/local-life/index | 本地生活 | N | Y AppNavBar+定位搜索 | 分类随列表 | More（truncated） | 原空/错态 | in_progress | 已隐藏 TabBar；未假分页；视觉未验收 |
| pages/reward-video/index | 激励视频 | N | Y AppNavBar | — | — | 待接入禁用 | in_progress | 已隐藏 TabBar；未接广告/发奖；视觉未验收 |
| pages/scan-pay/index | 扫码支付 | N | Y AppNavBar | — | — | 待接入禁用 | in_progress | 已隐藏 TabBar；不发起交易；视觉未验收 |
| pages/merchant-join/index | 商家入驻 | N | Y AppNavBar+横幅 | — | — | 待接入禁用 | in_progress | 横幅在 #nav；不提交申请；视觉未验收 |
| pages/gifts/index | 礼包 | N | Y AppNavBar+横幅 | — | — | 待配置占位 | in_progress | 横幅在 #nav；不模拟领取；视觉未验收 |
| pages/support/index | 客服 | N | Y AppNavBar+横幅 | — | — | 在线/工单待接入 | done | 横幅在 #nav；FAQ/意见反馈已接通 B13；在线客服仍禁用 |
| pages/unavailable/index | B17 公共状态 | N | Y AppNavBar | — | — | AppGlobalState | done | kind=unavailable/network/session/access/maintenance；证据 `.visual-evidence/b17-global/` |

## 批次记录

### B17 全站公共状态（2026-12-11）

- 新增：`AppGlobalState` / `AppUpdateDialog` / `AppGlobalHost` / `utils/global-state.js` / `useApiGlobalState`
- 复用 `pages/unavailable`（`?kind=`），不新增重复异常路由；更新为弹窗
- 真实 API 分类：`CAPABILITY_DISABLED`→未开放；网络/401/403/MAINTENANCE 分态；未知≠未开放
- 支付写保护 `beginWriteGuard`；401 清凭据并广播会话态，不自动重放写请求
- 物流/售后记录/售后进度致命错误改挂 `AppGlobalState`
- H5 Playwright：五态页 + 普通/强制更新弹窗 `ok=true`；证据 `.visual-evidence/b17-global/`
- 正式版本检查 / 维护专用码 API 仍缺，更新弹窗仅可信载荷触发；真机人工视觉待完成

### Batch 1 — 基础设施 + 视频页（2026-12-10）

- 新增：`AppPageLayout` / `AppNavBar` / `AppListState` / `AppPagination` / `usePagedList` / `app-tokens.css`
- 视频页：顶栏+频道固定，仅列表滚动；TabBar 固定；频道切换重置分页；触底/加载更多；返回保留列表数据；列表状态统一
- Fixture：`has_more` + 多样例页；`preview=true`，非正式媒资
- 本地 H5 Playwright：`layoutOk=true`，`behaviorOk=true`；推荐 20 条→加载更多 24 条；好物带货 6 条；滚动后 hero/channels top 不变
- 证据目录：`apps/consumer-app/.visual-evidence/global-ui-02/`
- 阻塞：正式视频发布接口（C-07）；播放地址未开放

### 商城 / 任务布局（2026-12-10）

- 商城、任务迁入 `AppPageLayout`：品牌顶固定；任务分段在 `#sticky`；列表在唯一滚动区；去掉页内第二套 TabBar
- 商城加载/失败/空态改用 `AppListState`。商品列表响应无 `has_more`，仍 `page_size=12`，未做触底分页
- 任务「已完成」空态改用 `AppListState`。待完成仍是页面静态说明，任务服务未接入
- 消息铃铛改为进入 `/pages/messages/index`
- 视觉对照与多宽度验收未完成，状态保持 `in_progress`

### 二级列表布局（2026-12-10）

- 商品收藏、店铺收藏、浏览记录、订单列表、通知详情迁入 `AppPageLayout` + `AppNavBar`（`showTabBar=false`）+ `AppListState`
- 收藏切换与订单状态/搜索在 `#sticky`；列表只在默认滚动区；管理底栏用 `#footer`，返回先退出管理
- 订单继续用响应里的 `truncated` 触底加载，未新增 `has_more` 或假分页
- 通知详情保留「仅查询成功且契约要求时才标记已读」

### 记录页与交易页布局（2026-12-10）

- 贡献明细、代金券使用记录、售后记录改为 `AppPagination`：只展示当前页，上一页/下一页走原 `page` / `page_size`；使用响应里的 `total`、`truncated` 或 `has_more`，没有这些字段时不启用下一页
- 购物车、确认订单、支付、发表评价、地址列表、地址编辑的底栏改到 `AppPageLayout` `#footer`；二级页 `showTabBar=false`
- 搜索保留触底加载：响应用 `total`（无 `has_more` 字段）。分类接口是类目树，没有 `has_more`，未做加载更多
- 贡献值、我的代金券、设置、个人资料、注册登录改为固定 `AppNavBar` + 唯一滚动区。代金券列表仍按 `truncated` 触底，不改成记录分页
- 视觉对照与多宽度验收未完成，以上页面保持 `in_progress`

### 剩余二级页与首页/我的（2026-12-10）

- 首页、我的：品牌区放进 `AppPageLayout` `#nav` 并 `showTabBar`；正文只在布局滚动区。首页长渐变留在滚动内容上
- 商品详情、订单详情、申请售后、售后进度、物流、选券：`AppNavBar` + 唯一滚动区；购买/操作/提交放进 `#footer`；二级页 `showTabBar=false`
- 评价：触底继续用原 `has_more`，筛选留在摘要卡内
- 支付结果、规则说明、券详情：固定 `AppNavBar`，结果与说明随正文滚；支付成功图标仍只在服务端确认后出现
- 大牌点餐、本地生活：去掉误显示的五栏；搜索/定位在 `#nav`；列表触底仍看 `truncated`
- 激励视频、扫码支付、商家入驻、礼包、客服：固定顶栏，保持待接入禁用，不补假接口
- 视觉对照与多宽度验收未完成，以上页面保持 `in_progress`

## 接口缺口（不假分页）

| 能力 | 现状 | 说明 |
|---|---|---|
| 正式视频发布目录 | 预览 fixture | 无正式媒资/播放地址 |
| 私信会话正式契约 | UI fixture | B11-03 预览；未改 C 后端 |
| 私信聊天详情正式契约 | UI fixture | B11-04 预览；`before_id` 向上分页；未改 C 后端；不伪造在线/已读 |
| 店铺首页正式契约 | UI fixture | B12-01 预览；未改 C 后端；详情后续 B12 |
| 店铺商品列表正式契约 | UI fixture | B12-02 预览；未改 C 后端；已支持 category_id |
| 店铺分类正式契约 | UI fixture | B12-03 预览；完整树无伪分页；未改 C 后端 |
| 店铺信息正式契约 | UI fixture | B12-04 预览；仅公开字段；未改 C 后端 |
| 常见问题正式契约 | UI fixture | B13-02/03 预览；示例非正式政策；未改 C 后端 |
| 意见反馈正式契约 | UI fixture | B13-04/05/06 预览；POST `confirmed=false`；禁止冒充正式成功/处理结果 |
| 视频播放详情正式契约 | UI fixture | B14-01 预览；无正式播放源；观看≠奖励 |
| 任务详情/完成记录正式契约 | UI fixture | B14-02/03 预览；提交≠完成；奖励未核验 |
| 交易记录/详情正式契约 | UI fixture | B14-04/05 预览；未确认不显示支付成功 |
| 商家入驻进度正式契约 | UI fixture | B14-06 预览；不泄露身份原文；不推断审核结果 |
| 账户安全中心/改密/换绑/注销/验证码 | UI fixture | B15 预览；`writes_enabled=false`；写拒绝；禁止伪造成功 |
| 用户协议/隐私政策正式正文 | UI fixture | B15-07/08；`published=false` 空正文；禁止编造条款 |
| 关于页主体/备案资料 | UI fixture | B15-09；版本可对齐构建；主体/联系/ICP 未确认留空 |
| 大牌点餐品牌/菜单下单 | UI fixture | B16-01；下单关闭；无价格/门店可用性承诺 |
| 本地生活商家/服务详情 | UI fixture | B16-02/03；无虚构距离评分；预约核销购买关闭 |
| 激励视频观看记录 | UI fixture | B16-04；观看≠奖励到账；可见分页 |
| 扫码支付交易渠道 | UI fixture（复用交易详情） | B16-05；扫码渠道展示；未确认不显示成功；不重发支付 |
| 礼包详情/领取记录 | UI fixture | B16-06/07；领取关闭；禁模拟领取；可见分页 |
| 商品正式目录 | A 线 #1 阻塞 | 不可草稿冒充；列表响应无 `has_more`，商城保持 `page_size=12` |
| 任务服务 | 未接入 | 待完成列表为页面静态说明，已完成仅空态；不伪造完成记录 |
| 搜索商品目录 | 响应有 `total`，无 `has_more` | 搜索沿用 `total` 判断下一页；正式目录仍受 A 线 #1 阻塞 |
| 商品分类 | 类目树，无 `has_more` | 未做商品加载更多 |
| 收货地址列表 | 现有列表接口无分页字段 | 未做假分页 |
