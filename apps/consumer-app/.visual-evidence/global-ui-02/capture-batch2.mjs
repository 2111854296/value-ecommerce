import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const base = 'http://localhost:5177'
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/global-ui-02'
mkdirSync(out, { recursive: true })

const pages = [
  ['video', '/#/pages/video/index'],
  ['mall', '/#/pages/mall/index'],
  ['tasks', '/#/pages/tasks/index'],
  ['messages', '/#/pages/messages/index'],
  ['chats', '/#/pages/message-chats/index'],
  ['orders', '/#/pages/orders/index'],
  ['favorites', '/#/pages/favorites/index'],
  ['history', '/#/pages/browsing-history/index'],
  ['cart', '/#/pages/cart/index'],
  ['ledger', '/#/pages/ledger/index'],
]

async function metrics(page) {
  return page.evaluate(() => {
    const app = document.querySelector('.app-page')
    const chrome = document.querySelector('.app-page__chrome')
    const body = document.querySelector('.app-page__body')
    const tabs = Array.from(document.querySelectorAll('.bottom-tab-bar, .app-tab-bar, .uni-tabbar'))
    const visibleTabs = tabs.filter((el) => {
      const s = getComputedStyle(el)
      const r = el.getBoundingClientRect()
      return s.display !== 'none' && s.visibility !== 'hidden' && Number(s.opacity) > 0 && r.height > 8
    }).length
    const overflowX = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
    const docScroll = document.documentElement.scrollHeight > document.documentElement.clientHeight + 2
      && getComputedStyle(document.documentElement).overflowY !== 'hidden'
    return {
      hasAppPage: !!app,
      hasChrome: !!chrome,
      hasBody: !!body,
      visibleTabs,
      overflowX,
      title: (document.querySelector('.app-nav__title, .video-brand-title, .mall-brand-title, .tasks-brand-title')?.textContent || '').trim(),
    }
  })
}

const browser = await chromium.launch({ headless: true })
const report = { pages: {} }

for (const [name, path] of pages) {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  try {
    await page.goto(base + path, { waitUntil: 'networkidle', timeout: 60000 })
    await page.waitForTimeout(2000)
    report.pages[name] = await metrics(page)
    await page.screenshot({ path: `${out}/batch2-${name}.png`, fullPage: false })
  } catch (err) {
    report.pages[name] = { error: err.message }
  }
  await page.close()
}

report.ok = Object.values(report.pages).every((p) => (
  p.hasAppPage && !p.overflowX && p.hasChrome && p.hasBody && !p.error
))

writeFileSync(`${out}/batch2-report.json`, JSON.stringify(report, null, 2))
await browser.close()
console.log(JSON.stringify(report, null, 2))
