import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const base = 'http://localhost:5177'
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/store-favorites'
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
    const pageEl = document.querySelector('.sf-page')
    const footer = document.querySelector('.sf-footer')
    const titles = Array.from(document.querySelectorAll('.sf-name')).map((el) => (el.textContent || '').trim())
    const visitBtns = Array.from(document.querySelectorAll('.sf-visit')).map((el) => (el.textContent || '').trim())
    const disabled = Array.from(document.querySelectorAll('.sf-visit-disabled')).map((el) => (el.textContent || '').trim())
    const selected = Array.from(document.querySelectorAll('.sf-select-icon')).filter((img) => {
      const src = img.currentSrc || img.src || ''
      return /\/selected\.svg(\?|$)/.test(src)
    }).length
    return {
      hasPage: !!pageEl,
      title: (document.querySelector('.sf-nav-title')?.textContent || '').trim(),
      manageText: (document.querySelector('.sf-nav-manage')?.textContent || '').trim(),
      summary: (document.querySelector('.sf-summary-count')?.textContent || '').trim(),
      switchActive: (document.querySelector('.sf-switch-item.is-active')?.textContent || '').trim(),
      cards: document.querySelectorAll('.sf-card').length,
      titles,
      visitBtns,
      unavailable: disabled,
      selected,
      hasFooter: !!footer,
      footerCount: (document.querySelector('.sf-footer-count')?.textContent || '').trim(),
      emptyTitle: (document.querySelector('.sf-state-title')?.textContent || '').trim(),
      hasRetry: Array.from(document.querySelectorAll('.sf-state-btn')).some((el) => /重新加载/.test(el.textContent || '')),
      hasGoMall: Array.from(document.querySelectorAll('.sf-state-btn')).some((el) => /去商城/.test(el.textContent || '')),
      visibleTabBar,
      overflowX,
      debug: window.__storeFavoritesDebug || null,
      icons: Array.from(document.querySelectorAll('.sf-page img')).slice(0, 12).map((img) => ({
        src: (img.currentSrc || img.src || '').split('?')[0],
        dw: Math.round(img.getBoundingClientRect().width),
        nw: img.naturalWidth,
      })),
    }
  })
}

async function clickText(page, text) {
  const clicked = await page.evaluate((label) => {
    const nodes = Array.from(document.querySelectorAll('button, .uni-button, view, text, span, div'))
    const target = nodes.find((el) => (el.textContent || '').trim() === label)
    if (!target) return false
    target.click()
    return true
  }, text)
  await page.waitForTimeout(500)
  return clicked
}

const browser = await chromium.launch({ headless: true })
const report = { widths: {}, states: {} }

for (const width of [320, 375, 390, 414]) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-favorites/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/store-favorites-b10-02-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-favorites/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.list = await metrics(page)
  await page.screenshot({ path: `${out}/store-favorites-b10-02-list.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-favorites/index?manage=1`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  await page.evaluate(() => {
    const first = document.querySelector('.sf-select')
    if (first) first.click()
  })
  await page.waitForTimeout(400)
  report.states.manage = await metrics(page)
  await page.screenshot({ path: `${out}/store-favorites-b10-02-manage.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-favorites/index?demo=empty`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.empty = await metrics(page)
  await page.screenshot({ path: `${out}/store-favorites-b10-02-empty.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-favorites/index?demo=error`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.error = await metrics(page)
  await page.screenshot({ path: `${out}/store-favorites-b10-02-error.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-favorites/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  const visitClicked = await page.locator('.sf-visit').first().click()
  await page.waitForTimeout(700)
  report.states.visitToast = await page.evaluate(() => {
    const toastNodes = Array.from(document.querySelectorAll('.uni-toast, .uni-sample-toast, .uni-toast__content, .uni-toast-text, uni-toast'))
    const toastText = toastNodes.map((el) => (el.textContent || '').trim()).filter(Boolean).join(' | ')
    return {
      toast: toastText,
      bodyText: document.body.innerText.includes('店铺首页尚未接入'),
      clicked: true,
    }
  })
  report.states.visitToast.clickResult = visitClicked !== undefined
  await page.screenshot({ path: `${out}/store-favorites-b10-02-final.png`, fullPage: false })
  await page.close()
}

report.widthsOk = Object.values(report.widths).every((w) => w.hasPage && !w.overflowX && !w.visibleTabBar)
report.statesOk = Boolean(
  report.states.list?.cards === 3
  && report.states.manage?.hasFooter
  && report.states.empty?.hasGoMall
  && report.states.error?.hasRetry,
)

writeFileSync(`${out}/store-favorites-b10-02-report.json`, JSON.stringify(report, null, 2))
await browser.close()
console.log(JSON.stringify({
  widthsOk: report.widthsOk,
  statesOk: report.statesOk,
  list: report.states.list,
  manage: report.states.manage,
  empty: report.states.empty,
  error: report.states.error,
  visitToast: report.states.visitToast,
}, null, 2))
