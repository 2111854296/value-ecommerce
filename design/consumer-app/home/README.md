# 价值电商 H5 首页 V2 · Cursor 设计交付
**完整替换 V1，不叠加旧版文件。** 原图 SHA-256 `5c85278992d7fe840be887b160c6f677804bd21cbd6ed65dc82ece0def76e140`，682×2282。750rpx换算系数 1.0997067449。原图无损保留；旧十张素材原字节保留，并补齐完整本地生活卡片及四张商品视觉测试素材。此为扁平图测量式交付，不是原生 Figma 图层；明确区分像素采样、人工标定与 CSS 拟合值。所有拟合值已指定，不需要 Cursor 自行选择。

使用顺序：reference.png → copy.json → layout.json → color-samples.json → tokens.json → home-reference.rpx.css → STYLE_SPEC.md → REQUIREMENTS.md → ACCEPTANCE.md → CURSOR_PROMPT.md。manifest.json 记录来源与所有派生图校验。assets/visual-fixtures 仅供本地验收，禁止进入生产。解压替换 design/consumer-app/home/，将 value-ecommerce-ui.mdc 放入 .cursor/rules/（仅在该项目使用）。在 Cursor Agent 中发出 CURSOR_PROMPT.md。不要 push，先本地验收。

原图 9:41 状态栏不在 H5 DOM，坐标比较扣除顶部48源像素。原图营销横幅及完整本地生活卡片自带文字，禁止重复叠加。渐变 CSS 为基于实测色标拟合的可执行初值，不是矢量设计源参数。未运行 Cursor 或修改生产代码。
