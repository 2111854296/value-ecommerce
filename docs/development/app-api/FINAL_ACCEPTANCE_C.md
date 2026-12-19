# C 线无阻塞收尾验收报告

日期：2026-12-19  
C 基线 HEAD：`1239bd64a44bdd02359d326c648593ee806ffb9d`  
基线 CI：[Run 50454009439](https://github.com/2111854296/value-ecommerce/actions/runs/50454009439) **success**（功能收尾 `70609bf` / [50453702504](https://github.com/2111854296/value-ecommerce/actions/runs/50453702504)）  
A 对照：`41cb9143cb0935afb2e0d62d159612792c733f81`（视频审核决定与正式发布；Foundation [Run 50461908394](https://github.com/2111854296/value-ecommerce/actions/runs/50461908394) success）

## 结论

视频发布联动已在隔离库跑通：未发布态对消费者隐藏，正式发布可查且播放解析兼容，CDN 签名仍关闭。售后审核完整链路已执行：C 申请成功，A `review` 对明细级 `refund` 返回 `INVALID_STATE`，消费者查询保持 `submitted`。该不兼容交 A 线处理。本批代码提交后须再经 C CI。未部署生产；支付/退款/CDN 签名/距离/奖励公式保持门禁。人工视觉/真机待验。

## 本阶段已完成（相对 Batch1–3）

1. Survey 修复：Vite 在 `CONSUMER_API_ORIGIN` 下对 local-life / videos / tasks / support / notification-preferences 放行并代理；续批 food / faqs / feedback / gifts / reward-videos 同样不夹具伪造成功。  
2. 通知偏好：list + 明细开关；发票列表点选刷新 detail；视频详情正式元数据/products/playback；本地商家页复用服务投影且 `distance_m` 为空。  
3. 前序 wrap-up：A 034/`VideoDraftAssetService`、任务 evidence_hash、工单创建、迁移/联合验收清单、能力矩阵。

## 四态区分

| 态 | 状态 |
|---|---|
| 代码完成 | 本批待提交；基线 `1239bd6` 已在远程 |
| CI 通过 | 基线 [Run 50454009439](https://github.com/2111854296/value-ecommerce/actions/runs/50454009439) 成功；本批待跑 |
| 生产部署 | **否**（未授权） |
| 前端联调 | 隔离 H5 已接已发布视频真实列表/详情；播放仍门禁；人工视觉/真机待验；正式环境依赖发布 |

## 仍关闭 / 待客户确认

见 [CAPABILITY_MATRIX.md](CAPABILITY_MATRIX.md)：支付渠道、资金退款、奖励公式、CDN signed_url、距离政策、多媒体采集、生产迁移窗口。

## 联合验收文档

- [MIGRATION_DEPLOY_CHECKLIST.md](MIGRATION_DEPLOY_CHECKLIST.md)  
- [AC_JOINT_ACCEPTANCE.md](AC_JOINT_ACCEPTANCE.md)  

隔离库已执行联合 HTTP（含 2026-12-19 视频发布与售后审核复跑）。完整生产联合验收须 A 部署与门禁授权后执行。A 审核 C 明细级售后仍为 `INVALID_STATE`，详见 [A_LINE_DEPENDENCIES.md](A_LINE_DEPENDENCIES.md)。
