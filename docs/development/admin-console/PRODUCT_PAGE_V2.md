# 平台商品独立详情页面

## AD-CATALOG-PAGE-01（待CI及视觉验收）
AD-CATALOG-V2-01 实际验收：Commit 4e95b7b7e5db03a1d0c08b4297e81174bd05033f，Foundation CI [47497351806](https://github.com/2111854296/value-ecommerce/actions/runs/47497351806) completed/success 9/9（专用origin-ai-photo-stage按条件skipped）；backend-api-v2 145603332394：466认证HTTP、174服务商HTTP、144契约；backend-api 145603332606：458认证HTTP、174服务商HTTP、144契约；browser-integration-v2 145603332461：94+68 Chromium。V2目录及旧库隔离/租户检查日志通过。
平台商品详情由大型Drawer迁移至独立完整hash路由（兼容/admin/固定静态路由），保留旧列表与分页，返回列表/浏览器前进后退、深链接及刷新重新登录。页面复用AntD白卡/深蓝后台框架，V2真实基础资料、三级分类、SKU、图片关联状态；旧库V2接口503时回退V1并明确提示。图片对象键不是URL，不显示假图或热链。令牌仍仅内存，同标签默认，新标签直接访问独立登录，无URL凭据；当前只读，不假装新增、编辑、保存可用。新增route单测、legacy/V2真实Chromium独立页、无Drawer、分页保留、前进后退、独立登录、刷新认证及1280/1440/1920截图，更新原隔离preview截图采集兼容独立路由。仅平台商品详情，其他旧抽屉、商家端、商品写API、长表单、实际图片HTTP、源站更新仍待做。尚未实际渲染/人工截图检查，UI-01源码/规范已读，批准图直接对照未做；UI-02~10及UI-12未完成实际验收，UI-11 N/A后台；新CI通过且截图人工核验后再进入新增/编辑及发布门禁。APP最后。
