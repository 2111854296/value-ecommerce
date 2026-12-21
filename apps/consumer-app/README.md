# 消费者 APP

uni-app + Vue 3 消费者端工程。客户端只调用独立 `/api/app/v1/` API，不复用后台或商家认证。

## 本地开发

要求 Node.js 22.12 或更新版本：

```sh
npm ci
npm test
npm run dev:h5
npm run build:h5
```

H5 默认请求同源 `/api/app/v1`。部署在不同 API 主机时，通过构建变量 `VITE_CONSUMER_API_BASE_URL` 设置以 `/api/app/v1` 结尾的 API 基址，并由服务端配置 CORS。

## 已接入

- 登录调用 `POST /auth/login`，保存消费者 Bearer token，并用 `GET /auth/me` 校验身份。我的页面刷新会话状态并调用退出 API。
- 注册 API 客户端映射到 `POST /auth/register`。界面在服务协议与隐私政策版本未发布前禁用提交；API 认证能力本身也默认关闭，需服务端显式设置 `CONSUMER_AUTH_ENABLED=1`。
- 首页、商城、分类、搜索和详情通过消费者商品目录客户端读取 `/products` 与 `/products/{id}`。C-02 后端公开目录路由尚待 A 线确认可售谓词与字段投影，因此当前会显示待接入状态，不显示本地演示商品。
- 购物车、下单等尚未接入，不展示本地虚构商品或金额。

API 客户端位于 `src/api/`，页面位于 `src/pages/` 与 `src/components/`。目录响应字段目前只是等 A 线契约确认后的客户端预期，未声明为正式 API 合同。客户端错误和 API 映射测试位于 `tests/`。接口和业务进度见 [C 线 STATUS](../../docs/development/app-api/STATUS.md) 与 [NEXT_TASKS](../../docs/development/app-api/NEXT_TASKS.md)。
