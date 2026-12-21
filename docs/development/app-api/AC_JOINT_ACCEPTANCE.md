# A/C 联合验收清单（执行版）

## 共享状态机（不得分叉）

| 场景 | A 侧 | C 消费者侧 | 验收要点 |
|---|---|---|---|
| 售后审核 vs 撤回 | `OrderRefundIntake::review` 写 `reviewed_at` | 撤回要求 `submitted AND reviewed_at IS NULL` | 审核后撤回 409；跨买家 404。A 审核 C 明细级 `refund` 当前 `INVALID_STATE` |
| 发票开具 vs 取消 | `OrderInvoiceService::issue` 写 `issued_at` | `cancel` 要求 `draft AND issued_at IS NULL` | 已开票取消 409；draft 可取消 |
| 任务证据审核 | `TaskEvidenceReviewService` → `evidence_accepted\|rejected` | 详情/提交列表展示 state；无 evidence_hash/奖励 | 状态可读；无奖励字段 |
| 评价审核公开 | `ProductReviewModerationService` 写 `published_at` | 目录评价仅 `approved`+`published_at` | pending/archived 不公开 |
| 视频发布可见性 | `VideoReviewSubmission` / `VideoReviewDecision` / `VideoPublication` | 列表/详情仅 `published`+审核通过 | 草稿、待审核、拒绝、未发布、已下架对消费者 404 |

## 端到端（门禁开、隔离库）

1. 登录 → 下单 quote/draft（不支付）→ 确认收货（shipped 夹具）
2. 售后申请 → 撤回；审核后不可撤
3. 发票申请 → 取消；开具后不可取消
4. 任务 evidence_hash 提交 → 列表可见 unverified；审核后可见 accepted/rejected
5. 本地生活列表/详情 → `distance_m=null`；交易 action.available=false
6. 视频 playback → 无 signed_url；无资产 409
7. 浏览/店铺收藏/工单/通知偏好 → 本人隔离
8. 商家草稿上传 → 提交审核 → 后台决定 → 正式发布 → 消费者列表/详情/关联商品/播放解析；下架后隐藏

## 2026-12-19 隔离执行记录

环境：本机隔离 MySQL 5.7.26 `:3307`，PHP `:18763`，H5 `:5175`。支付门禁关闭。2026-12-19 复跑 43 次 HTTP，`ok=true`；A 审核仍返回 `INVALID_STATE`。

| 用例 | 结果 |
|---|---|
| 1 登录 → quote/draft（不支付）→ shipped 夹具确认收货 | HTTP 通过；`can_pay=false`；页面草稿提交提示尚不可支付 |
| 2 售后申请/撤回；已审核撤回 409；跨买家 404 | 通过。A `review` 拒绝 C 明细级申请（`INVALID_STATE`），不能当作 A 审核闭环 |
| 3 发票申请/取消；开具后取消 409 | 通过 |
| 4 任务 hash 提交 unverified；审核后 accepted | HTTP 通过；页面提交后显示未核验、奖励未开放 |
| 5 本地生活 `distance_m=null`；交易不可用 | 通过；页面不显示公里数 |
| 6 playback 无 `signed_url`；无资产 409 | 通过；页面「播放源待接入 / 播放资产未绑定」 |
| 7 浏览/店铺收藏/工单/通知偏好本人隔离 | HTTP 通过；客服页列出本人工单 |

## 2026-12-19 视频发布与售后审核复跑

A `41cb914` 服务副本 + C 消费者 HTTP。本地视频联合 15 次 HTTP 通过；售后审核联合 4 次 HTTP。C CI [Run 50463612490](https://github.com/2111854296/value-ecommerce/actions/runs/50463612490) 复跑视频联合 15 次 HTTP、售后审核联合 3 次 HTTP，记录 A `INVALID_STATE`。

| 用例 | 结果 |
|---|---|
| 草稿 / 待审核 / 审核拒绝 / 已审核未发布 | 消费者列表不含该 ID；详情 404 |
| 正式发布 | 列表/详情可见；`duration_ms=1000`；关联商品可读；playback `available=true` 且 `signed_url=null`，奖励标记 false |
| 下架 | 消费者再次 404 |
| `channel=goods` | 422 `INVALID_REQUEST`；H5 真实 API 不发送该参数 |
| C 明细售后申请 → A `review` → 消费者查询 | 申请 `refund`/`submitted`/`12.34`，`payment_intent_id=null`；审核 `INVALID_STATE`；查询仍 `submitted`。资金退款未执行 |

## 2026-12-21 A `471bddb` 真实 HTTP 联合

环境：隔离 MySQL 5.7.26 `:3307` 库 `value_ecommerce_ci`；A `471bddb` `:18764` `/api/v1`；C `:18763` `/api/app/v1`。未合并 A，未部署生产。

| 用例 | 结果 |
|---|---|
| 商家 `POST /api/v1/merchant/video-assets/upload` 后草稿 | 消费者列表不含该 ID；详情/商品/播放 404 |
| `POST /api/v1/merchant/video-reviews/submit` 待审核 | 消费者 404 |
| `POST /api/v1/admin/video-reviews/decide` 拒绝 | 消费者 404 |
| 审核通过未发布 | 消费者 404 |
| 发布请求体带 `duration_ms` | A 422 `INVALID_REQUEST` |
| `POST /api/v1/admin/video-publication/publish` | 消费者列表/详情可见；`duration_ms=8000`；商品 `995501`；playback `available=true`，SHA/object_key 与上传一致，`signed_url=null`，`media_channel_verified=false` |
| `POST /api/v1/admin/video-publication/unpublish` | 消费者再次 404 |
| C 明细售后申请 → A `review` → 消费者查询 | 仍 `INVALID_STATE`；查询保持 `submitted` |

`signed_url` 缺失条件：无已确认 CDN/媒体通道；解析接口固定返回 null，不伪造播放地址。

## UI 视觉

- 已读 UI Skill；保持已确认红色主题；H5 构建由 consumer-app Job 验证。
- 本轮 H5 真实数据：视频列表已发布标题/时长、频道切换、详情门禁文案、待审核深链失败态。浏览器视口截图工具未稳定给出完整页渲染，不作为视觉验收。
- 人工视觉/真机：标记待完成；Artifact 由既有 consumer-app 截图步骤保留。本轮浏览器操作不能替代人工视觉与真机验收。
