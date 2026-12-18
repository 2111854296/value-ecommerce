# C 交接：A-C-DEP-05/06 + 任务证据 / 评价审核

不修改 C/B 分支。C 线自行接入本交接后的共享服务与迁移。

## 受测定位（CI 已通过）

| 项 | 值 |
| --- | --- |
| 功能 Commit | `9045b7ff6b3959719f273898b2b0d3ba2128b6f9` |
| Foundation Run | [50264053743](https://github.com/2111854296/value-ecommerce/actions/runs/50264053743) completed/success（9 成功 1 条件跳过） |
| backend-api-v2 Job | [155029536916](https://github.com/2111854296/value-ecommerce/actions/runs/50264053743/job/155029536916)：C-dep video/local/review 19 项通过（另含发票 9+并发 5+C-dep23） |
| browser-integration-v2 Job | [155029537075](https://github.com/2111854296/value-ecommerce/actions/runs/50264053743/job/155029537075) success |
| 迁移 | `services/backend/database/upgrade-candidates/033_c_dep_video_local_life_review.sql` |
| 契约 | `services/backend/contracts/c-dep-video-local-life-review.openapi.json` |

## A-C-DEP-05 视频播放

- 服务：`app\VideoPlaybackService`
- 方法：`register`（后台绑定私有 object）/ `resolve`（消费者播放描述）
- 条件：`video_content`+`video_versions` 均为 `published`，且存在 `video_review_requests.state=approved` 的最新版本
- `resolve` 返回 `playback_kind=registered_object`、`object_key`、`content_sha256`、`mime_type`、`duration_ms`
- **恒定**：`signed_url=null`、`media_channel_verified=false`、`reward_eligible=false`、`reward_verified=false`
- 无媒资绑定 → `PLAYBACK_UNAVAILABLE`（非固定路由 503；由 C 映射）

## A-C-DEP-06 本地生活公开投影

- 服务：`app\LocalLifePublicRead`
- 方法：`categories` / `list` / `detail`
- 表：`local_life_categories`、`local_life_services`（可空关联 stores）
- **恒定**：`distance_m=null`、`distance_policy_confirmed=false`；有坐标仅标 `has_coordinates`
- `action.available=false`；不开放交易

## 任务证据审核

- 服务：`app\TaskEvidenceReviewService::review`
- `unverified → evidence_accepted|evidence_rejected`；事件表 `task_evidence_reviews` 幂等
- **恒定**：`reward_granted=false`、`completion_paid=false`
- A-C-DEP-07 采集 UI/多提交策略仍待产品确认；本服务不发明采集页

## 评价审核

- 服务：`app\ProductReviewModerationService::moderate`
- `pending → approved`（写 `published_at`）或 `rejected`（`published_at` 保持 null）
- 事件表 `product_review_moderation_events` 幂等
- **恒定**：`public_ranking_ready=false`

## C 接入建议

1. Consumer API CI 应用 033（可与 032 并列）。
2. `GET /videos/{id}/playback`：启用时调用 `VideoPlaybackService::resolve`；勿伪造 signed URL 或奖励。
3. `local-life/*`：启用时调用 `LocalLifePublicRead`；定位规则确认前保持距离 null。
4. 任务/评价后台审核包装上述服务；会话复核模式与 receive 一致。
