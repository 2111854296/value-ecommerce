import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import {mkdir} from 'node:fs/promises';
import {join} from 'node:path';
const base='https://b.aikissgo.com';
const evidence=process.env.EVIDENCE;
await mkdir(evidence,{recursive:true});
const browser=await chromium.launch({headless:true});
const failures=[];
function classify(message){
 const m=String(message);
 if(/mime type|strict mime/i.test(m))return 'MIME';
 if(/content security policy|violates.*directive/i.test(m))return 'CSP';
 if(/failed to load module|module script|dynamically imported module/i.test(m))return 'module-load';
 if(/unexpected token|syntaxerror/i.test(m))return 'syntax';
 if(/referenceerror|not defined/i.test(m))return 'reference';
 if(/typeerror|is not a function|cannot read properties/i.test(m))return 'type';
 if(/err_cert|ssl|certificate/i.test(m))return 'TLS';
 if(/net::|failed to load resource/i.test(m))return 'network';
 return 'other';
}
const allowedPath=u=>{try{const a=new URL(u);return a.origin===base?a.pathname.replace(/[^a-zA-Z0-9/._-]/g,'?').slice(0,140):'third-party';}catch{return 'unknown';}};
try{
 for(const [label,width,height] of [['desktop',1440,900],['narrow',640,900]]){
  const context=await browser.newContext({viewport:{width,height},deviceScaleFactor:1});
  const page=await context.newPage();
  const errors=[], resources=[];
  page.on('pageerror',e=>{const type=classify(e.name+' '+e.message);errors.push(type);console.log(label+' pageerror='+type);});
  page.on('console',m=>{if(m.type()==='error')console.log(label+' console error category='+classify(m.text()));});
  page.on('requestfailed',r=>console.log(label+' requestfailed '+allowedPath(r.url())+' '+classify(r.failure()?.errorText)));
  page.on('response',r=>{
   const path=allowedPath(r.url());
   if(path.startsWith('/admin/assets/')||path==='/admin/'){
    const mime=(r.headers()['content-type']||'missing').split(';')[0];
    const info={path,status:r.status(),mime};
    resources.push(info);console.log(label+' resource '+JSON.stringify(info));
   }
  });
  try{
   const response=await page.goto(base+'/admin/',{waitUntil:'domcontentloaded',timeout:30000});
   const status=response?.status()||0;
   await page.getByRole('button',{name:'登录',exact:true}).waitFor({state:'visible',timeout:20000}).catch(()=>{});
   const state=await page.evaluate(()=>{
    const r=document.getElementById('root');
    return {titleCorrect:document.title.includes('平台管理后台'),rootPresent:!!r,rootChildren:r?.childElementCount??0,rootTextLength:r?.innerText?.length??0,moduleScripts:[...document.querySelectorAll('script[type=module]')].length,
    scripts:[...document.scripts].map(s=>({module:s.type==='module',localAsset:s.src.startsWith(location.origin+'/admin/assets/'),hasSrc:!!s.src})),bodyWidth:document.body.scrollWidth,viewportWidth:innerWidth};
   });
   const visible=await page.getByRole('button',{name:'登录',exact:true}).isVisible();
   const account=await page.getByLabel('账号',{exact:true}).isVisible();
   const password=await page.getByLabel('密码',{exact:true}).isVisible();
   console.log(label+' rendering '+JSON.stringify({status,state,visible,account,password,pageerrors:errors}));
   await page.screenshot({path:join(evidence,label+'.png'),animations:'disabled',timeout:10000});
   assert.equal(status,200);
   assert.ok(state.titleCorrect&&state.rootPresent&&state.rootChildren>0&&visible&&account&&password,'login UI did not render');
   assert.deepEqual(errors,[]);
   const js=resources.filter(r=>r.path.endsWith('.js'));
   const css=resources.filter(r=>r.path.endsWith('.css'));
   assert.ok(js.length&&js.every(r=>r.status===200&&/javascript|ecmascript/.test(r.mime)),'JavaScript MIME or status mismatch');
   assert.ok(css.length&&css.every(r=>r.status===200&&r.mime==='text/css'),'CSS MIME or status mismatch');
  }catch(error){
   console.log(label+' browser validation failure: '+classify(error.message));
   failures.push(label);
  }finally{await context.close();}
 }
}finally{await browser.close();}
assert.deepEqual(failures,[],'public login rendering failed for these viewports');
console.log('Public login form rendered in Chromium at 1440x900 and 640x900; no credentials submitted');
