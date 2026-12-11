import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const base = 'http://localhost:5177'
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/browsing-history'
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
    const pageEl = document.querySelector('.bh-page')
    const footer = document.querySelector('.bh-footer')
    const titles = Array.from(document.querySelectorAll('.bh-name')).map((el) => (el.textContent || '').trim())
    const prices = Array.from(document.querySelectorAll('.bh-price')).map((el) => (el.textContent || '').trim())
    const unavailable = Array.from(document.querySelectorAll('.bh-unavailable')).map((el) => (el.textContent || '').trim())
    const groupTitles = Array.from(document.querySelectorAll('.bh-group-title')).map((el) => (el.textContent || '').trim())
    const selected = Array.from(document.querySelectorAll('.bh-select-icon')).filter((img) => {
      const src = img.currentSrc || img.src || ''
      return /\/selected\.svg(\?|$)/.test(src)
    }).length
    return {
      hasPage: !!pageEl,
      title: (document.querySelector('.bh-nav-title')?.textContent || '').trim(),
      manageText: (document.querySelector('.bh-nav-manage')?.textContent || '').trim(),
      summary: (document.querySelector('.bh-summary-label')?.textContent || '').trim(),
      groupTitles,
      cards: document.querySelectorAll('.bh-card').length,
      titles,
      prices,
      unavailable,
      selected,
      hasFooter: !!footer,
      footerCount: (document.querySelector('.bh-footer-count')?.textContent || '').trim(),
      emptyTitle: (document.querySelector('.bh-state-title')?.textContent || '').trim(),
      hasRetry: Array.from(document.querySelectorAll('.bh-state-btn')).some((el) => /重新加载/.test(el.textContent || '')),
      hasGoMall: Array.from(document.querySelectorAll('.bh-state-btn')).some((el) => /去商城/.test(el.textContent || '')),
      visibleTabBar,
      overflowX,
      debug: window.__browsingHistoryDebug || null,
      icons: Array.from(document.querySelectorAll('.bh-page img')).slice(0, 12).map((img) => ({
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
  await page.goto(`${base}/#/pages/browsing-history/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/browsing-history-b10-03-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/browsing-history/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.list = await metrics(page)
  await page.screenshot({ path: `${out}/browsing-history-b10-03-list.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/browsing-history/index?manage=1`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  await page.evaluate(() => {
    const first = document.querySelector('.bh-select')
    if (first) first.click()
  })
  await page.waitForTimeout(400)
  report.states.manage = await metrics(page)
  await page.screenshot({ path: `${out}/browsing-history-b10-03-manage.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/browsing-history/index?demo=empty`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.empty = await metrics(page)
  await page.screenshot({ path: `${out}/browsing-history-b10-03-empty.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/browsing-history/index?demo=error`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.error = await metrics(page)
  await page.screenshot({ path: `${out}/browsing-history-b10-03-error.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/browsing-history/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  await page.screenshot({ path: `${out}/browsing-history-b10-03-final.png`, fullPage: false })
  report.states.final = await metrics(page)
  await page.close()
}

report.widthsOk = Object.values(report.widths).every((w) => w.hasPage && !w.overflowX && !w.visibleTabBar)
report.statesOk = Boolean(
  report.states.list?.cards === 3
  && report.states.list?.groupTitles?.includes('今天')
  && report.states.list?.groupTitles?.includes('昨天')
  && report.states.manage?.hasFooter
  && report.states.empty?.hasGoMall
  && report.states.error?.hasRetry,
)

writeFileSync(`${out}/browsing-history-b10-03-report.json`, JSON.stringify(report, null, 2))
await browser.close()
console.log(JSON.stringify({
  widthsOk: report.widthsOk,
  statesOk: report.statesOk,
  list: report.states.list,
  manage: report.states.manage,
  empty: report.states.empty,
  error: report.states.error,
}, null, 2))
