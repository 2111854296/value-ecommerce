# C02 商品公开服务候选交接（A-CATALOG-01B，待CI）


## 2026-12-11 A-CATALOG-01B（Issue #1，待CI）
01A实际受测771cc18450ff45267fe2f08dd33a04733ff55b8e / Foundation 48765477611 9成功1条件跳过，backend-api-v2 Job149915965428 10:38:57Z 真实MySQL 28项通过。新增匿名候选GET /api/v1/public/catalog/products、/detail?id=、/cover?id=；VALUE_PUBLIC_CATALOG_ENABLED严格默认关闭，隔离CI才开启，旧库503、字面搜索分页、同一可售谓词、下架后详情及图片404；仅当前正式商品主图关联+同商家注册原始JPEG/PNG校验，拒绝历史demo、私有路径及直接对象键，不公开SKU/图库图片。列表与详情cover_url为空或同源注册关联路径（不保证文件可用，读取时校验原字节）；金额原始DECIMAL字符串、不声明币种或最终成交价，不开放交易。OpenAPI consumer-public-catalog.openapi.json；保守审核枚举仍待业务确认，公开生产启用、限流、性能、C实际路由映射与部署尚待；本批CI验证后交接C，分类店铺为下一优先，不改B/C或生产。

C可在CI通过后按精确受测SHA复用ConsumerCatalogRead及CatalogImageUpload，不将A管理员接口作为消费者接口，不复制生产凭据。C路由可映射其 /products 与 /products/{id}，cover_url须由同源实际路由提供；不能直接使用尚未发布的A路径。金额字段 min_price/max_price/price 为存储价而非支付承诺，ID与总数为字符串；skus是SKU/门店组合，不合并库存。公开分类树、品牌、图库及SKU图片、配送、购物车和订单创建另批处理。