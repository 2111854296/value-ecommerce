# A-CATALOG-03A 购物车候选


## 2026-12-11 A-CATALOG-02 已验 / A-CATALOG-03A 购物车候选（待CI）
实际受测e33292a381c875da34e36dd134d421cbe6ad40dc，Foundation [48776117430](https://github.com/2111854296/value-ecommerce/actions/runs/48776117430) 9成功1跳过，backend-api 149952308619 真实目录HTTP16项，backend-api-v2 149952308889 真实目录HTTP24项通过。03A复用016 shopping_cart_items，新增ConsumerCart内部服务及ConsumerCatalogRead::offer精确SKU/门店锁定，真实购物车分页/绝对数量写入/勾选/删除/当前可用性/存储价格，用户行锁及所有权隔离，下架后隐藏商品信息但允许删除/取消选中；技术数量1–1000，绝对数量非累加，待产品确认。购物车不预留库存、不生成订单、不承诺成交价、无货币或奖励推断。调用方须用已验证消费者会话actor及事务，未开放HTTP写入，未部署，不改B/C。真实MySQL专项待CI，下一步03B消费者鉴权集成及契约、随后下单结算。

调用契约：ConsumerCart::list(PDO,actor,page,size), put(PDO,actor,sku,store,qty,selected), update(PDO,actor,id,qty|null,selected|null), remove(PDO,actor,id)。调用方拥有事务并在任何异常时回滚；ID为无符号十进制字符串，qty为整数，selected为布尔。SKU和门店不接受客户端商家ID，内部解析。FORBIDDEN/NOT_FOUND/INVALID_REQUEST/SKU_UNAVAILABLE/INSUFFICIENT_STOCK映射由C真实鉴权层完成。未验CI不得启用。

## 2026-12-11 A-CATALOG-03A-FIX1（待CI）
实际受测71f9f2201789a9ebe0602c12b6a916c414086443，Foundation [48779257144](https://github.com/2111854296/value-ecommerce/actions/runs/48779257144) 8成功1失败1条件跳过。backend-api-v2 Job149963055761 12:07:37Z：前置商品及目录专项通过，购物车执行本人删除时 MySQL 1142 DELETE command denied for shopping_cart_items（ConsumerCart.php:85，consumer_cart.php:44）。根因CI应用账户仅SELECT/INSERT/UPDATE，非购物车所有权断言失败。仅在隔离V2测试子shell中授予shopping_cart_items表DELETE并EXIT撤销，沿用product_media已有最小授权测试模式；新增users DELETE权限拒绝断言，不删除真实用户、不放宽其他表权限、不跳过原删除/隔离/回滚测试。业务服务未改，生产未授权或部署。下一步完整CI重测，成功后03B消费者鉴权HTTP及最小权限契约。

## 2026-12-14 A-CATALOG-03A-FIX1 已验 / A-CATALOG-03B 接续
实际受测 `cb66d27ad53a33212943bae5d76c11c47a64c790`，[Foundation 48780781358](https://github.com/2111854296/value-ecommerce/actions/runs/48780781358) completed/success，9成功1条件跳过；backend-api-v2 [149968323997](https://github.com/2111854296/value-ecommerce/actions/runs/48780781358/job/149968323997) 2026-12-11T12:17:26Z 真实MySQL 25项通过：购物车所有权、绝对数量、库存、权限撤销、回滚。修复仅隔离测试DELETE最小权限，不表示生产授权。后续3个提交仅文档。A内部服务可按受测SHA交付C隔离接入，C负责消费者鉴权和HTTP；A继续最小权限/事务契约及正式商品发布、审核、库存缺口核对（R1-01/02）。生产购物车、真实消费者HTTP、支付及部署未验。
