# C02 商品公开服务候选交接（01B已验，02待CI）


## 2026-12-11 A-CATALOG-01B（Issue #1，待CI）
01A实际受测771cc18450ff45267fe2f08dd33a04733ff55b8e / Foundation 48765477611 9成功1条件跳过，backend-api-v2 Job149915965428 10:38:57Z 真实MySQL 28项通过。新增匿名候选GET /api/v1/public/catalog/products、/detail?id=、/cover?id=；VALUE_PUBLIC_CATALOG_ENABLED严格默认关闭，隔离CI才开启，旧库503、字面搜索分页、同一可售谓词、下架后详情及图片404；仅当前正式商品主图关联+同商家注册原始JPEG/PNG校验，拒绝历史demo、私有路径及直接对象键，不公开SKU/图库图片。列表与详情cover_url为空或同源注册关联路径（不保证文件可用，读取时校验原字节）；金额原始DECIMAL字符串、不声明币种或最终成交价，不开放交易。OpenAPI consumer-public-catalog.openapi.json；保守审核枚举仍待业务确认，公开生产启用、限流、性能、C实际路由映射与部署尚待；本批CI验证后交接C，分类店铺为下一优先，不改B/C或生产。

C可在CI通过后按精确受测SHA复用ConsumerCatalogRead及CatalogImageUpload，不将A管理员接口作为消费者接口，不复制生产凭据。C路由可映射其 /products 与 /products/{id}，cover_url须由同源实际路由提供；不能直接使用尚未发布的A路径。金额字段 min_price/max_price/price 为存储价而非支付承诺，ID与总数为字符串；skus是SKU/门店组合，不合并库存。公开分类树、品牌、图库及SKU图片、配送、购物车和订单创建另批处理。

## 2026-12-11 A-CATALOG-01B 已验 / A-CATALOG-02 公开目录候选（待CI）
实际受测3f3cef2d5cd8e81011a6aa293262edf46d2c05e3，Foundation [48769700419](https://github.com/2111854296/value-ecommerce/actions/runs/48769700419) 9成功1条件跳过；backend-api Job149930374044 真实12项旧库HTTP，backend-api-v2 Job149930374451 11:06:09–11Z 真实MySQL28项、匿名HTTP关闭3/开启13/撤销3项通过。C可按此受测SHA隔离接入，生产仍关闭。02新增同一可售谓词的商家分类平铺、商家列表/详情、门店列表/详情、store_id商品筛选且价格限定该门店有效SKU，真实商品数量、分页、无敏感资料；只展示存在可售货品的目录实体，不承诺配送。暂不推断平台分类树层级/父类展示政策、不公开门店地址/图片/联系方式。新增匿名HTTP测试及OpenAPI，待CI，未部署，不改B/C。下一步CI成功后归档交付、购物车；失败修复。

## 2026-12-11 A-CATALOG-02 已验 / A-CATALOG-03A 购物车候选（待CI）
实际受测e33292a381c875da34e36dd134d421cbe6ad40dc，Foundation [48776117430](https://github.com/2111854296/value-ecommerce/actions/runs/48776117430) 9成功1跳过，backend-api 149952308619 真实目录HTTP16项，backend-api-v2 149952308889 真实目录HTTP24项通过。03A复用016 shopping_cart_items，新增ConsumerCart内部服务及ConsumerCatalogRead::offer精确SKU/门店锁定，真实购物车分页/绝对数量写入/勾选/删除/当前可用性/存储价格，用户行锁及所有权隔离，下架后隐藏商品信息但允许删除/取消选中；技术数量1–1000，绝对数量非累加，待产品确认。购物车不预留库存、不生成订单、不承诺成交价、无货币或奖励推断。调用方须用已验证消费者会话actor及事务，未开放HTTP写入，未部署，不改B/C。真实MySQL专项待CI，下一步03B消费者鉴权集成及契约、随后下单结算。