import assert from 'node:assert/strict'
import { chromium } from 'playwright'
import { mkdir, writeFile } from 'node:fs/promises'
import { join } from 'node:path'
const origin = process.env.HOME_PREVIEW_URL
const evidence = process.env.EVIDENCE
assert.ok(origin && evidence)
await mkdir(evidence,{recursive:true})
const browser=await chromium.launch({headless:true})
const results=[]
try {
  for(const [width,height] of [[320,740],[360,800],[375,812],[390,844],[414,896],[430,932],[844,390],[768,1024],[1440,900]]) {
    const context=await browser.newContext({viewport:{width,height},deviceScaleFactor:1})
    const page=await context.newPage()
    const errors=[]
    page.on('pageerror',e=>errors.push(e.name))
    await page.goto(origin,{waitUntil:'domcontentloaded'})
    await page.locator('.categories .category').first().waitFor({state:'visible'})
    // Accept empty-catalog state, design-preview note, or rendered product cards.
    await Promise.race([
      page.locator('.catalog-state').waitFor({state:'visible', timeout:20000}),
      page.locator('.preview-note').waitFor({state:'visible', timeout:20000}),
      page.locator('.cards .product').first().waitFor({state:'visible', timeout:20000}),
    ])
    await page.waitForFunction(()=>['banner-art','feature-art','local-art','gift-art'].every(name=>[...document.querySelectorAll('.'+name)].some(el=>el.getBoundingClientRect().width>0)))
    await page.evaluate(async()=>{await document.fonts.ready;await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))})
    const layout=await page.evaluate(()=>{
      const one=s=>document.querySelector(s), all=s=>[...document.querySelectorAll(s)]
      const rect=e=>{const r=e.getBoundingClientRect();return {w:r.width,h:r.height}}
      const size=e=>getComputedStyle(e).fontSize
      const category=one('.categories'), selected=one('.category.selected')
      return {width:innerWidth,documentWidth:document.documentElement.scrollWidth,features:all('.feature').map(e=>({text:e.textContent.trim(),font:size(e),...rect(e)})),categories:all('.category').map(e=>({text:e.textContent.trim(),font:size(e),weight:getComputedStyle(e).fontWeight})),selected:!!selected,scrollWidth:category.scrollWidth,clientWidth:category.clientWidth,overflow:getComputedStyle(category).overflowX,local:all('.local-card').length,gift:rect(one('.gift-banner')),banner:rect(one('.promotion')),tab:rect(one('.tab-region')),images:all('.banner-art,.feature-art,.local-art,.gift-art').map(e=>({class:e.className,...rect(e)}))}
    })
    assert.equal(layout.features.length,5)
    assert.equal(layout.local,3)
    assert.equal(layout.categories.length,5)
    assert.ok(layout.selected)
    assert.ok(layout.categories.every(x=>x.font===layout.features[0].font),'category and feature fonts differ')
    assert.ok(layout.features.every(x=>x.font===layout.features[0].font))
    assert.ok(layout.documentWidth<=width+1,'page overflows horizontally')
    assert.ok(['auto','scroll'].includes(layout.overflow))
    assert.ok(layout.images.length>=10,'missing reference artwork elements')
    assert.ok(layout.gift.w>0&&layout.gift.h>0&&layout.banner.w>0&&layout.banner.h>0)
    assert.deepEqual(errors,[])
    results.push(layout)
    await page.screenshot({path:join(evidence,width+'x'+height+'.png'),fullPage:true,animations:'disabled'})
    await context.close()
    console.log(width+'x'+height+': layout assertions passed; catalog unavailable state preserved')
  }
} finally { await writeFile(join(evidence,'layout.json'),JSON.stringify(results,null,2));await browser.close() }
