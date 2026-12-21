import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const bases = ['http://localhost:5179', 'http://localhost:5177', 'http://localhost:5173']
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/store-home'
mkdirSync(out, { recursive: true })

async function pickBase(page) {
  for (const base of bases) {
    try {
      const res = await page.goto(`${base}/`, { waitUntil: 'domcontentloaded', timeout: 8000 })
      if (res && res.ok()) return base
    } catch { /* try next */ }
  }
  throw new Error('No local H5 server found on 5179/5177/5173')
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
    const products = Array.from(document.querySelectorAll('.sh-product'))
    const names = products.map((el) => (el.querySelector('.sh-product-name')?.textContent || '').trim())
    const prices = products.map((el) => (el.querySelector('.sh-product-price')?.textContent || '').trim())
    const title = (document.querySelector('.app-nav__title')?.textContent || '').trim()
    const storeName = (document.querySelector('.sh-name')?.textContent || '').trim()
    const favText = (document.querySelector('.sh-fav-text')?.textContent || '').trim()
    const stateTitle = (document.querySelector('.app-list-state__title')?.textContent || '').trim()
    const stateDesc = (document.querySelector('.app-list-state__desc')?.textContent || '').trim()
    const moreText = Array.from(document.querySelectorAll('.app-list-state__title'))
      .map((el) => (el.textContent || '').trim())
      .find((t) => /加载|全部商品|上拉/.test(t)) || ''
    const stickyVisible = !!document.querySelector('.sh-sticky-chrome')
    const overflowX = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
    return {
      hasPage: !!document.querySelector('.sh-page'),
      title,
      storeName,
      favText,
      productCount: products.length,
      names,
      prices,
      stateTitle,
      stateDesc,
      moreText,
      stickyVisible,
      visibleTabBar,
      overflowX,
      debug: window.__storeHomeDebug || null,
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
  await page.goto(`${base}/#/pages/store/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/store-home-b12-01-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.list = await metrics(page)
  await page.screenshot({ path: `${out}/store-home-b12-01-list.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store/index?id=fixture-store-life&demo=empty`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.empty = await metrics(page)
  await page.screenshot({ path: `${out}/store-home-b12-01-empty.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store/index?id=fixture-store-life&demo=error`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.error = await metrics(page)
  await page.screenshot({ path: `${out}/store-home-b12-01-error.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  const before = await metrics(page)
  await page.evaluate(async () => {
    if (window.__storeHomeActions?.loadMore) await window.__storeHomeActions.loadMore()
  })
  await page.waitForTimeout(1800)
  // still exercise scroll + sticky pin
  await page.evaluate(() => {
    const body = document.querySelector('.app-page__body')
    if (body) {
      body.scrollTop = body.scrollHeight
      body.dispatchEvent(new Event('scroll'))
    }
    window.__storeHomeActions?.pinFilters?.(true)
  })
  await page.waitForTimeout(600)
  const after = await metrics(page)
  report.states.loadingMore = after
  report.behaviors.pagination = {
    beforeCount: before.productCount,
    afterCount: after.productCount,
    grew: after.productCount > before.productCount,
    moreText: after.moreText,
  }
  await page.screenshot({ path: `${out}/store-home-b12-01-loading-more.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store/index?id=fixture-store-life`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  await page.evaluate(() => {
    const body = document.querySelector('.app-page__body')
    if (body) {
      body.scrollTop = 240
      body.dispatchEvent(new Event('scroll'))
    }
    window.__storeHomeActions?.pinFilters?.(true)
  })
  await page.waitForTimeout(600)
  report.behaviors.sticky = await metrics(page)
  await page.screenshot({ path: `${out}/store-home-b12-01-sticky.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/store-favorites/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  await page.locator('.sf-card, .sf-visit, .cs-card').first().click({ timeout: 8000 }).catch(async () => {
    await page.getByText('进入店铺').first().click()
  })
  await page.waitForTimeout(2400)
  const opened = await metrics(page)
  report.behaviors.fromFavorites = {
    opened: opened.hasPage && opened.productCount > 0,
    storeName: opened.storeName,
    visibleTabBar: opened.visibleTabBar,
  }

  // favorite toggle sync
  const beforeFav = opened.favText
  await page.evaluate(() => document.querySelector('.sh-fav')?.click())
  await page.waitForTimeout(1200)
  const afterFav = await metrics(page)
  report.behaviors.favoriteToggle = {
    before: beforeFav,
    after: afterFav.favText,
    changed: beforeFav !== afterFav.favText,
  }

  // contact store -> chat
  await page.evaluate(() => {
    const btn = Array.from(document.querySelectorAll('.sh-link')).find((el) => /联系店铺/.test(el.textContent || ''))
    btn?.click()
  })
  await page.waitForTimeout(2200)
  report.behaviors.contactChat = await page.evaluate(() => ({
    chatPage: !!document.querySelector('.cd-page'),
    title: (document.querySelector('.app-nav__title')?.textContent || '').trim(),
  }))
  await page.goBack()
  await page.waitForTimeout(1600)

  // open product detail and back
  await page.evaluate(() => document.querySelector('.sh-product')?.click())
  await page.waitForTimeout(2200)
  const onDetail = await page.evaluate(() => ({
    path: location.hash,
    hasDetail: /detail/.test(location.hash),
  }))
  report.behaviors.openDetail = onDetail
  await page.goBack()
  await page.waitForTimeout(1800)
  const restored = await metrics(page)
  report.behaviors.backRestore = {
    hasStore: restored.hasPage,
    productCount: restored.productCount,
    keyword: restored.debug?.keyword,
    sort: restored.debug?.sort,
  }
  await page.screenshot({ path: `${out}/store-home-b12-01-final.png`, fullPage: false })
  await page.close()
}

const widthsOk = Object.values(report.widths).every((row) => (
  row.hasPage && !row.visibleTabBar && !row.overflowX && row.productCount > 0 && row.title === '店铺首页'
))
const statesOk = (
  report.states.list?.productCount >= 4
  && /暂无商品/.test(report.states.empty?.stateTitle || '')
  && /店铺加载失败/.test(report.states.error?.stateTitle || '')
  && report.behaviors.pagination?.grew === true
)
const behaviorOk = (
  report.behaviors.fromFavorites?.opened === true
  && report.behaviors.fromFavorites?.visibleTabBar === false
  && report.behaviors.favoriteToggle?.changed === true
  && report.behaviors.contactChat?.chatPage === true
  && report.behaviors.backRestore?.hasStore === true
  && report.behaviors.sticky?.stickyVisible === true
)

report.summary = {
  widthsOk,
  statesOk,
  behaviorOk,
  ok: widthsOk && statesOk && behaviorOk,
}

writeFileSync(`${out}/store-home-b12-01-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify({ base, ...report.summary, pagination: report.behaviors.pagination, sticky: report.behaviors.sticky?.stickyVisible }, null, 2))
await browser.close()
process.exit(report.summary.ok ? 0 : 1)
