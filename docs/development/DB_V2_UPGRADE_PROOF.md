# DB-V2-05 / AD-DATA-V2-01 全量升级及自然演示样本（待CI）
DB-V2-04 已真实验收：Commit 4693459fa9dfdb8beea593ad90a0a268905f49fb，Foundation CI [47491989039](https://github.com/2111854296/value-ecommerce/actions/runs/47491989039) completed/success 6/6；database-migration 145586584782 日志 2026-12-05T07:03:15.0525652Z：143表1407列279外键、原116表投影不变、27项负向及27张表合成写入通过；backend-api 145586584817：449项认证HTTP、174项服务商HTTP、144项契约；browser-integration 145586584650：94+68项Chromium。此前API/浏览器仍旧15份迁移。


## DB-V2-05 / AD-DATA-V2-01（待CI）
DB-V2-04 已真实验收：Commit 4693459fa9dfdb8beea593ad90a0a268905f49fb，Foundation CI [47491989039](https://github.com/2111854296/value-ecommerce/actions/runs/47491989039) completed/success 6/6；database-migration 145586584782 日志 2026-12-05T07:03:15.0525652Z：143表1407列279外键、原116表投影不变、27项负向及27张表合成写入通过；backend-api 145586584817：449项认证HTTP、174项服务商HTTP、144项契约；browser-integration 145586584650：94+68项Chromium。此前API/浏览器仍旧15份迁移。
新增 GitHub-hosted 独立升级/恢复Job：真实MySQL5.7原15迁移→原40表4755条合成样本（另保留管理员）→原版备份校验及独立恢复→016至019候选迁移→48表旧字段逐行完整比较→V2独立备份恢复字节比较→恢复库最小权限账号运行现有30列表/详情/登录退出且源库不变。另增V2专用API与浏览器回归Job，在原脚本只增加显式隔离候选迁移开关，原6个回归Job保持。用户要求演示数据更真实，增加12一级、24二级、60末级（共96平台分类）与24自然名称商家/48店/120商品，60末级各2商品；240个自然中文虚构姓名（不采真实用户）。原样本迁移恢复核验完成后才在独立CI样本补充分类、名称、3张经公开授权/原SHA1验证的水果图片及6个SKU图片关联；图片生成本地CI artifact，未采集京东淘宝受限素材，不热链、不上传真实客户数据。仅3商品照片，其他商品照片及真实规格、价格展示完善后续任务；历史订单商品名/价格快照保留，现有API暂不投影姓名或图片，需后续授权API及UI接入。原15正式迁移、现有源站、账号、数据均未改变。详见 docs/development/DB_V2_UPGRADE_PROOF.md。待新CI实际成功后再推进V2升级门禁/数据完善/商品独立编辑页；APP最后。


## 三层分类及商品
- 食品生鲜：新鲜水果（苹果、柑橘、香蕉）；休闲食品（坚果炒货、饼干糕点）
- 手机数码：手机配件（数据线、手机支架、手机壳）；数码影音（耳机、音箱）
- 电脑办公：电脑外设（鼠标、键盘、鼠标垫）；办公用品（文件收纳、桌面用品）
- 家用电器：厨房电器（电饭煲、电水壶、料理机）；生活电器（电风扇、加湿器）
- 服装服饰：男装（衬衫、T恤、休闲裤）；女装（连衣裙、针织衫）
- 鞋靴箱包：鞋靴（休闲鞋、拖鞋）；箱包（双肩包、手提包、钱包）
- 家居家装：家纺（枕头、床品、桌布）；收纳用品（收纳盒、衣架）
- 美妆个护：面部护理（洁面、面霜、洁面工具）；个人清洁（洗发、洗手）
- 母婴用品：喂养用品（儿童水杯、儿童餐具）；婴童日用（棉柔巾、围兜、出行收纳）
- 运动户外：运动装备（瑜伽垫、跳绳、弹力带）；户外用品（运动水壶、运动毛巾）
- 图书文具：图书（儿童绘本、生活图书）；文具（笔记本、书写工具、笔袋）
- 宠物用品：宠物食品（猫粮、犬粮）；宠物日用（食盆、玩具、梳理用品）

具体商品名称、分类编码、商家和图片授权见 services/backend/tests/fixtures/demo_catalog_v2.json。类别/商品数量为本次工程样本目标，不代表京东淘宝完整目录；没有抓取这些平台的商家资料或商品图片。照片来源：
- 鲜脆苹果：[safaritravelplus](https://commons.wikimedia.org/wiki/File:Apples_fruit.jpg)，CC0-1.0，SHA1 f793f876a54c23234e82621ab16e0652287bb5f7
- 新鲜甜橙：[Kuttykrishnan Photos](https://commons.wikimedia.org/wiki/File:Orange_fruit_(Citrus_%C3%97_sinensis).jpg)，CC0-1.0，SHA1 283d5f725e16fb19e3648d37d5a23274c9fe8a76
- 香甜香蕉：[ZooFari](https://commons.wikimedia.org/wiki/File:Banana_Fruit.JPG)，Public domain (author release)，SHA1 6167a37c17f8611b0bb055918df27fcc8c2b6163
原图通过HTTPS下载、大小/MIME/JPEG及固定SHA1校验，本地保存并计算SHA256，PHP复核图像尺寸与哈希后绑定；下载失败则CI失败，不伪造图片。CI artifact仅包含公开图片和来源，不包含数据库备份、凭据或个人资料。商品名、商家名为合成，订单历史快照及金额保持原值，不当作真实交易。后续逐类补真正对应的授权/生成图、规格和价格样例，平台API最小投影、页面展示与独立编辑页UI-12验收。当前没有正式迁移或源站发布权限扩展。

DB-V2-05 已真实验收：Commit 8d656cebaac1eb044a9c4c17ab3981184b1a5350，Foundation CI [47493587755](https://github.com/2111854296/value-ecommerce/actions/runs/47493587755) completed/success 9/9；db-v2-upgrade-proof 145591574929，07:21:40.7156043Z 4755条与原管理员、48旧表投影完整保留，143表恢复dump逐字节一致；恢复库账号拒绝访问源库，30个真实API列表/详情/登录退出通过，源库dump不变；07:21:43.7216892Z 12一级/24二级/60末级/120商品、240虚构姓名/24商家/48门店/3图6SKU已验证。backend-api-v2 145591575094：449+174 HTTP、144契约通过；browser-integration-v2 145591575019：94+68真实Chromium通过；原6Job全部通过。上次图片为历史外部素材，用户本次明确改为AI生成，不继续采集。

生成图片后续见 [AI-MEDIA-01](DB_V2_AI_DEMO_MEDIA.md)。
