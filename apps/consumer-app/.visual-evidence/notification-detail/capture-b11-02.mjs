import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const base = 'http://localhost:5177'
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/notification-detail'
mkdirSync(out, { recursive: true })

async function metrics(page) {
  return page.evaluate(() => {
    const tabNodes = Array.from(document.querySelectorAll('.app-tab-bar, .bottom-tab-bar, .tab-bar, .uni-tabbar'))
    const visibleTabBar = tabNodes.some((el) => {
      const style = getComputedStyle(el)
      const rect = el.getBoundingClientRect()
      return style.display !== 'none'
        && style.visibility !== 'hidden'
        && Number(style.opacity) > 0
        && rect.height > 8
    })
    const overflowX = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
    return {
      hasPage: !!document.querySelector('.nd-page'),
      title: (document.querySelector('.nd-nav-title')?.textContent || '').trim(),
      type: (document.querySelector('.nd-type')?.textContent || '').trim(),
      noticeTitle: (document.querySelector('.nd-title')?.textContent || '').trim(),
      bodyPreview: (document.querySelector('.nd-body-text')?.textContent || '').trim().slice(0, 40),
      hasOrderAction: !!document.querySelector('.nd-order-action'),
      orderLabel: (document.querySelector('.nd-order-action')?.textContent || '').trim(),
      info: (document.querySelector('.nd-info-text')?.textContent || '').trim(),
      emptyTitle: (document.querySelector('.nd-state-title')?.textContent || '').trim(),
      hasRetry: Array.from(document.querySelectorAll('.nd-state-btn')).some((el) => /重新加载/.test(el.textContent || '')),
      visibleTabBar,
      overflowX,
      debug: window.__notificationDetailDebug || null,
      icons: Array.from(document.querySelectorAll('.nd-page img')).slice(0, 10).map((img) => ({
        src: (img.currentSrc || img.src || '').split('?')[0],
        dw: Math.round(img.getBoundingClientRect().width),
        nw: img.naturalWidth,
      })),
    }
  })
}

const browser = await chromium.launch({ headless: true })
const report = { widths: {}, states: {} }

for (const width of [320, 375, 390, 414]) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/notification/index?id=msg-001`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/notification-detail-b11-02-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/notification/index?id=msg-001`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.notice = await metrics(page)
  await page.screenshot({ path: `${out}/notification-detail-b11-02-notice.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/notification/index?id=msg-002`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.order = await metrics(page)
  await page.screenshot({ path: `${out}/notification-detail-b11-02-order.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/notification/index?id=msg-001&demo=error`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.error = await metrics(page)
  await page.screenshot({ path: `${out}/notification-detail-b11-02-error.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/messages/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  await page.locator('.mc-card').first().click()
  await page.waitForTimeout(2200)
  report.states.fromCenter = await metrics(page)
  await page.screenshot({ path: `${out}/notification-detail-b11-02-final.png`, fullPage: false })
  await page.close()
}

report.widthsOk = Object.values(report.widths).every((w) => w.hasPage && !w.overflowX && !w.visibleTabBar)
report.statesOk = Boolean(
  report.states.notice?.type === '系统通知'
  && report.states.notice?.noticeTitle === '平台服务通知'
  && !report.states.notice?.hasOrderAction
  && report.states.order?.type === '订单消息'
  && report.states.order?.hasOrderAction
  && report.states.error?.hasRetry
  && report.states.fromCenter?.noticeTitle === '平台服务通知',
)

writeFileSync(`${out}/notification-detail-b11-02-report.json`, JSON.stringify(report, null, 2))
await browser.close()
console.log(JSON.stringify({
  widthsOk: report.widthsOk,
  statesOk: report.statesOk,
  notice: report.states.notice,
  order: report.states.order,
  error: report.states.error,
  fromCenter: report.states.fromCenter,
}, null, 2))
