import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {join} from 'node:path';
const browser=await chromium.launch({headless:true});
try{
 const page=await browser.newPage({viewport:{width:1440,height:900}});
 const errors=[];page.on('pageerror',e=>errors.push(e.name));
 await page.goto('http://127.0.0.1:18762/#/users/ci-user-business-a?page=1&size=10');
 await page.getByLabel('账号',{exact:true}).fill('admin');
 await page.getByLabel('密码',{exact:true}).fill(process.env.VALUE_CI_PASSWORD);
 await page.getByRole('button',{name:'登录',exact:true}).click();
 const panel=page.getByTestId('user-business'),table=panel.getByTestId('user-business-table');
 await panel.getByText('9007199254740993',{exact:true}).waitFor();
 const voucher=panel.locator('.user-business-accounts .ant-card').filter({has:panel.getByText('代金券账户',{exact:true})});
 assert.equal(await voucher.locator('.user-business-amount').innerText(),'0');
 await table.getByRole('cell',{name:'CI-BUSINESS-A2',exact:true}).waitFor();
 await table.getByRole('cell',{name:'31.50',exact:true}).waitFor();
 await table.getByRole('cell',{name:'12.34',exact:true}).waitFor();
 await panel.getByTestId('user-business-page').filter({hasText:'共 2 条'}).waitFor();
 for(const [name,value] of [['贡献值流水','9007199254740993'],['代金券计划记录','dispatch'],['推荐绑定申请','ci-user-business-b'],['直接团队关系','CI Business Team']]){
  await panel.getByRole('button',{name,exact:true}).click();
  await table.getByRole('cell',{name:value,exact:true}).first().waitFor();
  await panel.getByTestId('user-business-page').filter({hasText:'共 1 条'}).waitFor();
 }
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  mkdirSync(process.env.VALUE_UI_EVIDENCE_DIR,{recursive:true});
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await page.setViewportSize({width,height});await panel.scrollIntoViewIfNeeded();
   assert.ok(await panel.evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}));
   await page.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-user-business-'+width+'.png'),animations:'disabled',fullPage:true});
  }
 }
 await page.getByRole('button',{name:'返回用户列表',exact:true}).click();
 await page.getByLabel('用户关键词',{exact:true}).fill('ci-user-business-b');
 await page.getByRole('button',{name:'查询用户',exact:true}).click();
 await page.getByRole('button',{name:'查看用户详情 ci-user-business-b',exact:true}).click();
 await panel.getByText('未建立账户',{exact:true}).first().waitFor();
 assert.equal(await panel.getByText('未建立账户',{exact:true}).count(),2);
 await table.getByText('暂无记录',{exact:true}).waitFor();
 assert.equal(await panel.getByText('9007199254740993',{exact:true}).count(),0);
 assert.deepEqual(errors,[]);
 console.log('Admin user business browser: exact large integer, zero vs missing, order amounts, all five sections, subject isolation, desktop evidence passed');
}finally{await browser.close();}
