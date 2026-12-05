import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
const browser=await chromium.launch({headless:true});
const password=process.env.VALUE_CI_PASSWORD;
let checks=0;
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
 const a=await browser.newPage(),b=await browser.newPage();
 await login(a,'provider-a',200);await login(b,'provider-b',200);
 for(const [p,teams,members] of [[a,'2','3'],[b,'1','0']]){
  for(const [key,value] of [['region_count','1'],['team_count',teams],['membership_count',members]]){
   const metric=p.getByTestId('metric-'+key);
   await metric.waitFor();assert.equal(await metric.innerText(),value);
  }
  checks++;
 }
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
 await regionDrawer.getByRole('button',{name:'关闭详情',exact:true}).click();
 await regionDrawer.waitFor({state:'hidden'});checks++;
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
 // Revocation in the database must deny the next real API read and clear the UI session.
 execFileSync('php',['services/backend/tests/seed_provider_auth.php','disable-b']);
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
