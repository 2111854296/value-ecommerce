# 价值电商项目研发指令

适用于整个仓库，所有 AI 研发窗口、人工开发及代码审查。遵守 README.md 的授权、分支、CI、保密和研发顺序。

## UI 强制入口
凡涉及任何端的页面、组件、字体、颜色、图标、图片、布局、表单、导航、交互、响应式、可访问性或 UI 修复/审查，开始前必须读取并执行 [价值电商 UI Skill](.agents/skills/value-ecommerce-ui/SKILL.md) 及其适用 references。不得以历史对话摘要代替实际文件；纯后端任务无 UI 改动可不加载。消费者 APP 必须同时读取 [首页需求](docs/development/consumer-app/HOME_REQUIREMENTS.md) 并实际查看 [已确认原图](docs/development/consumer-app/design/consumer-home-reference.webp)，不按图片物理像素直接排版，不得换成通用蓝色模板。三个后台继续各自已确认的深蓝/浅灰/白卡方向，React + Ant Design；不将 APP 红色主题强加后台。
 
提交前执行 Skill 的验收表，记录实际设备/浏览器、截图、检查结果和未验证项；没有视觉检查证据不得声称 UI 验收通过。CI 构建通过不能替代视觉验收。未获批准的业务规则不得自行实现；未通过现有 CI 不开展下一批。消费者 APP 仍按 P7 最后开发。本文件确立研发规范，不授权提前开发或发布。
