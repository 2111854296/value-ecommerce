# A/C 联合验收清单（执行版）

## 共享状态机（不得分叉）

| 场景 | A 侧 | C 消费者侧 | 验收要点 |
|---|---|---|---|
| 售后审核 vs 撤回 | `OrderRefundIntake::review` 写 `reviewed_at` | 撤回要求 `submitted AND reviewed_at IS NULL` | 审核后撤回 409；跨买家 404 |
| 发票开具 vs 取消 | `OrderInvoiceService::issue` 写 `issued_at` | `cancel` 要求 `draft AND issued_at IS NULL` | 已开票取消 409；draft 可取消 |
| 任务证据审核 | `TaskEvidenceReviewService` → `evidence_accepted\|rejected` | 详情/提交列表展示 state；无 evidence_hash/奖励 | 状态可读；无奖励字段 |
| 评价审核公开 | `ProductReviewModerationService` 写 `published_at` | 目录评价仅 `approved`+`published_at` | pending/archived 不公开 |

## 端到端（门禁开、隔离库）

1. 登录 → 下单 quote/draft（不支付）→ 确认收货（shipped 夹具）
2. 售后申请 → 撤回；审核后不可撤
3. 发票申请 → 取消；开具后不可取消
4. 任务 evidence_hash 提交 → 列表可见 unverified；审核后可见 accepted/rejected
5. 本地生活列表/详情 → `distance_m=null`；交易 action.available=false
6. 视频 playback → 无 signed_url；无资产 409
7. 浏览/店铺收藏/工单/通知偏好 → 本人隔离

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

## UI 视觉

- 已读 UI Skill；保持已确认红色主题；H5 构建由 consumer-app Job 验证。
- 人工视觉/真机：标记待完成；Artifact 由既有 consumer-app 截图步骤保留。本轮浏览器操作不能替代人工视觉与真机验收。
