import {chromium} from 'playwright';
import assert from 'node:assert/strict';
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
 await parentLabel.click();
 await childLabel.click();
 await page.getByRole('cell',{name:expected,exact:true}).waitFor();
 if(excluded)assert.equal(await page.getByRole('cell',{name:excluded,exact:true}).count(),0);
 checks++;
}
try{
 const admin=await browser.newPage();
 await login(admin,18762,'admin');
 await list(admin,'用户管理','用户列表','users','users-1','ci-admin');
 await list(admin,'商家管理','商家列表','merchants','merchants-2','Shop A');
 assert.equal(await admin.getByRole('cell',{name:'Shop B',exact:true}).count(),1);
 await list(admin,'订单与支付','订单列表','orders','orders-1','CI-ORDER-A');
 assert.equal(await admin.getByRole('cell',{name:'CI-ORDER-B',exact:true}).count(),1);
 await admin.getByRole('button',{name:'退出登录',exact:true}).click();
 await admin.getByRole('button',{name:'登录',exact:true}).waitFor();
 checks++;
 await admin.close();
 for(const [user,merchant,own,other] of [['merchant-a','ci-shop-a','A','B'],['merchant-b','ci-shop-b','B','A']]){
 const page=await browser.newPage();
 await login(page,18763,user,merchant);
 await list(page,'店铺管理','门店管理','shop','shop-2','Store '+own,'Store '+other);
 await list(page,'商品管理','商品列表','products','products-1','Product '+own,'Product '+other);
 await list(page,'订单管理','订单列表','orders','orders-1','CI-ORDER-'+own,'CI-ORDER-'+other);
 assert.equal(await page.evaluate(()=>localStorage.length+sessionStorage.length),0);
 await page.reload();
 await page.getByRole('button',{name:'登录',exact:true}).waitFor();
 checks++;
 await page.close();
 }
 const staff=await browser.newPage();
 await login(staff,18763,'staff','ci-shop-a');
 await staff.getByTestId('nav-orders').click();
 assert.equal(await staff.getByTestId('nav-orders-1').count(),0);
 await list(staff,'店铺管理','门店管理','shop','shop-2','Store A','Store B');
 checks++;
 await staff.close();
 console.log('Real Chromium login/list/logout/tenant checks passed: '+checks);
}finally{await browser.close();}
