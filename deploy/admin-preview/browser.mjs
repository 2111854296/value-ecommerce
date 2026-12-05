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
const browser=await chromium.launch({headless:true});
try{
 const page=await browser.newPage({viewport:{width:1440,height:900}});
 if(gateCookie)await page.context().addCookies([{name:'ve_preview',value:gateCookie,url:base,httpOnly:true,sameSite:'Strict'}]);
 const errors=[];
 page.on('pageerror',e=>errors.push(e.name));
 await page.goto(base+'/admin/');
 const submit=page.getByRole('button',{name:'登录',exact:true});
 await submit.waitFor();
 await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+'admin-login.png'),animations:'disabled'});
 await page.getByLabel('账号',{exact:true}).fill('admin');
 await page.getByLabel('密码',{exact:true}).fill(process.env.VALUE_CI_PASSWORD);
 const login=page.waitForResponse(r=>r.url()===base+'/api/v1/auth/login'&&r.request().method()==='POST');
 await submit.click();const result=await login;assert.equal(result.status(),200);
 const token=(await result.json()).data.access_token;
 assert.match(token,/^[a-f0-9]{64}$/);
 await page.getByRole('button',{name:'退出登录',exact:true}).waitFor();
 await page.getByText('演示数据 · 非真实业务',{exact:true}).waitFor();
 checks++;await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+'admin-dashboard.png'),animations:'disabled'});
 const parent=page.getByTestId('nav-users');
 const child=page.getByTestId('nav-users-1');
 if(!await child.isVisible())await parent.click();
 const listing=page.waitForResponse(r=>r.url().startsWith(base+'/api/v1/admin/users?'));
 await child.click();assert.equal((await listing).status(),200);
 await page.getByRole('cell',{name:'ci-admin',exact:true}).waitFor();
 await page.screenshot({path:join(evidence,(gateCookie?'gate-':'')+'admin-users.png'),animations:'disabled'});
 checks++;
 const me=await http('/api/v1/auth/me',200,{headers:{Authorization:'Bearer '+token}});
 assert.equal((await me.json()).data.portal,'admin');
 const logout=page.waitForResponse(r=>r.url()===base+'/api/v1/auth/logout');
 await page.getByRole('button',{name:'退出登录',exact:true}).click();
 assert.equal((await logout).status(),200);await submit.waitFor();checks++;
 await http('/api/v1/admin/users',401,{headers:{Authorization:'Bearer '+token}});
 assert.deepEqual(errors,[]);
 console.log('Admin preview Nginx/FPM real browser and HTTP checks passed: '+checks);
}finally{await browser.close();}
