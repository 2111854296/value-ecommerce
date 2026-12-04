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
 await list(admin,'用户管理','用户列表','users','users-1','ci-admin');
 const next=admin.getByRole('button',{name:'下一页',exact:true});
 await next.click();
 await admin.getByRole('cell',{name:'ci-paging-8',exact:true}).waitFor();
 assert.equal(await admin.getByRole('cell',{name:'ci-admin',exact:true}).count(),0);
 assert.match(await admin.getByTestId('page-summary').innerText(),/第 2 页.*13 条/);
 await admin.getByRole('button',{name:'上一页',exact:true}).click();
 await admin.getByRole('cell',{name:'ci-admin',exact:true}).waitFor();
 checks++;
 await list(admin,'商家管理','商家列表','merchants','merchants-2','Shop A');
 assert.equal(await admin.getByRole('cell',{name:'Shop B',exact:true}).count(),1);
 await list(admin,'订单与支付','订单列表','orders','orders-1','CI-ORDER-A');
 assert.equal(await admin.getByRole('cell',{name:'CI-ORDER-B',exact:true}).count(),1);
 await detail(admin,'A','B');
 await list(admin,'商品与供应链','分类库存','products','products-2','SKU-A-DETAIL');
 assert.equal(await admin.getByRole('cell',{name:'SKU-B-DETAIL',exact:true}).count(),1);
 await list(admin,'贡献值管理','账户列表','contribution','contribution-1','ci-shop-a');
 assert.equal(await admin.getByRole('cell',{name:'ci-no-role',exact:true}).count(),1);
 await list(admin,'贡献值管理','流水记录','contribution','contribution-2','ci-shop-b');
 await list(admin,'代金券管理','代金券账户','vouchers','vouchers-1','ci-shop-a');
 await list(admin,'代金券管理','派发计划草稿','vouchers','vouchers-2','ci-read-batch');
 await list(admin,'代金券管理','生命周期草稿','vouchers','vouchers-3','ci-no-role');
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
 await detail(page,own,other);
 await list(page,'商品管理','分类库存','products','products-2','SKU-'+own+'-DETAIL','SKU-'+other+'-DETAIL');
 await list(page,'贡献值管理','账户记录','contribution','contribution-1','ci-shop-'+own.toLowerCase(),'ci-shop-'+other.toLowerCase());
 await list(page,'贡献值管理','流水明细','contribution','contribution-2','ci-shop-'+own.toLowerCase(),'ci-shop-'+other.toLowerCase());
 await list(page,'代金券管理','代金券账户','vouchers','vouchers-1','ci-shop-'+own.toLowerCase(),'ci-shop-'+other.toLowerCase());
 await list(page,'代金券管理','生命周期草稿','vouchers','vouchers-2',own==='A'?'11':'12',own==='A'?'12':'11');
 assert.equal(await page.getByRole('cell',{name:'草稿（未执行）',exact:true}).count(),1);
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
 await staff.getByTestId('nav-products').click();
 assert.equal(await staff.getByTestId('nav-products-2').count(),0);
 assert.equal(await staff.getByTestId('nav-contribution-1').count(),0);
 assert.equal(await staff.getByTestId('nav-contribution-2').count(),0);
 assert.equal(await staff.getByTestId('nav-vouchers-1').count(),0);
 assert.equal(await staff.getByTestId('nav-vouchers-2').count(),0);
 await list(staff,'店铺管理','门店管理','shop','shop-2','Store A','Store B');
 checks++;
 await staff.close();
 console.log('Real Chromium login/list/logout/tenant checks passed: '+checks);
}finally{await browser.close();}
