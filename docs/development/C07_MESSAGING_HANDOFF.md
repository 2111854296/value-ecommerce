# A-MSG-04 / C07 消息服务交付（2026-12-11）
## 验收基线
A 分支 dev/initial-homepage，实际受测 f31c802e558479c942e293a41e0363b05d116757；[Foundation 48718177166](https://github.com/2111854296/value-ecommerce/actions/runs/48718177166) 9成功1条件跳过；[backend-api-v2 149757774348](https://github.com/2111854296/value-ecommerce/actions/runs/48718177166/job/149757774348) 真实41读取、32写入、4组独立连接锁竞争、160表1520列314外键完整候选库恢复逐字节一致、源库不变。仅合成CI，不是生产部署。
C 参考 HEAD 885cbe525379b2ae6d5f82d84dade2046a578842，APP_API_COVERAGE B11-01/02 消息通知、B11-03/04 私信。A依赖交付不直接修改C分支。
## 合并范围与安装
从受测基线精确引入 services/backend/database/upgrade-candidates/029_app_messaging.sql、services/backend/src/app/AppMessagingService.php、AppMessagingWrite.php，以及相关 tests/app_messaging_*.php/sh。C须核对自身迁移编号及冲突、用户表结构、迁移记录与回滚策略，不可盲目整分支覆盖或重复执行DDL。029仅追加六表，依赖users，不依赖019草稿；不把019客服、通知意向当正式消息。不在真实库自动执行候选SQL。C自己的隔离库先验迁移、备份恢复及回归。
## 读取/已读：可以开始C07隔离HTTP接入
以下为实际PHP方法契约，并非已存在HTTP路由。命名及响应包装沿用C已确认的API规范，禁止另造鉴权体系。
所有方法静态；参数PDO $db及string $actor必须由服务端已经验证的当前消费者会话提供，禁止客户端传actor、内部ID或身份替换。调用方开启事务、成功commit、异常rollback；禁用或不存在用户FORBIDDEN。PDO native prepares；UTC连接时区；所有内部BIGINT以字符串处理；响应只使用public_id。
| 方法（省略$db,$actor） | 结果/约束 |
|---|---|
| inbox(int page=1,int size=20,bool unreadOnly=false) | items[{public_id,title,published_at,received_at,read_at}],total为十进制字符串,page,page_size；received_at/notification_id倒序；page 1–10000,size 1–100 |
| notification(string notice) | public_id,title,body_text,published_at,received_at,read_at；仅本人收件箱；未知和越权统一NOT_FOUND |
| readNotification(string notice) | 同详情；首次read_at保留，重复请求幂等；仅本人 |
| conversations(int page=1,int size=20) | items[{public_id,created_at,joined_at,unread_count}],total,page,page_size；创建ID倒序，unread_count为十进制字符串；仅成员，不含对方资料或最近消息摘要 |
| history(string conversation,?string before=null,int size=20) | items[{public_id,sender_public_id,body_text,created_at,read_at}],next_before（公开消息ID或null）；按内部ID倒序，不暴露内部ID；游标必须属于当前会话及可见范围，size 1–100 |
| readMessage(string conversation,string message) | public_id,read_at；仅本人可见的他人消息；本人发送INVALID_REQUEST；重复不覆盖首次时间 |
| unread() | {notifications,private_messages} 两项均十进制字符串；本人发送不计未读 |
时间为数据库UTC DATETIME字符串；read_at null代表未读；HTTP层应统一转换明确UTC时区格式，前端不得猜测本地时区。文本按纯文本转义渲染，不解释HTML。公开键格式[A-Za-z0-9_-]长度1–36。列表没有头像、昵称、分类、跳转业务对象、消息摘要、最后活动排序字段；不能编造；若B11需要则提出明确投影补充任务。加入前历史不可见为保守工程默认，产品规则仍待确认。
## 写入原语：默认禁止，不是可公开的消费者功能
AppMessagingWrite::publish(PDO,string actor,string request,string title,string body,array recipients,?callable policy=null) -> {public_id,recipient_count}；显式收件人public_id集合，顺序无关，重复收件人拒绝。相同发布者/请求键/内容/受众返回原结果，不同内容或受众IDEMPOTENCY_CONFLICT。
AppMessagingWrite::send(PDO,string actor,string conversation,string request,string body,?callable policy=null) -> {public_id,created_at}；只支持已有双人会话、双方账户活动、成员匹配。同会话/发送者/请求键重放返回原结果，改变正文冲突。
policy缺失或非严格true -> CAPABILITY_DISABLED；必须是可信服务器对精确actor/action/targets授权的逻辑，禁止HTTP输入回调、全允许回调、仅登录即授予发送权。CI合成授权不是生产规则。技术上限请求键80 ASCII、标题200/通知10000/私信4000字符、收件人100个，尚待产品确认。无群聊、外部通知、附件、富文本或会话创建。禁止开放管理员读取私人聊天。
## C07 接入验收门禁
1. 先接本人通知列表、详情、已读、本人会话列表、历史、已读、未读计数；核对实际C认证主体映射、状态与注销/撤销，HTTP 401/403/404/400按C既有错误封装，NOT_FOUND不区分对象不存在与越权；CAPABILITY_DISABLED按C规范（503）。
2. 两个用户、第三方、禁用、无token、撤销token、越权ID/游标、错误输入、分页、重复已读、并发请求、实际数据库持久化、回滚、OpenAPI覆盖，必须真实CI。敏感响应禁止缓存/日志正文。
3. 会话创建、发送权限、频率限制、封禁/拉黑、保留期限、生产发布/审核规则待确认；无真实授权时继续503，不将合成数据/空列表冒充生产已上线。
4. 目前并发验收只证明同actor四组竞争；不同actor交叉锁可能死锁，事务必须回滚并按明确策略重试，未验收所有场景。
5. C读取服务依赖已有可交付候选，允许开始隔离接入；C07整项未完成，实际HTTP、正式迁移、生产授权与UI联调未验证，不能宣称已上线。A下一步A-MSG-05平台通知管理候选（先读UI规范，发布默认禁用）及补充确认规则。不得改B/C分支。
