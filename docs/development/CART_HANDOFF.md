# A-CATALOG-03A 购物车候选


## 2026-12-11 A-CATALOG-02 已验 / A-CATALOG-03A 购物车候选（待CI）
实际受测e33292a381c875da34e36dd134d421cbe6ad40dc，Foundation [48776117430](https://github.com/2111854296/value-ecommerce/actions/runs/48776117430) 9成功1跳过，backend-api 149952308619 真实目录HTTP16项，backend-api-v2 149952308889 真实目录HTTP24项通过。03A复用016 shopping_cart_items，新增ConsumerCart内部服务及ConsumerCatalogRead::offer精确SKU/门店锁定，真实购物车分页/绝对数量写入/勾选/删除/当前可用性/存储价格，用户行锁及所有权隔离，下架后隐藏商品信息但允许删除/取消选中；技术数量1–1000，绝对数量非累加，待产品确认。购物车不预留库存、不生成订单、不承诺成交价、无货币或奖励推断。调用方须用已验证消费者会话actor及事务，未开放HTTP写入，未部署，不改B/C。真实MySQL专项待CI，下一步03B消费者鉴权集成及契约、随后下单结算。

调用契约：ConsumerCart::list(PDO,actor,page,size), put(PDO,actor,sku,store,qty,selected), update(PDO,actor,id,qty|null,selected|null), remove(PDO,actor,id)。调用方拥有事务并在任何异常时回滚；ID为无符号十进制字符串，qty为整数，selected为布尔。SKU和门店不接受客户端商家ID，内部解析。FORBIDDEN/NOT_FOUND/INVALID_REQUEST/SKU_UNAVAILABLE/INSUFFICIENT_STOCK映射由C真实鉴权层完成。未验CI不得启用。