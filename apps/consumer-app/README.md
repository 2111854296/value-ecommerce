# 消费者 APP

独立源码目录：src/。独立测试目录：tests/。
本目录包含消费者端静态入口骨架与 uni-app 首页预览。认证、业务接口、真机和发布按研发计划推进。
技术栈已指定为 uni-app；具体依赖版本、独立安装包或角色入口须以确认方案为准。后端通过统一服务接口对接，不在客户端实现权威权限和账务规则。
研发档案：[STATUS](../../docs/development/consumer-app/STATUS.md) / [NEXT_TASKS](../../docs/development/consumer-app/NEXT_TASKS.md)。
现有上线测试首页仍由 ../../site/index.html 提供，尚未迁移；不得将本骨架覆盖至现有站点。

技术规范：[TECH_STACK](../../docs/development/TECH_STACK.md)。

## 首页 uni-app 预览

在 `apps/consumer-app` 使用 Node.js 22.12 或更新版本运行：

```sh
npm ci
npm run dev:h5
npm run build:h5
```

首页为 `src/pages/home/index.vue`，入口配置为 `src/pages.json`。预览采用手动轮播、视频占位和仓库已有的合成商品图片。商品筛选在本地运行，业务入口统一进入说明页。账户状态、搜索、购物车、任务和支付没有接入服务端。

B5 UI 预览页面为 `src/pages/food/index.vue`（大牌点餐）和 `src/pages/local-life/index.vue`（本地生活），由首页功能宫格打开。页面仅提供明确标注的分类布局占位；商家、菜单、服务、价格、搜索及定位均未接入真实服务。设计图归档于 `docs/development/consumer-app/design/b-ui/b5-food-local-life-review-v01.png`。

B6 页面为 `src/pages/reward-video/index.vue` 和 `src/pages/scan-pay/index.vue`；B7 页面为 `src/pages/merchant-join/index.vue`、`src/pages/gifts/index.vue` 和 `src/pages/support/index.vue`。五页由首页功能宫格打开，全部是静态预览。奖励/支付、相机、商家入驻、礼包和客服业务未接入；B6/B7 设计稿分别归档在 `docs/development/consumer-app/design/b-ui/`。

B8 页面为 `src/pages/account/index.vue`、`src/pages/profile/index.vue` 和 `src/pages/settings/index.vue`，入口在「我的」页。注册表单有账号、密码和确认密码字段；输入不提交、不保存，认证服务和协议未接入。个人资料为未登录占位，设置项待配置。设计稿位于 `docs/development/consumer-app/design/b-ui/b8-account-profile-settings-v01.png`。
