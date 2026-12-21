import { chromium } from 'playwright'
import { mkdirSync, writeFileSync } from 'fs'

const outRoot = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence'
const dirs = {
  logistics: `${outRoot}/logistics`,
  records: `${outRoot}/after-sales-records`,
  progress: `${outRoot}/after-sales-progress`,
}
Object.values(dirs).forEach((d) => mkdirSync(d, { recursive: true }))

const TOKEN = '1'.repeat(64)
const ORDER_ID = '70000000-0000-4000-8000-000000000001'
const REFUND_ID = '901'

const bases = [
  'http://localhost:5173',
  'http://localhost:5179',
  'http://localhost:5180',
]

const browser = await chromium.launch({ headless: true })
let base = bases[0]
{
  const probe = await browser.newPage()
  for (const b of bases) {
    try {
      const r = await probe.goto(`${b}/`, { waitUntil: 'domcontentloaded', timeout: 8000 })
      if (r && (r.ok() || r.status() === 304)) { base = b; break }
    } catch { /* next */ }
  }
  await probe.close()
}

async function withAuth(page) {
  await page.addInitScript((token) => {
    try { sessionStorage.setItem('consumer_app_session_token', token) } catch { /* */ }
    try { localStorage.setItem('consumer_app_session_token', token) } catch { /* */ }
  }, TOKEN)
  await page.goto(`${base}/`, { waitUntil: 'domcontentloaded', timeout: 30000 })
  await page.evaluate((token) => {
    try { sessionStorage.setItem('consumer_app_session_token', token) } catch { /* */ }
    if (window.uni?.setStorageSync) {
      try { window.uni.setStorageSync('consumer_app_session_token', token) } catch { /* */ }
    }
  }, TOKEN)
}

async function shot(folder, name, hashPath, evaluate) {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await withAuth(page)
  const responses = []
  page.on('response', (res) => {
    const u = res.url()
    if (u.includes('/api/app/v1/')) {
      responses.push({ url: u.replace(base, ''), status: res.status() })
    }
  })
  await page.goto(`${base}/#${hashPath}`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  const metrics = await page.evaluate(evaluate)
  const path = `${folder}/${name}.png`
  await page.screenshot({ path, fullPage: false })
  await page.close()
  return { metrics, responses, path }
}

const report = {
  base,
  backend: 'http://127.0.0.1:18765',
  token_prefix: 'ci-order-owner (64x1)',
  order_id: ORDER_ID,
  refund_id: REFUND_ID,
  ok: false,
  pages: {},
}

report.pages.logistics = await shot(
  dirs.logistics,
  'b9-05-logistics-real',
  `/pages/logistics/index?order_id=${encodeURIComponent(ORDER_ID)}`,
  () => ({
    title: document.querySelector('.app-nav-title')?.textContent?.trim() || '',
    body: (document.body?.innerText || '').slice(0, 500),
    packages: document.querySelectorAll('.lg-package-tab').length,
    events: document.querySelectorAll('.lg-event').length,
    tracking: document.querySelector('.lg-waybill-value')?.textContent?.trim() || '',
    error: !!document.querySelector('.lg-state') && (document.body?.innerText || '').includes('失败'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && el.getBoundingClientRect().height > 8
    }),
    debug: window.__logisticsDebug || null,
  }),
)

report.pages.records = await shot(
  dirs.records,
  'b9-08-after-sales-records-real',
  '/pages/after-sales-records/index',
  () => ({
    title: document.querySelector('.app-nav-title')?.textContent?.trim() || '',
    body: (document.body?.innerText || '').slice(0, 500),
    items: document.querySelectorAll('.asr-record').length,
    amountKeepString: (document.body?.innerText || '').includes('12.50'),
    notRefundedClaim: (document.body?.innerText || '').includes('不等于退款到账'),
    fatal: !!document.querySelector('.asr-state-card') && (document.body?.innerText || '').includes('失败'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && el.getBoundingClientRect().height > 8
    }),
    debug: window.__afterSalesRecordsDebug || null,
  }),
)

report.pages.progress = await shot(
  dirs.progress,
  'b9-09-after-sales-progress-real',
  `/pages/after-sales-progress/index?order_id=${encodeURIComponent(ORDER_ID)}&refund_id=${encodeURIComponent(REFUND_ID)}&state=processing`,
  () => ({
    title: document.querySelector('.app-nav-title')?.textContent?.trim() || '',
    body: (document.body?.innerText || '').slice(0, 500),
    events: document.querySelectorAll('.asr-event, .asp-event').length,
    notRefundedClaim: (document.body?.innerText || '').includes('不表示退款到账') || (document.body?.innerText || '').includes('不等于退款到账'),
    fatal: !!document.querySelector('.asp-state-card') && (document.body?.innerText || '').includes('失败'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && el.getBoundingClientRect().height > 8
    }),
    debug: window.__afterSalesProgressDebug || null,
  }),
)

const lgOk = report.pages.logistics.metrics?.debug?.shipmentCount >= 1
  && report.pages.logistics.metrics?.events >= 1
  && !report.pages.logistics.metrics?.tabVisible
const asrOk = report.pages.records.metrics?.items >= 1
  && report.pages.records.metrics?.amountKeepString
  && report.pages.records.metrics?.notRefundedClaim
  && !report.pages.records.metrics?.tabVisible
const aspOk = report.pages.progress.metrics?.events >= 1
  && report.pages.progress.metrics?.notRefundedClaim
  && !report.pages.progress.metrics?.tabVisible

report.ok = Boolean(lgOk && asrOk && aspOk)
report.summary = { logistics: lgOk, records: asrOk, progress: aspOk }

writeFileSync(`${dirs.logistics}/b9-real-api-report.json`, JSON.stringify(report, null, 2))
console.log(JSON.stringify(report.summary, null, 2))
console.log('base=', base, 'ok=', report.ok)
await browser.close()
process.exit(report.ok ? 0 : 1)
