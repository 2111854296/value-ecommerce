# C 交接：A-C-DEP-01..04（发票 / 工单 / 浏览 / 店铺收藏）

不修改 C/B 分支。C 线自行接入本交接后的共享服务与迁移。

## 受测定位（CI 已通过）

| 项 | 值 |
| --- | --- |
| 功能 Commit | `f99c0ef42da7a27fa58ba14915bdcc48f9fc46e6`（含 032 服务 + ci_app DELETE 授权） |
| Foundation Run | [50259908059](https://github.com/2111854296/value-ecommerce/actions/runs/50259908059) completed/success（9 成功 1 条件跳过） |
| backend-api-v2 Job | [155015705802](https://github.com/2111854296/value-ecommerce/actions/runs/50259908059/job/155015705802)：发票 9 + 并发 5 + C-dep 23 项通过 |
| browser-integration-v2 Job | [155015705683](https://github.com/2111854296/value-ecommerce/actions/runs/50259908059/job/155015705683) success |
| 迁移 | `services/backend/database/upgrade-candidates/032_c_dep_support_browse_store.sql` |
| 契约 | `services/backend/contracts/c-dep-invoice-support-browse-store.openapi.json` |

## A-C-DEP-01 发票

- 服务：`app\OrderInvoiceService`
- 方法：`accept` / `review(approved|rejected)` / `issue` / `cancel`
- 表：既有 `order_invoice_requests`（017）
- **issue**：事务内 `FOR UPDATE`；`UPDATE ... SET state='issued', issued_at=UTC_TIMESTAMP() WHERE issued_at IS NULL AND state IN ('draft','accepted','approved')`
- **cancel**（与 C 一致）：`state='draft' AND issued_at IS NULL` → `cancelled`
- 并发：`order_invoice_concurrency.php` — issue 与 cancel 仅一方成功
- `tax_channel_verified` / `tax_document_ready` **恒 false**；无税务渠道证据不得宣称真实税票已开具

## A-C-DEP-02 客服工单

- 019 `support_ticket_drafts` 仍为 `ENUM('draft')` 候选，**不**作为消费者正式工单。
- 正式表（032）：`support_tickets` / `support_ticket_posts` / `support_ticket_transitions` / `consumer_notification_preferences`（避开 019 的 messages/events 表名）
- 服务：`app\SupportTicketService`
- 状态机：`submitted → accepted → replied → closed`
- 方法：`create`（买家）/ `accept` / `reply` / `close` / `listForBuyer` / `setNotificationPreference`
- 无外部渠道发送；回复为受控入库，不伪造在线客服会话成功

## A-C-DEP-03 浏览记录

- 表：`browsing_history`（user+merchant+product 唯一；按 viewed_at 分页）
- 服务：`app\BrowsingHistoryService`：`record` / `list` / `remove`
- `remove` 只删历史行；断言商品行仍在（`product_preserved=true`）

## A-C-DEP-04 店铺收藏

- 表：`store_favorites`（与 `product_favorites` 分离）
- 服务：`app\StoreFavoriteService`：`toggle` / `remove` / `list`
- 幂等：重复 remove 返回 `replayed=true`；用户隔离

## 共享约束（保持）

- `OrderFulfillmentService::receive` 不重复开发；C UUID/32-hex 包装可保留。
- `OrderRefundIntake::review` 继续写 `reviewed_at`，供 C 撤回 `submitted AND reviewed_at IS NULL`。
- 资金 / 分佣 / R1-06I 继续隔离。

## C 接入建议

1. Consumer API CI 应用 032（可与现有 016/017/021…并列，不必整包 019）。
2. 发票开具后台/内部调用 `OrderInvoiceService::issue`；取消继续用现有 C cancel 或复用 `::cancel`。
3. 浏览/店铺收藏/工单：包装上述服务 + 消费者会话复核（与 receive 相同模式：事务内 authenticate）。
