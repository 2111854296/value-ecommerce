import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const base = 'http://localhost:5177'
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/global-ui-02'
mkdirSync(out, { recursive: true })

async function metrics(page) {
  return page.evaluate(() => {
    const app = document.querySelector('.app-page')
    const hero = document.querySelector('.video-hero')
    const channels = document.querySelector('.video-channels')
    const body = document.querySelector('.app-page__body')
    const tab = document.querySelector('.bottom-tab-bar, .app-tab-bar')
    const cards = document.querySelectorAll('.video-card')
    const style = (el) => (el ? getComputedStyle(el) : null)
    const rect = (el) => {
      if (!el) return null
      const r = el.getBoundingClientRect()
      return { top: Math.round(r.top), bottom: Math.round(r.bottom), height: Math.round(r.height) }
    }
    const overflowX = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
    const bodyScrollable = body ? body.scrollHeight > body.clientHeight + 2 || true : false
    return {
      hasAppPage: !!app,
      cardCount: cards.length,
      activeChannel: (document.querySelector('.video-channel.is-active')?.textContent || '').trim(),
      hero: rect(hero),
      channels: rect(channels),
      body: rect(body),
      tab: rect(tab),
      heroPosition: style(hero)?.position,
      channelsInChrome: !!document.querySelector('.app-page__chrome .video-channels'),
      overflowX,
      bodyOverflowY: style(body)?.overflowY,
      debug: window.__videoPageDebug || null,
      endText: (document.querySelector('.app-list-state.is-end .app-list-state__title')?.textContent || '').trim(),
      moreText: (document.querySelector('.app-list-state.is-more .app-list-state__title')?.textContent || '').trim(),
    }
  })
}

const browser = await chromium.launch({ headless: true })
const report = { widths: {}, actions: {} }

for (const width of [320, 375, 390, 414]) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/video/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2500)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/video-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/video/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2500)
  report.actions.initial = await metrics(page)
  await page.screenshot({ path: `${out}/video-initial.png`, fullPage: false })

  // scroll content only — hero/channels should stay
  await page.evaluate(() => {
    const body = document.querySelector('.uni-scroll-view, .app-page__body, uni-scroll-view')
    const target = document.querySelector('.uni-scroll-view') || body
    if (target) target.scrollTop = 320
  })
  await page.waitForTimeout(600)
  report.actions.afterScroll = await metrics(page)
  await page.screenshot({ path: `${out}/video-scrolled.png`, fullPage: false })

  // switch channel → reset
  await page.getByText('好物带货', { exact: true }).click()
  await page.waitForTimeout(2200)
  report.actions.afterChannel = await metrics(page)
  await page.screenshot({ path: `${out}/video-channel-goods.png`, fullPage: false })

  // back to recommend + load more button
  await page.getByText('推荐', { exact: true }).click()
  await page.waitForTimeout(2200)
  const beforeMore = (await metrics(page)).cardCount
  await page.evaluate(() => {
    if (typeof window.__videoLoadMore === 'function') window.__videoLoadMore()
  })
  await page.waitForTimeout(2200)
  report.actions.afterLoadMore = await metrics(page)
  report.actions.beforeMoreCount = beforeMore
  await page.screenshot({ path: `${out}/video-load-more.png`, fullPage: false })

  // tab switch away/back via bottom bar (keeps page stack better than hash remount)
  await page.getByLabel('我的').click({ force: true }).catch(async () => {
    await page.getByText('我的', { exact: true }).last().click({ force: true })
  })
  await page.waitForTimeout(1500)
  await page.getByLabel('视频').click({ force: true }).catch(async () => {
    await page.getByText('视频', { exact: true }).last().click({ force: true })
  })
  await page.waitForTimeout(2200)
  report.actions.afterReturn = await metrics(page)
  await page.screenshot({ path: `${out}/video-return.png`, fullPage: false })
  await page.close()
}

report.layoutOk = Object.values(report.widths).every((w) => (
  w.hasAppPage
  && !w.overflowX
  && w.channelsInChrome
  && w.hero?.top != null
  && w.channels?.top != null
  && w.tab?.height > 0
  && w.cardCount >= 1
))

report.behaviorOk = Boolean(
  report.actions.initial?.cardCount >= 1
  && report.actions.afterScroll?.hero?.top === report.actions.initial?.hero?.top
  && report.actions.afterScroll?.channels?.top === report.actions.initial?.channels?.top
  && report.actions.afterChannel?.activeChannel?.includes('好物带货')
  && report.actions.afterChannel?.cardCount > 0
  && report.actions.afterChannel?.cardCount < report.actions.initial?.cardCount
  && (report.actions.afterLoadMore?.cardCount || 0) > (report.actions.beforeMoreCount || 0)
  && report.actions.afterReturn?.hasAppPage
)

writeFileSync(`${out}/video-report.json`, JSON.stringify(report, null, 2))
await browser.close()
console.log(JSON.stringify({
  layoutOk: report.layoutOk,
  behaviorOk: report.behaviorOk,
  initial: report.actions.initial,
  afterScroll: {
    heroTop: report.actions.afterScroll?.hero?.top,
    channelsTop: report.actions.afterScroll?.channels?.top,
    cardCount: report.actions.afterScroll?.cardCount,
  },
  afterChannel: report.actions.afterChannel,
  afterLoadMore: {
    cardCount: report.actions.afterLoadMore?.cardCount,
    hasMore: report.actions.afterLoadMore?.debug?.hasMore,
    endText: report.actions.afterLoadMore?.endText,
  },
  afterReturn: report.actions.afterReturn?.debug,
}, null, 2))
