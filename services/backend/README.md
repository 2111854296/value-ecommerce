# 统一后端服务

src/ 为正式业务服务代码目录，tests/ 为独立测试目录，contracts/ 为经确认的公开 API 契约目录。当前仅创建目录，技术栈已指定为 ThinkPHP 8.1.x + MySQL 5.7，不包含业务后端实现。所有客户端通过统一服务接口对接，服务端负责权威认证、角色权限、数据一致性及审计。现有 Nginx 测试首页不是业务 API。

研发档案：[STATUS](../../docs/development/backend/STATUS.md) / [NEXT_TASKS](../../docs/development/backend/NEXT_TASKS.md)。

必须前后端分离，统一 HTTP JSON API；详见 [TECH_STACK](../../docs/development/TECH_STACK.md)。
