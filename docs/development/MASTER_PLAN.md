# 价值电商研发总计划

更新日期：2026-12-04（UTC）。状态：P0 源站测试首页已部署，公网验收待完成；完整业务尚未开发。

## 研发交接入口

- [前端/UI状态](frontend-ui/STATUS.md) / [前端/UI下一步](frontend-ui/NEXT_TASKS.md)
- [后端状态](backend/STATUS.md) / [后端下一步](backend/NEXT_TASKS.md)

## 当前基线

最近已验证研发提交：`30106dfb64c681d934c3f86591eea5a59c4ea5b0`；[CI Run 47356530532](https://github.com/2111854296/value-ecommerce/actions/runs/47356530532)，Job `145122432433`，completed/success。2026-12-04 14:41 UTC 日志确认。此记录不等同于后续纯文档提交的 HEAD；接手时实时查询。
- 静态测试首页结构、内部锚点及 HTTP 临时预览通过。
- 独立 Nginx 8080 用户服务启动、配置检查及本机 HTTP 200、内容逐字节比较通过；已配置用户服务自动启动，未进行重启验收。
- 公网 HTTPS 尚无有效验收证据；需验证回源可达、TLS 有效、HTTP 200 且内容为本项目。
- 当前仅测试首页，不代表 APP、业务 API、数据库或支付系统完成。

## 阶段规划（工作建议，正式范围以批准需求为准）

| 阶段 | 任务 | 状态 |
|---|---|---|
| P0 | 测试首页、部署、域名及 HTTPS 验收 | 源站完成，公网待验收 |
| P1 | 核对客户批准需求、角色与权限、四套差异化 UI、接口契约 | 待开展 |
| P2 | 前端工程、服务端基础、身份认证、数据模型、测试环境 | 待开展 |
| P3 | 按已批准模块逐项实现、联调、规则和风控测试 | 待开展 |
| P4 | 端到端验收、性能和安全测试、客户端打包、发布及交付 | 待开展 |

技术栈已由用户确认，见下节；未批准的工期拆分或设计方向不得当成既定事实。客户详细需求和业务参数在授权私密渠道核对，不放入本公开仓库。

## 每次研发必须执行的规范

1. 只操作本仓库和授权分支 dev/initial-homepage；本项目使用仓库所有者账户 2111854296，实时获取有效连接，授权错误刷新后重试；不得切换账户或项目。
2. 开始前读总计划、TECH_STACK.md、共享前端及各独立研发线 STATUS/NEXT_TASKS，查询实时 HEAD、对应 CI run、job、日志；避免重复提交正在运行的任务，发现并发变更先核对。
3. 按 NEXT_TASKS 中优先级推进；失败分析、最小修复、重新测试；完成以可复现的测试证据为准。
4. 每次实际研发或验收完成后，更新 MASTER_PLAN 的阶段状态以及对应 STATUS/NEXT_TASKS；记录工作日期、已完成任务、被测 Commit SHA、CI Run ID、Job ID、实际测试及范围、失败原因、阻塞、下一步及风险。无 CI 则标明未运行/等待，不能编造。
5. 纯文档或未接入现有部署的目录骨架提交可使用 [skip ci]（须注明未测试） 避免重复部署；将最近已验证研发提交与当前分支 HEAD 区分，不要求文档记录自身 SHA。下一轮实时检查 HEAD。
6. 仅使用可信代码和已授权资源；不覆盖其他站点、不停止其他服务、不扩大权限、不绕过授权。不得记录密码、令牌、连接标识、内网敏感参数、客户保密资料或真实个人数据。公开仓库使用自托管 Runner 存在风险，建议经授权后转私有并限制运行来源。
7. 公网首页验收成功后停止首页上线专项任务，不等同于业务研发全部完成。完整研发任务全部完成后停止。
8. 上下文即将不足时先落库并核实提交，再给出交接 Prompt。新窗口从本目录恢复，无需重复已通过的工作。

## 新窗口交接 Prompt

读取本仓库 dev/initial-homepage 的 docs/development/MASTER_PLAN.md 、TECH_STACK.md 和各独立研发线的 STATUS.md、NEXT_TASKS.md。按当前授权账户查询真实 HEAD、CI、job、日志，依优先级继续。每次完成后更新对应文档，区分已验证、待验证、失败与阻塞；严禁虚报、泄露凭据或修改其他项目。

## 独立代码目录与研发线

| 代码目录 | 研发档案 |
|---|---|
| apps/consumer-app/ — 消费者 APP | [STATUS](consumer-app/STATUS.md) / [NEXT_TASKS](consumer-app/NEXT_TASKS.md) |
| apps/merchant-workbench/ — 商家工作台 | [STATUS](merchant-workbench/STATUS.md) / [NEXT_TASKS](merchant-workbench/NEXT_TASKS.md) |
| apps/provider-workbench/ — 服务商工作台 | [STATUS](provider-workbench/STATUS.md) / [NEXT_TASKS](provider-workbench/NEXT_TASKS.md) |
| apps/admin-console/ — 平台管理后台 | [STATUS](admin-console/STATUS.md) / [NEXT_TASKS](admin-console/NEXT_TASKS.md) |
| services/backend/ — 统一后端 | [STATUS](backend/STATUS.md) / [NEXT_TASKS](backend/NEXT_TASKS.md) |
| packages/shared/ — 共享组件 | [共享前端状态](frontend-ui/STATUS.md) |

本次已创建四个独立静态入口骨架及源码/测试目录，后端与共享目录为空骨架。各端正式技术栈已确认，具体依赖版本与运行环境待验证；独立源码目录不代表必须四个独立安装包。现有 site/index.html 及 CI 部署路径保持不变，新目录尚未接入部署和 CI。最近成功 CI 仅证明原测试首页。新窗口读取对应研发线文件，不要混写不同角色的代码或状态。公共进度仍更新总计划；前端共性工作更新 frontend-ui，角色工作更新对应独立档案。

## 已确认技术栈（2026-12-04）

**uni-app + React/Ant Design + ThinkPHP 8.1.x + MySQL 5.7，前后端分离、API 通信。** 正式约束见 [TECH_STACK.md](TECH_STACK.md)。本次只更新选型与任务档案；正式工程初始化、依赖及数据库测试待执行。未经用户批准不得更换框架或数据库主版本。

后台三端统一采用 React + Ant Design（antd），具体版本待初始化验证；消费者端 uni-app 保持不变。以 TECH_STACK.md 为技术选型基线。
