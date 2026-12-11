# 消费者 APP 全局 UI 规范（GLOBAL-UI-02）

适用：`apps/consumer-app` 全部现有与新增页面。与 [UI Skill](../../../.agents/skills/value-ecommerce-ui/SKILL.md)、[设计变量](../../../.agents/skills/value-ecommerce-ui/references/design-tokens.md)、[移动布局](../../../.agents/skills/value-ecommerce-ui/references/mobile-layout-media.md) 一并强制执行。

## 必须遵守

1. 页面骨架使用 `AppPageLayout`：系统顶安全区 → 固定导航 → 可选吸顶筛选 → **唯一**滚动内容区 → 可选固定底栏 → 系统底安全区。
2. 顶部导航不随内容滚走；禁止整页与内部双滚动。
3. 仅首页/商城/视频/任务/我的显示 `AppTabBar`（Global-TabBar-V2）；二级/三级必须隐藏原生与自定义五栏。
4. 自定义布局以 **750rpx** 为设计基准（`--or` / `--vr`）；触控 ≥48 逻辑单位。
5. 颜色/圆角/间距优先使用 `src/styles/app-tokens.css` 语义变量；不复制冲突样式。
6. 列表状态统一 `AppListState`；记录类分页用 `AppPagination`；浏览型用 `usePagedList` 触底加载。
7. 返回列表须恢复筛选、已加载数据、分页与滚动位置；敏感缓存按账户隔离并在退出清理。
8. 禁止伪造业务数据、假分页掩盖无分页接口、擅自改 C 后端契约。

## 组件入口

| 能力 | 路径 |
|---|---|
| 页面骨架 | `src/components/AppPageLayout.vue` |
| 二级导航 | `src/components/AppNavBar.vue` |
| 列表状态 | `src/components/AppListState.vue` |
| **B17 公共状态卡** | `src/components/AppGlobalState.vue` |
| **B17 更新弹窗** | `src/components/AppUpdateDialog.vue` |
| **B17 全局宿主** | `src/components/AppGlobalHost.vue`（经 AppPageLayout 挂载） |
| **B17 分类/写保护** | `src/utils/global-state.js` |
| **B17 页面 composable** | `src/composables/useApiGlobalState.js` |
| 记录分页器 | `src/components/AppPagination.vue` |
| 分页状态机 | `src/composables/usePagedList.js` |
| 五栏 | `src/components/AppTabBar.vue` |
| 语义变量 | `src/styles/app-tokens.css` |

## B17 公共状态规则

1. 六态：`unavailable` / `network` / `session` / `access` / `maintenance` + 更新弹窗；**复用** `pages/unavailable`，不另建重复路由。
2. 按真实 API 码分类（`classifyApiError`）：`CAPABILITY_DISABLED`→未开放；`NETWORK_ERROR`→网络；`401/UNAUTHENTICATED`→登录失效；`403`→无权限；`MAINTENANCE`→维护。未知异常**不得**默认为未开放。
3. 写操作使用 `beginWriteGuard` / `endWriteGuard`，禁止自动重放支付/下单。
4. 更新弹窗仅在 `normalizeTrustedUpdatePayload` 通过后展示；无正式版本接口时不得伪造版本与下载成功。
5. 独立状态页无 TabBar；嵌入业务页时保留原导航，不遮挡已有可用列表数据（局部失败可保留已加载项）。

## 相关文档

- [PAGE_LAYOUT_STANDARD.md](./PAGE_LAYOUT_STANDARD.md)
- [PAGINATION_STANDARD.md](./PAGINATION_STANDARD.md)
- [GLOBAL_UI_AUDIT.md](./GLOBAL_UI_AUDIT.md)
