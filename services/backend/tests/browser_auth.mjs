import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {join} from 'node:path';
const browser=await chromium.launch({headless:true});
const password=process.env.VALUE_CI_PASSWORD;
let checks=0;
async function login(page,port,user,merchant){
 console.log('Checking login: '+user);
 await page.goto('http://127.0.0.1:'+port);
 await page.getByLabel('账号',{exact:true}).fill(user);
 await page.getByLabel('密码',{exact:true}).fill(password);
 if(merchant)await page.getByLabel('商家编号',{exact:true}).fill(merchant);
 const submit=page.getByRole('button',{name:'登录',exact:true});
 await submit.waitFor({timeout:10000});
 const response=page.waitForResponse(r=>r.url().endsWith('/api/v1/auth/login')&&r.request().method()==='POST');
 await submit.click();
 assert.equal((await response).status(),200,'login API response');
 await page.getByRole('button',{name:'退出登录',exact:true}).waitFor();
 checks++;
}
async function list(page,parent,child,parentKey,childKey,expected,excluded){
 console.log('Checking menu: '+parent+' / '+child);
 const parentLabel=page.getByTestId('nav-'+parentKey).filter({hasText:parent});
 const childLabel=page.getByTestId('nav-'+childKey).filter({hasText:child});
 if(!await childLabel.isVisible())await parentLabel.click();
 await childLabel.click();
 await page.getByRole('cell',{name:expected,exact:true}).waitFor();
 if(excluded)assert.equal(await page.getByRole('cell',{name:excluded,exact:true}).count(),0);
 checks++;
}
async function detail(page,own,other){
 await page.getByRole('button',{name:'查看详情 CI-ORDER-'+own,exact:true}).click();
 const panel=page.getByTestId('order-detail');
 await panel.getByRole('cell',{name:'Snapshot '+own,exact:true}).waitFor();
 assert.equal(await panel.getByRole('cell',{name:'Snapshot '+other,exact:true}).count(),0);
 if(own==='A') await panel.getByRole('cell',{name:'预占中',exact:true}).waitFor();
 await page.getByRole('button',{name:'关闭详情',exact:true}).click();
 await panel.waitFor({state:'detached'});
 checks++;
}
try{
 const admin=await browser.newPage();
 await login(admin,18762,'admin');
 await admin.getByTestId('dashboard-progress').filter({hasText:'已读取 8 / 8 项指标'}).waitFor();
 assert.equal(await admin.getByTestId('metric-value-users-1').innerText(),'13');
 await admin.getByRole('button',{name:'进入用户列表',exact:true}).click();
 await admin.getByRole('cell',{name:'ci-admin',exact:true}).waitFor();checks++;
 await admin.getByTestId('nav-dashboard').click();
 await admin.getByTestId('dashboard-progress').filter({hasText:'已读取 8 / 8 项指标'}).waitFor();
 await list(admin,'用户管理','用户列表','users','users-1','ci-admin');
 const next=admin.getByRole('button',{name:'下一页',exact:true});
 await next.click();
 await admin.getByRole('cell',{name:'ci-paging-8',exact:true}).waitFor();
 assert.equal(await admin.getByRole('cell',{name:'ci-admin',exact:true}).count(),0);
 assert.match(await admin.getByTestId('page-summary').innerText(),/第 2 页.*13 条/);
 await admin.getByRole('button',{name:'上一页',exact:true}).click();
 await admin.getByRole('cell',{name:'ci-admin',exact:true}).waitFor();
 checks++;
 await admin.getByRole('button',{name:'查看用户详情 ci-admin',exact:true}).click();
 await admin.getByTestId('master-detail').getByText('关联订单记录数',{exact:true}).waitFor();
 assert.match(admin.url(),/#\/users\/ci-admin\?page=1&size=10$/);
 assert.equal(await admin.locator('.ant-drawer').count(),0);
 const userPanel=admin.getByTestId('master-detail');
 if(process.env.VALUE_CI_USE_V2==='1'){
  await userPanel.getByText('Browser User Nick',{exact:true}).waitFor();
  // The overview and history intentionally display the same tier name.
  // Assert both independently, with the immutable fixture code selecting the history row.
  const tierHistory=userPanel.getByRole('row').filter({has:admin.getByRole('cell',{name:'BROWSER-TIER',exact:true})});
  await tierHistory.getByRole('cell',{name:'Browser Draft Tier',exact:true}).waitFor();
  assert.equal(await tierHistory.count(),1);
  const tierOverview=userPanel.getByRole('row').filter({has:admin.getByText('最新会员记录等级',{exact:true})});
  await tierOverview.getByRole('cell',{name:'Browser Draft Tier',exact:true}).waitFor();
  assert.equal(await tierOverview.count(),1);
  await userPanel.getByRole('cell',{name:'Browser Label',exact:true}).waitFor();
  await userPanel.getByRole('cell',{name:'synthetic_login',exact:true}).waitFor();
  await userPanel.getByText('***0123',{exact:true}).waitFor();
  assert.equal(await userPanel.getByText('+10000000123',{exact:true}).count(),0);
 }else {await userPanel.getByText('V2扩展资料暂不可用，当前显示旧版基础资料。',{exact:true}).waitFor();await userPanel.getByText('旧库预览暂不提供完整资产与关联业务资料。未读取的数据不显示为零。',{exact:true}).waitFor();}
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  mkdirSync(process.env.VALUE_UI_EVIDENCE_DIR,{recursive:true});
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await admin.setViewportSize({width,height});
   await userPanel.getByRole('heading',{name:'用户详情',exact:true}).scrollIntoViewIfNeeded();
   assert.ok(await userPanel.evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}));
   await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-user-detail-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await admin.setViewportSize({width:1280,height:800});
 }
 await admin.goBack();
 await admin.getByRole('cell',{name:'ci-admin',exact:true}).waitFor();
 await admin.goForward();
 await userPanel.getByText('关联订单记录数',{exact:true}).waitFor();
 await admin.getByRole('button',{name:'返回用户列表',exact:true}).click();
 await userPanel.waitFor({state:'detached'});checks++;
 if(process.env.VALUE_CI_USE_V2==='1'){
  await admin.getByLabel('用户关键词',{exact:true}).fill('Browser User Nick');
  await admin.getByLabel('用户状态筛选',{exact:true}).selectOption('1');
  await admin.getByRole('button',{name:'查询用户',exact:true}).click();
  await admin.getByTestId('page-summary').filter({hasText:'共 1 条'}).waitFor();
  assert.ok(!admin.url().includes('Browser'));
  await admin.getByRole('button',{name:'查看用户详情 ci-admin',exact:true}).click();
  await userPanel.getByText('Browser User Nick',{exact:true}).waitFor();
  await admin.getByRole('button',{name:'返回用户列表',exact:true}).click();
  await admin.getByTestId('page-summary').filter({hasText:'共 1 条'}).waitFor();
  assert.equal(await admin.getByLabel('用户关键词',{exact:true}).inputValue(),'Browser User Nick');
  await admin.getByRole('button',{name:'重置用户筛选',exact:true}).click();
  await admin.getByTestId('page-summary').filter({hasText:'共 13 条'}).waitFor();
  if(process.env.VALUE_UI_EVIDENCE_DIR)await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-user-list-1280.png'),animations:'disabled',fullPage:true});
 }
 console.log('Admin user browser: independent detail, list restoration, schema fallback or expanded profile, and scoped filter checks passed');
 if(process.env.VALUE_CI_USE_V2==='1'){
  await list(admin,'商家管理','入驻审核','merchants','merchants-1','CI Legal A');
  await admin.getByLabel('入驻审核状态筛选',{exact:true}).waitFor();
  await admin.getByRole('button',{name:/查看入驻详情 /}).first().click();
  const onboardEarly=admin.getByTestId('onboarding-detail');
  await onboardEarly.getByText('资质材料元数据',{exact:true}).waitFor();
  if(process.env.VALUE_UI_EVIDENCE_DIR){
   for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
    await admin.setViewportSize({width,height});
    await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-onboarding-detail-'+width+'.png'),animations:'disabled',fullPage:true});
   }
   await admin.setViewportSize({width:1280,height:800});
  }
  await admin.getByRole('button',{name:'返回入驻列表',exact:true}).click();
  await onboardEarly.waitFor({state:'detached'});checks++;
 }
 await list(admin,'商家管理','商家列表','merchants','merchants-2','Shop A');
 await admin.getByRole('button',{name:'查看商家详情 ci-shop-a',exact:true}).click();
 await admin.getByTestId('master-detail').getByText('门店记录数',{exact:true}).waitFor();
 await admin.getByRole('button',{name:'关闭基础详情',exact:true}).click();
 await admin.getByTestId('master-detail').waitFor({state:'detached'});checks++;
 await list(admin,'商家管理','门店管理','merchants','merchants-3','Store A');
 await admin.getByRole('button',{name:'查看门店详情 101',exact:true}).click();
 await admin.getByTestId('master-detail').getByText('库存记录数',{exact:true}).waitFor();
 await admin.getByRole('button',{name:'关闭基础详情',exact:true}).click();
 await admin.getByTestId('master-detail').waitFor({state:'detached'});checks++;
 await list(admin,'商品与供应链','商品管理','products','products-1','Product A');
 const productList=admin.getByTestId('admin-product-list');
 if(process.env.VALUE_CI_USE_V2==='1'){
  const row=productList.getByRole('row').filter({has:admin.getByRole('cell',{name:'Product A',exact:true})});
  await row.getByRole('cell',{name:'BROWSER-LIVE-SPU',exact:true}).waitFor();
  await row.getByRole('cell',{name:'12.50',exact:true}).waitFor();
  await row.getByRole('cell',{name:'Browser Brand',exact:true}).waitFor();
  await row.getByRole('cell',{name:'1 / 1',exact:true}).waitFor();
  await productList.getByLabel('商品关键词',{exact:true}).fill('no-matching-product-xyz');
  await productList.getByRole('button',{name:'查询商品',exact:true}).click();
  await productList.getByText('暂无匹配商品',{exact:true}).waitFor();
  await productList.getByTestId('page-summary').filter({hasText:'共 0 条'}).waitFor();
  await productList.getByLabel('商品关键词',{exact:true}).fill('BROWSER-LIVE-SPU');
  await productList.getByLabel('商家公开编号',{exact:true}).fill('ci-shop-a');
  await productList.getByRole('button',{name:'查询商品',exact:true}).click();
  await productList.getByTestId('page-summary').filter({hasText:'共 1 条'}).waitFor();
  await productList.getByRole('cell',{name:'Product A',exact:true}).waitFor();
  assert.equal(await productList.getByRole('cell',{name:'Product B',exact:true}).count(),0);
  assert.ok(!admin.url().includes('BROWSER-LIVE-SPU'));
  if(process.env.VALUE_UI_EVIDENCE_DIR){
   mkdirSync(process.env.VALUE_UI_EVIDENCE_DIR,{recursive:true});
   for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
    await admin.setViewportSize({width,height});await productList.scrollIntoViewIfNeeded();
    assert.ok(await productList.evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}));
    await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-product-list-'+width+'.png'),animations:'disabled',fullPage:true});
   }
   await admin.setViewportSize({width:1280,height:800});
  }
 }else{
  await productList.getByText('V2商品扩展暂不可用，当前显示旧版基础资料。旧库不支持扩展筛选。',{exact:true}).waitFor();
  assert.equal(await productList.getByRole('button',{name:'查询商品',exact:true}).isDisabled(),true);
 }
 await admin.getByLabel('每页条数',{exact:true}).selectOption('20');
 await admin.getByRole('cell',{name:'Product A',exact:true}).waitFor();
 await admin.getByRole('button',{name:'查看商品详情 101',exact:true}).click();
 await admin.getByTestId('master-detail').getByRole('cell',{name:'SKU-A-DETAIL',exact:true}).waitFor();
 assert.match(admin.url(),/#\/products\/101\?page=1&size=20$/);
 assert.equal(await admin.locator('.ant-drawer').count(),0);
 await admin.getByRole('heading',{name:'商品详情',exact:true}).waitFor();
 const isV2=process.env.VALUE_CI_USE_V2==='1';
 if(isV2){await admin.getByText('Browser V2 summary',{exact:true}).waitFor();await admin.getByText('Browser Root / Browser Parent / Browser Leaf',{exact:true}).waitFor();await admin.getByText('主图：已登记关联',{exact:true}).waitFor();
  const productPanel=admin.getByTestId('master-detail');
  await productPanel.getByText('00012345',{exact:true}).waitFor();
  await productPanel.getByText('Browser manufacturer',{exact:true}).waitFor();
  await productPanel.getByRole('cell',{name:'000201',exact:true}).waitFor();
  await productPanel.getByRole('cell',{name:'4294967295',exact:true}).waitFor();
  await admin.getByTestId('product-detail-parameters').getByRole('cell',{name:'500g',exact:true}).waitFor();
  await admin.getByTestId('product-detail-options').getByRole('cell',{name:'Small / Large',exact:true}).waitFor();
  await productPanel.getByRole('cell',{name:'Size：Small',exact:true}).waitFor();
  const stock=admin.getByTestId('product-detail-inventory');
  await stock.getByRole('cell',{name:'Store A',exact:true}).waitFor();
  await stock.getByRole('cell',{name:'201',exact:true}).waitFor();
  await admin.getByTestId('product-detail-shipping').getByText('Browser Shipping Template',{exact:true}).waitFor();
  await admin.getByTestId('product-status-panel').getByText('正式审核与上下架',{exact:true}).waitFor();
  if(process.env.VALUE_UI_EVIDENCE_DIR)await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-product-status-panel.png'),animations:'disabled',fullPage:true});
  const checkImage=async(button,kind)=>{
   const response=admin.waitForResponse(r=>r.url().includes('/api/v1/admin/products/v2/expanded/image?')&&new URL(r.url()).searchParams.get('kind')===kind);
   await button.click();
   const imageResponse=await response;assert.equal(imageResponse.status(),200);
   assert.ok(imageResponse.request().headers().authorization?.startsWith('Bearer '));
   assert.equal(new URL(imageResponse.url()).searchParams.has('object_key'),false);
   const preview=admin.getByTestId('linked-image-preview');
   await preview.waitFor();
   await admin.waitForFunction(()=>{const i=document.querySelector('[data-testid="linked-image-preview"]');return i?.complete&&i.naturalWidth>0&&i.naturalHeight>0;});
   assert.ok((await preview.getAttribute('src')).startsWith('blob:'));
  };
  await checkImage(admin.getByRole('button',{name:'预览主图',exact:true}),'cover');
  if(process.env.VALUE_UI_EVIDENCE_DIR)await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-product-linked-cover.png'),animations:'disabled',fullPage:true});
  await admin.getByRole('button',{name:'关闭图片预览',exact:true}).click();
  assert.equal(await admin.getByTestId('linked-image-panel').count(),0);
  await checkImage(admin.getByRole('button',{name:'预览SKU图片 SKU-A-DETAIL',exact:true}),'sku');
  await admin.getByRole('button',{name:'关闭图片预览',exact:true}).click();
  await checkImage(admin.getByRole('button',{name:/^预览关联图片 /}),'media');
  await admin.getByRole('button',{name:'关闭图片预览',exact:true}).click();
  // Force a real response failure at the browser transport boundary, then recover.
  const imageRoute='**/api/v1/admin/products/v2/expanded/image?**';
  await admin.route(imageRoute,r=>r.fulfill({status:503,contentType:'application/json',body:'{"code":"SERVICE_UNAVAILABLE"}'}));
  await admin.getByRole('button',{name:'预览主图',exact:true}).click();
  await admin.getByTestId('linked-image-panel').getByRole('alert').getByText('图片资源暂不可用或完整性校验失败',{exact:true}).waitFor();
  await admin.unroute(imageRoute);
  await checkImage(admin.getByRole('button',{name:'重试图片',exact:true}),'cover');
  await admin.getByRole('button',{name:'关闭图片预览',exact:true}).click();
  console.log('Admin linked image browser: cover, SKU, media, auth, decoded Blob, close and retry verified');
  console.log('Admin expanded detail browser: exact barcodes, physical units, parameters, SKU combination, scoped store stock and template verified');
 }
 else await admin.getByText('V2扩展资料暂不可用，当前显示旧版基础资料。',{exact:true}).waitFor();
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  mkdirSync(process.env.VALUE_UI_EVIDENCE_DIR,{recursive:true});
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await admin.setViewportSize({width,height});
   await admin.getByRole('heading',{name:'商品详情',exact:true}).scrollIntoViewIfNeeded();
   assert.ok(await admin.getByTestId('master-detail').evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}),'detail fits viewport');
   await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-product-page-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await admin.setViewportSize({width:1280,height:800});
 }
 await admin.goBack();
 await admin.getByRole('cell',{name:'Product A',exact:true}).waitFor();
 assert.equal(await admin.getByLabel('每页条数',{exact:true}).inputValue(),'20');
 await admin.goForward();
 await admin.getByTestId('master-detail').getByRole('cell',{name:'SKU-A-DETAIL',exact:true}).waitFor();
 const deep=admin.url();
 const isolated=await browser.newPage();
 await isolated.goto(deep);
 await isolated.getByRole('button',{name:'登录',exact:true}).waitFor();
 assert.equal(await isolated.getByTestId('master-detail').count(),0);
 await isolated.getByLabel('账号',{exact:true}).fill('admin');
 await isolated.getByLabel('密码',{exact:true}).fill(password);
 await isolated.getByRole('button',{name:'登录',exact:true}).click();
 await isolated.getByTestId('master-detail').getByRole('cell',{name:'SKU-A-DETAIL',exact:true}).waitFor();
 await isolated.reload();
 await isolated.getByRole('button',{name:'登录',exact:true}).waitFor();
 assert.equal(await isolated.getByTestId('master-detail').count(),0);
 await isolated.close();
 checks+=5;
 assert.equal(await admin.getByTestId('master-detail').getByRole('cell',{name:'SKU-B-DETAIL',exact:true}).count(),0);
 const returnButton=admin.getByRole('button',{name:'返回商品列表',exact:true});
 await returnButton.focus();
 await returnButton.press('Enter');
 await admin.getByTestId('master-detail').waitFor({state:'detached'});
 await admin.getByRole('cell',{name:'Product A',exact:true}).waitFor();
 assert.equal(await admin.getByLabel('每页条数',{exact:true}).inputValue(),'20');checks++;
 if(isV2){
  assert.equal(await productList.getByLabel('商品关键词',{exact:true}).inputValue(),'BROWSER-LIVE-SPU');
  assert.equal(await productList.getByLabel('商家公开编号',{exact:true}).inputValue(),'ci-shop-a');
  await productList.getByTestId('page-summary').filter({hasText:'共 1 条'}).waitFor();
  await productList.getByRole('button',{name:'重置商品筛选',exact:true}).click();
  await productList.getByRole('cell',{name:'Product B',exact:true}).waitFor();
  // Restore the previous page-size expectation of the existing editor test.
  assert.equal(await productList.getByLabel('每页条数',{exact:true}).inputValue(),'20');
 }
 console.log('Admin expanded catalog browser: real list, literal filter, empty, route restoration or legacy fallback verified');
 // Independent product editor, using real API and isolated synthetic database.
 const merchantOptions=admin.waitForResponse(r=>{const u=new URL(r.url());return u.pathname.endsWith('/admin/products/v2/drafts/options')&&u.searchParams.get('kind')==='merchant';});
 await admin.getByRole('button',{name:'新增商品',exact:true}).click();
 const merchantOptionsResponse=await merchantOptions;
 assert.equal(merchantOptionsResponse.status(),isV2?200:503,'merchant options HTTP status');
 if(isV2){const d=(await merchantOptionsResponse.json()).data;assert.ok(d.items.some(i=>i.value==='ci-shop-a'),'merchant options contain the expected tenant');}
 const editor=admin.getByTestId('catalog-editor');
 await editor.getByRole('heading',{name:'新增商品',exact:true}).waitFor();
 assert.equal(await admin.locator('.ant-drawer,.ant-modal').count(),0);
 if(isV2){
  const tenantCategories=admin.waitForResponse(r=>{const u=new URL(r.url());return u.pathname.endsWith('/admin/products/v2/drafts/options')&&u.searchParams.get('kind')==='merchant_category'&&u.searchParams.get('merchant_public_id')==='ci-shop-a';});
  const tenantBrands=admin.waitForResponse(r=>{const u=new URL(r.url());return u.pathname.endsWith('/admin/products/v2/drafts/options')&&u.searchParams.get('kind')==='brand'&&u.searchParams.get('merchant_public_id')==='ci-shop-a';});
  await editor.getByRole('combobox',{name:'所属商家',exact:true}).selectOption('ci-shop-a');
  assert.equal((await tenantCategories).status(),200,'tenant category options HTTP status');
  assert.equal((await tenantBrands).status(),200,'tenant brand options HTTP status');
  await editor.getByRole('combobox',{name:'商家分类',exact:true}).selectOption('101');
  await editor.getByRole('combobox',{name:'平台三级分类',exact:true}).selectOption('703');
  await editor.getByRole('combobox',{name:'品牌',exact:true}).selectOption('801');
  await editor.getByLabel('商品名称',{exact:true}).fill('Browser draft product');
  await editor.getByLabel('SKU编码 1',{exact:true}).fill('BROWSER-DRAFT-A');
  await editor.getByLabel('目录价格 1',{exact:true}).fill('12.50');
  await editor.getByRole('button',{name:'增加 SKU',exact:true}).click();
  await editor.getByLabel('SKU编码 2',{exact:true}).fill('BROWSER-DRAFT-B');
  await editor.getByLabel('目录价格 2',{exact:true}).fill('999999999999.99');
  await editor.getByRole('button',{name:'填写扩展资料',exact:true}).click();
  await editor.getByLabel('SPU编码',{exact:true}).fill('BROWSER-SPU-DRAFT');
  await editor.getByLabel('商品条码',{exact:true}).fill('0012345');
  await editor.getByRole('button',{name:'增加参数',exact:true}).click();
  await editor.getByLabel('参数名称 1',{exact:true}).fill('净含量');
  await editor.getByLabel('参数值 1',{exact:true}).fill('500g');
  await editor.getByRole('button',{name:'填写规格及物理属性',exact:true}).click();
  await editor.getByRole('button',{name:'增加规格组',exact:true}).click();
  await editor.getByLabel('规格组名称 1',{exact:true}).fill('颜色');
  await editor.getByLabel('规格值 1.1',{exact:true}).fill('红');
  await editor.getByRole('button',{name:'增加规格值 1',exact:true}).click();
  await editor.getByLabel('规格值 1.2',{exact:true}).fill('蓝');
  await editor.getByLabel('SKU条码 1',{exact:true}).fill('000123');
  await editor.getByLabel('重量（克） 1',{exact:true}).fill('0');
  await editor.getByLabel('长度（毫米） 1',{exact:true}).fill('4294967295');
  await editor.getByRole('combobox',{name:'SKU 1 规格组 1',exact:true}).selectOption('0');
  await editor.getByRole('combobox',{name:'SKU 2 规格组 1',exact:true}).selectOption('0');
  await editor.getByRole('button',{name:'保存草稿',exact:true}).click();
  await editor.getByText('SKU规格组合重复，请调整SKU 2',{exact:true}).waitFor();
  await editor.getByRole('combobox',{name:'SKU 2 规格组 1',exact:true}).selectOption('1');
  await editor.getByRole('button',{name:'生成全部规格组合',exact:true}).click();
  assert.equal(await editor.getByLabel('SKU编码 2',{exact:true}).inputValue(),'BROWSER-DRAFT-B');
  assert.equal(await editor.getByLabel('目录价格 2',{exact:true}).inputValue(),'999999999999.99');
  await editor.getByRole('checkbox',{name:'选择 SKU 1',exact:true}).check();
  await editor.getByLabel('批量设置值',{exact:true}).fill('12.50');
  await editor.getByRole('button',{name:'应用至选中 SKU',exact:true}).click();
  assert.equal(await editor.getByLabel('目录价格 1',{exact:true}).inputValue(),'12.50');
  assert.equal(await editor.getByLabel('目录价格 2',{exact:true}).inputValue(),'999999999999.99');
  await editor.getByRole('button',{name:'管理商品图片',exact:true}).click();
  // Observe the actual browser fetch at its call site, not an inspector cache
  // or a synthetic response. Record only non-sensitive metadata, never body bytes.
  await admin.evaluate(()=>{
   const realFetch=window.fetch;
   window.__ciImageHttp=[];
   window.fetch=async function(input,init){
    const u=new URL(typeof input==='string'?input:input instanceof URL?input.href:input.url,location.href);
    if(u.origin!==location.origin||!u.pathname.startsWith('/api/v1/admin/products/v2/images'))return realFetch.call(this,input,init);
    const entry={path:u.pathname,method:init?.method||'GET',merchant:u.searchParams.get('merchant_public_id'),key:u.searchParams.get('object_key'),status:null};
    window.__ciImageHttp.push(entry);
    try{
     const response=await realFetch.call(this,input,init);
     entry.status=response.status;
     return response;
    }catch(err){entry.error=err?.name||'FetchError';throw err;}
   };
  });
  const imageHttpCount=()=>admin.evaluate(()=>window.__ciImageHttp.length);
  async function waitImageHttp(since,suffix,method,key=null){
   try{
    const record=await admin.waitForFunction(({since,suffix,method,key})=>window.__ciImageHttp?.slice(since).find(e=>e.path.endsWith(suffix)&&e.method===method&&(key===null||e.key===key)&&(e.status!==null||e.error)),{since,suffix,method,key},{timeout:15000});
    const result=await record.jsonValue();
    assert.equal(result.merchant,'ci-shop-a','actual image request tenant');
    assert.equal(result.status,200,'actual image response: '+suffix+' '+(result.error||''));
   }catch(err){
    // Diagnostic is deliberately limited to method/path/status/error. No headers,
    // credentials, file contents, response bodies, or screenshots enter logs.
    const requests=await admin.evaluate(()=>window.__ciImageHttp?.map(({path,method,merchant,status,error})=>({path,method,merchant,status,error}))||[]);
    console.log('Image HTTP diagnostics: '+JSON.stringify(requests));
    throw err;
   }
  }
  const mediaRoot=editor.getByLabel('选择本地商品图片',{exact:true});
  const cover=editor.getByRole('combobox',{name:'商品主图',exact:true});
  const resourceKeys=()=>cover.locator('option').evaluateAll(nodes=>nodes.map(n=>n.value).filter(Boolean));
  await editor.getByText('商家资源 0 张',{exact:true}).waitFor();
  const uploadFixture=async (name,expectedCount)=>{
   const before=await resourceKeys();
   assert.equal(before.length,expectedCount-1);
   await mediaRoot.setInputFiles(join(process.env.VALUE_CI_IMAGE_FIXTURE_DIR,name));
   const since=await imageHttpCount();
   const selected=await mediaRoot.evaluate(el=>({type:el.files[0]?.type,size:el.files[0]?.size}));
   assert.equal(selected.type,name.endsWith('.png')?'image/png':'image/jpeg');
   assert.ok(selected.size>0&&selected.size<=2097152);
   const uploadButton=editor.getByRole('button',{name:'上传图片',exact:true});
   await uploadButton.waitFor({state:'visible'});
   await uploadButton.click();
   await waitImageHttp(since,'/images/upload','POST');
   // Chromium may evict inspector response bodies during long full-page sessions.
   // The actual app must consume the response and refresh the authorized resource list.
   await editor.getByText('图片已上传至商家资源库，请选择关联位置',{exact:true}).waitFor();
   await editor.getByText('商家资源 '+expectedCount+' 张',{exact:true}).waitFor();
   const after=await resourceKeys();
   assert.equal(after.length,expectedCount);
   assert.ok(before.every(k=>after.includes(k)),'previously registered resources remain listed');
   const added=after.filter(k=>!before.includes(k));
   assert.equal(added.length,1);
   assert.match(added[0],/^catalog-images\/[0-9a-f]{32}\.(jpg|png)$/);
   assert.ok(added[0].endsWith(name.endsWith('.png')?'.png':'.jpg'));
   return added[0];
  };
  const imageA=await uploadFixture('front.png',1);
  const imageB=await uploadFixture('side.jpg',2);
  const beforeCover=await imageHttpCount();
  await cover.selectOption(imageA);
  await waitImageHttp(beforeCover,'/images/content','GET',imageA);
  await editor.getByTestId('catalog-image-preview').waitFor();
  await editor.getByTestId('catalog-image-preview').evaluate(img=>img.decode());
  assert.equal(await editor.getByTestId('catalog-image-preview').evaluate(img=>img.naturalWidth),32);
  await editor.getByRole('combobox',{name:'添加轮播图',exact:true}).selectOption(imageA);
  await editor.getByRole('combobox',{name:'添加轮播图',exact:true}).selectOption(imageB);
  await editor.getByRole('button',{name:'上移轮播图 2',exact:true}).click();
  await editor.getByRole('combobox',{name:'添加详情图',exact:true}).selectOption(imageB);
  await editor.getByRole('combobox',{name:'SKU 1 图片',exact:true}).selectOption(imageA);
  await editor.getByLabel('轮播图 1 替代文字',{exact:true}).fill('Side');
  if(process.env.VALUE_UI_EVIDENCE_DIR){
   for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
    await admin.setViewportSize({width,height});
    await editor.getByRole('heading',{name:'新增商品',exact:true}).scrollIntoViewIfNeeded();
    assert.ok(await editor.evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}),'editor fits viewport');
    await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-product-editor-'+width+'.png'),animations:'disabled',fullPage:true});
   }
   await admin.setViewportSize({width:1280,height:800});
  }
  const response=admin.waitForResponse(r=>r.url().endsWith('/api/v1/admin/products/v2/drafts/save')&&r.request().method()==='POST');
  await editor.getByRole('button',{name:'保存草稿',exact:true}).click();
  const res=await response;assert.equal(res.status(),200);
  const created=(await res.json()).data;
  assert.equal(created.revision,'1');
  const savedMedia=res.request().postDataJSON().media;
  assert.deepEqual(savedMedia,{cover_key:imageA,gallery:[{object_key:imageB,alt_text:'Side'},{object_key:imageA,alt_text:null}],detail:[{object_key:imageB,alt_text:null}],sku_images:[{sku_code:'BROWSER-DRAFT-A',object_key:imageA}]});
  await editor.getByRole('heading',{name:'编辑商品草稿',exact:true}).waitFor();
  await editor.getByLabel('商品名称',{exact:true}).waitFor();
  assert.equal(await editor.getByLabel('商品名称',{exact:true}).inputValue(),'Browser draft product');
  assert.equal(await editor.getByLabel('目录价格 2',{exact:true}).inputValue(),'999999999999.99');
  assert.equal(await editor.getByLabel('商品条码',{exact:true}).inputValue(),'0012345');
  assert.equal(await editor.getByLabel('参数值 1',{exact:true}).inputValue(),'500g');
  assert.equal(await editor.getByLabel('SKU条码 1',{exact:true}).inputValue(),'000123');
  assert.equal(await editor.getByLabel('重量（克） 1',{exact:true}).inputValue(),'0');
  assert.equal(await editor.getByLabel('长度（毫米） 1',{exact:true}).inputValue(),'4294967295');
  assert.equal(await editor.getByRole('combobox',{name:'SKU 2 规格组 1',exact:true}).inputValue(),'1');
  assert.equal(await editor.getByRole('combobox',{name:'商品主图',exact:true}).inputValue(),imageA);
  assert.equal(await editor.getByRole('combobox',{name:'轮播图 1资源',exact:true}).inputValue(),imageB);
  assert.equal(await editor.getByRole('combobox',{name:'SKU 1 图片',exact:true}).inputValue(),imageA);
  await editor.getByLabel('商品名称',{exact:true}).fill('Browser unsaved');
  admin.once('dialog',d=>d.dismiss());
  await editor.getByRole('button',{name:'取消',exact:true}).click();
  assert.equal(await editor.getByLabel('商品名称',{exact:true}).inputValue(),'Browser unsaved');
  admin.once('dialog',d=>d.accept());
  await editor.getByRole('button',{name:'取消',exact:true}).click();
  await admin.getByRole('cell',{name:'Product A',exact:true}).waitFor();
  assert.equal(await admin.getByLabel('每页条数',{exact:true}).inputValue(),'20');
  await admin.getByRole('button',{name:'商品草稿',exact:true}).click();
  await admin.getByRole('cell',{name:'Browser draft product',exact:true}).waitFor();
  await admin.getByRole('button',{name:'继续编辑草稿 '+created.draft_id,exact:true}).click();
  await editor.getByLabel('商品名称',{exact:true}).waitFor();
  assert.equal(await editor.getByLabel('商品名称',{exact:true}).inputValue(),'Browser draft product');
  await editor.getByLabel('SKU编码 1',{exact:true}).fill('BROWSER-DRAFT-A-EDIT');
  await editor.getByLabel('规格值 1.1',{exact:true}).fill('深红');
  const extendedResponse=admin.waitForResponse(r=>r.url().endsWith('/api/v1/admin/products/v2/drafts/save')&&r.request().method()==='POST');
  await editor.getByRole('button',{name:'保存草稿',exact:true}).click();
  const extended=await extendedResponse;assert.equal(extended.status(),200);
  const sent=extended.request().postDataJSON();
  assert.equal(sent.attributes.barcode,'0012345');
  assert.equal(sent.specifications.sku_details[0].sku_code,'BROWSER-DRAFT-A-EDIT');
  assert.equal(sent.specifications.sku_details[0].selections[0].value_label,'深红');
  assert.equal(sent.specifications.sku_details[0].length_mm,'4294967295');
  assert.equal(sent.media.sku_images[0].sku_code,'BROWSER-DRAFT-A-EDIT');
  assert.equal(sent.media.sku_images[0].object_key,imageA);
  assert.deepEqual(sent.media.gallery,savedMedia.gallery);
  assert.equal((await extended.json()).data.revision,'2');
  await editor.getByText('草稿保存成功 · 版本 2，未发布商品',{exact:true}).waitFor();
  await editor.getByRole('button',{name:'返回商品列表',exact:true}).click();
  await admin.getByRole('button',{name:'查看商品详情 101',exact:true}).click();
  await admin.getByRole('button',{name:'编辑商品',exact:true}).click();
  await editor.getByLabel('商品名称',{exact:true}).waitFor();
  assert.equal(await editor.getByLabel('商品名称',{exact:true}).inputValue(),'Product A');
  assert.equal(await editor.getByLabel('SKU编码 1',{exact:true}).inputValue(),'SKU-A-DETAIL');
  const legacyPreview=editor.getByTestId('catalog-image-preview');
  await legacyPreview.waitFor();
  await legacyPreview.evaluate(img=>img.decode());
  assert.equal(await legacyPreview.evaluate(img=>img.naturalWidth),800);
  assert.equal(await legacyPreview.evaluate(img=>img.naturalHeight),800);
  if(process.env.VALUE_UI_EVIDENCE_DIR)await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-historical-image-preview.png'),animations:'disabled',fullPage:true});
  checks+=2;
  assert.equal(await editor.getByLabel('SPU编码',{exact:true}).inputValue(),'BROWSER-LIVE-SPU');
  assert.equal(await editor.getByLabel('商品条码',{exact:true}).inputValue(),'00012345');
  assert.equal(await editor.getByLabel('生产商',{exact:true}).inputValue(),'Browser manufacturer');
  assert.equal(await editor.getByLabel('参数名称 1',{exact:true}).inputValue(),'Capacity');
  assert.equal(await editor.getByLabel('参数值 1',{exact:true}).inputValue(),'500g');
  assert.equal(await editor.getByLabel('规格组名称 1',{exact:true}).inputValue(),'Size');
  assert.equal(await editor.getByLabel('规格值 1.1',{exact:true}).inputValue(),'Small');
  assert.equal(await editor.getByLabel('SKU条码 1',{exact:true}).inputValue(),'000201');
  assert.equal(await editor.getByLabel('重量（克） 1',{exact:true}).inputValue(),'0');
  assert.equal(await editor.getByLabel('长度（毫米） 1',{exact:true}).inputValue(),'4294967295');
  assert.equal(await editor.getByRole('combobox',{name:'SKU 1 规格组 1',exact:true}).inputValue(),'0');
  await editor.getByLabel('副标题',{exact:true}).fill('Browser edited draft');
  const editedResponse=admin.waitForResponse(r=>r.url().endsWith('/api/v1/admin/products/v2/drafts/save')&&r.request().method()==='POST');
  await editor.getByRole('button',{name:'保存草稿',exact:true}).click();
  const liveSaved=await editedResponse;assert.equal(liveSaved.status(),200);
  const liveSent=liveSaved.request().postDataJSON();
  assert.deepEqual(liveSent.media,{cover_key:'demo-products/apple.jpg',gallery:[{object_key:'demo-products/apple.jpg',alt_text:'Browser image'}],detail:[],sku_images:[{sku_code:'SKU-A-DETAIL',object_key:'demo-products/apple.jpg'}]});
  assert.equal(liveSent.attributes.barcode,'00012345');
  assert.equal(liveSent.specifications.sku_details[0].barcode,'000201');
  assert.equal(liveSent.specifications.sku_details[0].selections[0].value_label,'Small');
  await editor.getByRole('heading',{name:'编辑商品草稿',exact:true}).waitFor();
  await editor.getByLabel('副标题',{exact:true}).waitFor();
  assert.equal(await editor.getByLabel('副标题',{exact:true}).inputValue(),'Browser edited draft');
  assert.equal(await editor.getByLabel('商品条码',{exact:true}).inputValue(),'00012345');
  assert.equal(await editor.getByLabel('长度（毫米） 1',{exact:true}).inputValue(),'4294967295');
  await editor.getByRole('button',{name:'返回商品列表',exact:true}).click();
  await admin.getByRole('cell',{name:'Product A',exact:true}).waitFor();
  assert.equal(await admin.getByRole('cell',{name:'Browser draft product',exact:true}).count(),0);
  checks+=19;
 }else{
  await editor.getByText('商品草稿服务暂不可用（数据库或接口未就绪）',{exact:true}).waitFor();
  assert.equal(await editor.getByRole('button',{name:'保存草稿',exact:true}).count(),0);
  await editor.getByRole('button',{name:'返回商品列表',exact:true}).click();
  await admin.getByRole('cell',{name:'Product A',exact:true}).waitFor();checks++;
 }
 await list(admin,'商家管理','商家列表','merchants','merchants-2','Shop A');
 assert.equal(await admin.getByRole('cell',{name:'Shop B',exact:true}).count(),1);
 await list(admin,'订单与支付','订单列表','orders','orders-1','CI-ORDER-A');
 assert.equal(await admin.getByRole('cell',{name:'CI-ORDER-B',exact:true}).count(),1);
 await admin.getByLabel('订单状态筛选',{exact:true}).waitFor();
 await detail(admin,'A','B');
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  await list(admin,'订单与支付','订单列表','orders','orders-1','CI-ORDER-A');
  await admin.getByRole('button',{name:'查看详情 CI-ORDER-A',exact:true}).click();
  await admin.getByTestId('order-detail').getByText('发货物流',{exact:true}).waitFor();
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await admin.setViewportSize({width,height});
   await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-order-detail-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await admin.setViewportSize({width:1280,height:800});
  await admin.getByRole('button',{name:'关闭详情',exact:true}).click();
  await admin.getByTestId('order-detail').waitFor({state:'detached'});
 }
 await list(admin,'商品与供应链','分类库存','products','products-2','SKU-A-DETAIL');
 assert.equal(await admin.getByRole('cell',{name:'SKU-B-DETAIL',exact:true}).count(),1);
 await list(admin,'商品与供应链','供应商档案','products','products-4','CI Supply A');
 assert.equal(await admin.getByRole('cell',{name:'CI Supply B',exact:true}).count(),1);
 await list(admin,'商品与供应链','供应链商品映射','products','products-5','ci-external-b');
 await list(admin,'商品与供应链','供应链同步草稿','products','products-6','CI Supply B');
 await list(admin,'商品与供应链','供应链操作审计','products','products-7','停用供应商');
 await list(admin,'贡献值管理','账户列表','contribution','contribution-1','ci-shop-a');
 assert.equal(await admin.getByRole('cell',{name:'ci-no-role',exact:true}).count(),1);
 await admin.getByLabel('贡献值主体筛选',{exact:true}).waitFor();
 await admin.getByRole('button',{name:/查看贡献值账户 /}).first().click();
 const contrib=admin.getByTestId('contribution-detail');
 await contrib.getByText('最近流水',{exact:true}).waitFor();
 await contrib.getByText('可执行资金',{exact:true}).waitFor();
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await admin.setViewportSize({width,height});
   await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-contribution-detail-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await admin.setViewportSize({width:1280,height:800});
 }
 await admin.getByRole('button',{name:'返回账户列表',exact:true}).click();
 await contrib.waitFor({state:'detached'});checks++;
 await list(admin,'贡献值管理','流水记录','contribution','contribution-2','ci-shop-b');
 await list(admin,'代金券管理','代金券账户','vouchers','vouchers-1','ci-shop-a');
 await admin.getByLabel('代金券主体筛选',{exact:true}).waitFor();
 await admin.getByRole('button',{name:/查看代金券账户 /}).first().click();
 const voucher=admin.getByTestId('voucher-detail');
 await voucher.getByText('生命周期草稿',{exact:true}).waitFor();
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await admin.setViewportSize({width,height});
   await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-voucher-detail-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await admin.setViewportSize({width:1280,height:800});
 }
 await admin.getByRole('button',{name:'返回代金券列表',exact:true}).click();
 await voucher.waitFor({state:'detached'});checks++;
 await list(admin,'代金券管理','派发计划草稿','vouchers','vouchers-2','ci-read-batch');
 await list(admin,'代金券管理','生命周期草稿','vouchers','vouchers-3','ci-no-role');
 await list(admin,'服务商与职级','服务商列表','providers','providers-1','ci-merchant-user');
 await admin.getByLabel('服务商状态筛选',{exact:true}).waitFor();
 await admin.getByRole('button',{name:/查看服务商详情 /}).first().click();
 const providerDetail=admin.getByTestId('provider-detail');
 await providerDetail.getByText('关联区域',{exact:true}).waitFor();
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await admin.setViewportSize({width,height});
   await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-provider-detail-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await admin.setViewportSize({width:1280,height:800});
 }
 await admin.getByRole('button',{name:'返回服务商列表',exact:true}).click();
 await providerDetail.waitFor({state:'detached'});checks++;
 await list(admin,'服务商与职级','职级版本草稿','providers','providers-2','CI Read Rank 8');
 await list(admin,'服务商与职级','晋升审核草稿','providers','providers-3','CI Read Rank 2');
 await list(admin,'网格化管理','区域管理','grid','grid-1','CI Region B');
 await list(admin,'网格化管理','团队管理','grid','grid-2','CI Team Child');
 await list(admin,'任务中心','任务配置草稿','tasks','tasks-1','CI Task Read');
 await list(admin,'任务中心','待验证任务记录','tasks','tasks-2','CI Task Read');
 await list(admin,'广告投放','广告位草稿','ads','ads-1','CI Placement Read');
 await list(admin,'广告投放','广告待审核','ads','ads-2','CI Ad A');
 await list(admin,'广告投放','待验证观看记录','ads','ads-3','CI Ad B');
 await list(admin,'短视频带货','视频待审核','video','video-1','CI Read Video B');
 await list(admin,'短视频带货','视频内容草稿','video','video-3','ci-read-video-a');
 await list(admin,'短视频带货','历史版本','video','video-4','CI Read Video A2');
 await list(admin,'短视频带货','关联商品','video','video-5','Product B');
 await list(admin,'风控审核','风险审核案件','risk','risk-1','CI-ORDER-A');
 await admin.getByRole('button',{name:'查看风险详情 CI-ORDER-A',exact:true}).click();
 const panel=admin.getByTestId('risk-detail');
 await panel.getByRole('cell',{name:'记录完成',exact:true}).waitFor();
 assert.equal(await panel.getByRole('cell',{name:'ci-admin',exact:true}).count(),2);
 assert.equal(await panel.getByRole('cell',{name:'CI-ORDER-B',exact:true}).count(),0);
 await admin.getByRole('button',{name:'关闭风险详情',exact:true}).click();
 await panel.waitFor({state:'detached'});checks++;
 await list(admin,'风控审核','审核操作日志','risk','risk-3','记录完成');
 if(process.env.VALUE_CI_USE_V2==='1'){
  await list(admin,'订单与支付','退款审核','orders','orders-2','CI-ORDER-A');
  await admin.getByLabel('退款状态筛选',{exact:true}).waitFor();
  await admin.getByRole('button',{name:/查看退款详情 /}).first().click();
  const refund=admin.getByTestId('refund-detail');
  await refund.getByText('操作审计',{exact:true}).waitFor();
  await refund.getByText('待商家审核',{exact:true}).first().waitFor();
  if(process.env.VALUE_UI_EVIDENCE_DIR){
   for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
    await admin.setViewportSize({width,height});
    await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-refund-detail-'+width+'.png'),animations:'disabled',fullPage:true});
   }
   await admin.setViewportSize({width:1280,height:800});
  }
  await admin.getByRole('button',{name:'返回退款列表',exact:true}).click();
  await refund.waitFor({state:'detached'});checks++;
  await list(admin,'订单与支付','发货物流','orders','orders-3','SFSHIP0001');
  await admin.getByLabel('发货状态筛选',{exact:true}).waitFor();
  await admin.getByRole('button',{name:/查看发货详情 /}).first().click();
  const shipment=admin.getByTestId('shipment-detail');
  await shipment.getByText('物流事件',{exact:true}).waitFor();
  await shipment.getByText('未核验',{exact:true}).first().waitFor();
  if(process.env.VALUE_UI_EVIDENCE_DIR){
   for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
    await admin.setViewportSize({width,height});
    await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-shipment-detail-'+width+'.png'),animations:'disabled',fullPage:true});
   }
   await admin.setViewportSize({width:1280,height:800});
  }
  await admin.getByRole('button',{name:'返回发货列表',exact:true}).click();
  await shipment.waitFor({state:'detached'});checks++;
 }
 await list(admin,'结算与对账','未验证对账草稿','finance','finance-2','31.49');
 assert.equal(await admin.getByRole('cell',{name:'CI-ORDER-A',exact:true}).count(),2);
 assert.equal(await admin.getByRole('cell',{name:'草稿（未执行）',exact:true}).count(),3);
 await admin.getByLabel('对账状态筛选',{exact:true}).waitFor();
 await admin.getByRole('button',{name:/查看对账详情 /}).first().click();
 const recon=admin.getByTestId('reconciliation-detail');
 await recon.getByText('可结算',{exact:true}).waitFor();
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await admin.setViewportSize({width,height});
   await admin.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-reconciliation-detail-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await admin.setViewportSize({width:1280,height:800});
 }
 await admin.getByRole('button',{name:'返回对账列表',exact:true}).click();
 await recon.waitFor({state:'detached'});checks++;
 await admin.getByRole('button',{name:'退出登录',exact:true}).click();
 await admin.getByRole('button',{name:'登录',exact:true}).waitFor();
 checks++;
 await admin.close();
 for(const [user,merchant,own,other] of [['merchant-a','ci-shop-a','A','B'],['merchant-b','ci-shop-b','B','A']]){
 const page=await browser.newPage();
 await login(page,18763,user,merchant);
 await page.getByTestId('dashboard-progress').filter({hasText:'已读取 8 / 8 项指标'}).waitFor();
 assert.equal(await page.getByTestId('metric-value-orders-1').innerText(),process.env.VALUE_CI_USE_V2==='1'?(own==='A'?'5':'2'):'1');
 assert.equal(await page.getByTestId('metric-value-shop-2').innerText(),'1');
 assert.equal(await page.getByTestId('metric-value-products-1').innerText(),'1');
 assert.equal(await page.getByTestId('metric-value-products-2').innerText(),'1');
 if(own==='A'&&process.env.VALUE_UI_EVIDENCE_DIR){
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await page.setViewportSize({width,height});
   await page.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'merchant-real-dashboard-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await page.setViewportSize({width:1280,height:800});
 }
 checks+=4;

 await list(page,'店铺管理','门店管理','shop','shop-2','Store '+own,'Store '+other);
 await list(page,'商品管理','商品列表','products','products-1','Product '+own,'Product '+other);
 await page.getByRole('button',{name:'新增商品草稿',exact:true}).waitFor();
 assert.equal(await page.getByRole('button',{name:'新增商品草稿',exact:true}).isDisabled(),true);
 const productId=own==='A'?'101':'102',foreignId=own==='A'?'102':'101';
 await page.getByLabel('每页条数',{exact:true}).selectOption('20');
 await page.getByRole('cell',{name:'Product '+own,exact:true}).waitFor();
 const productResponse=page.waitForResponse(r=>r.url().includes('/api/v1/merchant/products/v2/detail?'));
 await page.getByRole('button',{name:'查看商品详情 '+productId,exact:true}).click();
 assert.equal((await productResponse).status(),process.env.VALUE_CI_USE_V2==='1'?200:503);
 const productPanel=page.getByTestId('merchant-product-detail');
 await productPanel.getByText('Product '+own,{exact:true}).waitFor();
 await productPanel.getByRole('cell',{name:'SKU-'+own+'-DETAIL',exact:true}).waitFor();
 assert.equal(await productPanel.getByText('Product '+other,{exact:true}).count(),0);
 assert.equal(await page.locator('.ant-drawer-open').count(),0);
 if(process.env.VALUE_CI_USE_V2==='1'&&own==='A'){
  await productPanel.getByText('Browser Root / Browser Parent / Browser Leaf',{exact:true}).waitFor();
  if(process.env.VALUE_UI_EVIDENCE_DIR){
   for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
    await page.setViewportSize({width,height});
    assert.ok(await productPanel.evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}));
    await page.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'merchant-product-detail-'+width+'.png'),animations:'disabled',fullPage:true});
   }
   await page.setViewportSize({width:1280,height:800});
  }
 }
 await productPanel.getByRole('button',{name:'返回商品列表',exact:true}).click();
 await page.getByRole('cell',{name:'Product '+own,exact:true}).waitFor();
 assert.equal(await page.getByLabel('每页条数',{exact:true}).inputValue(),'20');
 await page.evaluate(id=>{location.hash='#/products/'+id+'?page=1&size=20';},foreignId);
 await productPanel.getByText('记录不存在或已不可见',{exact:true}).waitFor();
 assert.equal(await productPanel.getByText('Product '+other,{exact:true}).count(),0);
 await productPanel.getByRole('button',{name:'返回商品列表',exact:true}).click();
 await page.getByRole('cell',{name:'Product '+own,exact:true}).waitFor();
 checks+=4;

 await list(page,'订单管理','订单列表','orders','orders-1','CI-ORDER-'+own,'CI-ORDER-'+other);
 await page.getByLabel('订单状态筛选',{exact:true}).waitFor();
 await page.getByLabel('每页条数',{exact:true}).selectOption('20');
 await page.getByRole('cell',{name:'CI-ORDER-'+own,exact:true}).waitFor();
 await detail(page,own,other);
 if(process.env.VALUE_UI_EVIDENCE_DIR&&own==='A'){
  await page.getByRole('button',{name:'查看详情 CI-ORDER-A',exact:true}).click();
  await page.getByTestId('order-detail').getByText('发货物流',{exact:true}).waitFor();
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await page.setViewportSize({width,height});
   await page.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'merchant-order-detail-'+width+'.png'),animations:'disabled',fullPage:true});
  }
  await page.setViewportSize({width:1280,height:800});
  await page.getByRole('button',{name:'关闭详情',exact:true}).click();
  await page.getByTestId('order-detail').waitFor({state:'detached'});
 }
 assert.equal(await page.getByLabel('每页条数',{exact:true}).inputValue(),'20');
 await page.evaluate(other=>{location.hash='#/orders/CI-ORDER-'+other+'?size=20';},other);
 await page.getByTestId('order-detail').getByText('订单不存在或不可访问',{exact:true}).waitFor();
 await page.getByRole('button',{name:'关闭详情',exact:true}).click();
 await page.getByRole('cell',{name:'CI-ORDER-'+own,exact:true}).waitFor();
 assert.equal(await page.locator('.ant-drawer-open').count(),0);
 checks+=3;
 if(process.env.VALUE_CI_USE_V2==='1'){
  await list(page,'订单管理','售后退款','orders','orders-2','CI-ORDER-'+own,'CI-ORDER-'+other);
  await page.getByRole('button',{name:/查看退款详情 /}).first().click();
  const refund=page.getByTestId('refund-detail');
  await refund.getByText('审核与进度',{exact:true}).waitFor();
  assert.equal(await refund.getByText('CI-ORDER-'+other,{exact:true}).count(),0);
  await page.getByRole('button',{name:'返回退款列表',exact:true}).click();
  await refund.waitFor({state:'detached'});checks++;
 }
 if(process.env.VALUE_CI_USE_V2==='1'){
  await list(page,'订单管理','售后退款','orders','orders-2',own==='A'?'CI-ORDER-A':'CI-ORDER-B',own==='A'?'CI-ORDER-B':'CI-ORDER-A');
  await page.getByRole('button',{name:/查看退款详情 /}).first().click();
  const refund=page.getByTestId('refund-detail');
  await refund.getByText('审核与进度',{exact:true}).waitFor();
  assert.equal(await refund.getByText('CI-ORDER-'+other,{exact:true}).count(),0);
  await page.getByRole('button',{name:'返回退款列表',exact:true}).click();
  await refund.waitFor({state:'detached'});checks++;
  const ownTrack=own==='A'?'SFSHIP0001':'YTSHIP0002',otherTrack=own==='A'?'YTSHIP0002':'SFSHIP0001';
  await list(page,'订单管理','发货物流','orders','orders-3',ownTrack,otherTrack);
  await page.getByRole('button',{name:/查看发货详情 /}).first().click();
  const shipment=page.getByTestId('shipment-detail');
  await shipment.getByText('物流事件',{exact:true}).waitFor();
  assert.equal(await shipment.getByText(otherTrack,{exact:true}).count(),0);
  await page.getByRole('button',{name:'返回发货列表',exact:true}).click();
  await shipment.waitFor({state:'detached'});checks++;
  if(own==='A'){
   await page.getByTestId('shipment-ship-form').waitFor();
   await page.getByLabel('发货订单编号',{exact:true}).fill('eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee');
   await page.getByLabel('发货键',{exact:true}).fill('ci-ship-write-a');
   await page.getByLabel('承运商代码',{exact:true}).fill('ZTO');
   await page.getByLabel('运单号',{exact:true}).fill('ZTOSHIP0003');
   await page.getByRole('button',{name:'提交发货',exact:true}).click();
   await page.getByText('发货已登记',{exact:true}).waitFor();
   await page.getByRole('cell',{name:'ZTOSHIP0003',exact:true}).waitFor();
   checks++;
  }
 }
 await list(page,'商品管理','分类库存','products','products-2','SKU-'+own+'-DETAIL','SKU-'+other+'-DETAIL');
 await list(page,'商品管理','供应商档案','products','products-4','CI Supply '+own,'CI Supply '+other);
 await list(page,'商品管理','供应链商品映射','products','products-5','ci-external-'+own.toLowerCase(),'ci-external-'+other.toLowerCase());
 await list(page,'商品管理','供应链同步草稿','products','products-6','CI Supply '+own,'CI Supply '+other);
 await list(page,'商品管理','供应链操作审计','products','products-7',own==='A'?'创建同步草稿':'停用供应商','CI Supply '+other);
 await list(page,'贡献值管理','账户记录','contribution','contribution-1','ci-shop-'+own.toLowerCase(),'ci-shop-'+other.toLowerCase());
 await list(page,'贡献值管理','流水明细','contribution','contribution-2','ci-shop-'+own.toLowerCase(),'ci-shop-'+other.toLowerCase());
 await list(page,'代金券管理','代金券账户','vouchers','vouchers-1','ci-shop-'+own.toLowerCase(),'ci-shop-'+other.toLowerCase());
 await list(page,'代金券管理','生命周期草稿','vouchers','vouchers-2',own==='A'?'11':'12',own==='A'?'12':'11');
 assert.equal(await page.getByRole('cell',{name:'草稿（未执行）',exact:true}).count(),1);
 await list(page,'让利打赏','让利配置草稿','reward','reward-1','ci-concession-'+own.toLowerCase(),'ci-concession-'+other.toLowerCase());
 await list(page,'让利打赏','打赏意图草稿','reward','reward-2','CI-ORDER-'+own,'CI-ORDER-'+other);
 assert.equal(await page.getByRole('cell',{name:'草稿（未执行）',exact:true}).count(),1);
 await list(page,'广告投放','广告内容草稿','ads','ads-1','CI Ad '+own,'CI Ad '+other);
 assert.equal(await page.getByRole('cell',{name:own==='A'?'待审核':'未申请审核',exact:true}).count(),1);
 await list(page,'广告投放','待验证观看记录','ads','ads-2','CI Ad '+own,'CI Ad '+other);
 assert.equal(await page.getByRole('cell',{name:'待验证',exact:true}).count(),1);
 await list(page,'短视频营销','视频内容草稿','video','video-1','ci-read-video-'+own.toLowerCase(),'ci-read-video-'+other.toLowerCase());
 await list(page,'短视频营销','历史版本','video','video-3','CI Read Video '+own,'CI Read Video '+other);
 if(own==='A')await page.getByRole('cell',{name:'CI Read Video A2',exact:true}).waitFor();
 await list(page,'短视频营销','关联商品','video','video-4','Product '+own,'Product '+other);
 await list(page,'短视频营销','视频待审核','video','video-5','CI Read Video '+own,'CI Read Video '+other);
 assert.equal(await page.getByRole('cell',{name:'待审核',exact:true}).count(),1);
 await list(page,'财务中心','未验证对账草稿','finance','finance-2',own==='A'?'0.00':'31.49',own==='A'?'CI-ORDER-B':'CI-ORDER-A');
 assert.equal(await page.getByRole('cell',{name:'草稿（未执行）',exact:true}).count(),own==='A'?2:1);
 assert.equal(await page.evaluate(()=>localStorage.length+sessionStorage.length),0);
 await page.reload();
 await page.getByRole('button',{name:'登录',exact:true}).waitFor();
 checks++;
 await page.close();
 }
 const staff=await browser.newPage();
 await login(staff,18763,'staff','ci-shop-a');
 await staff.getByTestId('dashboard-progress').filter({hasText:'已读取 2 / 2 项指标'}).waitFor();
 assert.equal(await staff.getByTestId('metric-value-orders-1').count(),0);
 checks++;
 await staff.getByTestId('nav-orders').click();
 assert.equal(await staff.getByTestId('nav-orders-1').count(),0);
 await staff.getByTestId('nav-products').click();
 assert.equal(await staff.getByTestId('nav-products-2').count(),0);
 for(const k of ['products-4','products-5','products-6','products-7'])assert.equal(await staff.getByTestId('nav-'+k).count(),0);
 assert.equal(await staff.getByTestId('nav-contribution-1').count(),0);
 assert.equal(await staff.getByTestId('nav-contribution-2').count(),0);
 assert.equal(await staff.getByTestId('nav-vouchers-1').count(),0);
 assert.equal(await staff.getByTestId('nav-vouchers-2').count(),0);
 assert.equal(await staff.getByTestId('nav-reward-1').count(),0);
 assert.equal(await staff.getByTestId('nav-reward-2').count(),0);
 assert.equal(await staff.getByTestId('nav-ads-1').count(),0);
 assert.equal(await staff.getByTestId('nav-ads-2').count(),0);
 for(const k of ['video-1','video-3','video-4','video-5'])assert.equal(await staff.getByTestId('nav-'+k).count(),0);
 await staff.getByTestId('nav-finance').click();
 assert.equal(await staff.getByTestId('nav-finance-2').count(),0);
 await list(staff,'店铺管理','门店管理','shop','shop-2','Store A','Store B');
 checks++;
 await staff.close();
 console.log('Real Chromium login/list/logout/tenant checks passed: '+checks);
}finally{await browser.close();}
