import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {mkdir} from 'node:fs/promises';
import {join} from 'node:path';
const browser=await chromium.launch({headless:true});
const password=process.env.VALUE_CI_PASSWORD;
let checks=0;
const evidence=process.env.VALUE_UI_EVIDENCE_DIR;
const sizes=[{width:1280,height:800},{width:1440,height:900},{width:1920,height:1080}];
const reflowSizes=[{width:720,height:450},{width:640,height:400}];
async function settledDrawer(dialog){
 await dialog.locator('[data-testid="detail-body"][data-opened="true"]').waitFor({state:'visible'});
}
async function assertFocus(p,button){
 await p.waitForFunction(name=>document.activeElement?.getAttribute('aria-label')===name,button);
 checks++;
}
async function contrast(locator,label){
 const {fg,bg}=await locator.evaluate(el=>{
  const fg=getComputedStyle(el).color;
  let node=el,bg='rgba(0, 0, 0, 0)';
  while(node){
   const color=getComputedStyle(node).backgroundColor;
   if(color.startsWith('rgb(')){bg=color;break;}
   if(color.startsWith('rgba(')&&Number(color.slice(5,-1).split(',')[3])===1){bg=color;break;}
   node=node.parentElement;
  }
  return {fg,bg};
 });
 const rgb=s=>{const values=s.match(/[0-9.]+/g)?.map(Number);assert.ok(values&&values.length>=3&&(!s.startsWith('rgba')||values[3]===1),label+' opaque color '+s);return values.slice(0,3);};
 const lum=s=>rgb(s).map(c=>{const v=c/255;return v<=0.04045?v/12.92:((v+0.055)/1.055)**2.4;}).reduce((sum,v,i)=>sum+v*[0.2126,0.7152,0.0722][i],0);
 const a=lum(fg),b=lum(bg),ratio=(Math.max(a,b)+0.05)/(Math.min(a,b)+0.05);
 assert.ok(ratio>=4.5,label+' contrast '+ratio+' '+fg+' on '+bg);
 console.log('Provider computed contrast '+label+': '+ratio.toFixed(2)+' : 1');checks++;
}
async function reflowEvidence(p,label,{drawer=null,authenticated=false}={}){
 for(const viewport of reflowSizes){
  await p.setViewportSize(viewport);
  if(authenticated)await p.waitForFunction(()=>document.querySelector('.provider-shell .sidebar')?.getBoundingClientRect().width<=73);
  if(drawer)await settledDrawer(drawer);
  await p.evaluate(()=>document.fonts.ready);
  await p.waitForFunction(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth+1);
  if(drawer){
   const box=await drawer.boundingBox();
   assert.ok(box&&box.x>=-1&&box.x+box.width<=viewport.width+1,label+' drawer outside viewport');
   const close=await drawer.getByRole('button',{name:'关闭详情',exact:true}).boundingBox();
   assert.ok(close&&close.x>=0&&close.x+close.width<=viewport.width&&close.y>=0&&close.y+close.height<=viewport.height,label+' close not reachable');
  }else if(authenticated){
   const logout=await p.getByRole('button',{name:'退出登录',exact:true}).boundingBox();
   assert.ok(logout&&logout.x>=0&&logout.x+logout.width<=viewport.width&&logout.y>=0&&logout.y+logout.height<=viewport.height,label+' logout outside viewport');
  }
  await capture(p,label);checks++;
 }
 await p.setViewportSize(sizes[1]);
 if(authenticated)await p.waitForFunction(()=>document.querySelector('.provider-shell .sidebar')?.getBoundingClientRect().width>=245);
}
async function capture(p,label){
 if(!evidence)return;
 await mkdir(evidence,{recursive:true});
 const {width,height}=p.viewportSize();
 await p.screenshot({path:join(evidence,label+'-'+width+'x'+height+'.png'),animations:'disabled'});
 console.log('Synthetic provider screenshot: '+label+' '+width+'x'+height);
}
async function desktopEvidence(p,label){
 for(const viewport of sizes){
  await p.setViewportSize(viewport);
  await p.evaluate(()=>document.fonts.ready);
  const layout=await p.evaluate(()=>({width:document.documentElement.clientWidth,scroll:document.documentElement.scrollWidth}));
  assert.ok(layout.scroll<=layout.width+1, label+' page overflow '+JSON.stringify(layout));
  await capture(p,label);
  checks++;
 }
 await p.setViewportSize(sizes[1]);
}
function fixture(action){execFileSync('php',['services/backend/tests/seed_provider_auth.php',action]);}
const loginButton=p=>p.getByRole('button',{name:'登录',exact:true});
async function login(p,user,expected){
 await p.goto('http://127.0.0.1:18764');
 await p.getByLabel('账号',{exact:true}).fill(user);
 await p.getByLabel('密码',{exact:true}).fill(password);
 const response=p.waitForResponse(r=>r.url().endsWith('/api/v1/auth/login')&&r.request().method()==='POST');
 await loginButton(p).click();assert.equal((await response).status(),expected);
 if(expected===200)await p.getByRole('button',{name:'退出登录',exact:true}).waitFor();
 else await p.getByRole('alert').filter({hasText:'没有访问权限'}).waitFor();
 checks++;
}
const cell=(p,name)=>p.getByRole('cell',{name,exact:true});
async function list(p,key,want,excluded,total){
 await p.getByTestId('nav-'+key).click();
 await cell(p,want).waitFor();
 assert.equal(await cell(p,excluded).count(),0);
 assert.match(await p.getByTestId('page-summary').innerText(),new RegExp('共 '+total+' 条'));
 checks++;
}
async function openDetail(p,resource,id,name,childrenIds){
 const title=resource==='region-detail'?'区域详情':'团队详情';
 const response=p.waitForResponse(r=>{
  const u=new URL(r.url());
  return u.pathname==='/api/v1/provider/'+resource&&u.searchParams.get('record_id')===id&&r.request().method()==='GET';
 });
 await p.getByRole('button',{name:'查看详情 '+name,exact:true}).click();
 const result=await response;
 assert.equal(result.status(),200,resource+' detail HTTP status');
 const data=(await result.json()).data;
 assert.equal(data.record.id,id);
 assert.equal(data.record.name,name);
 assert.deepEqual(data.children.map(r=>r.id),childrenIds);
 assert.equal(data.truncated,false);
 const dialog=p.getByRole('dialog',{name:title,exact:true});
 await dialog.waitFor({state:'visible'});
 await dialog.getByText(name,{exact:true}).first().waitFor({state:'visible'});
 await settledDrawer(dialog);
 console.log('Provider detail HTTP and named dialog verified: '+resource+' '+id);
 return dialog;
}
async function pageResponse(p,page,size,action,expected){
 const response=p.waitForResponse(r=>{
  const u=new URL(r.url());
  return u.pathname==='/api/v1/provider/regions'&&u.searchParams.get('page')===String(page)&&u.searchParams.get('page_size')===String(size)&&r.request().method()==='GET';
 });
 await action();
 const result=await response;assert.equal(result.status(),200);
 const data=(await result.json()).data;
 assert.equal(data.total,13);assert.deepEqual(data.items.map(r=>r.id),expected);
 await p.getByText('第 '+page+' 页 · 共 13 条',{exact:true}).waitFor();
 await p.getByRole('cell',{name:'CI-PW-PAGE-'+expected.at(-1),exact:true}).waitFor();
 assert.equal(await p.getByRole('cell',{name:'Provider Region B',exact:true}).count(),0);
 checks++;
}
async function touchTarget(locator,label){
 await locator.scrollIntoViewIfNeeded();
 const box=await locator.boundingBox();
 assert.ok(box&&box.width>=47.9&&box.height>=47.9,label+' touch target '+JSON.stringify(box));
 checks++;
}
async function touchListRegression(){
 // These additional rows are created after all original count assertions.
 fixture('add-region-pages');
 const ctx=await browser.newContext({viewport:{width:640,height:400},hasTouch:true,deviceScaleFactor:1});
 try{
  const p=await ctx.newPage();
  await login(p,'provider-a',200);
  assert.equal(await p.evaluate(()=>matchMedia('(pointer: coarse)').matches),true);
  await p.waitForFunction(()=>document.querySelector('.provider-shell .sidebar')?.getBoundingClientRect().width<=73);
  const menu=p.getByRole('menuitem').filter({has:p.getByTestId('nav-regions')});
  await touchTarget(menu,'region menu');
  const first=['401',...Array.from({length:9},(_,i)=>String(410+i))];
  const second=['419','420','421'];
  await pageResponse(p,1,10,()=>menu.tap(),first);
  const scroll=p.getByRole('region',{name:'区域管理表格',exact:true});
  await scroll.scrollIntoViewIfNeeded();
  const metrics=await scroll.evaluate(el=>({client:el.clientWidth,content:el.scrollWidth,outer:document.documentElement.scrollWidth,viewport:document.documentElement.clientWidth}));
  assert.ok(metrics.content>metrics.client&&metrics.outer<=metrics.viewport+1,JSON.stringify(metrics));
  await scroll.focus();await p.keyboard.press('ArrowRight');
  await p.waitForFunction(()=>document.querySelector('.provider-list-scroll').scrollLeft>0);
  checks++;
  await capture(p,'region-list-touch-scrolled');
  const next=p.getByRole('button',{name:'下一页',exact:true});
  const previous=p.getByRole('button',{name:'上一页',exact:true});
  const size=p.getByLabel('每页条数',{exact:true});
  await touchTarget(next,'next page');
  await pageResponse(p,2,10,()=>next.tap(),second);
  assert.equal(await next.isDisabled(),true);
  assert.equal(await p.getByRole('cell',{name:'Provider Region A',exact:true}).count(),0);
  const name='CI-PW-Long-'+'X'.repeat(88)+'-421';
  const detail=p.getByRole('button',{name:'查看详情 '+name,exact:true});
  await touchTarget(detail,'detail button');
  const response=p.waitForResponse(r=>new URL(r.url()).pathname==='/api/v1/provider/region-detail'&&new URL(r.url()).searchParams.get('record_id')==='421');
  await detail.tap();const result=await response;assert.equal(result.status(),200);
  const data=(await result.json()).data;assert.equal(data.record.id,'421');assert.equal(data.record.name,name);assert.deepEqual(data.children,[]);
  const dialog=p.getByRole('dialog',{name:'区域详情',exact:true});await settledDrawer(dialog);
  await dialog.getByText(name,{exact:true}).waitFor();
  const close=dialog.getByRole('button',{name:'关闭详情',exact:true});
  await touchTarget(close,'drawer close');await capture(p,'region-long-detail-touch');
  await close.tap();await dialog.waitFor({state:'hidden'});await assertFocus(p,'查看详情 '+name);
  await touchTarget(previous,'previous page');
  await pageResponse(p,1,10,()=>previous.tap(),first);
  assert.equal(await previous.isDisabled(),true);
  await touchTarget(size,'page size');
  await pageResponse(p,1,20,()=>size.selectOption('20'),[...first,...second]);
  assert.equal(await next.isDisabled(),true);
  await capture(p,'region-list-touch-page-size');
  console.log('Provider touch-emulation pagination, keyboard scroll and long record verified');
 }finally{await ctx.close();}
}
try{
 for(const user of ['admin','staff','provider-disabled','provider-no-role','role-no-provider']){
  const p=await browser.newPage();await login(p,user,403);await p.close();
 }
 const a=await browser.newPage({viewport:sizes[1]}),b=await browser.newPage({viewport:sizes[1]});
 await a.goto('http://127.0.0.1:18764');
 await loginButton(a).waitFor();await contrast(loginButton(a),'login-button');
 await desktopEvidence(a,'login');await reflowEvidence(a,'login-reflow');
 await login(a,'provider-a',200);await login(b,'provider-b',200);
 for(const [p,teams,members] of [[a,'2','3'],[b,'1','0']]){
  for(const [key,value] of [['region_count','1'],['team_count',teams],['membership_count',members]]){
   const metric=p.getByTestId('metric-'+key);
   await metric.waitFor();assert.equal(await metric.innerText(),value);
  }
  checks++;
 }
 await contrast(a.locator('.ant-menu-item-selected'),'selected-menu');
 await desktopEvidence(a,'overview');await reflowEvidence(a,'overview-reflow',{authenticated:true});
 const refreshed=a.waitForResponse(r=>r.url().endsWith('/api/v1/provider/overview'));
 await a.getByRole('button',{name:'刷新概览',exact:true}).click();
 assert.equal((await refreshed).status(),200);
 await a.getByTestId('metric-membership_count').waitFor();
 assert.equal(await a.getByTestId('metric-membership_count').innerText(),'3');checks++;
 await list(a,'regions','Provider Region A','Provider Region B',1);
 await list(b,'regions','Provider Region B','Provider Region A',1);
 await contrast(a.getByRole('button',{name:'查看详情 Provider Region A',exact:true}),'region-detail-link');
 const regionDrawer=await openDetail(a,'region-detail','401','Provider Region A',[]);
 await regionDrawer.getByText('暂无授权直接下级',{exact:true}).waitFor();
 assert.equal(await regionDrawer.getByText('Provider Region B',{exact:true}).count(),0);
 await desktopEvidence(a,'region-detail-empty');
 await regionDrawer.getByRole('button',{name:'关闭详情',exact:true}).click();
 await regionDrawer.waitFor({state:'hidden'});checks++;
 await assertFocus(a,'查看详情 Provider Region A');
 // The list is stale after an actual database reassignment. The backend must
 // reject its detail without revealing the new assignee or record contents.
 fixture('move-region-a');
 try{
  const missing=a.waitForResponse(r=>new URL(r.url()).pathname==='/api/v1/provider/region-detail');
  await a.getByRole('button',{name:'查看详情 Provider Region A',exact:true}).click();
  assert.equal((await missing).status(),404);
  const dialog=a.getByRole('dialog',{name:'区域详情',exact:true});
  await dialog.getByRole('alert').filter({hasText:'记录不存在或不在当前授权范围内'}).waitFor();
  assert.equal(await dialog.getByText('Provider Region A',{exact:true}).count(),0);
  assert.equal(await dialog.getByText('Provider Region B',{exact:true}).count(),0);
  await settledDrawer(dialog);
  await capture(a,'region-detail-unavailable');
  await dialog.getByRole('button',{name:'关闭详情',exact:true}).click();
  await dialog.waitFor({state:'hidden'});checks++;
  await assertFocus(a,'查看详情 Provider Region A');
 }finally{fixture('restore-region-a');}
 const recovered=await openDetail(a,'region-detail','401','Provider Region A',[]);
 await recovered.getByText('暂无授权直接下级',{exact:true}).waitFor();
 await recovered.getByRole('button',{name:'关闭详情',exact:true}).focus();
 await a.keyboard.press('Escape');
 await recovered.waitFor({state:'hidden'});checks++;
 await assertFocus(a,'查看详情 Provider Region A');
 await list(a,'teams','Provider Team A Child','Provider Team B',2);
 await list(b,'teams','Provider Team B','Provider Team A Child',1);
 const parentRow=a.getByRole('row').filter({has:a.getByRole('cell',{name:'Provider Team A',exact:true})}).filter({hasNot:a.getByRole('cell',{name:'Provider Team A Child',exact:true})});
 assert.equal(await parentRow.getByRole('cell',{name:'2',exact:true}).count(),1);
 assert.equal(await b.getByRole('row').filter({has:b.getByRole('cell',{name:'Provider Team B',exact:true})}).getByRole('cell',{name:'0',exact:true}).count(),1);checks++;
 assert.equal(await cell(a,'Provider Team A').count(),2);
 assert.equal(await cell(a,'Provider Team C').count(),0);
 const teamDrawer=await openDetail(a,'team-detail','401','Provider Team A',['402']);
 await teamDrawer.getByRole('cell',{name:'Provider Team A Child',exact:true}).waitFor();
 assert.equal(await teamDrawer.getByText('Provider Team B',{exact:true}).count(),0);
 await desktopEvidence(a,'team-detail-child');
 await reflowEvidence(a,'team-detail-child-reflow',{drawer:teamDrawer,authenticated:true});
 await teamDrawer.getByRole('button',{name:'关闭详情',exact:true}).click();
 await teamDrawer.waitFor({state:'hidden'});checks++;
 await assertFocus(a,'查看详情 Provider Team A');
 const otherDrawer=await openDetail(b,'team-detail','403','Provider Team B',[]);
 await otherDrawer.getByText('暂无授权直接下级',{exact:true}).waitFor();
 await otherDrawer.getByRole('button',{name:'关闭详情',exact:true}).click();
 await otherDrawer.waitFor({state:'hidden'});checks++;
 checks++;
 assert.equal(await a.getByTestId('nav-orders').count(),0);
 assert.equal(await a.getByTestId('nav-finance').count(),0);
 assert.equal(await a.evaluate(()=>localStorage.length+sessionStorage.length),0);checks++;
 await a.getByRole('button',{name:'刷新',exact:true}).click();
 await cell(a,'Provider Team A Child').waitFor();checks++;
 // Independent active session for a real detail revocation alongside existing list revocation.
 const bDetail=await browser.newPage({viewport:sizes[1]});
 await login(bDetail,'provider-b',200);
 await list(bDetail,'teams','Provider Team B','Provider Team A Child',1);
 fixture('disable-b');
 const detailDenied=bDetail.waitForResponse(r=>new URL(r.url()).pathname==='/api/v1/provider/team-detail');
 await bDetail.getByRole('button',{name:'查看详情 Provider Team B',exact:true}).click();
 assert.equal((await detailDenied).status(),403);
 await loginButton(bDetail).waitFor();
 assert.equal(await bDetail.getByRole('dialog').count(),0);
 assert.equal(await bDetail.getByText('Provider Team B',{exact:true}).count(),0);
 await bDetail.close();checks++;
 // Revocation in the database must deny the next real API read and clear the UI session.
 const denied=b.waitForResponse(r=>r.url().includes('/api/v1/provider/teams?'));
 await b.getByRole('button',{name:'刷新',exact:true}).click();
 assert.equal((await denied).status(),403);await loginButton(b).waitFor();checks++;
 const logout=a.waitForResponse(r=>r.url().endsWith('/api/v1/auth/logout'));
 await a.getByRole('button',{name:'退出登录',exact:true}).click();
 assert.equal((await logout).status(),200);await loginButton(a).waitFor();checks++;
 await login(a,'provider-a',200);await a.reload();await loginButton(a).waitFor();checks++;
 await a.close();await b.close();
 await touchListRegression();
 console.log('Provider Chromium login/scope/revocation/logout checks passed: '+checks);
}finally{await browser.close();}
