import { chromium } from 'playwright'
import { mkdirSync, writeFileSync } from 'fs'

const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/b15-account'
mkdirSync(out, { recursive: true })
const bases = [
  'http://localhost:5180',
  'http://localhost:5179',
  'http://localhost:5173',
]
const browser = await chromium.launch({ headless: true })

let base = bases[0]
{
  const probe = await browser.newPage()
  for (const b of bases) {
    try {
      const r = await probe.goto(`${b}/`, { waitUntil: 'domcontentloaded', timeout: 6000 })
      if (r && r.ok()) { base = b; break }
    } catch { /* next */ }
  }
  await probe.close()
}

function tabVisibleFn() {
  return [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
    const s = getComputedStyle(el)
    return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
  })
}

async function shot(name, url, evaluate, width = 390) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}${url}`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(1800)
  const metrics = evaluate
    ? await page.evaluate(evaluate)
    : await page.evaluate(() => ({
      title: document.title,
      body: (document.body?.innerText || '').slice(0, 280),
      tabVisible: [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
        const s = getComputedStyle(el)
        return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
      }),
    }))
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: false })
  await page.close()
  return metrics
}

const report = { base, ok: false, checks: {} }

report.checks.login = await shot(
  'b15-01-login',
  '/#/pages/account/index?mode=login',
  () => ({
    title: document.querySelector('.app-nav-title, .nav-title')?.textContent?.trim()
      || document.querySelector('.ac-switch-item.active')?.textContent?.trim()
      || '',
    forgot: !!document.querySelector('.ac-link'),
    footer: !!document.querySelector('.ac-submit'),
    agreementLinks: document.querySelectorAll('.ac-doc-link').length,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
    body: (document.body?.innerText || '').slice(0, 200),
  }),
)

report.checks.forgot = await shot(
  'b15-02-forgot-password',
  '/#/pages/forgot-password/index',
  () => ({
    submitDisabled: document.querySelector('.sf-submit')?.classList?.contains('is-disabled')
      || document.querySelector('.sf-submit')?.disabled === true,
    writesNote: (document.body?.innerText || '').includes('不可') || (document.body?.innerText || '').includes('未开放') || (document.body?.innerText || '').includes('待'),
    footer: !!document.querySelector('.sf-footer'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.changePassword = await shot(
  'b15-03-change-password',
  '/#/pages/change-password/index',
  () => ({
    submitDisabled: document.querySelector('.sf-submit')?.classList?.contains('is-disabled')
      || document.querySelector('.sf-submit')?.disabled === true,
    footer: !!document.querySelector('.sf-footer'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.changePhone = await shot(
  'b15-04-change-phone',
  '/#/pages/change-phone/index',
  () => ({
    submitDisabled: document.querySelector('.sf-submit')?.classList?.contains('is-disabled')
      || document.querySelector('.sf-submit')?.disabled === true,
    masked: (document.body?.innerText || '').includes('****'),
    footer: !!document.querySelector('.sf-footer'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.security = await shot(
  'b15-05-security',
  '/#/pages/security/index',
  () => ({
    rows: document.querySelectorAll('.sec-row').length,
    sessionRows: document.querySelectorAll('.sec-session').length,
    sessionSection: !!(document.querySelector('.sec-section-title')?.textContent || '').includes('登录会话'),
    inventedDevice: /我的 iPhone|登录 IP|当前位置|已强制退出|强制退出成功/.test(document.body?.innerText || ''),
    disclaimer: /不含设备型号|不展示设备|暂不支持指定会话强制退出/.test(document.body?.innerText || ''),
    debug: window.__securityCenterDebug || null,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.securityError = await shot(
  'b15-05-security-error',
  '/#/pages/security/index?demo=error',
)

report.checks.deleteAccount = await shot(
  'b15-06-delete-account',
  '/#/pages/delete-account/index',
  () => ({
    submitDisabled: document.querySelector('.sf-submit')?.classList?.contains('is-disabled')
      || document.querySelector('.sf-submit')?.disabled === true,
    footer: !!document.querySelector('.sf-footer'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.agreement = await shot(
  'b15-07-agreement',
  '/#/pages/agreement/index',
  () => ({
    unpublished: (document.body?.innerText || '').includes('尚未发布') || (document.body?.innerText || '').includes('正式'),
    inventedBody: (document.body?.innerText || '').includes('第一条') || (document.body?.innerText || '').includes('甲方'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.privacy = await shot(
  'b15-08-privacy',
  '/#/pages/privacy/index',
  () => ({
    unpublished: (document.body?.innerText || '').includes('尚未发布') || (document.body?.innerText || '').includes('正式'),
    inventedBody: (document.body?.innerText || '').includes('第一条') || (document.body?.innerText || '').includes('个人信息'),
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.about = await shot(
  'b15-09-about',
  '/#/pages/about/index',
  () => ({
    version: document.querySelector('.about-version')?.textContent?.trim() || '',
    links: document.querySelectorAll('.about-link').length,
    tabVisible: [...document.querySelectorAll('uni-tabbar,.uni-tabbar-bottom,.app-tabbar')].some((el) => getComputedStyle(el).display !== 'none' && el.getBoundingClientRect().height > 8),
  }),
)

report.checks.settingsEntry = await shot(
  'b15-settings-entry',
  '/#/pages/settings/index',
  () => ({
    items: [...document.querySelectorAll('.st-row, .settings-row, .set-row')].map((el) => el.textContent?.trim()?.slice(0, 40)),
    body: (document.body?.innerText || '').slice(0, 280),
  }),
)

// widths sample
report.checks.login320 = await shot('b15-01-login-320', '/#/pages/account/index?mode=login', null, 320)
report.checks.security430 = await shot('b15-05-security-430', '/#/pages/security/index', null, 430)

const noTab = [
  report.checks.login,
  report.checks.forgot,
  report.checks.changePassword,
  report.checks.changePhone,
  report.checks.security,
  report.checks.deleteAccount,
  report.checks.agreement,
  report.checks.privacy,
  report.checks.about,
].every((c) => c && c.tabVisible !== true)

const writesBlocked = [
  report.checks.forgot,
  report.checks.changePassword,
  report.checks.changePhone,
  report.checks.deleteAccount,
].every((c) => c && c.submitDisabled === true)

const legalSafe = report.checks.agreement?.unpublished === true
  && report.checks.agreement?.inventedBody !== true
  && report.checks.privacy?.unpublished === true
  && report.checks.privacy?.inventedBody !== true

const securityRows = (report.checks.security?.rows || 0) >= 3
const aboutVersion = /0\.1\.0/.test(report.checks.about?.version || '')
const loginFooter = report.checks.login?.footer === true && (report.checks.login?.agreementLinks || 0) >= 2

report.ok = noTab && writesBlocked && legalSafe && securityRows && aboutVersion && loginFooter

writeFileSync(`${out}/b15-all-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify({
  base,
  ok: report.ok,
  noTab,
  writesBlocked,
  legalSafe,
  securityRows,
  aboutVersion,
  loginFooter,
}, null, 2))

await browser.close()
process.exit(report.ok ? 0 : 1)
