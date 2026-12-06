# 消费者 H5 预览发布

`apps/consumer-app` 使用 `CONSUMER_H5_BASE=/h5/ npm run build:h5` 生成 H5 静态文件，公开地址为 `https://b.aikissgo.com/h5/`。工作流 `.github/workflows/consumer-homepage-deploy.yml` 在托管 Runner 构建，在项目专用 `value-ecommerce-linux` Runner 将产物放入现有站点的 `h5/` 目录。

发布内容：消费者首页及已接入首页导航的 B1–B8 静态预览页。构建时的 Vite 资源基址和 uni-app 路由基址均为 `/h5/`，页面内图标和示例图片随基址加载，并使用提交 SHA 查询参数，避免旧缓存。部署只更新 `/h5/` 目录，并在现有 Nginx 的 `b.aikissgo.com:8080` 服务块内加入一个带所有权标记的 `/h5/` 专属 MIME location，为 SVG/JPEG/PNG/WebP 等返回图片 MIME。不会改根首页、`/admin/` 路由、其他 Nginx location 或后台数据库。发布前对 Nginx 配置执行语法检查后热加载；首次部署保存原有 `/h5/` 入口（若有）到项目私有备份；源站字节/MIME 校验失败恢复该入口，公网验收失败经同一项目 Runner 回滚 `/h5/`。

这是消费者 UI 预览，不是生产 APP：搜索、账户、任务、商品、支付等业务服务尚未完整接入；页面中的商品为示例，账户显示暂未接入。H5 网页发布不等于 Android/iOS 安装包或真机验收。公网验收对首页入口优先使用带版本参数和 `no-cache` 请求；若 Cloudflare 仅追加受严格属性白名单校验的 `beacon.min.js` 统计脚本，验收会移除该脚本及其单个分隔换行后与构建入口做 SHA-256 比对。其他入口差异以及所有静态资源仍须逐字节一致且 MIME 与扩展名相符。
