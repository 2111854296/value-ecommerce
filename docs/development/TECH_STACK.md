# 价值电商技术栈（用户确认）

## 2026-12-14 当前交付基准
按 [V1.1交付路线](RELEASE_ROADMAP_V1.1.md)，uni-app优先微信小程序目标，H5保留开发预览，正式H5及App发布二期；统一API与既定技术栈不变。

确认日期：2026-12-04。以下为正式研发约束，不代表已安装或完成联调。

| 层 | 技术 | 状态 |
|---|---|---|
| 消费者移动端 | uni-app | 已指定 |
| 后台管理 UI | React + Ant Design (antd) | 已指定 |
| 业务后端 | ThinkPHP 8.1.x（topthink/framework） | 已指定 |
| 数据库 | MySQL 5.7 | 已指定 |
| 系统架构 | 前后端分离，统一 HTTP API | 已指定 |

## 工程目录与端侧分工

- apps/consumer-app/：uni-app，优先移动 APP，H5 可作为同源测试入口；具体发布目标另确认。
- apps/merchant-workbench/、apps/provider-workbench/、apps/admin-console/：独立后台工作台源码，按 React + Ant Design 管理界面方向建设。商家及服务商是否另需移动端入口尚未确认；Ant Design 已确认采用 React 实现（antd），不采用 Ant Design Vue；具体兼容版本在工程初始化前验证并锁定。
- services/backend/：ThinkPHP 8.1.x API 服务；Composer 锁定 8.1 系列具体经安全和兼容性验证的版本。PHP 运行时版本及扩展以实际依赖、支持状态和环境检测为准。
- services/backend/contracts/：统一 API 契约，建议 OpenAPI；packages/shared/：适合跨端复用的类型、接口规范及工具，不强行共享不兼容的 UI 组件。
- site/：当前已部署测试首页，保持现有路径，正式工程验收后再规划切换。

## API 与数据规范

- 所有端通过 HTTPS JSON API 与后端通信；建议 /api/v1/ 路径版本化，统一响应、错误、分页和鉴权契约，具体接口设计随研发确认。
- 客户端不得直连数据库；身份认证、角色与数据范围校验、业务规则及数据写入在服务端执行。
- 数据库必须兼容 MySQL 5.7，采用 InnoDB、utf8mb4，版本化迁移；不得依赖 MySQL 8 专属 CTE、窗口函数、排序规则等特性。金额及精确计量使用 DECIMAL 或明确定义的整数单位，重要写入采用事务及幂等约束。
- MySQL 5.7 已结束常规维护（2023-10-25 起 Oracle Sustaining Support）；按用户指定保留 5.7，建议采用 5.7.44 并配置网络隔离、最小权限、备份恢复与风险审查；生产安全风险及未来升级另行确认，不擅自改为 8.x。
- 凭据仅放受控运行环境，不写入公开仓库；不得使用真实客户数据进行公开测试。
- 各端独立构建、独立测试，接口契约统一，联调后再发布；不得把历史静态首页 CI 当作新技术栈的测试结果。

## 官方参考

- uni-app：https://uniapp.dcloud.net.cn/
- Ant Design：https://ant.design/
- ThinkPHP 框架版本：https://packagist.org/packages/topthink/framework
- MySQL 支持周期：https://www.mysql.com/support/eol-notice.html

## 初始化验收

实际检查 Node/包管理器、PHP/Composer/扩展、MySQL 5.7 可用性；建立锁文件、独立测试环境、接口健康检查、数据库连接与迁移测试、角色隔离测试。当前仅确认技术选型，未安装依赖、未初始化正式工程、未运行对应 CI。

## 后台框架确认（2026-12-04）
商家工作台、服务商工作台、平台管理后台统一采用 React + Ant Design（antd），不采用 Vue 版本。消费者 APP 仍使用 uni-app。React、antd 和构建工具的具体版本在兼容性检查后锁定；本次仅确认技术选型，不代表依赖已安装或功能已测试。
