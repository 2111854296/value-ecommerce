import { chromium } from 'playwright'
import { mkdirSync, writeFileSync } from 'fs'

const out = 'C:/Users/Administrator/Desktop/价值电商/apps/consumer-app/.visual-evidence/b13-support'
mkdirSync(out, { recursive: true })

const bases = ['http://localhost:5179', 'http://localhost:5173', 'http://localhost:5177']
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

function tabVisible() {
  return [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
    const s = getComputedStyle(el)
    return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
  })
}

async function shot(name, url, width = 390, evaluate) {
  const page = await browser.newPage({ viewport: { width, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}${url}`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(1800)
  const metrics = evaluate
    ? await page.evaluate(evaluate)
    : await page.evaluate(() => ({
        title: document.querySelector('.app-nav__title, .uni-page-head__title')?.textContent?.trim() || '',
        tabVisible: [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
          const s = getComputedStyle(el)
          return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
        }),
        bodyText: document.body?.innerText?.slice(0, 240) || '',
      }))
  await page.screenshot({ path: `${out}/${name}.png`, fullPage: false })
  await page.close()
  return metrics
}

const report = { base, ok: false, checks: {} }

// B13-03
report.checks.faqDetailNormal = await shot(
  'b13-03-faq-detail-normal',
  '/#/pages/faq-detail/index?id=faq-001',
  390,
  () => ({
    title: document.querySelector('.fd-title')?.textContent?.trim() || '',
    paraCount: document.querySelectorAll('.fd-para').length,
    related: !!document.querySelector('.fd-related'),
    tabVisible: [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
    }),
    debug: window.__faqDetailDebug || null,
  }),
)
report.checks.faqDetailLong = await shot(
  'b13-03-faq-detail-long',
  '/#/pages/faq-detail/index?id=faq-001&demo=long',
  390,
  () => ({
    paraCount: document.querySelectorAll('.fd-para').length,
    debug: window.__faqDetailDebug || null,
  }),
)
report.checks.faqDetailError = await shot(
  'b13-03-faq-detail-error',
  '/#/pages/faq-detail/index?id=faq-001&demo=error',
  390,
  () => ({
    title: document.querySelector('.app-list-state__title')?.textContent?.trim() || '',
    debug: window.__faqDetailDebug || null,
  }),
)

// B13-04
report.checks.feedbackForm = await shot(
  'b13-04-feedback-form',
  '/#/pages/feedback/index',
  390,
  () => ({
    hasFooter: !!document.querySelector('.app-page__footer, .fb-footer'),
    submitText: document.querySelector('.fb-submit')?.textContent?.trim() || '',
    types: document.querySelectorAll('.fb-type').length,
    tabVisible: [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
    }),
  }),
)
report.checks.feedbackValidation = await shot(
  'b13-04-feedback-validation',
  '/#/pages/feedback/index?demo=validation',
  390,
  async () => {
    // evaluate can't click; return form state only
    return {
      content: document.querySelector('.fb-textarea')?.value || '',
      hasFooter: !!document.querySelector('.fb-submit'),
    }
  },
)

// B13-05
report.checks.feedbackRecords = await shot(
  'b13-05-feedback-records',
  '/#/pages/feedback-records/index',
  390,
  () => ({
    count: document.querySelectorAll('.fr-record').length,
    pager: !!document.querySelector('.app-pagination'),
    pagerText: document.querySelector('.app-pagination__meta')?.textContent?.trim() || '',
    tabVisible: [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
    }),
    debug: window.__feedbackRecordsDebug || null,
  }),
)
report.checks.feedbackRecordsEmpty = await shot(
  'b13-05-feedback-records-empty',
  '/#/pages/feedback-records/index?demo=empty',
)
report.checks.feedbackRecordsError = await shot(
  'b13-05-feedback-records-error',
  '/#/pages/feedback-records/index?demo=error',
)

// B13-06
report.checks.feedbackDetailProcessing = await shot(
  'b13-06-feedback-detail-processing',
  '/#/pages/feedback-detail/index?id=fb-001',
  390,
  () => ({
    status: document.querySelector('.fdl-status-title')?.textContent?.trim() || '',
    timeline: document.querySelectorAll('.fdl-node').length,
    hasReply: !!document.querySelector('.fdl-reply'),
    footer: !!document.querySelector('.fdl-footer-btn'),
    tabVisible: [...document.querySelectorAll('uni-tabbar, .uni-tabbar-bottom, .app-tabbar')].some((el) => {
      const s = getComputedStyle(el)
      return s.display !== 'none' && s.visibility !== 'hidden' && el.getBoundingClientRect().height > 8
    }),
    debug: window.__feedbackDetailDebug || null,
  }),
)
report.checks.feedbackDetailReplied = await shot(
  'b13-06-feedback-detail-replied',
  '/#/pages/feedback-detail/index?id=fb-002',
  390,
  () => ({
    status: document.querySelector('.fdl-status-title')?.textContent?.trim() || '',
    hasReply: !!document.querySelector('.fdl-reply'),
    previewTag: document.querySelector('.fdl-preview-tag')?.textContent?.trim() || '',
    debug: window.__feedbackDetailDebug || null,
  }),
)
report.checks.feedbackDetailError = await shot(
  'b13-06-feedback-detail-error',
  '/#/pages/feedback-detail/index?id=fb-001&demo=error',
)

// widths on faq detail + feedback form
const widthResults = []
for (const w of [320, 375, 390, 414]) {
  const page = await browser.newPage({ viewport: { width: w, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/faq-detail/index?id=faq-001`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(1000)
  await page.screenshot({ path: `${out}/b13-03-faq-detail-${w}.png`, fullPage: false })
  const overflow = await page.evaluate(() => ({
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
  }))
  widthResults.push({ page: 'faq-detail', width: w, ...overflow })
  await page.close()
}
for (const w of [320, 390, 414]) {
  const page = await browser.newPage({ viewport: { width: w, height: 844 }, deviceScaleFactor: 2 })
  await page.goto(`${base}/#/pages/feedback/index`, { waitUntil: 'networkidle', timeout: 60000 })
  await page.waitForTimeout(1000)
  await page.screenshot({ path: `${out}/b13-04-feedback-${w}.png`, fullPage: false })
  const overflow = await page.evaluate(() => ({
    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
  }))
  widthResults.push({ page: 'feedback', width: w, ...overflow })
  await page.close()
}
report.checks.widths = widthResults

// interactive: list → detail, support → feedback, submit validation, records pager
const page = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 })
await page.goto(`${base}/#/pages/faq/index`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1600)
await page.locator('.faq-row').first().click()
await page.waitForTimeout(1800)
report.checks.fromFaqListUrl = page.url()
await page.screenshot({ path: `${out}/b13-03-from-list.png`, fullPage: false })

await page.goto(`${base}/#/pages/support/index`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1200)
await page.getByText('意见反馈', { exact: true }).first().click()
await page.waitForTimeout(2000)
await page.getByRole('button', { name: '提交反馈' }).waitFor({ timeout: 20000 })
report.checks.fromSupportUrl = page.url()
await page.screenshot({ path: `${out}/b13-04-from-support.png`, fullPage: false })

await page.getByRole('button', { name: '提交反馈' }).click()
await page.waitForTimeout(800)
report.checks.validationMsg = await page.locator('.fb-field-error').textContent().catch(() => '')
await page.screenshot({ path: `${out}/b13-04-validation-click.png`, fullPage: false })

await page.locator('textarea').fill('这是一条预览反馈内容，用于验收提交流程，非正式工单。')
await page.getByRole('button', { name: '提交反馈' }).click()
await page.waitForTimeout(2500)
report.checks.afterSubmitUrl = page.url()
await page.screenshot({ path: `${out}/b13-04-after-submit.png`, fullPage: false })

await page.goto(`${base}/#/pages/feedback-records/index`, { waitUntil: 'networkidle', timeout: 60000 })
await page.waitForTimeout(1600)
report.checks.recordsPagerVisible = await page.locator('.app-pagination').isVisible().catch(() => false)
if (report.checks.recordsPagerVisible) {
  await page.locator('.app-pagination__btn').nth(1).click()
  await page.waitForTimeout(1200)
}
report.checks.recordsPage2 = await page.evaluate(() => window.__feedbackRecordsDebug || null)
await page.screenshot({ path: `${out}/b13-05-pager-next.png`, fullPage: false })

await page.locator('.fr-record').first().click()
await page.waitForTimeout(1600)
report.checks.fromRecordsUrl = page.url()
await page.screenshot({ path: `${out}/b13-06-from-records.png`, fullPage: false })
await page.close()

report.ok = Boolean(
  report.checks.faqDetailNormal?.title
  && report.checks.faqDetailNormal?.paraCount > 0
  && !report.checks.faqDetailNormal?.tabVisible
  && String(report.checks.faqDetailError?.title || '').includes('失败')
  && report.checks.feedbackForm?.hasFooter
  && !report.checks.feedbackForm?.tabVisible
  && report.checks.feedbackRecords?.pager
  && report.checks.feedbackDetailProcessing?.timeline > 0
  && report.checks.feedbackDetailReplied?.hasReply
  && String(report.checks.fromFaqListUrl || '').includes('faq-detail')
  && String(report.checks.fromSupportUrl || '').includes('feedback')
  && String(report.checks.validationMsg || '').includes('至少')
  && report.checks.recordsPagerVisible
  && widthResults.every((row) => !row.overflow)
)

writeFileSync(`${out}/b13-all-report.json`, JSON.stringify(report, null, 2), 'utf8')
console.log(JSON.stringify(report, null, 2))
await browser.close()
process.exit(report.ok ? 0 : 1)
