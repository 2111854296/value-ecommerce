import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const bases = ['http://localhost:5179', 'http://localhost:5177', 'http://localhost:5173']
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/store-products'
mkdirSync(out, { recursive: true })

async function pickBase(page) {
  for (const base of bases) {
    try {
      const res = await page.goto(`${base}/`, { waitUntil: 'domcontentloaded', timeout: 8000 })
      if (res && res.ok()) return base
    } catch { /* next */ }
  }
  throw new Error('No local H5 server found')
}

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
    const products = Array.from(document.querySelectorAll('.spg-product'))
    const names = products.map((el) => (el.querySelector('.spg-name')?.textContent || '').trim())
    const prices = products.map((el) => (el.querySelector('.spg-price')?.textContent || '').trim())
    const title = (document.querySelector('.app-nav__title')?.textContent || '').trim()
    const activeCat = (document.querySelector('.sp-cat.is-active')?.textContent || '').trim()
    const activeSort = (document.querySelector('.sp-sort-item.is-active')?.textContent || '').trim()
    const keyword = document.querySelector('.sp-search-input')?.value
      || document.querySelector('input.sp-search-input')?.value
      || ''
    const stateTitle = (document.querySelector('.app-list-state__title')?.textContent || '').trim()
    const stateDesc = (document.querySelector('.app-list-state__desc')?.textContent || '').trim()
    const hasClear = Array.from(document.querySelectorAll('.app-list-state__action, button, .uni-button'))
      .some((el) => /清除筛选/.test(el.textContent || ''))
    const hasRetry = Array.from(document.querySelectorAll('.app-list-state__action, button, .uni-button'))
      .some((el) => /重新加载/.test(el.textContent || ''))
    const moreText = Array.from(document.querySelectorAll('.app-list-state__title'))
      .map((el) => (el.textContent || '').trim())
      .find((t) => /加载|全部商品|筛选结果|上拉/.test(t)) || ''
    const filtersFixed = !!document.querySelector('.app-page__chrome .sp-filters')
    const overflowX = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
    return {
      hasPage: !!document.querySelector('.sp-page'),
      title,
      activeCat,
      activeSort,
      keyword,
      productCount: products.length,
      names,
      prices,
      stateTitle,
      stateDesc,
      hasClear,
      hasRetry,
      moreText,
      filtersFixed,
      visibleTabBar,
      overflowX,
      debug: window.__storeProductsDebug || null,
    }
  })
}

async function waitReady(page) {
  await page.waitForTimeout(2600)
}

const browser = await chromium.launch({ headless: true })
const probe = await browser.newPage()
const base = await pickBase(probe)
await probe.close()
const report = { base, widths: {}, states: {}, behaviors: {} }

for (const width of [320, 360, 375, 390, 414, 430]) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-products/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/store-products-b12-02-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-products/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.list = await metrics(page)
  await page.screenshot({ path: `${out}/store-products-b12-02-list.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-products/index?id=fixture-store-life&demo=filtered`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.filtered = await metrics(page)
  await page.screenshot({ path: `${out}/store-products-b12-02-filtered.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-products/index?id=fixture-store-life&demo=empty`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.empty = await metrics(page)
  await page.screenshot({ path: `${out}/store-products-b12-02-empty.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-products/index?id=fixture-store-life&demo=error`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.error = await metrics(page)
  await page.screenshot({ path: `${out}/store-products-b12-02-error.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-products/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  const before = await metrics(page)
  await page.evaluate(async () => {
    if (window.__storeProductsActions?.loadMore) await window.__storeProductsActions.loadMore()
  })
  await page.waitForTimeout(1800)
  const after = await metrics(page)
  report.states.loadingMore = after
  report.behaviors.pagination = {
    beforeCount: before.productCount,
    afterCount: after.productCount,
    grew: after.productCount > before.productCount,
    moreText: after.moreText,
  }
  await page.screenshot({ path: `${out}/store-products-b12-02-loading-more.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  await page.evaluate(() => {
    const btn = Array.from(document.querySelectorAll('.sh-tab, button, .uni-button'))
      .find((el) => /店铺分类/.test(el.textContent || ''))
    btn?.click()
  })
  await page.waitForTimeout(2400)
  const opened = await metrics(page)
  report.behaviors.fromStoreHome = {
    opened: opened.hasPage && opened.productCount > 0,
    title: opened.title,
    visibleTabBar: opened.visibleTabBar,
    filtersFixed: opened.filtersFixed,
  }

  await page.evaluate(() => document.querySelector('.spg-product')?.click())
  await page.waitForTimeout(2000)
  report.behaviors.openDetail = await page.evaluate(() => ({
    hash: location.hash,
    hasDetail: /detail/.test(location.hash),
  }))
  await page.goBack()
  await page.waitForTimeout(1800)
  const restored = await metrics(page)
  report.behaviors.backRestore = {
    hasList: restored.hasPage,
    productCount: restored.productCount,
    category: restored.debug?.category,
    sort: restored.debug?.sort,
  }
  await page.screenshot({ path: `${out}/store-products-b12-02-final.png`, fullPage: false })
  await page.close()
}

const widthsOk = Object.values(report.widths).every((row) => (
  row.hasPage && !row.visibleTabBar && !row.overflowX && row.productCount > 0 && row.title === '店铺商品' && row.filtersFixed
))
const statesOk = (
  report.states.list?.productCount >= 6
  && /家居/.test(report.states.filtered?.activeCat || '')
  && /暂无符合条件的商品/.test(report.states.empty?.stateTitle || '')
  && report.states.empty?.hasClear === true
  && /商品加载失败/.test(report.states.error?.stateTitle || '')
  && report.states.error?.hasRetry === true
  && report.behaviors.pagination?.grew === true
)
const behaviorOk = (
  report.behaviors.fromStoreHome?.opened === true
  && report.behaviors.fromStoreHome?.visibleTabBar === false
  && report.behaviors.fromStoreHome?.filtersFixed === true
  && report.behaviors.backRestore?.hasList === true
)

report.summary = {
  widthsOk,
  statesOk,
  behaviorOk,
  ok: widthsOk && statesOk && behaviorOk,
}

writeFileSync(`${out}/store-products-b12-02-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify({ base, ...report.summary, pagination: report.behaviors.pagination }, null, 2))
await browser.close()
process.exit(report.summary.ok ? 0 : 1)
