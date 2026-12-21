import { chromium } from 'playwright'
import { writeFileSync, mkdirSync } from 'fs'

const base = 'http://localhost:5177'
const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/chat-detail'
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
    const pageEl = document.querySelector('.cd-page') || document.querySelector('.app-page')
    const nav = document.querySelector('.app-nav')
    const footer = document.querySelector('.app-page__footer')
    const body = document.querySelector('.app-page__body')
    const bubbles = Array.from(document.querySelectorAll('.cd-bubble-text')).map((el) => (el.textContent || '').trim())
    const failText = (document.querySelector('.cd-fail-text')?.textContent || '').trim()
    const historyTip = (document.querySelector('.cd-history-tip, .cd-history-btn')?.textContent || '').trim()
    const title = (document.querySelector('.app-nav__title')?.textContent || '').trim()
    const stateTitle = (document.querySelector('.app-list-state__title')?.textContent || '').trim()
    const stateDesc = (document.querySelector('.app-list-state__desc')?.textContent || '').trim()
    const sendDisabled = !!document.querySelector('.cd-send.is-disabled')
    const placeholder = document.querySelector('.cd-input')?.getAttribute('placeholder')
      || document.querySelector('textarea')?.getAttribute('placeholder')
      || ''
    const overflowX = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1
    const navFixed = nav ? getComputedStyle(nav).position !== 'static' || !!document.querySelector('.app-page__chrome') : false
    const pageFlex = pageEl ? getComputedStyle(pageEl).display.includes('flex') : false
    return {
      hasPage: !!document.querySelector('.cd-page'),
      title,
      bubbles,
      bubbleCount: bubbles.length,
      failText,
      historyTip,
      stateTitle,
      stateDesc,
      sendDisabled,
      placeholder,
      visibleTabBar,
      overflowX,
      navFixed,
      pageFlex,
      hasFooter: !!footer,
      hasScrollBody: !!body,
      debug: window.__chatDetailDebug || null,
      icons: Array.from(document.querySelectorAll('.cd-page img')).slice(0, 14).map((img) => ({
        src: (img.currentSrc || img.src || '').split('?')[0],
        dw: Math.round(img.getBoundingClientRect().width),
        nw: img.naturalWidth,
      })),
    }
  })
}

async function waitReady(page) {
  await page.waitForTimeout(2400)
}

const browser = await chromium.launch({ headless: true })
const report = { widths: {}, states: {}, behaviors: {} }

for (const width of [320, 360, 375, 390, 414, 430]) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chat/index?id=chat-sess-001`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.widths[String(width)] = await metrics(page)
  await page.screenshot({ path: `${out}/chat-detail-b11-04-${width}.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chat/index?id=chat-sess-001`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.normal = await metrics(page)
  await page.screenshot({ path: `${out}/chat-detail-b11-04-normal.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chat/index?id=chat-sess-001&demo=failed`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.failed = await metrics(page)
  await page.screenshot({ path: `${out}/chat-detail-b11-04-failed.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chat/index?id=chat-sess-001&demo=empty`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.empty = await metrics(page)
  await page.screenshot({ path: `${out}/chat-detail-b11-04-empty.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chat/index?id=chat-sess-001&demo=error`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  report.states.error = await metrics(page)
  await page.screenshot({ path: `${out}/chat-detail-b11-04-error.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chat/index?id=chat-sess-001`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  const before = await metrics(page)
  await page.evaluate(() => {
    const btn = document.querySelector('.cd-history-btn')
    if (btn) btn.click()
    else {
      const body = document.querySelector('.app-page__body')
      if (body) body.scrollTop = 0
    }
  })
  await page.waitForTimeout(2200)
  const after = await metrics(page)
  report.states.history = after
  report.behaviors.historyPagination = {
    beforeCount: before.bubbleCount,
    afterCount: after.bubbleCount,
    beforeTip: before.historyTip,
    afterTip: after.historyTip,
    grew: after.bubbleCount > before.bubbleCount,
    hasMoreOrEnd: /历史消息/.test(after.historyTip || ''),
  }
  await page.screenshot({ path: `${out}/chat-detail-b11-04-history.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chats/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  await page.evaluate(() => {
    window.__chatSessionsDebug = window.__chatSessionsDebug || {}
    window.__chatSessionsDebug.scrollTop = 180
  })
  await page.locator('.cs-card').first().click()
  await page.waitForTimeout(2200)
  const chat = await metrics(page)
  report.behaviors.fromSessions = {
    opened: chat.hasPage && chat.bubbleCount > 0,
    title: chat.title,
    visibleTabBar: chat.visibleTabBar,
  }
  await page.goBack()
  await page.waitForTimeout(1800)
  const restored = await page.evaluate(() => ({
    hasList: !!document.querySelector('.cs-page'),
    debug: window.__chatSessionsDebug || null,
    activeFilter: (document.querySelector('.cs-filter.is-active')?.textContent || '').trim(),
  }))
  report.behaviors.backRestore = restored
  await page.screenshot({ path: `${out}/chat-detail-b11-04-final.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/message-chat/index?id=chat-sess-001&fail_next=1`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  const input = page.locator('uni-textarea textarea, .cd-input textarea, textarea').first()
  await input.waitFor({ state: 'visible', timeout: 10000 })
  await input.fill('验收发送失败用例')
  await page.waitForTimeout(300)
  await page.evaluate(() => document.querySelector('.cd-send')?.click())
  await page.waitForTimeout(1800)
  report.behaviors.sendFail = await metrics(page)
  await page.screenshot({ path: `${out}/chat-detail-b11-04-send-fail.png`, fullPage: false })
  await page.close()
}

{
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  // H5 键盘：缩小 visualViewport 模拟
  await page.goto(`${base}/#/pages/message-chat/index?id=chat-sess-001`, { waitUntil: 'networkidle', timeout: 60000 })
  await waitReady(page)
  await page.evaluate(() => {
    Object.defineProperty(window, 'visualViewport', {
      configurable: true,
      value: {
        height: 520,
        width: window.innerWidth,
        offsetTop: 0,
        offsetLeft: 0,
        scale: 1,
        addEventListener() {},
        removeEventListener() {},
      },
    })
    window.dispatchEvent(new Event('resize'))
  })
  await page.waitForTimeout(800)
  const keyboard = await page.evaluate(() => {
    const pageEl = document.querySelector('.cd-page.app-page') || document.querySelector('.app-page')
    const footer = document.querySelector('.app-page__footer')
    const rect = footer?.getBoundingClientRect()
    return {
      pageHeight: pageEl ? Math.round(pageEl.getBoundingClientRect().height) : 0,
      footerBottom: rect ? Math.round(rect.bottom) : 0,
      footerVisible: rect ? rect.bottom <= 540 && rect.height > 20 : false,
      visibleTabBar: Array.from(document.querySelectorAll('.app-tab-bar, .uni-tabbar')).some((el) => {
        const style = getComputedStyle(el)
        return style.display !== 'none' && el.getBoundingClientRect().height > 8
      }),
    }
  })
  report.behaviors.keyboard = keyboard
  await page.screenshot({ path: `${out}/chat-detail-b11-04-keyboard.png`, fullPage: false })
  await page.close()
}

const widthsOk = Object.values(report.widths).every((row) => (
  row.hasPage && !row.visibleTabBar && !row.overflowX && row.bubbleCount > 0 && row.title.includes('客服')
))
const statesOk = (
  report.states.normal?.bubbleCount > 0
  && /失败/.test(report.states.failed?.failText || '')
  && /暂无聊天消息/.test(report.states.empty?.stateTitle || '')
  && /消息加载失败/.test(report.states.error?.stateTitle || '')
  && report.behaviors.historyPagination?.grew === true
)
const behaviorOk = (
  report.behaviors.fromSessions?.opened === true
  && report.behaviors.fromSessions?.visibleTabBar === false
  && report.behaviors.backRestore?.hasList === true
  && /失败/.test(report.behaviors.sendFail?.failText || '')
  && report.behaviors.keyboard?.visibleTabBar === false
)

report.summary = {
  widthsOk,
  statesOk,
  behaviorOk,
  ok: widthsOk && statesOk && behaviorOk,
}

writeFileSync(`${out}/chat-detail-b11-04-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify(report.summary, null, 2))
await browser.close()
process.exit(report.summary.ok ? 0 : 1)
