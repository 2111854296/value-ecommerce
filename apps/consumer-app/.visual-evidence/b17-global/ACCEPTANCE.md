# B17 验收记录（2026-12-11）

## 范围

B17-01 功能未开放 · B17-02 网络 · B17-03 登录失效 · B17-04 无权限 · B17-05 更新弹窗 · B17-06 维护

## 结果

- H5 Chromium 390×844：`b17-report.json` → `ok: true`
- 独立状态页无 TabBar；复用 `pages/unavailable?kind=`
- 更新弹窗：普通可关闭 / 强制无「稍后再说」；渠道须 https；**无正式版本 API，不宣称线上更新可用**
- 未改 C 后端；真机未测；人工视觉待完成

## 证据文件

- `b17-01-unavailable.png` … `b17-06-maintenance.png`
- `b17-05-update-optional.png` / `b17-05-update-required.png`
- `b17-report.json` / `capture-b17.mjs`
