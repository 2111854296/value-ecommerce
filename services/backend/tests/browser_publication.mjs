import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {execFileSync} from 'node:child_process';
import {join} from 'node:path';
if(process.env.VALUE_CI_CATALOG_EXECUTE!=='1'||process.env.RUNNER_ENVIRONMENT!=='github-hosted'||process.env.VALUE_DB_NAME!=='value_ecommerce_ci')throw Error('isolated CI only');
function sql(q){return execFileSync('docker',['exec','-i',process.env.DB_CONTAINER,'mysql','-uroot','-N','-B','value_ecommerce_ci','-e',q],{encoding:'utf8'}).trim();}
const draft=sql("SELECT CAST(d.id AS CHAR) FROM catalog_product_drafts d JOIN catalog_product_draft_revisions r ON r.merchant_id=d.merchant_id AND r.draft_id=d.id AND r.revision=d.revision WHERE d.merchant_id=101 AND JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.name'))='Browser draft product'");
assert.match(draft,/^[1-9][0-9]*$/);
const browser=await chromium.launch({headless:true});
try{
 const page=await browser.newPage({viewport:{width:1280,height:800}});
 await page.goto('http://127.0.0.1:18762/#/products/draft/'+draft+'?merchant=ci-shop-a');
 await page.getByLabel('账号',{exact:true}).fill('admin');
 await page.getByLabel('密码',{exact:true}).fill(process.env.VALUE_CI_PASSWORD);
 await page.getByRole('button',{name:'登录',exact:true}).click();
 const panel=page.getByTestId('catalog-publication');
 await panel.waitFor();
 const response=page.waitForResponse(r=>r.url().includes('/publication/preflight?'));
 await panel.getByRole('button',{name:'检查发布范围'}).click();
 const res=await response;assert.equal(res.status(),200);
 const scope=(await res.json()).data;
 assert.equal(scope.mode,'create');assert.equal(scope.test_execution_available,true);assert.equal(scope.execution_allowed,false);
 await panel.getByText('新商品创建范围已预检',{exact:true}).waitFor();
 const key='catalog-browser-create-key-001',receipt='catalog-browser-create-ref-001';
 const digest=createHash('sha256').update(JSON.stringify(['catalog-create-v1','101','101',draft,scope.revision,scope.fingerprint,key,receipt])).digest('hex');
 sql("INSERT INTO catalog_product_creation_receipts(receipt_ref,actor_user_id,request_hash,expires_at) VALUES ('"+receipt+"',101,'"+digest+"',UTC_TIMESTAMP()+INTERVAL 1 HOUR)");
 if(process.env.VALUE_UI_EVIDENCE_DIR){
  for(const [width,height] of [[1280,800],[1440,900],[1920,1080]]){
   await page.setViewportSize({width,height});
   assert.ok(await panel.evaluate(e=>{const r=e.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}));
   await panel.screenshot({path:join(process.env.VALUE_UI_EVIDENCE_DIR,'admin-publication-preflight-'+width+'.png'),animations:'disabled'});
  }
 }
 await panel.getByLabel('测试请求编号',{exact:true}).fill(key);
 await panel.getByLabel('测试审批回执',{exact:true}).fill(receipt);
 page.once('dialog',d=>d.dismiss());
 await panel.getByRole('button',{name:'执行隔离商品写入'}).click();
 assert.equal(sql("SELECT COUNT(*) FROM catalog_product_creation_links WHERE merchant_id=101 AND draft_id="+draft),'0');
 const done=page.waitForResponse(r=>r.url().endsWith('/publication/execute')&&r.request().method()==='POST');
 page.once('dialog',d=>d.accept());
 await panel.getByRole('button',{name:'执行隔离商品写入'}).click();
 const execution=await done;assert.equal(execution.status(),200);
 const result=(await execution.json()).data;assert.match(result.product_id,/^[1-9][0-9]*$/);
 await panel.getByText('隔离商品写入成功 · 商品 '+result.product_id,{exact:true}).waitFor();
 assert.equal(sql("SELECT status FROM products WHERE id="+result.product_id),'0');
 assert.equal(await page.getByRole('button',{name:'保存草稿',exact:true}).isDisabled(),true);
 await panel.getByRole('button',{name:'检查发布范围'}).click();
 await panel.getByText('此草稿已创建商品 '+result.product_id,{exact:true}).waitFor();
 assert.equal(await panel.getByRole('button',{name:'执行隔离商品写入'}).count(),0);
 assert.equal(await page.evaluate(()=>localStorage.length+sessionStorage.length),0);
 console.log('Catalog publication browser: real preflight, confirmation cancel, receipt-bound create, unpublished status, consumed draft guard passed');
}finally{await browser.close();}
