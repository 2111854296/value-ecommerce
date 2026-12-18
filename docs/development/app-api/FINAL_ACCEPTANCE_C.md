# C 线无阻塞收尾验收报告

日期：2026-12-18  
C HEAD：`12b876e4474ae8f6fdb47f01ea4ec816ade14bc1`  
CI：[Run 50281010690](https://github.com/2111854296/value-ecommerce/actions/runs/50281010690) consumer-api / consumer-app **success**（前序功能批 `32934f5` / [50280562524](https://github.com/2111854296/value-ecommerce/actions/runs/50280562524)）  
A 对照：`012be12acc44e78c051f6a482a55a4dfb8a48330`（034 视频草稿资产已同步；消费者无新路由）

## 结论

C 线**无阻塞**业务研发与前端真实 API 联调路径已收口。未部署生产；支付/退款/CDN 签名/距离/奖励公式保持门禁。

## 本阶段已完成（相对 Batch1–3）

1. Survey 修复：Vite 在 `CONSUMER_API_ORIGIN` 下对 local-life / videos / tasks / support / notification-preferences 放行并代理；续批 food / faqs / feedback / gifts / reward-videos 同样不夹具伪造成功。  
2. 通知偏好：list + 明细开关；发票列表点选刷新 detail；视频详情正式元数据/products/playback；本地商家页复用服务投影且 `distance_m` 为空。  
3. 前序 wrap-up：A 034/`VideoDraftAssetService`、任务 evidence_hash、工单创建、迁移/联合验收清单、能力矩阵。

## 四态区分

| 态 | 状态 |
|---|---|
| 代码完成 | 是（已推送 `dev/c-app-api`） |
| CI 通过 | 是（隔离 consumer-api/app） |
| 生产部署 | **否**（未授权） |
| 前端联调 | 本地/CI H5 可对真实 origin；正式环境依赖发布 |

## 仍关闭 / 待客户确认

见 [CAPABILITY_MATRIX.md](CAPABILITY_MATRIX.md)：支付渠道、资金退款、奖励公式、CDN signed_url、距离政策、多媒体采集、生产迁移窗口。

## 联合验收文档

- [MIGRATION_DEPLOY_CHECKLIST.md](MIGRATION_DEPLOY_CHECKLIST.md)  
- [AC_JOINT_ACCEPTANCE.md](AC_JOINT_ACCEPTANCE.md)  

后台审核与消费者侧的跨线联测用例已落文档；完整生产联合验收须 A 部署与门禁授权后执行。
