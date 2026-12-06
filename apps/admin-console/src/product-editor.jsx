import React,{useEffect,useRef,useState} from 'react';
import {Alert,Button,Card,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {blankDetail,hydrateExtensions,serializeExtensions} from './product-extensions.mjs';
import {ProductAttributes,ProductOptions,SkuExtension} from './product-extension-fields.jsx';
import {hydrateMedia,serializeMedia} from './product-media.mjs';
import {ProductMedia} from './product-media-fields.jsx';
import {ProductPublication} from './product-publication.jsx';

const root='admin/products/v2/drafts';
const blankSku=(options=[])=>({sku_code:'',spec_label:'',price:'',list_price:'',imageKey:'',detail:{...blankDetail(),selected:options.map(()=>'')}});
const blank=()=>({merchant_public_id:'',category_id:'',platform_category_id:'',brand_id:'',name:'',subtitle:'',summary:'',unit_name:'',attributes:null,mediaForm:null,specEnabled:false,options:[],skus:[blankSku()]});
const errorText=e=>e.status===503?'商品草稿服务暂不可用（数据库或接口未就绪）':e.status===404?'记录不存在或不可访问':e.status===403?'没有商品草稿权限':e.status===409?({VERSION_CONFLICT:'草稿版本已变化，请保留输入并重新打开最新草稿',DRAFT_EXISTS:'已有草稿，请从草稿列表重新打开',SKU_CODE_CONFLICT:'SKU编码已存在',SPU_CODE_CONFLICT:'SPU编码已存在',ATTRIBUTES_REQUIRED:'已有扩展属性，请重新打开最新草稿',SPECIFICATIONS_REQUIRED:'已有规格配置，请重新打开最新草稿',MEDIA_REQUIRED:'已有图片关联，请重新打开最新草稿',MEDIA_NOT_AVAILABLE:'图片资源不存在或不属于当前商家，请重新选择',PREFILL_INCOMPLETE:'正式商品资料超出编辑上限或规格、图片关联不完整，已阻止保存，请先核对原商品资料',IDEMPOTENCY_CONFLICT:'请求编号冲突，请核对草稿列表'}[e.message]||'保存冲突，请核对最新草稿'):e.status===422?'请核对必填字段、分类、规格和金额格式':'请求失败，请重试';
const money=/^(0|[1-9][0-9]{0,11})\.[0-9]{2}$/;
function query(values){return '?'+new URLSearchParams(values).toString();}
function Option({label,value,onChange,items,disabled,required}){
 return <label className="editor-field">{label}<select aria-label={label} value={value||''} onChange={e=>onChange(e.target.value)} disabled={disabled} required={required}><option value="">请选择</option>{value&&!items.some(i=>i.value===value)&&<option value={value} disabled>当前值 {value}（未在可选范围）</option>}{items.map(i=><option key={i.value} value={i.value}>{i.label}</option>)}</select></label>;
}
async function options(kind,merchant,token,signal){
 const items=[];
 for(let page=1;page<=100;page++){
  const d=await api(root+'/options'+query({kind,page:String(page),page_size:'100',...(merchant?{merchant_public_id:merchant}:{})}),{token,signal});
  if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw Error('INVALID_OPTIONS');
  items.push(...d.items);
  if(items.length>=d.total)return items;
  if(!d.items.length)throw Error('INCOMPLETE_OPTIONS');
 }
 throw Error('TOO_MANY_OPTIONS');
}
export function ProductDraftList({token,onExpired,onBack,onOpen}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[page,setPage]=useState(1),[retry,setRetry]=useState(0);
 useEffect(()=>{const ctrl=new AbortController();setError('');setData(null);api(root+query({page:String(page),page_size:'20'}),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d);}).catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401)onExpired();else setError(errorText(e));});return()=>ctrl.abort();},[token,page,retry,onExpired]);
 return <section className="product-detail-page" data-testid="catalog-draft-list"><div className="head"><div><h1>商品草稿列表</h1><p>仅草稿，不代表正式商品已新增或上架。</p></div><Button onClick={onBack}>返回商品列表</Button></div>{error?<Alert type="error" message={error} action={<Button aria-label="重试" autoInsertSpace={false} onClick={()=>setRetry(n=>n+1)}>重试</Button>}/>:!data?<Card><Spin/> 正在读取草稿</Card>:<Card><Table rowKey="draft_id" pagination={false} scroll={{x:'max-content'}} dataSource={data.items} columns={[{title:'草稿编号',dataIndex:'draft_id'},{title:'商品名称',dataIndex:'name'},{title:'所属商家',dataIndex:'merchant_name'},{title:'版本',dataIndex:'revision'},{title:'更新时间',dataIndex:'updated_at'},{title:'操作',render:(_,r)=><Button type="link" aria-label={'继续编辑草稿 '+r.draft_id} onClick={()=>onOpen(r.draft_id,r.merchant_public_id)}>继续编辑</Button>}]}/><Space wrap><span>共 {data.total} 条 · 第 {page} 页</span><Button disabled={page===1} onClick={()=>setPage(n=>n-1)}>上一页</Button><Button disabled={page>=Math.ceil(data.total/20)} onClick={()=>setPage(n=>n+1)}>下一页</Button></Space></Card>}</section>;
}
export function ProductEditor({route,token,onExpired,onBack,onSaved,onDirty,savedNotice}){
 const [form,setForm]=useState(null),[revision,setRevision]=useState(null),[draft,setDraft]=useState(null),[error,setError]=useState(''),[success,setSuccess]=useState(''),[retry,setRetry]=useState(0);
 const [all,setAll]=useState({merchant:[],platform_category:[]}),[tenant,setTenant]=useState({category:[],brand:[]}),[tenantFor,setTenantFor]=useState(null),[tenantRetry,setTenantRetry]=useState(0);
 const [busy,setBusy]=useState(false),[blocked,setBlocked]=useState(false),[uncertain,setUncertain]=useState(false);
 const [changed,setChanged]=useState(false),[consumed,setConsumed]=useState(false),[publicationBusy,setPublicationBusy]=useState(false);
 const pending=useRef(null),heading=useRef(null),mounted=useRef(true),saving=useRef(false);
 useEffect(()=>{mounted.current=true;heading.current?.focus();return()=>{mounted.current=false;};},[]);
 useEffect(()=>{
  const ctrl=new AbortController();setError('');setForm(null);setBlocked(false);setChanged(false);setConsumed(false);
  (async()=>{
   const [merchants,cats]=await Promise.all([options('merchant',null,token,ctrl.signal),options('platform_category',null,token,ctrl.signal)]);
   let data=null;
   if(route.mode!=='new')data=await api(root+(route.mode==='edit'?'/prepare':'/detail')+query({merchant_public_id:route.merchant,[route.mode==='edit'?'product_id':'draft_id']:route.id}),{token,signal:ctrl.signal});
   if(ctrl.signal.aborted)return;
   setAll({merchant:merchants,platform_category:cats});
   if(data){
    if(!data.payload||!Array.isArray(data.payload.skus))throw Error('INVALID_DRAFT');
    setRevision(data.revision);setDraft(data.draft_id);
    setBlocked(data.truncated===true);
    const extensions=hydrateExtensions(data.payload,data.payload.skus.length?data.payload.skus:[blankSku()]);
    setForm({...blank(),...data.payload,...extensions,...hydrateMedia(data.payload,extensions.skus)});
   }else setForm(blank());
  })().catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401)onExpired();else setError(errorText(e));});
  return()=>ctrl.abort();
 },[route.mode,route.id,route.merchant,token,onExpired,retry]);
 const merchant=form?.merchant_public_id,tenantReady=!!merchant&&tenantFor===merchant;
 useEffect(()=>{
  const ctrl=new AbortController();setTenant({category:[],brand:[]});setTenantFor(null);
  if(merchant)Promise.all([options('merchant_category',merchant,token,ctrl.signal),options('brand',merchant,token,ctrl.signal)]).then(([category,brand])=>{if(!ctrl.signal.aborted){setTenant({category,brand});setTenantFor(merchant);}}).catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401)onExpired();else setError(errorText(e));});
  return()=>ctrl.abort();
 },[merchant,token,onExpired,tenantRetry]);
 function change(next){if(saving.current||uncertain||consumed||publicationBusy)return;setForm(next);setChanged(true);setSuccess('');setError('');onDirty(true);}
 function field(key,value){change({...form,[key]:value});}
 function skuAt(i,key,value){change({...form,skus:form.skus.map((s,n)=>n===i?{...s,[key]:value}:s)});}
 async function save(e){
  e.preventDefault();if(saving.current||blocked||consumed||publicationBusy||!form||!tenantReady)return;
  const selected=(items,v)=>items.some(x=>x.value===v);
  if(!selected(all.merchant,form.merchant_public_id)||!selected(tenant.category,form.category_id)||!selected(all.platform_category,form.platform_category_id)||(form.brand_id&&!selected(tenant.brand,form.brand_id))){setError('请选择当前有效的商家、分类和品牌');return;}
  if(form.skus.some(s=>!money.test(s.price)||(s.list_price&&!money.test(s.list_price)))){setError('SKU金额必须为两位小数，不得四舍五入或使用科学计数法');return;}
  let extensions;try{extensions={...serializeExtensions(form),...serializeMedia(form)};}catch(err){setError(err.message);return;}
  const body={...extensions,merchant_public_id:form.merchant_public_id,category_id:form.category_id,platform_category_id:form.platform_category_id,brand_id:form.brand_id||null,name:form.name,subtitle:form.subtitle||null,summary:form.summary||null,unit_name:form.unit_name||null,skus:form.skus.map(s=>({...(s.id?{id:s.id}:{}),sku_code:s.sku_code,spec_label:s.spec_label||null,price:s.price,list_price:s.list_price||null})),...(form.product_id?{product_id:form.product_id}:{}),...(draft?{draft_id:draft,expected_version:revision}:{})};
  const fingerprint=JSON.stringify(body);
  try{if(pending.current?.fingerprint!==fingerprint){const bytes=globalThis.crypto.getRandomValues(new Uint8Array(16));pending.current={fingerprint,key:Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('')};}}catch(err){setError('浏览器安全随机数不可用，无法安全保存草稿');return;}
  saving.current=true;setBusy(true);onDirty(true);setError('');setSuccess('');
  try{
   const r=await api(root+'/save',{token,body:{...body,idempotency_key:pending.current.key}});
   if(!mounted.current)return;
   if(typeof r.draft_id!=='string'||typeof r.revision!=='string')throw Error('INVALID_SAVE_RESPONSE');
   pending.current=null;setChanged(false);setUncertain(false);setDraft(r.draft_id);setRevision(r.revision);setSuccess('草稿保存成功 · 版本 '+r.revision+'，未发布商品');onDirty(false);
   onSaved(r.draft_id,form.merchant_public_id,r.revision);
  }catch(err){
   if(!mounted.current)return;
   if(err.status===401){onExpired();return;}
   if(!err.status||err.status>=500){setUncertain(true);setError('保存结果尚未确认，请使用原请求重试，不要重复新建。');}
   else {setUncertain(false);setError(errorText(err));}
  }finally{saving.current=false;if(mounted.current)setBusy(false);}
 }
 const title=route.mode==='new'?'新增商品':route.mode==='edit'?'编辑商品':'编辑商品草稿';
 const disabled=busy||blocked||uncertain||consumed||publicationBusy;
 return <section className="product-detail-page catalog-editor" data-testid="catalog-editor" aria-labelledby="catalog-editor-title">
  <div className="head"><div><h1 id="catalog-editor-title" ref={heading} tabIndex={-1}>{title}</h1><p>商品管理 / {title}</p></div><Space wrap><Tag>仅保存草稿</Tag><Button disabled={busy} onClick={onBack}>返回商品列表</Button></Space></div>
  <Alert type="info" showIcon message="草稿不会修改现有商品、库存、订单或上架状态。图片关联仅保存草稿，正式发布待后续验收。"/>
  {error&&<Alert type="error" showIcon message={error} action={!form?<Button aria-label="重试" autoInsertSpace={false} onClick={()=>setRetry(n=>n+1)}>重试</Button>:merchant&&!tenantReady?<Button onClick={()=>setTenantRetry(n=>n+1)}>重试选项</Button>:null}/>}
  {(success||savedNotice)&&<Alert type="success" message={success||savedNotice} showIcon/>}
  {!form?!error&&<Card><Spin/> 正在读取商品资料</Card>:<form onSubmit={save}>
   {blocked&&<Alert type="warning" message="SKU记录超过100条，禁止截断保存。"/>}
   {route.mode==='edit'&&!draft&&<Alert type="warning" message="已读取正式商品当前支持的基础资料、扩展属性、规格及图片关联。历史图片需通过授权接口读取，缺失资源会提示错误；保存仅生成草稿，不会发布。"/>}
   <Card title="基础资料" extra={<span>{draft?'草稿 '+draft+' · 版本 '+revision:'尚未保存'}</span>}>
    <fieldset disabled={disabled} className="editor-grid">
     <Option label="所属商家" value={merchant} onChange={v=>{if(v===merchant)return;if(form.mediaForm&&!window.confirm('切换商家将清除当前草稿图片关联，已上传文件仍保留在原商家。确认？'))return;change({...form,merchant_public_id:v,category_id:'',brand_id:'',mediaForm:null,skus:form.skus.map(s=>({...s,imageKey:''}))});}} items={all.merchant} disabled={route.mode!=='new'||!!draft} required/>
     <Option label="商家分类" value={form.category_id} onChange={v=>field('category_id',v)} items={tenantReady?tenant.category:[]} disabled={!tenantReady} required/>
     <Option label="平台三级分类" value={form.platform_category_id} onChange={v=>field('platform_category_id',v)} items={all.platform_category} required/>
     <Option label="品牌" value={form.brand_id} onChange={v=>field('brand_id',v)} items={tenantReady?tenant.brand:[]} disabled={!tenantReady}/>
     {[['商品名称','name',200,true],['副标题','subtitle',200,false],['商品单位','unit_name',32,false]].map(([label,key,max,required])=><label className="editor-field" key={key}>{label}<input value={form[key]||''} onChange={e=>field(key,e.target.value)} maxLength={max} required={required}/></label>)}
     <label className="editor-field editor-wide">商品摘要<textarea value={form.summary||''} onChange={e=>field('summary',e.target.value)} rows={3} maxLength={500}/></label>
    </fieldset>
   </Card>
   <ProductAttributes form={form} change={change} disabled={disabled}/>
   <ProductOptions form={form} change={change} disabled={disabled}/>
   <Card title="多规格 SKU" extra={<Button disabled={disabled||form.skus.length>=100} onClick={()=>change({...form,skus:[...form.skus,blankSku(form.options)]})}>增加 SKU</Button>}>
    <p>金额必须输入精确两位小数，例如 12.50；目录价格不代表成交价。</p>
    <fieldset disabled={disabled} className="editor-skus">
     {form.skus.map((sku,i)=><div className="editor-sku" key={i}><div className="editor-sku-head"><strong>SKU {i+1}{sku.id?' · 已有编号 '+sku.id:''}</strong><Button disabled={disabled||form.skus.length===1||!!sku.id} onClick={()=>change({...form,skus:form.skus.filter((_,n)=>n!==i)})}>移除 SKU {i+1}</Button></div><div className="editor-grid">
      {[['SKU编码','sku_code',64,true],['规格名称','spec_label',255,false],['目录价格','price',15,true],['标价','list_price',15,false]].map(([label,key,max,required])=><label className="editor-field" key={key}>{label} {i+1}<input value={sku[key]||''} onChange={e=>skuAt(i,key,e.target.value)} maxLength={max} required={required} inputMode={key==='price'||key==='list_price'?'decimal':'text'}/></label>)}
      {form.specEnabled&&<SkuExtension sku={sku} index={i} options={form.options} onChange={detail=>skuAt(i,'detail',detail)}/>}
     </div></div>)}
    </fieldset>
   </Card>
   <ProductMedia key={merchant||'none'} form={form} change={change} token={token} onExpired={onExpired} disabled={disabled||!tenantReady} canEnable={!form.product_id}/>
   <Card><Space wrap><Button type="primary" htmlType="submit" loading={busy} disabled={blocked||consumed||publicationBusy||!tenantReady}>{uncertain?'重试原保存请求':'保存草稿'}</Button><Button aria-label="取消" autoInsertSpace={false} htmlType="button" disabled={busy} onClick={onBack}>取消</Button></Space></Card>
  </form>}
  {form&&draft&&revision&&<ProductPublication key={draft+':'+revision+':'+String(changed)} token={token} merchant={merchant} draft={draft} revision={revision} disabled={changed||busy||uncertain||blocked} onExpired={onExpired} onBusy={setPublicationBusy} onConsumed={()=>{setConsumed(true);onDirty(false);}}/>}
 </section>;
}
