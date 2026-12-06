import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {join} from 'node:path';
const base=process.env.VALUE_PREVIEW_GATE_COOKIE?'http://127.0.0.1:18767':'http://127.0.0.1:18765';
const gateCookie=process.env.VALUE_PREVIEW_GATE_COOKIE;
const evidence=process.env.VALUE_PREVIEW_EVIDENCE;
let checks=0;
async function http(path,status,options={}){
 const r=await fetch(base+path,{...options,headers:{...options.headers,...(gateCookie?{Cookie:'ve_preview='+gateCookie}:{})},redirect:'manual'});
 assert.equal(r.status,status,path);checks++;return r;
}
const health=await http('/api/v1/health',200);
assert.equal((await health.json()).data.service,'value-ecommerce-api');
const denied=await http('/api/v1/admin/users',401);
for(const path of ['/api/v1/admin/products/v2','/api/v1/admin/products/v2/expanded','/api/v1/admin/products/v2/expanded/detail?record_id=101','/api/v1/admin/products/v2/expanded/image?record_id=101&kind=cover','/api/v1/admin/products/v2/detail?record_id=101','/api/v1/admin/users/v2/detail?public_id=ci-admin','/api/v1/admin/users/v2','/api/v1/admin/users/v2/profile?public_id=ci-admin','/api/v1/admin/users/v2/business?public_id=ci-admin']){const r=await http(path,401);assert.equal((await r.json()).code,'UNAUTHENTICATED');}
for(const path of ['/api/v1/admin/stores/v2','/api/v1/admin/users/v2/unknown','/api/v1/admin/users/v2/profile/extra','/api/v1/admin/products/v2/unknown','/api/v1/merchant/products/v2'])await http(path,404);
assert.equal(denied.headers.get('cache-control'),'no-store');
assert.equal((await denied.json()).code,'UNAUTHENTICATED');
for(const path of ['/admin/assets/nonexistent.js','/admin/index.html','/index.php','/api/v1/merchant/stores','/api/v1/provider/teams','/.env','/composer.json'])await http(path,404);
const html=await (await http('/admin/',200)).text();
assert.match(html,/\/admin\/assets\//);
assert.doesNotMatch(html,/(src|href)="\/assets\//);
const assets=[...html.matchAll(/(?:src|href)="(\/admin\/assets\/[^"]+)"/g)].map(m=>m[1]);
assert.ok(assets.length>=2);
for(const path of assets){
 const r=await http(path,200);
 assert.match(r.headers.get('content-type')||'',path.endsWith('.css')?/text\/css/:/javascript/);
 assert.ok((await r.arrayBuffer()).byteLength>0);
}
// Playwright visibility alone permits a drawer translated outside the viewport.
// Wait for the actual slide-in and painted/hit-testable content before recording evidence.
async function captureMasterDetail(page,name){
 await page.waitForFunction(()=>{
  const detail=document.querySelector('[data-testid="master-detail"]');
  const panel=detail?.closest('.ant-drawer-content-wrapper')??detail?.closest('.product-detail-page');
  if(!panel)return false;
  const p=panel.getBoundingClientRect(),d=detail.getBoundingClientRect();
  if(p.width<=0||p.height<=0||p.left< -1||p.right>innerWidth+1||d.width<=0||d.height<=0)return false;
  if(panel.getAnimations().some(a=>a.playState==='running'||a.pending))return false;
  const x=d.left+Math.min(40,d.width/2),y=d.top+Math.min(20,d.height/2);
  return x>=0&&x<innerWidth&&y>=0&&y<innerHeight&&detail.contains(document.elementFromPoint(x,y));
 },{},{timeout:10000});
 await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+name+'.png'),animations:'allow'});
 console.log('Master detail fully in viewport and hit-testable: '+name);
}
const browser=await chromium.launch({headless:true});
try{
 const page=await browser.newPage({viewport:{width:1440,height:900}});
 if(gateCookie)await page.context().addCookies([{name:'ve_preview',value:gateCookie,url:base,httpOnly:true,sameSite:'Strict'}]);
 const errors=[];
 page.on('pageerror',e=>errors.push(e.name));
 await page.goto(base+'/admin/');
 const submit=page.getByRole('button',{name:'登录',exact:true});
 await submit.waitFor();
 assert.equal(await page.getByTestId('tech-login').count(),1);
 assert.equal(await page.getByRole('heading',{name:'价值电商',exact:true}).count(),1);
 const artwork=page.locator('.tech-art img');
 assert.ok(await artwork.evaluate(img=>img.complete&&img.naturalWidth>0));
 assert.ok(await page.getByLabel('账号',{exact:true}).isVisible());
 assert.ok(await page.getByLabel('密码',{exact:true}).isVisible());
 await page.getByRole('button',{name:'忘记密码？',exact:true}).click();
 await page.getByText('请联系平台管理员重置密码。',{exact:true}).waitFor();
 await page.getByRole('button',{name:'忘记密码？',exact:true}).click();
 for(const [width,height] of [[320,568],[360,640],[375,667],[390,844],[414,896],[430,932],[640,900],[740,400]]){
  await page.setViewportSize({width,height});
  assert.ok(await submit.isVisible());
  const layout=await page.evaluate(()=>{
   const root=document.querySelector('.tech-login'),footer=document.querySelector('.tech-footer');
   const button=document.querySelector('.tech-submit'),inputs=[...document.querySelectorAll('.tech-form input:not([type=checkbox])')];
   const b=button.getBoundingClientRect(),f=footer.getBoundingClientRect();
   return {documentWidth:document.documentElement.scrollWidth,viewportWidth:innerWidth,
    documentHeight:document.documentElement.scrollHeight,viewportHeight:innerHeight,
    rootBottom:root.getBoundingClientRect().bottom,footerBottom:f.bottom,
    overflow:getComputedStyle(root).overflowY,buttonHeight:b.height,
    buttonLeft:b.left,buttonRight:b.right,inputsFit:inputs.every(el=>{const r=el.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1})};
  });
  assert.ok(layout.documentWidth<=width+1 && layout.buttonLeft>=0 && layout.buttonRight<=width+1 && layout.inputsFit,'phone horizontal overflow '+JSON.stringify(layout));
  assert.notEqual(layout.overflow,'auto','nested scrolling');
  assert.ok(layout.documentHeight<=Math.max(height,Math.ceil(layout.rootBottom))+2,'unexpected page bottom overflow');
  assert.ok(layout.rootBottom-layout.footerBottom<=2,'blank block after footer');
  assert.ok(layout.buttonHeight>=48,'touch target');
  await submit.scrollIntoViewIfNeeded();
  assert.ok(await submit.evaluate(el=>{const r=el.getBoundingClientRect();return r.top>=0&&r.bottom<=innerHeight+1}));
  await page.evaluate(()=>window.scrollTo(0,0));
  await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+'admin-login-'+width+'x'+height+'.png'),animations:'disabled',fullPage:true});
  console.log('Login viewport '+width+'x'+height+' verified');checks++;
 }
 await page.setViewportSize({width:390,height:844});
 await page.getByRole('button',{name:'忘记密码？',exact:true}).click();
 await page.getByText('请联系平台管理员重置密码。',{exact:true}).waitFor();
 await submit.scrollIntoViewIfNeeded();
 assert.ok(await submit.isVisible());
 await page.getByRole('button',{name:'忘记密码？',exact:true}).click();
 await page.setViewportSize({width:1440,height:900});
 await page.evaluate(()=>window.scrollTo(0,0));
 await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+'admin-login.png'),animations:'disabled'});
 await page.getByLabel('账号',{exact:true}).fill('admin');
 await page.getByLabel('密码',{exact:true}).fill(process.env.VALUE_CI_PASSWORD);
 const login=page.waitForResponse(r=>r.url()===base+'/api/v1/auth/login'&&r.request().method()==='POST');
 await submit.click();const result=await login;assert.equal(result.status(),200);
 const token=(await result.json()).data.access_token;
 assert.match(token,/^[a-f0-9]{64}$/);
 await page.getByRole('button',{name:'退出登录',exact:true}).waitFor();
 await page.getByText('真实接口数据',{exact:true}).waitFor();
 await page.getByTestId('dashboard-progress').filter({hasText:'已读取 8 / 8 项指标'}).waitFor();
 for(const [key,path] of [['users-1','users'],['merchants-2','merchants'],['providers-1','providers'],['orders-1','orders'],['products-2','inventory'],['contribution-1','contribution-accounts'],['vouchers-1','voucher-accounts'],['risk-1','risk-cases']]){
  const response=await http('/api/v1/admin/'+path+'?page=1&page_size=1',200,{headers:{Authorization:'Bearer '+token}});
  const total=(await response.json()).data.total;
  assert.equal(await page.getByTestId('metric-value-'+key).innerText(),total.toLocaleString('zh-CN'));
 }
 await page.getByRole('button',{name:'刷新总览',exact:true}).click();
 await page.getByTestId('dashboard-progress').filter({hasText:'已读取 8 / 8 项指标'}).waitFor();
 assert.equal(await page.getByText('演示数据 · 非真实业务',{exact:true}).count(),0);
 console.log('Dashboard 8 exact authenticated API totals and refresh verified');
 checks++;await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+'admin-dashboard.png'),animations:'disabled'});
 const parent=page.getByTestId('nav-users');
 const child=page.getByTestId('nav-users-1');
 if(!await child.isVisible())await parent.click();
 // The revision-bound preview applies only the baseline migrations.
 // Require both the V2 schema-unavailable response and the actual V1 fallback.
 const expandedListing=page.waitForResponse(r=>r.url().startsWith(base+'/api/v1/admin/users/v2?'));
 const listing=page.waitForResponse(r=>r.url().startsWith(base+'/api/v1/admin/users?'));
 await child.click();
 const [expandedResult,legacyResult]=await Promise.all([expandedListing,listing]);
 assert.equal(expandedResult.status(),503);assert.equal(legacyResult.status(),200);
 assert.equal((await http('/api/v1/admin/users/v2?page=1&page_size=1',503,{headers:{Authorization:'Bearer '+token}}).then(r=>r.json())).code,'SERVICE_UNAVAILABLE');
 await page.getByText('V2扩展资料暂不可用，当前显示旧版基础资料。旧库不支持扩展筛选。',{exact:true}).waitFor();
 assert.equal(await page.getByLabel('用户关键词',{exact:true}).isDisabled(),true);
 await page.getByRole('cell',{name:'ci-admin',exact:true}).waitFor();
 await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+'admin-users.png'),animations:'disabled'});
 checks++;
 const expandedProfile=page.waitForResponse(r=>r.url()===base+'/api/v1/admin/users/v2/profile?public_id=ci-admin');
 const legacyProfile=page.waitForResponse(r=>r.url()===base+'/api/v1/admin/users/detail?public_id=ci-admin');
 await page.getByRole('button',{name:'查看用户详情 ci-admin',exact:true}).click();
 const [profileResult,legacyProfileResult]=await Promise.all([expandedProfile,legacyProfile]);
 assert.equal(profileResult.status(),503);assert.equal(legacyProfileResult.status(),200);
 assert.equal((await http('/api/v1/admin/users/v2/profile?public_id=ci-admin',503,{headers:{Authorization:'Bearer '+token}}).then(r=>r.json())).code,'SERVICE_UNAVAILABLE');
 await page.getByTestId('master-detail').getByText('关联订单记录数',{exact:true}).waitFor();
 await page.getByText('V2扩展资料暂不可用，当前显示旧版基础资料。',{exact:true}).waitFor();
 assert.match(page.url(),/#\/users\/ci-admin\?page=1&size=10$/);
 assert.equal(await page.locator('.ant-drawer').count(),0);
 await page.getByText('旧库预览暂不提供完整资产与关联业务资料。未读取的数据不显示为零。',{exact:true}).waitFor();
 await captureMasterDetail(page,'admin-user-detail');
 await page.getByRole('button',{name:'返回用户列表',exact:true}).click();
 await page.getByTestId('master-detail').waitFor({state:'detached'});checks++;
 await page.getByRole('cell',{name:'ci-admin',exact:true}).waitFor();
 console.log('Admin preview user V2 baseline fallback and standalone detail verified');
 for(const [parentKey,childKey,endpoint,cell,detailButton,detailText] of [
  ['merchants','merchants-2','merchants','Shop A','查看商家详情 ci-shop-a','门店记录数'],
  ['merchants','merchants-3','stores','Store A','查看门店详情 101','库存记录数'],
  ['products','products-1','products','Product A','查看商品详情 101','SKU-A-DETAIL']
 ]){
  const nav=page.getByTestId('nav-'+childKey);
  if(!await nav.isVisible())await page.getByTestId('nav-'+parentKey).click();
  await nav.click();
  await page.getByRole('cell',{name:cell,exact:true}).waitFor();
  if(endpoint==='products'){
   const expanded=await http('/api/v1/admin/products/v2/expanded',503,{headers:{Authorization:'Bearer '+token}});
   assert.equal((await expanded.json()).code,'SERVICE_UNAVAILABLE');
   const productList=page.getByTestId('admin-product-list');
   await productList.getByText('V2商品扩展暂不可用，当前显示旧版基础资料。旧库不支持扩展筛选。',{exact:true}).waitFor();
   assert.equal(await productList.getByRole('button',{name:'查询商品',exact:true}).isDisabled(),true);
  }
  await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+'admin-'+endpoint+'.png'),animations:'disabled'});
  await page.getByRole('button',{name:detailButton,exact:true}).click();
  await page.getByTestId('master-detail').getByText(detailText,{exact:true}).waitFor();
  if(endpoint==='products'){
   const expanded=await http('/api/v1/admin/products/v2/expanded/detail?record_id=101',503,{headers:{Authorization:'Bearer '+token}});
   assert.equal((await expanded.json()).code,'SERVICE_UNAVAILABLE');
   const image=await http('/api/v1/admin/products/v2/expanded/image?record_id=101&kind=cover',503,{headers:{Authorization:'Bearer '+token}});
   assert.equal((await image.json()).code,'SERVICE_UNAVAILABLE');
   const v2=await http('/api/v1/admin/products/v2/detail?record_id=101',503,{headers:{Authorization:'Bearer '+token}});
   assert.equal((await v2.json()).code,'SERVICE_UNAVAILABLE');
   await page.getByText('V2扩展资料暂不可用，当前显示旧版基础资料。',{exact:true}).waitFor();
   assert.match(page.url(),/#\/products\/101\?page=1&size=10$/);
   assert.equal(await page.locator('.ant-drawer').count(),0);
  }
  await captureMasterDetail(page,'admin-'+endpoint+'-detail');
  await page.getByRole('button',{name:endpoint==='products'?'返回商品列表':'关闭基础详情',exact:true}).click();
  await page.getByTestId('master-detail').waitFor({state:'detached'});checks++;
 }
 const me=await http('/api/v1/auth/me',200,{headers:{Authorization:'Bearer '+token}});
 assert.equal((await me.json()).data.portal,'admin');
 const logout=page.waitForResponse(r=>r.url()===base+'/api/v1/auth/logout');
 await page.getByRole('button',{name:'退出登录',exact:true}).click();
 assert.equal((await logout).status(),200);await submit.waitFor();checks++;
 await http('/api/v1/admin/users',401,{headers:{Authorization:'Bearer '+token}});
 await http('/api/v1/admin/users/v2',401,{headers:{Authorization:'Bearer '+token}});
 await http('/api/v1/admin/users/v2/profile?public_id=ci-admin',401,{headers:{Authorization:'Bearer '+token}});
 assert.deepEqual(errors,[]);
 console.log('Admin preview Nginx/FPM real browser and HTTP checks passed: '+checks);
}finally{await browser.close();}
