# AI-MEDIA-01：10张AI商品图片（待CI与服务器暂存）
DB-V2-05 已真实验收：Commit 8d656cebaac1eb044a9c4c17ab3981184b1a5350，Foundation CI [47493587755](https://github.com/2111854296/value-ecommerce/actions/runs/47493587755) completed/success 9/9；db-v2-upgrade-proof 145591574929，07:21:40.7156043Z 4755条与原管理员、48旧表投影完整保留，143表恢复dump逐字节一致；恢复库账号拒绝访问源库，30个真实API列表/详情/登录退出通过，源库dump不变；07:21:43.7216892Z 12一级/24二级/60末级/120商品、240虚构姓名/24商家/48门店/3图6SKU已验证。backend-api-v2 145591575094：449+174 HTTP、144契约通过；browser-integration-v2 145591575019：94+68真实Chromium通过；原6Job全部通过。上次图片为历史外部素材，用户本次明确改为AI生成，不继续采集。

用户要求不采集，AI生成商品图并上传服务器。全部10张在本会话生成，转换800×800 JPEG；文件已通过实际Git blob摘要对照。禁止把旧第三方图片混入本批。

| 商品编号 | 商家编号 | 商品名 | DB对象键 | SHA256 |
|---|---|---|---|---|
| 600001 | 600001 | 鲜脆苹果 | demo-products/apple.jpg | 36909760fbdc645ec2f932b6e140910254548965222427248f670e8c895307ff |
| 600002 | 600001 | 新鲜甜橙 | demo-products/orange.jpg | ebf099d2ecfd9d21367a9146240cb3476666b2b6da035dc932c84d7fd8107895 |
| 600003 | 600001 | 香甜香蕉 | demo-products/banana.jpg | aa82634d6caab78115a5247694addf1f8cc687b4c1fcdbcf2a3ed3dcde575ba7 |
| 600018 | 600004 | 透明手机保护壳 | demo-products/phone-case.jpg | f1ffdec1997841599c2b17f315d07670ce4000d685596dc6fe2b7c5b867f13d9 |
| 600021 | 600005 | 静音无线鼠标 | demo-products/mouse.jpg | 272a96bb5201727dcdf10e963896fc68c04120e89242efd343db3efc6217e946 |
| 600036 | 600008 | 迷你电饭煲 | demo-products/rice-cooker.jpg | b6b7c76ce9a576ee1aa386ad222605945713404558a54ca0f03057a31154b329 |
| 600041 | 600009 | 男士棉质衬衫 | demo-products/shirt.jpg | 900bf37adcbbe2ec56899a516edd27c44eb57ff81774fa95e3037c8e3b0be90c |
| 600053 | 600011 | 轻便双肩背包 | demo-products/backpack.jpg | 737dcac7074acab97d0569266f13ba86f1823f1557a26b0f0993f318351b57e6 |
| 600061 | 600013 | 柔软纤维枕 | demo-products/pillow.jpg | 816084f7d1b6c4eaae34734939d512a420c1a8a4c9f4570fd772e63ff767c0ab |
| 600091 | 600019 | 防滑瑜伽垫 | demo-products/yoga-mat.jpg | 88550182421f5a02aaefd54f621edb4592d63fae7d60661b0087b11c72f1901c |

资产目录 services/backend/tests/fixtures/ai-demo-products。原9Job不放宽任何断言；额外图片绑定通过真实MySQL外键及精确名称/商家编号/对象键核验。服务器Job依赖全部9Job成功，固定项目、分支、actor、提交消息、专用runner及网络标识、旧release和共享发布锁；下载同run验证资产，精确10文件摘要，按revision私有目录原子暂存，不替换原静态目录，重复同revision须逐字节相等；再只读查询当前 schema/合成商品数量。尚无V2源站升级或已公开资源URL证明，不能宣称实际后台绑定。正式升级前需独立源站备份恢复/服务切换/权限及回滚验收；迁移后由事务绑定产品cover_key、product_media.object_key、SKU image_key（原同租户商品必须是实际DEMO样本），新媒体路由仅白名单静态资源、无路径穿越、真实200/MIME/哈希及三后台UI验收；保留原订单和凭据。正式API目前未投影图片，不能以数据库字段存在冒充展示成功。


AI-MEDIA-01-CI-FIX（待CI）：初次提交 46aa98110509ab9390f00f77f37a7f2d5bb3b959 的[Run 47494895269](https://github.com/2111854296/value-ecommerce/actions/runs/47494895269) completed/failure，0 Jobs，工作流解析阶段未进入测试；源码检查定位新增origin Job的if裸YAML标量含冒号加空格（未取得独立GitHub语法标注）。仅改为合法folded scalar且绑定本次精确修复提交消息，原9项测试及服务器防护保持；10个真实JPEG Git blob已通过树/大小/SHA核对，临时个人Library传输文本已移入垃圾箱。无源站写入证据，核对新Run/实际Job及日志后再确认图片暂存；DB仍需后续V2升级及事务绑定，不冒充完成。


## DB-V2-ORIGIN-01（待CI）
AI-MEDIA-01 实际成功：a59fdfd，Run 47495024124 10/10，服务器Job 145596687372 07:40:35Z 10张真实JPEG暂存成功，48表301列89FK，120合成商品；CI Job 145596074092 10主图/20SKU绑定及4755旧记录恢复通过。
独立专用Workflow .github/workflows/v2-preview-shadow.yml：从官方MySQL5.7.44镜像提取mysqldump，打包固定四份候选SQL与图片关联脚本；专用源站runner固定路径、锁、原release、原schema和已上传图片SHA校验。实际V1备份仅保留在服务器私有目录，恢复到独立value_ecommerce_preview_v2_candidate并比对dump，应用016-019及合成样本分类/名称/10主图/20SKU路径，原订单/账本/库存/账号投影比对。临时最小权限候选账号清理，失败仅删除本次新建候选库；绝不修改当前env、现有服务和路由，原库继续V1。候选完成后仍需源站停写窗口/新鲜备份、会话处理、真实API图片投影、静态资源访问及切换回滚验收，不将候选路径写入正在运行的旧库。若原库发生变化，禁止直接切换过期副本。旧部署包不含mysqldump，本次先补可验证客户端；真实执行结果待CI。APP最后。
