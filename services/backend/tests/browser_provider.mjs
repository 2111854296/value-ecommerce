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
try{
 for(const user of ['admin','staff','provider-disabled','provider-no-role','role-no-provider']){
  const p=await browser.newPage();await login(p,user,403);await p.close();
 }
 const a=await browser.newPage(),b=await browser.newPage();
 await login(a,'provider-a',200);await login(b,'provider-b',200);
 await list(a,'regions','Provider Region A','Provider Region B',1);
 await list(b,'regions','Provider Region B','Provider Region A',1);
 await list(a,'teams','Provider Team A Child','Provider Team B',2);
 await list(b,'teams','Provider Team B','Provider Team A Child',1);
 assert.equal(await cell(a,'Provider Team A').count(),2);
 assert.equal(await cell(a,'Provider Team C').count(),0);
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
