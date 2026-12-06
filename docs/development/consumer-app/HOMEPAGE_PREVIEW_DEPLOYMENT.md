# 消费者 H5 首页预览发布

`apps/consumer-app` 使用 `npm run build:h5` 生成 H5 静态文件。工作流 `.github/workflows/consumer-homepage-deploy.yml` 在托管 Runner 构建，在项目专用 `value-ecommerce-linux` Runner 将产物放到 `b.aikissgo.com` 首页。

发布内容：消费者首页及已接入首页导航的 B1–B8 静态预览页。部署会原子替换根路径 `index.html`，新增带哈希的构建资源；不会删除旧文件、覆盖 `/admin/`、修改 Nginx 配置/服务或操作后台数据库。发布前保存旧首页到项目私有备份目录；源站字节校验失败会恢复旧入口，公网验收失败会通过同一项目 Runner 回滚旧首页入口。

这是消费者 UI 预览，不是生产 APP：搜索、账户、任务、商品、支付等业务服务尚未完整接入；页面中的商品为示例，账户显示暂未接入。H5 网页发布不等于 Android/iOS 安装包或真机验收。公网验收要求首页及构建资源与本次 CI 产物逐字节一致。
