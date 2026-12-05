# 服务商工作台 — STATUS

更新：2026-12-04（UTC）。

- 已完成：建立独立源码与测试目录、静态入口骨架及研发档案。
- 未完成：正式 UI、依赖版本确认及框架初始化、业务实现、接口联调、认证授权和端到端测试。
- 本骨架未执行 CI、未部署，未宣称功能通过。最近已验证的现有测试首页 Commit 为 30106dfb64c681d934c3f86591eea5a59c4ea5b0，CI Run 47356530532，Job 145122432433；该测试不覆盖本目录。
- 当前 HEAD 实时查询；本次目录提交不作为功能测试证据。
- 源码：../../../apps/provider-workbench/；下一步见 [NEXT_TASKS](NEXT_TASKS.md)。

## 2026-12-04 技术栈确认
React + Ant Design 管理界面，前后端分离，通过统一 API 对接 ThinkPHP 8.1.x；数据库由服务端使用 MySQL 5.7。详见 [TECH_STACK](../TECH_STACK.md)。仅完成技术选型记录，正式工程未初始化、未运行新 CI。

## 第二十六批 PW-001A 服务商认证和数据范围基础（待CI）
进入P5前置任务，P1–P4尚未完整验收。暂定最小权限角色 provider-owner/scope provider，服务商独立portal=provider，必须同时有当前有效角色及启用的service_providers记录，复用哈希会话但不绑定商家、不接受客户端provider_id或role。新增GET /api/v1/provider/regions、/provider/teams，查询由会话用户ID、当前有效服务商记录和角色约束，仅明确分配区域及该服务商自身团队，不自动扩大至区域下级、其他团队或成员个人资料。分页、禁用、角色撤销、跨portal、越权参数、退出测试独立夹具，原两端回归不降低。无新表，仍48表89外键；未为真实用户授予新角色，生产角色配置、正式角色矩阵、UI页面及收益权限仍待确认，不执行奖励、结算或真实第三方调用。服务商React+Ant Design工程下一批初始化并联调；消费者APP最后。
