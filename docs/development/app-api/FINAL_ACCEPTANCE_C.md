# C 线无阻塞收尾验收报告

日期：2026-12-19  
C HEAD：`70609bfdc186222c29665b477eb27be882d7f9b3`  
CI：[Run 50453702504](https://github.com/2111854296/value-ecommerce/actions/runs/50453702504) consumer-api / consumer-app **success**（基线 `72398a4` / [50281347052](https://github.com/2111854296/value-ecommerce/actions/runs/50281347052)）  
A 对照：`9c8cbcb23e054374861c26396fd35b922ea758a9`（商家视频草稿上传；Foundation [Run 50279886990](https://github.com/2111854296/value-ecommerce/actions/runs/50279886990) success）

## 结论

定向收尾完成：未确认模块只记阻塞；联合验收已在隔离库执行；主要页面已做真实操作。缺陷修复已提交并通过 CI。未部署生产；支付/退款/CDN 签名/距离/奖励公式保持门禁。人工视觉/真机待验。

## 本阶段已完成（相对 Batch1–3）

1. Survey 修复：Vite 在 `CONSUMER_API_ORIGIN` 下对 local-life / videos / tasks / support / notification-preferences 放行并代理；续批 food / faqs / feedback / gifts / reward-videos 同样不夹具伪造成功。  
2. 通知偏好：list + 明细开关；发票列表点选刷新 detail；视频详情正式元数据/products/playback；本地商家页复用服务投影且 `distance_m` 为空。  
3. 前序 wrap-up：A 034/`VideoDraftAssetService`、任务 evidence_hash、工单创建、迁移/联合验收清单、能力矩阵。

## 四态区分

| 态 | 状态 |
|---|---|
| 代码完成 | 是（已推送 `70609bf`） |
| CI 通过 | 是（[Run 50453702504](https://github.com/2111854296/value-ecommerce/actions/runs/50453702504)） |
| 生产部署 | **否**（未授权） |
| 前端联调 | 隔离 H5 已对本地 C API 做主要页面真实操作；人工视觉/真机待验；正式环境依赖发布 |

## 仍关闭 / 待客户确认

见 [CAPABILITY_MATRIX.md](CAPABILITY_MATRIX.md)：支付渠道、资金退款、奖励公式、CDN signed_url、距离政策、多媒体采集、生产迁移窗口。

## 联合验收文档

- [MIGRATION_DEPLOY_CHECKLIST.md](MIGRATION_DEPLOY_CHECKLIST.md)  
- [AC_JOINT_ACCEPTANCE.md](AC_JOINT_ACCEPTANCE.md)  

隔离库已执行联合 HTTP（含 2026-12-19 复跑）。完整生产联合验收须 A 部署与门禁授权后执行。A 审核 C 明细级售后仍为 `INVALID_STATE`。
