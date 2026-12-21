# B9-05 / B9-08 / B9-09 真实接口验收（2026-12-11）

## 后端

- Target commit: `d498e81965aa2c54ed27ae4854da7d2deb2d2690`
- CI: https://github.com/2111854296/value-ecommerce/actions/runs/48694879790
- consumer-api Job `149679344946`: success
- consumer-app Job: failed (H5 font/layout; unrelated to these four APIs)
- Production 017 migration / PHP API publish: **not confirmed**

## 接口（本地隔离库 `consumer_api_ci` + PHP `127.0.0.1:18765`）

| 页面 | Method Path | 结果 |
|------|-------------|------|
| B9-05 | GET `/api/app/v1/orders/{id}/logistics` | 200，2 shipments，ID 字符串 |
| B9-05 | GET `/api/app/v1/orders/{id}/logistics/{shipment_id}/events` | 200，verified events |
| B9-08 | GET `/api/app/v1/after-sales-records` | 200，`requested_amount` 字符串 `12.50` |
| B9-09 | GET `/api/app/v1/orders/{id}/after-sales/{refund_id}/events` | 200，3 events |
| — | 无 Bearer | 401 UNAUTHENTICATED |

## H5

- Dev: `http://localhost:5173` + `CONSUMER_API_ORIGIN=http://127.0.0.1:18765`
- Capture: `capture-b9-real.mjs` → `b9-real-api-report.json` (`ok: true`)
- Screenshots: `b9-05-logistics-real.png`, `../after-sales-records/b9-08-after-sales-records-real.png`, `../after-sales-progress/b9-09-after-sales-progress-real.png`
- Device: Chromium 390×844 @2x；无 TabBar
- 人工真机视觉：待完成

## 约束核对

- 无模拟物流/售后进度数据（Vite fixture 已移除）
- 订单/物流/售后 ID 保持字符串
- 金额不本地计算
- 售后状态不解释为退款到账
- 401/404/422/503 页面分态已实现
