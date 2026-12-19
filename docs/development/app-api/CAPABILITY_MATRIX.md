# 消费者能力矩阵（真正可用 / 门禁 / 待确认）

对照 C 基线 `72398a4` / [Run 50281347052](https://github.com/2111854296/value-ecommerce/actions/runs/50281347052) success；A HEAD `9c8cbcb` / Foundation [Run 50279886990](https://github.com/2111854296/value-ecommerce/actions/runs/50279886990) success。本批代码待新 CI。

## 真正可用（门禁默认关，CI 开闸验证）

| 能力 | 门禁 | 说明 |
|---|---|---|
| 认证/地址/资料/收藏商品 | AUTH 等 | 已联调 |
| 目录/购物车/quote/draft | CATALOG/CART/CHECKOUT | 无真实支付 |
| 订单读/物流/售后申请撤回 | AFTER_SALES* | 非资金退款 |
| 评价提交/归档 | REVIEW* | 公开仅 approved |
| 发票申请/取消/详情刷新 | INVOICE* | 取消与开具互斥 |
| 确认收货 | CONFIRM_RECEIPT | shipped→received |
| 私信发送/代金券只读 | CHAT_SEND/VOUCHERS | draft≠余额 |
| 工单/浏览/店铺收藏/通知偏好 | SUPPORT/BROWSING/STORE_FAV/NOTIF | 偏好明细可开关 |
| 视频列表/详情/playback 解析 | VIDEO*/VIDEO_PLAYBACK | signed_url=null |
| 本地生活分类/列表/服务详情 | LOCAL_LIFE | distance_m=null |
| 任务列表/详情/hash 提交 | TASKS/TASK_SUBMIT | 无奖励 |

## 固定关闭 / 待联调

| 能力 | 状态 |
|---|---|
| food/* | 固定 503；真实 API 路径不再夹具成功 |
| faqs/feedback/gifts/reward-videos | 无正式契约或未交付；真实路径不伪造成功；礼包/激励页真实 API 下不展示演示卡片 |
| 真实支付/资金退款 | 关闭 |
| CDN signed_url 播放 | 待媒体环境；A `9c8cbcb` 商家上传不提供消费者签名地址 |
| 订单 UI 分态 / 商城中文分类 | 契约仅精确 `status` / `category_id`；映射未确认 |
| 距离/定位计算 | 待规则 |
| 多媒体证据采集 | 待产品；hash 提交已可用 |
| 贡献值规则/奖励公式 | 关闭 |
| 生产 PHP API 部署 | 未授权 |

## 待客户确认

1. 正式应付与支付渠道授权  
2. 退款资金路径与凭证  
3. 贡献值/代金券/任务奖励公式  
4. 本地生活距离与定位政策  
5. 视频 CDN 签名与激励视频奖励  
6. 任务多媒体采集与多提交策略  
7. 生产迁移 032–034 执行窗口  
