# 消费者 APP — STATUS

更新：2026-12-04（UTC）。

- 已完成：建立独立源码与测试目录、静态入口骨架及研发档案。
- 未完成：正式 UI、依赖版本确认及框架初始化、业务实现、接口联调、认证授权和端到端测试。
- 本骨架未执行 CI、未部署，未宣称功能通过。最近已验证的现有测试首页 Commit 为 30106dfb64c681d934c3f86591eea5a59c4ea5b0，CI Run 47356530532，Job 145122432433；该测试不覆盖本目录。
- 当前 HEAD 实时查询；本次目录提交不作为功能测试证据。
- 源码：../../../apps/consumer-app/；下一步见 [NEXT_TASKS](NEXT_TASKS.md)。

## 2026-12-04 技术栈确认
uni-app，前后端分离，通过统一 API 对接 ThinkPHP 8.1.x；数据库由服务端使用 MySQL 5.7。详见 [TECH_STACK](../TECH_STACK.md)。仅完成技术选型记录，正式工程未初始化、未运行新 CI。

## 2026-12-05 消费者 APP 首页确认
用户指定红色参考图作为前端功能及视觉基准，详细见 [HOME_REQUIREMENTS.md](HOME_REQUIREMENTS.md）。保留十大功能宫格及首页/商城/视频/任务/我的五栏导航；原图已通过二进制补丁中转恢复与双哈希校验，真实 WebP 随归档提交保存。APP 仍最后开发，未启动代码或测试，不改变当前CI任务。

## 消费者 APP 原图无损归档
[查看用户确认的原始设计图](design/consumer-home-reference.webp)。107204 字节，WebP 709×1536，SHA-256 `01ea3feb9d7595b52b909d9f0a6bb2a2aa30f86f8eed73dc2425fa4418a92131`，Git Blob SHA `401c52eb0730d7ae1302d44a746f37f0a7791154`。按照用户指定规范使用 Git 二进制补丁恢复、双哈希校验和 Git Blob API 提交原始字节，未重绘、压缩或转码。仅文档/参考图归档，不提前启动 APP 或重复触发 CI。
