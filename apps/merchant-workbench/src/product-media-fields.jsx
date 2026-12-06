import React,{useEffect,useRef,useState} from 'react';
import {Alert,Button,Card,Space} from 'antd';
import {api,ApiError} from './api.mjs';
import {emptyMedia,uploadedKey,moveImage} from './product-media.mjs';
const root='merchant/products/v2/images';
const query=key=>'?'+new URLSearchParams({object_key:key});
const errorText=e=>e.status===403?'没有图片资源权限':e.status===404?'图片资源不存在或不属于当前商家':e.status===409?'图片资源容量已达上限':e.status===422?'图片格式、大小或尺寸不符合要求':e.status===503?'图片服务或文件暂不可用':'图片请求未确认，请重试或刷新资源列表';
async function binary(path,{token,signal,file}){
 const headers={Authorization:'Bearer '+token,Accept:file?'application/json':'image/png, image/jpeg'};
 if(file)headers['Content-Type']=file.type;
 const r=await fetch('/api/v1/'+path,{method:file?'POST':'GET',headers,body:file,signal,credentials:'same-origin',cache:'no-store'});
 if(!r.ok)throw new ApiError(r.status,'IMAGE_REQUEST_FAILED');
 if(file){const d=await r.json();if(!uploadedKey(d?.data?.object_key))throw Error('INVALID_UPLOAD_RESPONSE');return d.data;}
 const mime=r.headers.get('Content-Type');
 if(!['image/png','image/jpeg'].includes(mime))throw Error('INVALID_IMAGE_RESPONSE');
 const blob=await r.blob();
 if(!blob.size||blob.size>2097152)throw Error('INVALID_IMAGE_RESPONSE');
 return blob;
}
function Preview({merchant,product,token,objectKey,onExpired}){
 const [url,setUrl]=useState(''),[error,setError]=useState('');
 useEffect(()=>{
  const c=new AbortController();let local='';setUrl('');setError('');
  const legacy=typeof objectKey==='string'&&/^demo-products\/[a-z0-9-]{1,80}\.jpg$/.test(objectKey)&&!!product;
  if(uploadedKey(objectKey)||legacy)binary(root+'/content'+query(objectKey)+(legacy?'&'+new URLSearchParams({product_id:product}):''),{token,signal:c.signal}).then(blob=>{
   if(c.signal.aborted)return;local=URL.createObjectURL(blob);setUrl(local);
  }).catch(e=>{if(c.signal.aborted)return;if(e.status===401)onExpired();else setError(errorText(e));});
  return()=>{c.abort();if(local)URL.revokeObjectURL(local);};
 },[merchant,product,token,objectKey,onExpired]);
 return <div className="catalog-image-preview" aria-live="polite">{!objectKey?<span>请选择图片查看预览</span>:!uploadedKey(objectKey)&&!(product&&/^demo-products\/[a-z0-9-]{1,80}\.jpg$/.test(objectKey))?<span>图片关联不可预览</span>:error?<span role="alert">{error}</span>:url?<img data-testid="catalog-image-preview" src={url} alt="已授权商品图片预览" onError={()=>setError('图片解码失败')}/>:<span>正在读取图片</span>}</div>;
}
function ImageSelect({label,value,items,onChange,disabled}){
 return <label className="editor-field">{label}<select aria-label={label} value={value||''} onChange={e=>onChange(e.target.value)} disabled={disabled}>
 <option value="">未关联</option>{value&&!items.some(i=>i.object_key===value)&&<option value={value}>{value}（已保存关联）</option>}
 {items.map((i,n)=><option key={i.object_key} value={i.object_key}>图片 {n+1} · {i.width_px}×{i.height_px} · {i.object_key.slice(-12)}</option>)}</select></label>;
}
export function ProductMedia({form,change,token,onExpired,disabled,canEnable,onUploadBusy}){
 const merchant=form.merchant_public_id,m=form.mediaForm;
 const [items,setItems]=useState([]),[ready,setReady]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState(''),[file,setFile]=useState(null),[uploading,setUploading]=useState(false),[preview,setPreview]=useState(''),[retry,setRetry]=useState(0);
 const input=useRef(null),uploadCtrl=useRef(null),active=useRef(true);
 useEffect(()=>{active.current=true;return()=>{active.current=false;uploadCtrl.current?.abort();};},[]);
 useEffect(()=>{
  const ctrl=new AbortController();setReady(false);setItems([]);
  if(merchant)api(root,{token,signal:ctrl.signal}).then(d=>{
   if(ctrl.signal.aborted)return;
   if(!Array.isArray(d.items)||d.truncated||d.items.some(i=>!uploadedKey(i.object_key)))throw Error('INVALID_IMAGE_LIST');
   setItems(d.items);setReady(true);
  }).catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401)onExpired();else setError(errorText(e));});
  return()=>ctrl.abort();
 },[merchant,token,onExpired,retry]);
 const patch=(k,v)=>change({...form,mediaForm:{...m,[k]:v}});
 const locked=disabled||uploading||!ready;
 async function upload(){
  if(locked||!merchant||!file||uploadCtrl.current)return;
  if(!['image/png','image/jpeg'].includes(file.type)||file.size<1||file.size>2097152){setError('请选择2 MiB以内的JPEG或PNG文件');return;}
  const c=new AbortController();uploadCtrl.current=c;onUploadBusy(true);setUploading(true);setNotice('');setError('');
  try{
   const result=await binary(root+'/upload',{token,file,signal:c.signal});
   if(!active.current||c.signal.aborted)return;
   setNotice(result.replayed?'相同图片已存在，已复用资源':'图片已上传至商家资源库，请选择关联位置');
   setFile(null);if(input.current)input.current.value='';
   setPreview(result.object_key);setRetry(n=>n+1);
  }catch(e){if(!active.current||c.signal.aborted)return;if(e.status===401)onExpired();else setError(errorText(e));}
  finally{uploadCtrl.current=null;if(active.current){onUploadBusy(false);setUploading(false);}}
 }
 function list(kind,label,limit){
  const rows=m[kind],remaining=items.filter(i=>!rows.some(r=>r.object_key===i.object_key));
  return <div className="editor-skus"><div className="editor-sku-head"><strong>{label}（{rows.length}/{limit}）</strong></div>
  <label className="editor-field">添加{label}<select aria-label={'添加'+label} value="" disabled={locked||!ready||rows.length>=limit||!remaining.length} onChange={e=>{if(e.target.value)patch(kind,[...rows,{object_key:e.target.value,alt_text:''}]);}}>
   <option value="">选择资源添加</option>{remaining.map(i=><option key={i.object_key} value={i.object_key}>{i.object_key.slice(-12)} · {i.width_px}×{i.height_px}</option>)}
  </select></label>
  {rows.map((row,i)=><div className="editor-sku" key={row.object_key}><div className="editor-sku-head"><strong>{label} {i+1}</strong><Space wrap>
   <Button htmlType="button" disabled={!ready} onClick={()=>setPreview(row.object_key)} aria-label={'预览'+label+' '+(i+1)}>预览</Button>
   <Button htmlType="button" disabled={locked||i===0} aria-label={'上移'+label+' '+(i+1)} onClick={()=>patch(kind,moveImage(rows,i,-1))}>上移</Button>
   <Button htmlType="button" disabled={locked||i===rows.length-1} aria-label={'下移'+label+' '+(i+1)} onClick={()=>patch(kind,moveImage(rows,i,1))}>下移</Button>
   <Button htmlType="button" disabled={locked} aria-label={'移除'+label+' '+(i+1)} onClick={()=>{if(window.confirm('仅移除'+label+'关联，不删除资源文件。确认？'))patch(kind,rows.filter((_,n)=>n!==i));}}>移除</Button>
  </Space></div><ImageSelect label={label+' '+(i+1)+'资源'} value={row.object_key} items={items.filter(x=>x.object_key===row.object_key||!rows.some(y=>y.object_key===x.object_key))} disabled={locked||!ready} onChange={key=>{if(key)patch(kind,rows.map((x,n)=>n===i?{...x,object_key:key}:x));}}/>
  <label className="editor-field">{label} {i+1} 替代文字<input aria-label={label+' '+(i+1)+' 替代文字'} value={row.alt_text??''} maxLength={255} disabled={locked} onChange={e=>patch(kind,rows.map((x,n)=>n===i?{...x,alt_text:e.target.value}:x))}/></label></div>)}
  </div>;
 }
 return <Card title="商品图片" data-testid="merchant-product-media" extra={!m&&canEnable&&<Button disabled={disabled||!merchant||!ready} htmlType="button" onClick={()=>change({...form,mediaForm:emptyMedia()})}>管理商品图片</Button>}>
 {!m?<><p className="product-detail-note">{canEnable?'图片上传只登记本商家资源，不自动发布商品。':'已有正式商品的历史图片尚未预填，暂不开放此草稿图片编辑，以免覆盖原关联。'}</p>{error&&<Alert type="warning" showIcon message={error}/>}<Button htmlType="button" disabled={disabled} onClick={()=>{setError('');setRetry(n=>n+1);}}>刷新图片资源</Button></>:<>
 <p>图片存放在独立文件目录，草稿只保存关联路径。支持 JPEG/PNG，单张不超过2 MiB，边长不超过2048像素。取消编辑不删除已上传的资源。</p>
 <fieldset disabled={disabled||uploading} className="editor-skus">
 <label className="editor-field">选择本地商品图片<input ref={input} type="file" accept="image/jpeg,image/png" aria-label="选择本地商品图片" onChange={e=>{setFile(e.target.files?.[0]||null);setError('');setNotice('');}}/></label>
 <Space wrap><Button htmlType="button" type="primary" aria-label="上传图片" autoInsertSpace={false} loading={uploading} disabled={locked||!file||!merchant} onClick={upload}>上传图片</Button><Button htmlType="button" disabled={disabled||uploading} onClick={()=>{setError('');setRetry(n=>n+1);}}>刷新图片资源</Button><span role="status">{ready?'商家资源 '+items.length+' 张':'正在读取或资源暂不可用'}</span></Space>
 {error&&<Alert type="error" message={error} showIcon/>}{notice&&<Alert type="success" message={notice} showIcon/>}
 <ImageSelect label="商品主图" value={m.cover_key} items={items} disabled={locked||!ready} onChange={key=>{if(!key&&m.cover_key&&!window.confirm('清除草稿主图关联？'))return;patch('cover_key',key);setPreview(key);}}/>
 {ready?<Preview merchant={merchant} product={form.product_id} token={token} objectKey={preview||m.cover_key} onExpired={onExpired}/>:<p>图片资源未授权或暂不可用，原关联保留。</p>}
 {list('gallery','轮播图',20)}
 {list('detail','详情图',50)}
 <div className="editor-skus"><strong>SKU 图片</strong>{form.skus.map((s,i)=><div key={i} className="editor-sku">
 <ImageSelect label={'SKU '+(i+1)+' 图片'} value={s.imageKey} items={items} disabled={locked||!ready} onChange={key=>{change({...form,skus:form.skus.map((x,n)=>n===i?{...x,imageKey:key}:x)});setPreview(key);}}/>
 <span>{s.sku_code||'尚未填写SKU编码'}</span>{s.imageKey&&<Button htmlType="button" disabled={!ready} onClick={()=>setPreview(s.imageKey)} aria-label={'预览SKU '+(i+1)+' 图片'}>预览</Button>}</div>)}</div>
 </fieldset></>}
 </Card>;
}
