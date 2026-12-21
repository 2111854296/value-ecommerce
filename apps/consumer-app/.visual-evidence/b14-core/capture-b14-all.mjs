import { chromium } from 'playwright'
import { mkdirSync, writeFileSync } from 'fs'

const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/b14-core'
mkdirSync(out, { recursive: true })
const bases = ['http://localhost:5179', 'http://localhost:5173', 'http://localhost:5177']
const browser = await chromium.launch({ headless: true })

let base = bases[0]
{
  const probe = await browser.newPage()
  for (const b of bases) {
    try {
      const r = await probe.goto(`${b}/`, { waitUntil: 'domcontentloaded', timeout: 6000 })
      if (r && r.ok()) { base = b; break }
    } catch { /* next */ }
  }
  await probe.close()
}

async function shot(name, url, evaluate, width = 390) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}${url}`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(1600)
  const metrics = evaluate ? await page.evaluate(evaluate) : await page.evaluate(() => ({
    title: document.title,
    body: (document.body?.innerText || '').slice(0, 220),
    tabVisible: [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
    }),
  }))
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: false })
  await page.close()
  return metrics
}

const report = { base, ok: false, checks: {} }

report.checks.videoNormal = await shot(
  'b14-01-video-detail-normal',
  '/#/pages/video-detail/index?id=fixture-video-apple',
  () => ({
    title: document.querySelector('.vd-title')?.textContent?.trim() || '',
    aspect: getComputedStyle(document.querySelector('.vd-stage') || document.body).aspectRatio,
    reward: document.querySelector('.vd-reward-note')?.textContent?.includes('不等于') || false,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
    debug: window.__videoDetailDebug || null,
  }),
)
report.checks.videoError = await shot('b14-01-video-detail-error', '/#/pages/video-detail/index?id=fixture-video-apple&demo=error')

report.checks.taskNormal = await shot(
  'b14-02-task-detail-normal',
  '/#/pages/task-detail/index?id=task-signin',
  () => ({
    title: document.querySelector('.td-title')?.textContent?.trim() || '',
    footer: !!document.querySelector('.td-action'),
    rewardConfirmed: window.__taskDetailDebug?.rewardConfirmed === true,
    actionEnabled: window.__taskDetailDebug?.actionEnabled === true,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)
report.checks.taskUnavailable = await shot(
  'b14-02-task-detail-unavailable',
  '/#/pages/task-detail/index?demo=unavailable',
  () => ({
    actionEnabled: window.__taskDetailDebug?.actionEnabled === true,
    label: document.querySelector('.td-action')?.textContent?.trim() || '',
  }),
)

report.checks.taskRecords = await shot(
  'b14-03-task-records',
  '/#/pages/task-records/index',
  () => ({
    count: document.querySelectorAll('.trc-card').length,
    pager: !!document.querySelector('.app-pagination'),
    pagerText: document.querySelector('.app-pagination__meta')?.textContent?.trim() || '',
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)
report.checks.taskRecordsEmpty = await shot('b14-03-task-records-empty', '/#/pages/task-records/index?demo=empty')
report.checks.taskRecordsError = await shot('b14-03-task-records-error', '/#/pages/task-records/index?demo=error')

report.checks.txnRecords = await shot(
  'b14-04-transaction-records',
  '/#/pages/transaction-records/index',
  () => ({
    count: document.querySelectorAll('.txr-card').length,
    pager: !!document.querySelector('.app-pagination'),
    pagerText: document.querySelector('.app-pagination__meta')?.textContent?.trim() || '',
  }),
)
report.checks.txnFiltered = await shot('b14-04-transaction-records-filtered', '/#/pages/transaction-records/index?demo=filtered')

report.checks.txnDetailOk = await shot(
  'b14-05-transaction-detail-success',
  '/#/pages/transaction-detail/index?id=txn-001',
  () => ({
    successConfirmed: window.__transactionDetailDebug?.successConfirmed === true,
    banner: document.querySelector('.txd-success-banner')?.textContent?.trim() || '',
    pending: document.querySelector('.txd-pending-banner')?.textContent?.trim() || '',
  }),
)
report.checks.txnDetailPending = await shot(
  'b14-05-transaction-detail-pending',
  '/#/pages/transaction-detail/index?demo=pending',
  () => ({
    successConfirmed: window.__transactionDetailDebug?.successConfirmed === true,
    banner: document.querySelector('.txd-success-banner')?.textContent?.trim() || '',
    pending: document.querySelector('.txd-pending-banner')?.textContent?.trim() || '',
  }),
)

report.checks.merchantProcessing = await shot(
  'b14-06-merchant-progress-processing',
  '/#/pages/merchant-progress/index?id=app-001',
  () => ({
    status: document.querySelector('.mp-status')?.textContent?.trim() || '',
    redacted: window.__merchantProgressDebug?.identityRedacted === true,
    timeline: window.__merchantProgressDebug?.timeline || 0,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)
report.checks.merchantPartial = await shot(
  'b14-06-merchant-progress-partial',
  '/#/pages/merchant-progress/index?demo=partial',
)

const widths = []
for (const w of [320, 390, 414]) {
  const page = await browser.newPage({ viewport: { width: w, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/video-detail/index?id=fixture-video-apple`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(900)
  await page.screenshot({ path: `${out}/b14-01-video-${w}.png`, fullPage: false })
  widths.push({
    width: w,
    overflow: await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1),
  })
  await page.close()
}
report.checks.widths = widths

// entry flows
const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
await page.goto(`${base}/#/pages/video/index`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1600)
await page.locator('.video-cover').first().click()
await page.waitForTimeout(1600)
report.checks.fromVideoUrl = page.url()
await page.screenshot({ path: `${out}/b14-01-from-video-list.png`, fullPage: false })

await page.goto(`${base}/#/pages/task-records/index`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1200)
report.checks.recordsPagerVisible = await page.locator('.app-pagination').isVisible().catch(() => false)
if (report.checks.recordsPagerVisible) {
  await page.locator('.app-pagination__btn').nth(1).click()
  await page.waitForTimeout(1000)
}
report.checks.recordsPage2 = await page.evaluate(() => window.__taskRecordsDebug || null)
await page.screenshot({ path: `${out}/b14-03-pager-next.png`, fullPage: false })

await page.goto(`${base}/#/pages/transaction-detail/index?id=txn-001`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1200)
await page.locator('.txd-copy').click()
await page.waitForTimeout(600)
report.checks.copyOk = true
await page.close()

report.ok = Boolean(
  report.checks.videoNormal?.title
  && report.checks.videoNormal?.reward
  && !report.checks.videoNormal?.tabVisible
  && report.checks.taskNormal?.footer
  && report.checks.taskNormal?.rewardConfirmed === false
  && report.checks.taskUnavailable?.actionEnabled === false
  && report.checks.taskRecords?.pager
  && report.checks.txnRecords?.pager
  && report.checks.txnDetailOk?.successConfirmed === true
  && report.checks.txnDetailPending?.successConfirmed === false
  && !report.checks.txnDetailPending?.banner
  && report.checks.merchantProcessing?.redacted
  && report.checks.recordsPagerVisible
  && String(report.checks.fromVideoUrl || '').includes('video-detail')
  && widths.every((w) => !w.overflow)
)

writeFileSync(`${out}/b14-all-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify(report, null, 2))
await browser.close()
process.exit(report.ok ? 0 : 1)
