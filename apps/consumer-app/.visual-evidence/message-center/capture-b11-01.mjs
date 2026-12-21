import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const base = 'http://localhost:5177'
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/message-center'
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
    const titles = Array.from(document.querySelectorAll('.mc-card-title')).map((el) => (el.textContent || '').trim())
    const unreadTexts = Array.from(document.querySelectorAll('.mc-unread-text')).map((el) => (el.textContent || '').trim())
    return {
      hasPage: !!document.querySelector('.mc-page'),
      title: (document.querySelector('.mc-nav-title')?.textContent || '').trim(),
      markAll: (document.querySelector('.mc-nav-read')?.textContent || '').trim(),
      markAllDisabled: document.querySelector('.mc-nav-read')?.classList?.contains('is-disabled') || false,
      categories: Array.from(document.querySelectorAll('.mc-category-label')).map((el) => (el.textContent || '').trim()),
      section: (document.querySelector('.mc-section-title')?.textContent || '').trim(),
      filterAction: (document.querySelector('.mc-section-action')?.textContent || '').trim(),
      cards: document.querySelectorAll('.mc-card').length,
      titles,
      unreadTexts,
      emptyTitle: (document.querySelector('.mc-state-title')?.textContent || '').trim(),
      hasRetry: Array.from(document.querySelectorAll('.mc-state-btn')).some((el) => /重新加载/.test(el.textContent || '')),
      visibleTabBar,
      overflowX,
      debug: window.__messageCenterDebug || null,
      icons: Array.from(document.querySelectorAll('.mc-page img')).slice(0, 14).map((img) => ({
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
  await page.goto(`${base}/#/pages/messages/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/message-center-b11-01-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/messages/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.list = await metrics(page)
  await page.screenshot({ path: `${out}/message-center-b11-01-list.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/messages/index?demo=unread`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.unread = await metrics(page)
  await page.screenshot({ path: `${out}/message-center-b11-01-unread.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/messages/index?demo=empty`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.empty = await metrics(page)
  await page.screenshot({ path: `${out}/message-center-b11-01-empty.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/messages/index?demo=error`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.error = await metrics(page)
  await page.screenshot({ path: `${out}/message-center-b11-01-error.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/messages/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  await page.locator('.mc-card').first().click()
  await page.waitForTimeout(700)
  report.states.systemToast = await page.evaluate(() => {
    const toastNodes = Array.from(document.querySelectorAll('.uni-toast, .uni-sample-toast, .uni-toast__content, .uni-toast-text, uni-toast'))
    return {
      toast: toastNodes.map((el) => (el.textContent || '').trim()).filter(Boolean).join(' | '),
      bodyText: document.body.innerText.includes('B11-02'),
    }
  })
  await page.screenshot({ path: `${out}/message-center-b11-01-final.png`, fullPage: false })
  await page.close()
}

report.widthsOk = Object.values(report.widths).every((w) => w.hasPage && !w.overflowX && !w.visibleTabBar)
report.statesOk = Boolean(
  report.states.list?.cards === 3
  && report.states.list?.unreadTexts?.length === 2
  && report.states.unread?.cards === 2
  && report.states.unread?.section === '未读消息'
  && report.states.empty?.emptyTitle === '暂无消息'
  && report.states.error?.hasRetry,
)

writeFileSync(`${out}/message-center-b11-01-report.json`, JSON.stringify(report, null, 2))
await browser.close()
console.log(JSON.stringify({
  widthsOk: report.widthsOk,
  statesOk: report.statesOk,
  list: report.states.list,
  unread: report.states.unread,
  empty: report.states.empty,
  error: report.states.error,
  systemToast: report.states.systemToast,
}, null, 2))
