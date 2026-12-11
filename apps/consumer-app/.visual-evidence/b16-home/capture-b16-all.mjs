import { chromium } from 'playwright'
import { mkdirSync, writeFileSync } from 'fs'

const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/b16-home'
mkdirSync(out, { recursive: true })
const bases = [
  'http://localhost:5180',
  'http://localhost:5179',
  'http://localhost:5173',
]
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
  await page.waitForTimeout(1800)
  const metrics = evaluate
    ? await page.evaluate(evaluate)
    : await page.evaluate(() => ({
      title: document.title,
      body: (document.body?.innerText || '').slice(0, 280),
      tabVisible: [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
        const s = getComputedStyle(el)
        return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
      }),
    }))
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: false })
  await page.close()
  return metrics
}

const tabCheck = () => [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8)

const report = { base, ok: false, checks: {} }

report.checks.foodBrand = await shot(
  'b16-01-food-brand',
  '/#/pages/food-brand/index?id=fixture-food-burger',
  () => ({
    title: document.querySelector('.b16d-title')?.textContent?.trim() || '',
    footerDisabled: document.querySelector('.b16d-action')?.classList?.contains('is-disabled') === true,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)
report.checks.foodBrandError = await shot('b16-01-food-brand-error', '/#/pages/food-brand/index?demo=error')

report.checks.localMerchant = await shot(
  'b16-02-local-merchant',
  '/#/pages/local-merchant/index?id=fixture-local-food',
  () => ({
    title: document.querySelector('.b16d-title')?.textContent?.trim() || '',
    footerDisabled: document.querySelector('.b16d-action')?.classList?.contains('is-disabled') === true,
    noRating: !(document.body?.innerText || '').includes('4.9') && !(document.body?.innerText || '').includes('评分'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.localService = await shot(
  'b16-03-local-service',
  '/#/pages/local-service/index?id=fixture-local-food',
  () => ({
    title: document.querySelector('.b16d-title')?.textContent?.trim() || '',
    footerDisabled: document.querySelector('.b16d-action')?.classList?.contains('is-disabled') === true,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.rewardRecords = await shot(
  'b16-04-reward-records',
  '/#/pages/reward-records/index',
  () => ({
    count: document.querySelectorAll('.rwr-card').length,
    pager: !!document.querySelector('.app-pagination'),
    rewardFake: (document.body?.innerText || '').includes('已到账'),
    debug: window.__rewardRecordsDebug || null,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)
report.checks.rewardEmpty = await shot('b16-04-reward-records-empty', '/#/pages/reward-records/index?demo=empty')

report.checks.scanTxn = await shot(
  'b16-05-scan-transaction',
  '/#/pages/transaction-detail/index?id=txn-scan-001&channel=scan',
  () => ({
    badge: document.querySelector('.txd-channel-badge')?.textContent?.trim() || '',
    successConfirmed: window.__transactionDetailDebug?.successConfirmed === true,
    channelKind: window.__transactionDetailDebug?.channelKind || '',
    repayEnabled: window.__transactionDetailDebug?.repayEnabled === true,
    pending: !!(document.querySelector('.txd-pending-banner')?.textContent || ''),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.giftDetail = await shot(
  'b16-06-gift-detail',
  '/#/pages/gift-detail/index?id=gift-pending-1',
  () => ({
    title: document.querySelector('.b16d-title')?.textContent?.trim() || '',
    footerDisabled: document.querySelector('.b16d-action')?.classList?.contains('is-disabled') === true,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.giftRecords = await shot(
  'b16-07-gift-records',
  '/#/pages/gift-records/index',
  () => ({
    count: document.querySelectorAll('.rwr-card').length,
    pager: !!document.querySelector('.app-pagination'),
    debug: window.__giftRecordsDebug || null,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.entries = await shot(
  'b16-entries',
  '/#/pages/reward-video/index',
  () => ({
    recordsLink: (document.body?.innerText || '').includes('观看记录'),
  }),
)

const noTab = [
  report.checks.foodBrand,
  report.checks.localMerchant,
  report.checks.localService,
  report.checks.rewardRecords,
  report.checks.scanTxn,
  report.checks.giftDetail,
  report.checks.giftRecords,
].every((c) => c && c.tabVisible !== true)

const actionsDisabled = [
  report.checks.foodBrand,
  report.checks.localMerchant,
  report.checks.localService,
  report.checks.giftDetail,
].every((c) => c && c.footerDisabled === true)

const pagers = report.checks.rewardRecords?.pager === true && report.checks.giftRecords?.pager === true
const scanSafe = report.checks.scanTxn?.channelKind === 'scan'
  && report.checks.scanTxn?.successConfirmed !== true
  && report.checks.scanTxn?.repayEnabled !== true
  && report.checks.scanTxn?.badge === '扫码渠道'
const noFakeReward = report.checks.rewardRecords?.rewardFake !== true

report.ok = noTab && actionsDisabled && pagers && scanSafe && noFakeReward

writeFileSync(`${out}/b16-all-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify({
  base,
  ok: report.ok,
  noTab,
  actionsDisabled,
  pagers,
  scanSafe,
  noFakeReward,
}, null, 2))

await browser.close()
process.exit(report.ok ? 0 : 1)
