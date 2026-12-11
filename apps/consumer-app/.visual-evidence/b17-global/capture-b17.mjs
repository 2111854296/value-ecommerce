import { chromium } from 'playwright'
import { mkdirSync, writeFileSync } from 'fs'

const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/b17-global'
mkdirSync(out, { recursive: true })

const bases = ['http://localhost:5173', 'http://localhost:5179', 'http://localhost:5180']
const browser = await chromium.launch({ headless: true })
let base = bases[0]
{
  const probe = await browser.newPage()
  for (const b of bases) {
    try {
      const r = await probe.goto(`${b}/`, { waitUntil: 'domcontentloaded', timeout: 8000 })
      if (r && (r.ok() || r.status() === 304)) { base = b; break }
    } catch { /* */ }
  }
  await probe.close()
}

async function shot(name, hash, evaluate, after) {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#${hash}`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(1600)
  if (after) await after(page)
  await page.waitForTimeout(800)
  const metrics = await page.evaluate(evaluate)
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: false })
  await page.close()
  return metrics
}

const report = { base, ok: false, pages: {} }

const kinds = [
  ['b17-01-unavailable', 'unavailable', '功能暂未开放', '当前功能暂未开放'],
  ['b17-02-network', 'network', '网络异常', '网络连接异常'],
  ['b17-03-session', 'session', '登录失效', '登录状态已失效'],
  ['b17-04-access', 'access', '无访问权限', '暂时无法访问'],
  ['b17-06-maintenance', 'maintenance', '系统维护', '服务维护中'],
]

for (const [name, kind, nav, title] of kinds) {
  report.pages[name] = await shot(
    name,
    `/pages/unavailable/index?kind=${kind}`,
    () => ({
      nav: document.querySelector('.app-nav-title')?.textContent?.trim() || '',
      title: document.querySelector('.app-gs__title')?.textContent?.trim() || '',
      primary: document.querySelector('.app-gs__primary')?.textContent?.trim() || '',
      secondary: document.querySelector('.app-gs__secondary')?.textContent?.trim() || '',
      tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => {
        const s = getComputedStyle(el)
        return s.display !== 'none' && el.getBoundingClientRect().height > 8
      }),
      body: (document.body?.innerText || '').slice(0, 240),
    }),
  )
  report.pages[name].expect = { nav, title }
  report.pages[name].pass = report.pages[name].title.includes(title.split('').slice(0, 4).join(''))
    && !report.pages[name].tabVisible
}

// 普通更新弹窗（仅 UI 验收：注入已校验形态载荷，不宣称线上版本接口存在）
report.pages['b17-05-update-optional'] = await shot(
  'b17-05-update-optional',
  '/pages/unavailable/index?kind=unavailable',
  () => ({
    dialog: !!document.querySelector('.app-upd__title'),
    title: document.querySelector('.app-upd__title')?.textContent?.trim() || '',
    secondary: document.querySelector('.app-upd__secondary')?.textContent?.trim() || '',
    forceHint: document.querySelector('.app-upd__force-hint')?.textContent?.trim() || '',
  }),
  async (page) => {
    await page.evaluate(() => {
      window.__consumerGlobalHost?.showUpdate({
        update_available: true,
        version: '1.0.1-ui-preview',
        notes: '界面验收样例说明，非正式更新。',
        channel_url: 'https://example.invalid/official-update',
        force: false,
      })
    })
  },
)

report.pages['b17-05-update-required'] = await shot(
  'b17-05-update-required',
  '/pages/unavailable/index?kind=unavailable',
  () => ({
    dialog: !!document.querySelector('.app-upd__title'),
    title: document.querySelector('.app-upd__title')?.textContent?.trim() || '',
    secondary: document.querySelector('.app-upd__secondary')?.textContent?.trim() || '',
    forceHint: document.querySelector('.app-upd__force-hint')?.textContent?.trim() || '',
  }),
  async (page) => {
    await page.evaluate(() => {
      window.__consumerGlobalHost?.showUpdate({
        update_available: true,
        version: '1.0.1-ui-preview',
        notes: '强制更新界面验收，非正式渠道。',
        channel_url: 'https://example.invalid/official-update',
        force: true,
      })
    })
  },
)

const pagePass = kinds.every(([name]) => report.pages[name]?.pass)
const updatePass = report.pages['b17-05-update-optional']?.dialog
  && report.pages['b17-05-update-optional']?.title.includes('发现新版本')
  && report.pages['b17-05-update-required']?.dialog
  && report.pages['b17-05-update-required']?.title.includes('需要更新')
  && !report.pages['b17-05-update-required']?.secondary

report.ok = Boolean(pagePass && updatePass)
report.note = '更新弹窗为可信载荷形态的 UI 验收；仓库尚无正式版本检查 API，不宣称线上更新可用。'

writeFileSync(`${out}/b17-report.json`, JSON.stringify(report, null, 2))
console.log(JSON.stringify({ ok: report.ok, pagePass, updatePass, base }, null, 2))
await browser.close()
process.exit(report.ok ? 0 : 1)
