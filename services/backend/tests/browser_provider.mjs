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
 console.log('Provider detail HTTP and named dialog verified: '+resource+' '+id);
 return dialog;
}
try{
 for(const user of ['admin','staff','provider-disabled','provider-no-role','role-no-provider']){
  const p=await browser.newPage();await login(p,user,403);await p.close();
 }
 const a=await browser.newPage({viewport:sizes[1]}),b=await browser.newPage({viewport:sizes[1]});
 await a.goto('http://127.0.0.1:18764');
 await loginButton(a).waitFor();await desktopEvidence(a,'login');
 await login(a,'provider-a',200);await login(b,'provider-b',200);
 for(const [p,teams,members] of [[a,'2','3'],[b,'1','0']]){
  for(const [key,value] of [['region_count','1'],['team_count',teams],['membership_count',members]]){
   const metric=p.getByTestId('metric-'+key);
   await metric.waitFor();assert.equal(await metric.innerText(),value);
  }
  checks++;
 }
 await desktopEvidence(a,'overview');
 const refreshed=a.waitForResponse(r=>r.url().endsWith('/api/v1/provider/overview'));
 await a.getByRole('button',{name:'刷新概览',exact:true}).click();
 assert.equal((await refreshed).status(),200);
 await a.getByTestId('metric-membership_count').waitFor();
 assert.equal(await a.getByTestId('metric-membership_count').innerText(),'3');checks++;
 await list(a,'regions','Provider Region A','Provider Region B',1);
 await list(b,'regions','Provider Region B','Provider Region A',1);
 const regionDrawer=await openDetail(a,'region-detail','401','Provider Region A',[]);
 await regionDrawer.getByText('暂无授权直接下级',{exact:true}).waitFor();
 assert.equal(await regionDrawer.getByText('Provider Region B',{exact:true}).count(),0);
 await desktopEvidence(a,'region-detail-empty');
 await regionDrawer.getByRole('button',{name:'关闭详情',exact:true}).click();
 await regionDrawer.waitFor({state:'hidden'});checks++;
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
  await capture(a,'region-detail-unavailable');
  await dialog.getByRole('button',{name:'关闭详情',exact:true}).click();
  await dialog.waitFor({state:'hidden'});checks++;
 }finally{fixture('restore-region-a');}
 const recovered=await openDetail(a,'region-detail','401','Provider Region A',[]);
 await recovered.getByText('暂无授权直接下级',{exact:true}).waitFor();
 await recovered.getByRole('button',{name:'关闭详情',exact:true}).focus();
 await a.keyboard.press('Escape');
 await recovered.waitFor({state:'hidden'});checks++;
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
 await teamDrawer.getByRole('button',{name:'关闭详情',exact:true}).click();
 await teamDrawer.waitFor({state:'hidden'});checks++;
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
 console.log('Provider Chromium login/scope/revocation/logout checks passed: '+checks);
}finally{await browser.close();}
