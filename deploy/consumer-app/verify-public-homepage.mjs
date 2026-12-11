import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { mkdir } from 'node:fs/promises';
import { join } from 'node:path';

const origin = 'https://b.aikissgo.com';
const revision = process.env.REVISION;
const evidence = process.env.EVIDENCE;
assert.match(revision || '', /^[a-f0-9]{40}$/);
await mkdir(evidence, { recursive: true });

async function status(path) {
  const response = await fetch(origin + path, { redirect: 'follow', signal: AbortSignal.timeout(20000) });
  return response.status;
}

assert.equal(await status('/admin/'), 200, 'existing admin page must remain available');
assert.equal(await status('/api/v1/health'), 200, 'existing API health route must remain available');
assert.equal(await status('/api/v1/admin/users'), 401, 'anonymous admin API must remain protected');

const browser = await chromium.launch({ headless: true });
try {
  for (const [label, width, height] of [['mobile', 390, 844], ['desktop', 1440, 900]]) {
    const context = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: 1 });
    const page = await context.newPage();
    const pageErrors = [];
    const releaseAssets = [];
    page.on('pageerror', error => pageErrors.push(`${error.name}: ${error.message}`));
    page.on('response', response => {
      const url = new URL(response.url());
      if (url.pathname.startsWith(`/consumer-app/releases/${revision}/`)) {
        releaseAssets.push({ path: url.pathname, status: response.status(), mime: response.headers()['content-type'] || '' });
      }
    });
    const response = await page.goto(origin + '/?release=' + revision, { waitUntil: 'domcontentloaded', timeout: 30000 });
    assert.equal(response?.status(), 200);
    await page.getByText('精选好物', { exact: true }).waitFor({ state: 'visible', timeout: 20000 });
    // Catalog API is still blocked on A-line rules. Accept empty-catalog, design-preview
    // note, or online demo fixture cards (still labeled as non-production samples).
    const catalogEmpty = page.getByText('暂未获取到正式商品信息', { exact: true });
    const designPreview = page.getByText('当前展示为设计稿视觉预览样例，非正式商品目录数据。', { exact: true });
    const demoCards = page.locator('.product').first();
    await Promise.race([
      catalogEmpty.waitFor({ state: 'visible', timeout: 20000 }),
      designPreview.waitFor({ state: 'visible', timeout: 20000 }),
      demoCards.waitFor({ state: 'visible', timeout: 20000 }),
    ]);
    assert.ok(
      (await catalogEmpty.isVisible().catch(() => false))
        || (await designPreview.isVisible().catch(() => false))
        || (await demoCards.isVisible().catch(() => false)),
      'homepage must show catalog empty state, design-preview note, or demo product cards while products API is unavailable',
    );
    assert.match(await page.title(), /价值电商/);
    const layout = await page.evaluate(() => ({
      viewport: innerWidth,
      document: document.documentElement.scrollWidth,
      iconCount: document.querySelectorAll('.home-icon').length,
      visibleIcons: [...document.querySelectorAll('.home-icon')].filter(icon => {
        const style = getComputedStyle(icon);
        const rect = icon.getBoundingClientRect();
        return style.display !== 'none' && style.visibility !== 'hidden' && rect.width > 0 && rect.height > 0;
      }).length,
    }));
    assert.ok(layout.document <= layout.viewport + 1, `horizontal overflow at ${label}: ${JSON.stringify(layout)}`);
    assert.ok(layout.iconCount > 0 && layout.visibleIcons === layout.iconCount, `app icons are not visible at ${label}: ${JSON.stringify(layout)}`);
    const masthead = await page.evaluate(async () => {
      const element = document.querySelector('.masthead');
      if (!element) return null;
      window.scrollTo(0, document.documentElement.scrollHeight);
      await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      const style = getComputedStyle(element);
      const rect = element.getBoundingClientRect();
      const result = { position: style.position, top: rect.top, backgroundImage: style.backgroundImage };
      window.scrollTo(0, 0);
      return result;
    });
    assert.ok(masthead, 'brand masthead must be present');
    assert.equal(masthead.position, 'sticky', `brand masthead must stay fixed during scroll: ${JSON.stringify(masthead)}`);
    assert.ok(Math.abs(masthead.top) <= 1, `brand masthead must remain at the top during scroll: ${JSON.stringify(masthead)}`);
    assert.match(masthead.backgroundImage, /linear-gradient/i, `brand masthead must retain its red gradient: ${JSON.stringify(masthead)}`);
    await page.screenshot({ path: join(evidence, `${label}-homepage.png`), animations: 'disabled', timeout: 15000 });

    if (label === 'mobile') {
      // Custom AppTabBar; force bypasses any leftover H5 uni-tabbar overlay.
      const mineTab = page.getByRole('navigation', { name: '底部导航' }).getByLabel('我的');
      await mineTab.click({ force: true, timeout: 15000 });
      // Offline customer demo may preseed a session (shows「退出」); otherwise open login.
      const loginCta = page.getByText(/立即登录|注册\s*\/\s*登录/).first();
      const logoutCta = page.getByText('退出', { exact: true }).first();
      await Promise.race([
        loginCta.waitFor({ state: 'visible', timeout: 20000 }),
        logoutCta.waitFor({ state: 'visible', timeout: 20000 }),
      ]);
      if (await loginCta.isVisible().catch(() => false)) {
        await loginCta.click();
        // B8-01 AccountPage defaults to register; switch to login tab (no「账号登录」heading).
        const loginTab = page.getByRole('tab', { name: '登录' });
        await loginTab.waitFor({ state: 'visible', timeout: 15000 });
        await loginTab.click();
        await page.getByText('登录密码', { exact: true }).waitFor({ state: 'visible', timeout: 10000 });
        assert.ok(await page.getByLabel('账号', { exact: true }).isVisible());
        assert.ok(await page.getByLabel('密码', { exact: true }).isVisible());
      } else {
        assert.ok(await logoutCta.isVisible().catch(() => false), 'mine page must show login or logout for demo session');
        assert.ok(await page.getByText('我的订单', { exact: true }).isVisible());
      }
      await page.screenshot({ path: join(evidence, 'mobile-login.png'), animations: 'disabled', timeout: 15000 });
    }

    await page.waitForTimeout(1000);
    assert.deepEqual(pageErrors, [], `browser errors at ${label}`);
    const requiredAssets = releaseAssets.filter(asset => /\.(js|css|svg|webp|png)$/.test(asset.path));
    // V2: hero/gift + 5 shortcut webp, and 3 local-life full PNG cards (labels baked into images).
    const homeWebp = requiredAssets.filter(asset => asset.path.includes('/static/home/') && asset.path.endsWith('.webp'));
    const localFull = requiredAssets.filter(asset => /\/static\/home\/local_(food|hotel|leisure)-full\.png$/.test(asset.path));
    assert.equal(new Set(homeWebp.map(asset => asset.path)).size, 8, `expected 8 homepage webp assets, got ${JSON.stringify(homeWebp)}`);
    assert.equal(new Set(localFull.map(asset => asset.path)).size, 3, `expected 3 local-life full PNGs, got ${JSON.stringify(localFull)}`);
    assert.ok(homeWebp.every(asset => asset.status === 200 && asset.mime.startsWith('image/webp')), 'homepage webp response invalid');
    assert.ok(localFull.every(asset => asset.status === 200 && asset.mime.startsWith('image/')), 'local-life PNG response invalid');
    assert.ok(requiredAssets.length >= 3, `expected JS/CSS/SVG app assets, got ${JSON.stringify(releaseAssets)}`);
    assert.ok(requiredAssets.every(asset => asset.status === 200), `release assets failed: ${JSON.stringify(requiredAssets)}`);
    const icons = requiredAssets.filter(asset => asset.path.endsWith('.svg'));
    assert.ok(icons.length > 0, `no SVG icons loaded at ${label}: ${JSON.stringify(releaseAssets)}`);
    const scripts = requiredAssets.filter(asset => asset.path.endsWith('.js'));
    const styles = requiredAssets.filter(asset => asset.path.endsWith('.css'));
    assert.ok(scripts.length && scripts.every(asset => /javascript|ecmascript/i.test(asset.mime)), 'JavaScript assets must have a browser MIME type');
    assert.ok(styles.length && styles.every(asset => asset.mime.startsWith('text/css')), 'CSS assets must have text/css MIME type');
    console.log(`${label}: homepage rendered; ${layout.visibleIcons}/${layout.iconCount} visible icon components and ${icons.length} loaded SVGs; ${homeWebp.length} webp + ${localFull.length} local PNG; no horizontal overflow`);
    await context.close();
  }
} finally {
  await browser.close();
}
console.log('Public root homepage, login view, and existing /admin and API protections verified. No credentials submitted.');
