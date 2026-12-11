# 页面布局标准（GLOBAL-UI-02）

## 结构

```
AppPageLayout
├─ #nav（固定，含 safe-area-top）
├─ #sticky（可选：分类/筛选，固定在导航下）
├─ default slot → scroll-view.app-page__body（唯一纵向滚动）
├─ #footer（可选：购买/结算/保存等）
└─ AppTabBar（仅五栏页）
```

## 规则

- 使用 flex 列布局：`height: 100vh/100dvh`，滚动区 `flex:1; min-height:0`。
- 禁止用固定屏高乱算、多层 `position:fixed` 叠内容导致遮挡。
- 有 TabBar 时内容 `padding-bottom: 113rpx + safe-area`；有底栏操作区时同样预留，禁止末条被挡。
- 一级页可保留品牌红顶（如首页/视频），但滚动与安全区行为必须与骨架一致。
- 二级页统一 `AppNavBar`：高 112rpx、标题 40rpx、返回触控 ≥48、渐变 `#BB1D1D→#C92120`；已确认特殊顶栏可保留视觉，行为仍须固定。
- 横屏/大字：标题与筛选可换行；不得裁切关键操作。
