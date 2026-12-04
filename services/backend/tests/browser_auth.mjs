import {chromium} from 'playwright';
import assert from 'node:assert/strict';
const browser=await chromium.launch({headless:true});
const password=process.env.VALUE_CI_PASSWORD;
let checks=0;
async function login(page,port,user,merchant){
 await page.goto('http://127.0.0.1:'+port);
 await page.getByLabel('账号',{exact:true}).fill(user);
 await page.getByLabel('密码',{exact:true}).fill(password);
 if(merchant)await page.getByLabel('商家编号',{exact:true}).fill(merchant);
 await page.getByRole('button',{name:'登录',exact:true}).click();
 await page.getByRole('button',{name:'退出登录',exact:true}).waitFor();
 checks++;
}
async function list(page,parent,child,expected,excluded){
 await page.getByRole('menuitem',{name:parent,exact:true}).click();
 await page.getByRole('menuitem',{name:child,exact:true}).click();
 await page.getByRole('cell',{name:expected,exact:true}).waitFor();
 if(excluded)assert.equal(await page.getByRole('cell',{name:excluded,exact:true}).count(),0);
 checks++;
}
try{
 const admin=await browser.newPage();
 await login(admin,18762,'admin');
 await list(admin,'用户管理','用户列表','ci-admin');
 await list(admin,'商家管理','商家列表','Shop A');
 assert.equal(await admin.getByRole('cell',{name:'Shop B',exact:true}).count(),1);
 await admin.getByRole('button',{name:'退出登录',exact:true}).click();
 await admin.getByRole('button',{name:'登录',exact:true}).waitFor();
 checks++;
 await admin.close();
 for(const [user,merchant,own,other] of [['merchant-a','ci-shop-a','A','B'],['merchant-b','ci-shop-b','B','A']]){
 const page=await browser.newPage();
 await login(page,18763,user,merchant);
 await list(page,'店铺管理','门店管理','Store '+own,'Store '+other);
 await list(page,'商品管理','商品列表','Product '+own,'Product '+other);
 assert.equal(await page.evaluate(()=>localStorage.length+sessionStorage.length),0);
 await page.reload();
 await page.getByRole('button',{name:'登录',exact:true}).waitFor();
 checks++;
 await page.close();
 }
 console.log('Real Chromium login/list/logout/tenant checks passed: '+checks);
}finally{await browser.close();}
