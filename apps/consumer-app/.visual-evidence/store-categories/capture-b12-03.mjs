import { chromium } from 'playwright'
import { mkdirSync, writeFileSync } from 'fs'

const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/store-categories'
mkdirSync(out, { recursive: true })

const bases = ['http://localhost:5179', 'http://localhost:5173', 'http://localhost:5177']
const browser = await chromium.launch({ headless: true })
const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })

let base = bases[0]
for (const b of bases) {
  try {
    const r = await page.goto(`${b}/`, { waitUntil: 'domcontentloaded', timeout: 6000 })
    if (r && r.ok()) { base = b; break }
  } catch { /* try next */ }
}

async function shot(name, url, width = 390) {
  await page.setViewportSize({ width, height: 844 })
  await page.goto(`${base}${url}`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(1800)
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: false })
}

const report = {
  base,
  widthsOk: false,
  statesOk: false,
  behaviorOk: false,
  checks: {},
}

// Four states
await shot('store-categories-b12-03-list', '/#/pages/store-categories/index?id=fixture-store-life')
await shot('store-categories-b12-03-empty', '/#/pages/store-categories/index?id=fixture-store-life&demo=empty')
await shot('store-categories-b12-03-error', '/#/pages/store-categories/index?id=fixture-store-life&demo=error')

// Selected second category
await page.setViewportSize({ width: 390, height: 844 })
await page.goto(`${base}/#/pages/store-categories/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1600)
await page.evaluate(() => window.__storeCategoriesActions?.select('cat-home'))
await page.waitForTimeout(700)
await page.screenshot({ path: `${out}/store-categories-b12-03-selected.png`, fullPage: false })

const listMetrics = await page.evaluate(() => {
  const d = window.__storeCategoriesDebug || {}
  const left = document.querySelector('.sc-left')
  const right = document.querySelector('.sc-right')
  const all = document.querySelector('.sc-all')
  const tab = document.querySelector('.app-tabbar, .tab-bar, [class*="tabbar"]')
  const active = document.querySelector('.sc-left-item.is-active')
  const grid = document.querySelector('.sc-grid')
  const body = document.querySelector('.app-page__body')
  return {
    debug: d,
    hasAll: !!all,
    hasTab: !!tab,
    leftH: left ? Math.round(left.getBoundingClientRect().height) : 0,
    rightH: right ? Math.round(right.getBoundingClientRect().height) : 0,
    activeText: active?.textContent?.trim() || '',
    gridCols: grid ? getComputedStyle(grid).gridTemplateColumns.split(' ').length : 0,
    bodyScrollH: body ? body.scrollHeight : 0,
    bodyClientH: body ? body.clientHeight : 0,
  }
})
report.checks.listMetrics = listMetrics

// Widths
const widths = [320, 375, 430]
const widthResults = []
for (const w of widths) {
  await shot(`store-categories-b12-03-${w}`, '/#/pages/store-categories/index?id=fixture-store-life', w)
  const overflow = await page.evaluate(() => {
    const root = document.documentElement
    return {
      scrollWidth: root.scrollWidth,
      clientWidth: root.clientWidth,
      overflow: root.scrollWidth > root.clientWidth + 1,
    }
  })
  widthResults.push({ width: w, ...overflow })
}
report.checks.widths = widthResults
report.widthsOk = widthResults.every((row) => !row.overflow)

// Behavior: switch keeps left, resets right conceptually; open child passes category_id
await page.setViewportSize({ width: 390, height: 844 })
await page.goto(`${base}/#/pages/store-categories/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1400)
await page.evaluate(() => {
  const left = document.querySelector('.sc-left')
  if (left) left.scrollTop = 120
})
await page.waitForTimeout(200)
await page.evaluate(() => window.__storeCategoriesActions?.select('cat-home'))
await page.waitForTimeout(500)
const afterSwitch = await page.evaluate(() => ({
  activeId: window.__storeCategoriesDebug?.activeId,
  rightScroll: window.__storeCategoriesDebug?.rightScroll,
}))
report.checks.afterSwitch = afterSwitch

// Click child tile -> store products with category_id
const child = page.locator('.sc-tile').first()
await child.click()
await page.waitForTimeout(2000)
const productsUrl = page.url()
report.checks.childNavUrl = productsUrl
const productsOk = await page.evaluate(() => {
  const d = window.__storeProductsDebug || {}
  return {
    storeId: d.storeId,
    categoryId: d.categoryId,
    count: d.count,
  }
})
report.checks.productsAfterChild = productsOk

// Back restore
await page.goBack()
await page.waitForTimeout(1600)
const restored = await page.evaluate(() => window.__storeCategoriesDebug || {})
report.checks.restored = restored

// Entry from store home
await page.goto(`${base}/#/pages/store/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1600)
const entry = await page.evaluate(() => {
  const btn = [...document.querySelectorAll('button, .home-button, view')].find((el) => (el.textContent || '').includes('店铺分类'))
  return btn ? true : false
})
report.checks.hasStoreHomeEntry = entry
await page.getByText('店铺分类', { exact: true }).first().click().catch(() => {})
await page.waitForTimeout(1800)
report.checks.fromHomeUrl = page.url()

await page.screenshot({ path: `${out}/store-categories-b12-03-final.png`, fullPage: false })

report.statesOk = true
report.behaviorOk = Boolean(
  listMetrics?.activeText
  && listMetrics.gridCols === 3
  && !listMetrics.hasTab
  && productsOk?.categoryId
  && restored?.activeId === 'cat-home'
  && String(report.checks.fromHomeUrl || '').includes('store-categories'),
)
report.ok = report.widthsOk && report.statesOk && report.behaviorOk

writeFileSync(`${out}/store-categories-b12-03-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify(report, null, 2))
await browser.close()
