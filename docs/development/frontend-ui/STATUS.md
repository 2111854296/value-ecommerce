# 前端与 UI — STATUS

更新日期：2026-12-04（UTC）。

## 已完成
- 静态测试首页 site/index.html，已通过 HTML 结构、内部锚点及临时 HTTP 预览检查。
- 已具备测试首页自动部署链路；Nginx 本机返回 HTTP 200，页面与提交内容一致。
- 曾讨论四种视觉方向，尚未获正式定稿；不把生成式选型图作为已验收设计或已实现功能。

## 测试证据
最近已验证研发提交：`30106dfb64c681d934c3f86591eea5a59c4ea5b0`；[CI Run 47356530532](https://github.com/2111854296/value-ecommerce/actions/runs/47356530532)，Job `145122432433`，completed/success。2026-12-04 14:41 UTC 日志确认。此记录不等同于后续纯文档提交的 HEAD；接手时实时查询。

## 尚未完成
- 公网 HTTPS 及实际浏览器验收。
- 客户确认 UI、设计系统、移动端页面、角色入口、接口联调、可访问性与适配测试。
- APP 工程、打包及真机验收均未完成。

## 注意事项
完整功能以批准需求为准；视觉方案可以改变布局，但不得丢失功能。演示数据必须注明，不写入未经批准的业务规则或保密材料。
下一步见 [NEXT_TASKS](NEXT_TASKS.md)。

## 独立端拆分
已建立消费者、商家、服务商、平台管理四个独立源码及研发档案；当前仅入口骨架，未测试或部署。共享 UI 状态保留本文件，各端业务进度独立记录。详见 [MASTER_PLAN](../MASTER_PLAN.md)。

## 技术选型更新
消费者端 uni-app，后台工作台采用 React + Ant Design；各端 API 对接 ThinkPHP 8.1.x，MySQL 5.7 仅由后端访问。见 [TECH_STACK](../TECH_STACK.md)。正式工程及 CI 尚未初始化。

## 正式启动与 CI
已验证研发 Commit `f4a22af1b8203a90a2dd0ec36e1a0c47e68b8fa7`，[Foundation CI Run 47362247985](https://github.com/2111854296/value-ecommerce/actions/runs/47362247985)，2026-12-04 15:13 UTC，completed/success（3/3 Job）。
用户已确认平台管理后台视觉方向；平台及商家 React/Ant Design 首版构建与菜单测试成功，未完成真实浏览器对照验收及 API。消费者端按已确认顺序最后研发。

## UI 强制设计 Skill（2026-12-05）
依据用户要求，仓库所有 UI 设计、开发、修复和审查必须先读取根目录 AGENTS.md 与 .agents/skills/value-ecommerce-ui/SKILL.md 及适用 references。消费者 APP 按红色原图与移动尺寸规范，三个后台保留现有深蓝/浅灰/白卡与 React/Ant Design。每次交付记录真实截图、可访问性、设备适配及测试证据；无真实证据不标验收。当前仅提交规范，不启动 APP，不修改应用/CI/生产，不把既有页面标为已符合。具体数值是工程起始值，按实际设备验证。

## 第二十九批最终验收 CI-29（修复后）
实际受测 Commit `9ba6c4530b72fb251ddde39a62dac5cc7613c7b3`，[Run 47460315067](https://github.com/2111854296/value-ecommerce/actions/runs/47460315067) completed/success，6/6 Job。backend-api 145483959271：387项原HTTP、174项服务商HTTP，既有专项全部通过；browser-integration 145483958931：原两端86项、服务商25项真实Chromium（2026-12-05T01:19:32.0014366Z Provider Chromium login/scope/revocation/logout checks passed: 25）；database-migration 145483958993：48表89外键；provider-build 145483958955、merchant-build 145483958971、admin-build 145483959247成功。明确可访问名称及真实详情响应回归通过，PW-002B最小只读功能验收通过，不等于服务商全部功能或视觉通过。

## 第三十批 PW-003A 服务商异常状态及桌面渲染证据（待CI）
先行实施PW-003已有功能的测试加固，不将PW-001/PW-002整体勾为完成，不新增未批准业务。保留原浏览器及HTTP断言；独立CI夹具暂时把区域A的归属移至无服务商角色的用户404所对应服务商，原列表过期后从真实API得到404、抽屉不显示记录及其他区域，再恢复原夹具并复测真实200、键盘Escape关闭；独立B会话在服务商被禁用后真实详情403、清除会话及数据，保留原列表403。只调整测试夹具、测试及CI证据上传，无业务代码/数据库迁移、角色扩权、APP改动。截图使用隔离合成数据，登录空表单、概览、区域空下级、团队有下级，在1280×800、1440×900、1920×1080检查非预期页面横向溢出并截图；404状态另截图。CI artifact provider-ui-evidence保留7天，人工查看仍待完成；不得将截图生成当视觉验收。已读取仓库AGENTS、UI Skill v1.0、设计变量、交互及管理后台、验收门禁和现有服务商源码。UI-01：已读规范且不改变原设计；UI-02/05/06/10：待渲染证据和人工查看（200%缩放、窄屏、真实对比、字体及焦点恢复未覆盖）；UI-03：无新媒体；UI-04/07/08：新增局部键盘、真实404/403、隔离及恢复验证待CI；UI-09：本批CI待完成；UI-11：后台不适用。完整权限、成员管理、收益规则及第三方授权仍未确认；正式发布和APP开发不得提前。
