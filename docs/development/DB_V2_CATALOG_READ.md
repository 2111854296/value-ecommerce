# AD-CATALOG-V2-01 V2只读目录投影

## AD-CATALOG-V2-01（待CI）
DB-V2-ORIGIN-01-FIX 已真实验收：Commit de7e257e8074c8095540594cd7b81823325d824f，[Run 47496484594](https://github.com/2111854296/value-ecommerce/actions/runs/47496484594) 2/2成功；package 145600643769，origin-shadow 145600741386：07:56:43Z 实际服务器备份独立恢复逐字节一致，07:56:49Z V2候选143表1407列279FK、10主图20SKU图10媒体记录；旧库仍V1、原env不变，私有备份保留，未切换。
新增平台/商家商品V2分页与详情、平台用户姓名详情共5个只读路由，复用现有会话、权限及租户归属，原V1契约不变；三级分类、品牌、扩展商品资料、SKU价格规格、图片对象键固定投影。仅安全demo-products JPEG键，不返回任意路径或成本、联系方式等受限字段，不是已服务URL。旧库新路由503，原路由继续工作。新增OpenAPI services/backend/contracts/catalog-v2-read.openapi.json 和真实V1/V2 HTTP权限、租户、分页、路径过滤、敏感字段断言；待CI。后续独立商品页面、真实静态资源HTTP验收及新鲜备份、停写与回滚门禁。未改源站、未切换库或实际发布图片，过期独立副本不可直接切换。APP最后。

AD-CATALOG-V2-01 实际验收：Commit 4e95b7b7e5db03a1d0c08b4297e81174bd05033f，Foundation CI [47497351806](https://github.com/2111854296/value-ecommerce/actions/runs/47497351806) completed/success 9/9（专用origin-ai-photo-stage按条件skipped）；backend-api-v2 145603332394：466认证HTTP、174服务商HTTP、144契约；backend-api 145603332606：458认证HTTP、174服务商HTTP、144契约；browser-integration-v2 145603332461：94+68 Chromium。V2目录及旧库隔离/租户检查日志通过。
后续见 admin-console/PRODUCT_PAGE_V2.md。
