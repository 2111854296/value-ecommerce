# 源站V2独立升级副本

## DB-V2-ORIGIN-01（待CI）
AI-MEDIA-01 实际成功：a59fdfd，Run 47495024124 10/10，服务器Job 145596687372 07:40:35Z 10张真实JPEG暂存成功，48表301列89FK，120合成商品；CI Job 145596074092 10主图/20SKU绑定及4755旧记录恢复通过。
独立专用Workflow .github/workflows/v2-preview-shadow.yml：从官方MySQL5.7.44镜像提取mysqldump，打包固定四份候选SQL与图片关联脚本；专用源站runner固定路径、锁、原release、原schema和已上传图片SHA校验。实际V1备份仅保留在服务器私有目录，恢复到独立value_ecommerce_preview_v2_candidate并比对dump，应用016-019及合成样本分类/名称/10主图/20SKU路径，原订单/账本/库存/账号投影比对。临时最小权限候选账号清理，失败仅删除本次新建候选库；绝不修改当前env、现有服务和路由，原库继续V1。候选完成后仍需源站停写窗口/新鲜备份、会话处理、真实API图片投影、静态资源访问及切换回滚验收，不将候选路径写入正在运行的旧库。若原库发生变化，禁止直接切换过期副本。旧部署包不含mysqldump，本次先补可验证客户端；真实执行结果待CI。APP最后。


DB-V2-ORIGIN-01-FIX（待复测）：Run [47496144952](https://github.com/2111854296/value-ecommerce/actions/runs/47496144952) failed，package Job 145599582700 2026-12-05T07:51:54.9316739Z awk 路径匹配转义语法错误，exit 1；origin-shadow 145599678664 skipped，无源站操作。PHP语法通过、官方MySQL5.7.44镜像下载成功。修复为substr($3,1,1)=="/"并独立保存ldd清单、校验非空及无缺失依赖；临时用户CREATE/GRANT分离保证授权失败可清理，新增候选账号拒绝访问现有库及图片清单精确匹配测试。保留旧库、原env及路由，仍不执行切换；等新CI实际结果。
