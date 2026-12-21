import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const base = 'http://localhost:5177'
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/chat-sessions'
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
    const cards = Array.from(document.querySelectorAll('.cs-card'))
    const badges = Array.from(document.querySelectorAll('.cs-badge')).map((el) => (el.textContent || '').trim())
    const activeFilter = (document.querySelector('.cs-filter.is-active')?.textContent || '').trim()
    return {
      hasPage: !!document.querySelector('.cs-page'),
      title: (document.querySelector('.cs-nav-title')?.textContent || '').trim(),
      activeFilter,
      cardCount: cards.length,
      names: cards.map((card) => (card.querySelector('.cs-name')?.textContent || '').trim()),
      summaries: cards.map((card) => (card.querySelector('.cs-summary')?.textContent || '').trim()),
      badges,
      emptyTitle: (document.querySelector('.cs-state-title')?.textContent || '').trim(),
      emptyDesc: (document.querySelector('.cs-state-desc')?.textContent || '').trim(),
      hasRetry: Array.from(document.querySelectorAll('.cs-state-btn')).some((el) => /重新加载/.test(el.textContent || '')),
      note: (document.querySelector('.cs-note')?.textContent || '').trim(),
      visibleTabBar,
      overflowX,
      debug: window.__chatSessionsDebug || null,
      icons: Array.from(document.querySelectorAll('.cs-page img')).slice(0, 12).map((img) => ({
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
  await page.goto(`${base}/#/pages/message-chats/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/chat-sessions-b11-03-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chats/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.list = await metrics(page)
  await page.screenshot({ path: `${out}/chat-sessions-b11-03-list.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chats/index?demo=unread`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.unread = await metrics(page)
  await page.screenshot({ path: `${out}/chat-sessions-b11-03-unread.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chats/index?demo=empty`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.empty = await metrics(page)
  await page.screenshot({ path: `${out}/chat-sessions-b11-03-empty.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chats/index?demo=error`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  report.states.error = await metrics(page)
  await page.screenshot({ path: `${out}/chat-sessions-b11-03-error.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/messages/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(2200)
  await page.getByText('私信', { exact: true }).first().click()
  await page.waitForTimeout(2200)
  report.states.fromCenter = await metrics(page)
  await page.screenshot({ path: `${out}/chat-sessions-b11-03-final.png`, fullPage: false })

  // 点击会话：B11-04 未接入时应提示，不得标已读
  const beforeUnread = report.states.fromCenter?.debug?.unreadMessages
  await page.locator('.cs-card').first().click()
  await page.waitForTimeout(1200)
  const toastText = await page.evaluate(() => {
    const nodes = Array.from(document.querySelectorAll('.uni-toast, .uni-sample-toast, uni-toast'))
    return nodes.map((n) => (n.textContent || '').trim()).join(' | ')
  }).catch(() => '')
  report.states.chatTap = {
    toastText,
    debug: await page.evaluate(() => window.__chatSessionsDebug || null),
    beforeUnread,
  }
  await page.close()
}

report.widthsOk = Object.values(report.widths).every((w) => (
  w.hasPage && !w.overflowX && !w.visibleTabBar && w.title === '私信' && w.cardCount >= 1
))
report.statesOk = Boolean(
  report.states.list?.cardCount === 4
  && report.states.list?.activeFilter === '全部会话'
  && report.states.list?.summaries?.includes('[图片]')
  && report.states.list?.badges?.includes('2')
  && report.states.unread?.cardCount === 2
  && report.states.unread?.activeFilter === '未读会话'
  && report.states.empty?.emptyTitle === '暂无私信'
  && report.states.error?.hasRetry
  && report.states.error?.emptyTitle === '会话加载失败'
  && report.states.fromCenter?.hasPage
  && report.states.fromCenter?.title === '私信'
  && report.states.list?.debug?.markReadOnList === false
)

writeFileSync(`${out}/chat-sessions-b11-03-report.json`, JSON.stringify(report, null, 2))
await browser.close()
console.log(JSON.stringify({
  widthsOk: report.widthsOk,
  statesOk: report.statesOk,
  list: report.states.list,
  unread: report.states.unread,
  empty: report.states.empty,
  error: report.states.error,
  fromCenter: report.states.fromCenter,
  chatTap: report.states.chatTap,
}, null, 2))
