import React,{useEffect,useRef,useState} from 'react';
import {Alert,Button,Card,Space,Tag} from 'antd';
import {api} from './api.mjs';
const root='admin/products/v2/publication', valid=/^[A-Za-z0-9_-]{16,64}$/;
const hash=v=>typeof v==='string'&&/^[0-9a-f]{64}$/.test(v);
const message=e=>e.status===503?'当前环境未开放商品执行，草稿仍保留。':e.status===409?({PUBLICATION_APPROVAL_REQUIRED:'审批回执未登记、过期或不匹配。',VERSION_CONFLICT:'草稿版本已变化，请重新打开最新草稿。',PUBLICATION_SCOPE_CONFLICT:'商品数据已变化，须重新预检及审批。'}[e.message]||'当前资料不满足执行条件，请核对草稿。'):e.status===403?'没有操作权限。':e.status===404?'记录不存在或不可访问。':'请求失败，请核对后重试。';
export function ProductPublication({token,merchant,draft,revision,disabled,onExpired,onBusy,onConsumed}){
 const [scope,setScope]=useState(null),[error,setError]=useState(''),[busy,setBusy]=useState(false),[result,setResult]=useState(null),[key,setKey]=useState(''),[receipt,setReceipt]=useState(''),[uncertain,setUncertain]=useState(false);
 const active=useRef(true),lock=useRef(false),pending=useRef(null);
 useEffect(()=>{active.current=true;return()=>{active.current=false;};},[]);
 function start(){lock.current=true;setBusy(true);onBusy(true);setError('');}
 function finish(hold=false){lock.current=false;if(active.current){setBusy(false);onBusy(hold);}}
 async function inspect(){
  if(lock.current||disabled||uncertain)return;
  start();setScope(null);setResult(null);setKey('');setReceipt('');
  try{
   const r=await api(root+'/preflight?'+new URLSearchParams({merchant_public_id:merchant,draft_id:draft,revision}),{token});
   if(!active.current)return;
   if(r.draft_id!==draft||r.revision!==revision||r.execution_allowed!==false||!['create','edit','created'].includes(r.mode))throw Error('INVALID_PREFLIGHT');
   if(r.mode==='create'&&!hash(r.fingerprint)||r.mode==='edit'&&(!hash(r.catalog_fingerprint)||!hash(r.draft_fingerprint)||!r.product_id))throw Error('INVALID_PREFLIGHT');
   setScope(r);if(r.mode==='created')onConsumed();
  }catch(e){if(active.current){if(e.status===401)onExpired();else setError(message(e));}}finally{finish();}
 }
 async function execute(){
  if(lock.current||disabled||scope?.test_execution_available!==true||scope.mode==='created'||result||!valid.test(key)||!valid.test(receipt))return;
  if(!uncertain&&!window.confirm('确认仅在隔离测试环境执行此已保存草稿？不会自动上架或生成库存。'))return;
  const body=pending.current??{mode:scope.mode,merchant_public_id:merchant,draft_id:draft,revision,request_key:key,receipt_ref:receipt,...(scope.mode==='create'?{fingerprint:scope.fingerprint}:{product_id:scope.product_id,catalog_fingerprint:scope.catalog_fingerprint,draft_fingerprint:scope.draft_fingerprint})};
  pending.current=body;start();let hold=false;
  try{
   const r=await api(root+'/execute',{token,body});
   if(!active.current)return;
   if(typeof r.product_id!=='string'||typeof r.operation_id!=='string')throw Error('INVALID_EXECUTION_RESPONSE');
   pending.current=null;setUncertain(false);setResult(r);setReceipt('');onConsumed();
  }catch(e){
   if(!active.current)return;
   if(e.status===401){onExpired();return;}
   if(!e.status||e.status>=500){hold=true;setUncertain(true);setError('执行结果未确认，请以原请求重试，不要重复创建。');}
   else{pending.current=null;setUncertain(false);setError(message(e));}
  }finally{finish(hold);}
 }
 const available=scope?.test_execution_available===true&&scope.mode!=='created'&&!result;
 return <Card title="商品发布预检" data-testid="catalog-publication" extra={<Tag>审批保护</Tag>}>
  <Space direction="vertical" size="middle" style={{width:'100%'}}>
   <p>仅检查已保存版本。预检不等于审核通过或上架；正式执行默认关闭。</p>
   <Button aria-label="检查发布范围" disabled={disabled||uncertain} loading={busy&&!available} onClick={inspect}>检查发布范围</Button>
   {disabled&&<Alert type="info" message="请先保存当前草稿，再进行发布预检。"/>}
   {error&&<Alert type="error" showIcon message={error}/>}
   {scope&&!result&&<Alert type={scope.mode==='created'?'success':'info'} showIcon message={scope.mode==='created'?'此草稿已创建商品 '+scope.product_id:scope.mode==='create'?'新商品创建范围已预检':'既有商品编辑范围已预检'} description={scope.mode==='created'?'历史草稿不可继续保存，请返回商品列表。':'仍需独立审批回执；预检本身不授权执行。'}/>}
   {available&&<><Alert type="warning" showIcon message="仅隔离测试环境可执行，正式环境不开放。"/><div className="editor-grid"><label className="editor-field">测试请求编号<input value={key} maxLength={64} disabled={busy||uncertain} onChange={e=>setKey(e.target.value)}/></label><label className="editor-field">测试审批回执<input type="password" autoComplete="off" value={receipt} maxLength={64} disabled={busy||uncertain} onChange={e=>setReceipt(e.target.value)}/></label></div><Button aria-label="执行隔离商品写入" type="primary" disabled={disabled||!valid.test(key)||!valid.test(receipt)} loading={busy} onClick={execute}>{uncertain?'重试原执行请求':'执行隔离商品写入'}</Button></>}
   {result&&<Alert type="success" showIcon message={'隔离商品写入成功 · 商品 '+result.product_id} description="已获服务端操作回执；不代表商品已上架。请返回商品列表。"/>}
  </Space>
 </Card>;
}
