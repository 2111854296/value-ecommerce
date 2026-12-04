# CI/CD 计划

第一批新增 Foundation CI（GitHub 托管 Ubuntu 环境，非生产 Runner）：admin-build、merchant-build、database-migration 三个独立 Job。仅在指定研发分支及相关路径变更时触发，权限 contents: read。前端先锁定直接依赖版本，CI 安装、测试菜单结构、构建；下一步提交经验证的 lockfile 并切换 npm ci，再补浏览器/接口测试。数据库使用一次性 MySQL 5.7 测试容器，不连接真实数据库。

Homepage CI 保持既有部署，触发路径限定 site/**，避免后台/数据库提交重跑源站部署。暂不将后台原型部署到域名。

后续按研发阶段逐步增加 provider-ci、backend-ci、app-ci、integration-ci、deploy-ci。发布只使用经验证构建物，独立批准、健康检查、回滚。每次检查真实 Run、Job、日志；失败修复，完成后落库。新 CI 尚待首次执行，不能用历史首页 CI 代替。
