import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {join} from 'node:path';
if(process.env.VALUE_CI_MERCHANT_DRAFTS!=='1'||process.env.RUNNER_ENVIRONMENT!=='github-hosted'||process.env.VALUE_DB_NAME!=='value_ecommerce_ci')throw Error('isolated CI only');
function sql(q){return execFileSync('docker',['exec','-i',process.env.DB_CONTAINER,'mysql','-uroot','-N','-B','value_ecommerce_ci','-e',q],{encoding:'utf8'}).trim();}
const before=sql('SELECT id,name,status FROM products ORDER BY id');
const platform=sql('SELECT id,revision FROM catalog_product_drafts ORDER BY id');
const browser=await chromium.launch({headless:true});
async function login(name,merchant,hash){
 const page=await browser.newPage({viewport:{width:1280,height:800}});
 await page.goto('http://127.0.0.1:18763/'+hash);
 await page.getByLabel('账号',{exact:true}).fill(name);
 await page.getByLabel('密码',{exact:true}).fill(process.env.VALUE_CI_PASSWORD);
 await page.getByLabel('商家编号',{exact:true}).fill(merchant);
 await page.getByRole('button',{name:'登录',exact:true}).click();
 return page;
}
const editor=p=>p.getByTestId('merchant-catalog-editor');
async function save(page){
 const panel=editor(page);
 const res=page.waitForResponse(r=>r.url().endsWith('/merchant/products/v2/drafts/save')&&r.request().method()==='POST');
 await panel.getByRole('button',{name:'保存草稿',exact:true}).click();
 assert.equal((await res).status(),200);
 await panel.getByText(/草稿保存成功 · 版本/).first().waitFor();
 await page.waitForURL(/#\/products\/draft\/[1-9][0-9]*\?/);
}
try{
 const page=await login('merchant-a','ci-shop-a','#/products?size=20');
 await page.getByRole('button',{name:'新增商品草稿',exact:true}).click();
 let panel=editor(page);
 await panel.getByLabel('商家分类',{exact:true}).selectOption('101');
 await panel.getByLabel('平台三级分类',{exact:true}).selectOption('703');
 await panel.getByLabel('品牌',{exact:true}).selectOption('801');
 await panel.getByLabel('商品名称',{exact:true}).fill('Merchant browser proposal');
 await panel.getByLabel('SKU编码 1',{exact:true}).fill('MERCHANT-BROWSER-PROPOSAL-01');
 await panel.getByLabel('目录价格 1',{exact:true}).fill('12.50');
 assert.equal(await panel.getByLabel('所属商家',{exact:true}).getAttribute('readonly'),'');
 assert.equal(await page.locator('.ant-drawer-open').count(),0);
 // Real image upload and authorization; no admin image endpoint from merchant.
 const requests=[];
 page.on('request',r=>{if(r.url().includes('/products/v2/images'))requests.push(r.url());});
 await panel.getByRole('button',{name:'管理商品图片',exact:true}).click();
 const fixtureRows=" FROM catalog_image_assets WHERE merchant_id=101 AND width_px=37 AND height_px=29 AND mime_type='image/png'";
 assert.equal(sql('SELECT COUNT(*)'+fixtureRows),'0');
 await panel.getByLabel('选择本地商品图片',{exact:true}).setInputFiles(join(process.env.VALUE_CI_IMAGE_FIXTURE_DIR,'merchant-front.png'));
 const upload=page.waitForResponse(r=>r.url().endsWith('/merchant/products/v2/images/upload')&&r.request().method()==='POST');
 await panel.getByRole('button',{name:'上传图片',exact:true}).click();
 const response=await upload;assert.equal(response.status(),200);
 // Chromium can evict a no-store response body before the test reads it.
 // Verify the real HTTP status, app-parsed success notice and committed record instead.
 await panel.getByText('图片已上传至商家资源库，请选择关联位置',{exact:true}).waitFor();
 assert.equal(sql('SELECT COUNT(*)'+fixtureRows),'1');
 const image={object_key:sql('SELECT object_key'+fixtureRows)};
 assert.match(image.object_key,/^catalog-images\/[0-9a-f]{32}\.png$/);
 assert.equal(sql("SELECT COUNT(*) FROM merchant_audit_event_records WHERE merchant_id=101 AND resource_kind='catalog_image_asset' AND action_code='upload_image' AND resource_reference='"+image.object_key+"'"),'1');
 assert.match(image.object_key,/^catalog-images\/[0-9a-f]{32}\.png$/);
 await panel.getByLabel('商品主图',{exact:true}).selectOption(image.object_key);
 await panel.getByLabel('添加轮播图',{exact:true}).selectOption(image.object_key);
 await panel.getByLabel('添加详情图',{exact:true}).selectOption(image.object_key);
 await panel.getByLabel('SKU 1 图片',{exact:true}).selectOption(image.object_key);
 await panel.getByTestId('catalog-image-preview').waitFor();
 await panel.getByTestId('catalog-image-preview').evaluate(img=>img.decode());
 assert.equal(await panel.getByTestId('catalog-image-preview').evaluate(img=>img.naturalWidth),37);
 assert.equal(await panel.getByTestId('catalog-image-preview').evaluate(img=>img.naturalHeight),29);
 assert.ok(requests.every(u=>u.includes('/merchant/products/v2/images')&&!u.includes('merchant_public_id=')));
 await save(page);
 const draft=sql("SELECT CAST(id AS CHAR) FROM merchant_catalog_drafts WHERE merchant_id=101");
 assert.match(draft,/^[1-9][0-9]*$/);
 assert.equal(sql("SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,'$.media.cover_key')) FROM merchant_catalog_draft_revisions WHERE merchant_id=101 AND draft_id="+draft+" AND revision=1"),image.object_key);
 assert.equal(await panel.getByLabel('商品主图',{exact:true}).inputValue(),image.object_key);
 await panel.getByLabel('商品名称',{exact:true}).fill('Merchant browser revised');
 page.once('dialog',d=>d.dismiss());
 await panel.getByRole('button',{name:'返回商品列表',exact:true}).click();
 assert.equal(await panel.getByLabel('商品名称',{exact:true}).inputValue(),'Merchant browser revised');
 await save(page);
 assert.equal(sql('SELECT revision FROM merchant_catalog_drafts WHERE id='+draft),'2');
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await page.setViewportSize({width,height});
   assert.ok(await panel.evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}));
   await page.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'merchant-draft-editor-'+width+'.png'),animations:'disabled',fullPage:true});
  }
 }
 await panel.getByRole('button',{name:'返回商品列表',exact:true}).click();
 assert.equal(await page.getByLabel('每页条数',{exact:true}).inputValue(),'20');
 await page.getByRole('button',{name:'商品草稿列表',exact:true}).click();
 await page.getByTestId('merchant-catalog-draft-list').getByRole('cell',{name:'Merchant browser revised',exact:true}).waitFor();
 await page.getByRole('button',{name:'继续编辑草稿 '+draft,exact:true}).click();
 await panel.getByLabel('商品名称',{exact:true}).waitFor();
 assert.equal(await panel.getByLabel('商品名称',{exact:true}).inputValue(),'Merchant browser revised');
 await panel.getByRole('button',{name:'返回商品列表',exact:true}).click();
 await page.getByRole('button',{name:'查看商品详情 101',exact:true}).click();
 await page.getByRole('button',{name:'编辑商品草稿',exact:true}).click();
 await panel.getByLabel('商品名称',{exact:true}).waitFor();
 assert.equal(await panel.getByLabel('商品名称',{exact:true}).inputValue(),'Product A');
 await panel.getByLabel('商品名称',{exact:true}).fill('Merchant existing product proposal');
 await save(page);
 assert.equal(await page.evaluate(()=>localStorage.length+sessionStorage.length),0);
 const other=await login('merchant-b','ci-shop-b','#/products/draft/'+draft);
 await editor(other).getByText('记录不存在或不可访问',{exact:true}).waitFor();
 assert.equal(await editor(other).getByLabel('商品名称',{exact:true}).count(),0);
 assert.equal(sql('SELECT id,name,status FROM products ORDER BY id'),before);
 assert.equal(sql('SELECT id,revision FROM catalog_product_drafts ORDER BY id'),platform);
 console.log('Merchant image browser: raw upload, verified preview, cover/gallery/detail/SKU draft association, merchant-only transport passed');
 console.log('Merchant catalog browser: independent routes, create, revision, cancel unsaved navigation, list restore, existing product prefill, tenant rejection, formal rows unchanged passed');
}finally{await browser.close();}
