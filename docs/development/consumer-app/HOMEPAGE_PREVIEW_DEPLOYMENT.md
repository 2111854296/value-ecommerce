# 消费者 APP 首页预览发布

`apps/consumer-app` 使用 `CONSUMER_H5_BASE=/ npm run build:h5` 构建网站根首页预览，公开地址为 `https://b.aikissgo.com/`。工作流 `.github/workflows/consumer-homepage-deploy.yml` 在托管 Runner 构建，在项目专用 `value-ecommerce-linux` Runner 发布根入口和独立命名空间 `/consumer-app/` 下的静态资源。

发布内容：消费者首页及已接入首页导航的 B1–B8 静态预览页。APP 使用根路由，JS/CSS/SVG/JPEG 等资源位于 `/consumer-app/` 命名空间并带提交 SHA 缓存版本。部署原根首页前保存其字节副本到项目私有备份；公网验收失败时由同一项目 Runner 自动恢复原根首页。配置仅在既有 Nginx `b.aikissgo.com:8080` 服务块内增加有所有权标记的 `/consumer-app/` MIME location，为该命名空间的 SVG/JPEG/PNG/WebP 等返回正确类型。保留 `/h5/` 预览副本、`/admin/` 路由、其他 Nginx location 和后台数据库。发布前对 Nginx 配置执行语法检查和热加载；源站和公网均逐字节核对构建文件和 MIME，并检查 `/admin/` 仍可访问。

这是消费者 UI 预览，不是生产 APP：搜索、账户、任务、商品、支付等业务服务尚未完整接入；页面中的商品为示例，账户显示暂未接入。H5 网页发布不等于 Android/iOS 安装包或真机验收。公网验收对首页入口优先使用带版本参数和 `no-cache` 请求；若 Cloudflare 仅追加受严格属性白名单校验的 `beacon.min.js` 统计脚本，验收会移除该脚本及其单个分隔换行后与构建入口做 SHA-256 比对。其他入口差异以及所有静态资源仍须逐字节一致且 MIME 与扩展名相符。
