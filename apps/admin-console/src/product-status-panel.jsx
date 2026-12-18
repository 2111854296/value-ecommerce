import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Space,Spin,Tag} from 'antd';
import {api} from './api.mjs';

const gateLabel={merchant_admitted:'商家已准入',category_visible:'分类可见',ordinary_sale:'普通在售（非预售）',stock_available:'可售库存已就绪'};
const actionLabel={approve:'正式审核通过',publish:'正式上架',unpublish:'下架'};
const messageFor=e=>{
 if(e.status===401)return '登录凭据错误或会话已失效';
 if(e.status===403)return '没有商品状态操作权限';
 if(e.status===404)return '商品不存在或不可访问';
 if(e.status===409)return e.message==='VERSION_CONFLICT'?'商品资料已变化，请刷新后重试':e.message==='IDEMPOTENCY_CONFLICT'?'请求编号已使用，请刷新后重试':'状态冲突，请刷新后重试';
 if(e.status===422){
  if(e.message==='SALE_NOT_READY')return '尚不满足上架条件（审核、商家准入、分类可见、可售库存等），未变更状态。';
  if(e.message==='STATUS_CONFLICT')return '当前状态不允许该操作。';
  return '请核对操作条件后重试';
 }
 if(e.status===503)return '商品状态服务暂不可用';
 return '请求失败，请重试';
};
const requestKey=()=>[...crypto.getRandomValues(new Uint8Array(16))].map(b=>b.toString(16).padStart(2,'0')).join('');

export function ProductStatusPanel({productId,token,onExpired,onChanged}){
 const [state,setState]=useState(null),[error,setError]=useState(''),[busy,setBusy]=useState(false),[attempt,retry]=useState(0);
 const load=useCallback(()=>{
  const ctrl=new AbortController();setError('');setState(null);
  api('admin/products/status?product_id='+encodeURIComponent(productId),{token,signal:ctrl.signal})
   .then(d=>{if(!ctrl.signal.aborted)setState(d);})
   .catch(e=>{if(ctrl.signal.aborted)return;setError(messageFor(e));if(e.status===401||e.status===403)onExpired();});
  return()=>ctrl.abort();
 },[productId,token,onExpired,attempt]);
 useEffect(()=>load(),[load]);
 async function run(action){
  if(!state||busy)return;
  if(!window.confirm('确认执行「'+actionLabel[action]+'」？审核通过不会自动上架；上架须满足可售库存等门禁。'))return;
  setBusy(true);setError('');
  try{
   await api('admin/products/status',{token,body:{product_id:productId,action,expected_fingerprint:state.fingerprint,request_key:requestKey()}});
   setState(null);retry(n=>n+1);onChanged?.();
  }catch(e){
   setError(messageFor(e));
   if(e.status===401||e.status===403)onExpired();
   if(e.status===409)retry(n=>n+1);
  }finally{setBusy(false);}
 }
 const allowed=new Set(state?.allowed_actions||[]);
 return <Card title="正式审核与上下架" data-testid="product-status-panel" style={{marginTop:16}}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="正式审核通过不等于上架。上架保留可售库存与商家准入门禁；不解除草稿执行隔离，不伪造库存或上架成功。"/>
  {error&&<Alert type="error" showIcon message={error} style={{marginBottom:12}} action={<Button aria-label="重试商品状态" autoInsertSpace={false} onClick={()=>retry(n=>n+1)}>重试</Button>}/>}
  {!state&&!error?<div role="status"><Spin/> 正在读取正式状态门禁</div>:state?<>
   <Descriptions bordered size="small" column={{xs:1,md:2}} items={[
    {key:'status',label:'记录状态',children:<Tag>{state.status===1?'已上架':state.status===0?'未上架':String(state.status)}</Tag>},
    {key:'review',label:'审核状态',children:state.review_status??'未审核'},
    {key:'published',label:'上架记录时间',children:state.published_at??'—'},
    {key:'actions',label:'可执行操作',children:state.allowed_actions.length?state.allowed_actions.map(a=>actionLabel[a]||a).join(' / '):'暂无（门禁未满足）'}
   ]}/>
   <Space wrap style={{marginTop:12}}>
    {Object.entries(gateLabel).map(([k,label])=><Tag key={k} color={state[k]?'green':'default'}>{label}：{state[k]?'是':'否'}</Tag>)}
    {state.archived&&<Tag color="red">已归档</Tag>}
   </Space>
   <Space wrap style={{marginTop:16}}>
    <Button type="primary" disabled={busy||!allowed.has('approve')} aria-label="正式审核通过商品" onClick={()=>run('approve')}>正式审核通过</Button>
    <Button type="primary" disabled={busy||!allowed.has('publish')} aria-label="正式上架商品" onClick={()=>run('publish')}>正式上架</Button>
    <Button danger disabled={busy||!allowed.has('unpublish')} aria-label="下架商品" onClick={()=>run('unpublish')}>下架</Button>
    <Button disabled={busy} aria-label="刷新商品状态" autoInsertSpace={false} onClick={()=>retry(n=>n+1)}>刷新门禁</Button>
   </Space>
  </>:null}
 </Card>;
}
