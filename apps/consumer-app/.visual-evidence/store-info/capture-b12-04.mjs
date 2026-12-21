import { chromium } from 'playwright'
import { mkdirSync, writeFileSync } from 'fs'

const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/store-info'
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

async function capture(name, url, width = 390) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}${url}`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2000)
  const metrics = await page.evaluate(() => {
    const nav = document.querySelector('.app-nav, .app-page__chrome')
    const footer = document.querySelector('.app-page__footer, .si-footer')
    const contact = document.querySelector('.si-contact')
    const tabVisible = [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
    })
    const title = document.querySelector('.app-list-state__title')?.textContent?.trim()
      || document.querySelector('.si-name')?.textContent?.trim()
      || ''
    return {
      title,
      hasContact: !!contact,
      footerH: footer ? Math.round(footer.getBoundingClientRect().height) : 0,
      navFixed: !!nav,
      tabVisible,
      debug: window.__storeInfoDebug || null,
    }
  })
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: false })
  await page.close()
  return metrics
}

const report = { base, widthsOk: false, statesOk: false, behaviorOk: false, checks: {} }

report.checks.normal = await capture(
  'store-info-b12-04-normal',
  '/#/pages/store-info/index?id=fixture-store-life',
)
report.checks.partial = await capture(
  'store-info-b12-04-partial',
  '/#/pages/store-info/index?id=fixture-store-life&demo=partial',
)
report.checks.error = await capture(
  'store-info-b12-04-error',
  '/#/pages/store-info/index?id=fixture-store-life&demo=error',
)

const widthResults = []
for (const w of [320, 360, 375, 390, 414, 430]) {
  const page = await browser.newPage({ viewport: { width: w, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-info/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(1200)
  await page.screenshot({ path: `${out}/store-info-b12-04-${w}.png`, fullPage: false })
  const overflow = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    clientWidth: document.documentElement.clientWidth,
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
  }))
  widthResults.push({ width: w, ...overflow })
  await page.close()
}
report.checks.widths = widthResults
report.widthsOk = widthResults.every((row) => !row.overflow)

// Entry from store home + contact + back
const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
await page.goto(`${base}/#/pages/store/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1600)
await page.getByText('店铺信息', { exact: true }).first().click()
await page.waitForTimeout(1800)
report.checks.fromHomeUrl = page.url()
await page.screenshot({ path: `${out}/store-info-b12-04-final.png`, fullPage: false })

await page.evaluate(() => window.__storeInfoActions?.toggleQual?.())
await page.waitForTimeout(400)
report.checks.qualExpanded = await page.evaluate(() => window.__storeInfoDebug?.qualExpanded === true)

await page.locator('.si-contact').click()
await page.waitForTimeout(1800)
report.checks.contactUrl = page.url()
const chatOk = String(report.checks.contactUrl || '').includes('message-chat')

await page.goBack()
await page.waitForTimeout(1200)
report.checks.backUrl = page.url()

report.statesOk = Boolean(
  report.checks.normal?.hasContact
  && report.checks.partial?.hasContact
  && !report.checks.error?.hasContact
  && String(report.checks.error?.title || '').includes('失败'),
)
report.behaviorOk = Boolean(
  String(report.checks.fromHomeUrl || '').includes('store-info')
  && chatOk
  && !report.checks.normal?.tabVisible
  && report.checks.qualExpanded,
)
report.ok = report.widthsOk && report.statesOk && report.behaviorOk

writeFileSync(`${out}/store-info-b12-04-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify(report, null, 2))
await browser.close()
