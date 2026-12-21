import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Empty,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {parseVideoRoute,videoRoute} from './video-route.mjs';

const labels={draft:'草稿',published:'已发布',unpublished:'已下架',pending_review:'待审核',approved:'已通过',rejected:'已拒绝',not_requested:'未申请审核'};
const label=v=>labels[v]??String(v??'—');
const messageFor=e=>{
 if(e.status===401)return '登录凭据错误或会话已失效';
 if(e.status===403)return '没有访问权限';
 if(e.status===404)return '视频版本不存在或不可见';
 if(e.status===409)return '当前状态不允许该操作';
 if(e.status===422)return '请核对输入信息';
 if(e.status===503){
  if(e.message==='MEDIA_UPLOAD_DISABLED')return '视频上传未开放';
  if(e.message==='VIDEO_OPERATION_DISABLED')return '视频审核提交未开放';
  return '视频服务暂不可用';
 }
 return '服务暂不可用，请稍后重试';
};

async function sha256Hex(file){
 const hash=await crypto.subtle.digest('SHA-256',await file.arrayBuffer());
 return [...new Uint8Array(hash)].map(b=>b.toString(16).padStart(2,'0')).join('');
}

export function VideoWorkspace({token,onExpired,onDirty}){
 const [route,setRoute]=useState(()=>parseVideoRoute(location.hash)||{id:null,page:1,size:10});
 const go=useCallback((next,replace=false)=>{history[replace?'replaceState':'pushState'](null,'',next);setRoute(parseVideoRoute(location.hash)||{id:null,page:1,size:10});},[]);
 useEffect(()=>{if(!parseVideoRoute(location.hash))go(videoRoute(null,1,10),true);const sync=()=>setRoute(parseVideoRoute(location.hash)||{id:null,page:1,size:10});window.addEventListener('hashchange',sync);window.addEventListener('popstate',sync);return()=>{window.removeEventListener('hashchange',sync);window.removeEventListener('popstate',sync);};},[go]);
 if(route.invalid)return <Card title="视频管理"><Alert type="error" showIcon message="视频版本编号无效"/><Button aria-label="返回视频列表" onClick={()=>go(videoRoute(null,route.page,route.size))}>返回列表</Button></Card>;
 if(route.id)return <VideoDetail id={route.id} token={token} onExpired={onExpired} onDirty={onDirty} onBack={()=>go(videoRoute(null,route.page,route.size))}/>;
 return <VideoList route={route} token={token} onExpired={onExpired} onOpen={(id,page,size)=>go(videoRoute(id,page,size))} onPage={(page,size)=>go(videoRoute(null,page,size),true)}/>;
}

function VideoList({route,token,onExpired,onOpen,onPage}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 const page=route?.page||1,size=route?.size||10;
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  api('merchant/video-lifecycle?page='+page+'&page_size='+size,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,refresh,onExpired]);
 const columns=[
  {title:'版本编号',dataIndex:'id'},
  {title:'内容编号',dataIndex:'content_key'},
  {title:'版本',dataIndex:'version_key'},
  {title:'标题',dataIndex:'title'},
  {title:'版本状态',dataIndex:'version_state',render:label},
  {title:'审核状态',dataIndex:'review_state',render:label},
  {title:'已上传素材',dataIndex:'asset_uploaded',render:v=>v==='1'?'是':'否'},
  {title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'管理视频版本 '+r.id} onClick={()=>onOpen(r.id,page,size)}>管理</Button>}
 ];
 return <Card title="历史版本" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="仅本商家视频版本。上传与提交审核不会自动发布，也不执行奖励。"/>
  {error&&<Alert type="error" showIcon style={{marginBottom:12}} message={error} action={<Button size="small" aria-label="重试加载视频列表" onClick={()=>setRefresh(x=>x+1)}>重试</Button>}/>}
  <Table scroll={{x:'max-content'}} rowKey="id" loading={busy} columns={columns} dataSource={rows} pagination={false} locale={{emptyText:busy?'加载中':error?'视频列表加载失败':<Empty description="暂无视频版本"/>}}/>
  <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value))}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
 </Card>;
}

function VideoDetail({id,token,onExpired,onDirty,onBack}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[busy,setBusy]=useState(false),[notice,setNotice]=useState(''),[file,setFile]=useState(null),[tick,setTick]=useState(0);
 useEffect(()=>{const ctrl=new AbortController();setData(null);setError('');api('merchant/video-lifecycle?version_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d.item);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired,tick]);
 useEffect(()=>{onDirty?.(!!file);return()=>onDirty?.(false);},[file,onDirty]);
 useEffect(()=>{const unload=e=>{if(file){e.preventDefault();e.returnValue='';}};window.addEventListener('beforeunload',unload);return()=>window.removeEventListener('beforeunload',unload);},[file]);
 async function upload(){
  if(!file||!data)return;
  setBusy(true);setError('');setNotice('');
  try{
   const sha=await sha256Hex(file);
   const body=new FormData();
   body.append('version_id',data.id);
   body.append('content_sha256',sha);
   body.append('video',file,file.name);
   const response=await fetch('/api/v1/merchant/video-assets/upload',{method:'POST',headers:{Accept:'application/json',Authorization:'Bearer '+token},body,cache:'no-store',credentials:'same-origin'});
   const payload=await response.json().catch(()=>null);
   if(!response.ok){const err=new Error(payload?.code||'REQUEST_FAILED');err.status=response.status;throw err;}
   setNotice('素材已上传到私有草稿库，尚未提交审核或发布');
   setFile(null);onDirty?.(false);setTick(x=>x+1);
  }catch(e){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}
  finally{setBusy(false);}
 }
 async function submit(){
  if(!data)return;
  if(!window.confirm('确认提交该版本审核？提交后不会自动发布。'))return;
  setBusy(true);setError('');setNotice('');
  try{
   const result=await api('merchant/video-reviews/submit',{token,body:{version_id:data.id,request_key:'ui-'+data.id+'-review'}});
   setNotice(result.state==='pending_review'?'已提交审核，等待平台处理':'提交结果已记录');
   setTick(x=>x+1);
  }catch(e){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}
  finally{setBusy(false);}
 }
 const leave=()=>{if(file&&!window.confirm('有未保存的视频文件，确定离开？'))return;onDirty?.(false);onBack();};
 const canUpload=data?.version_state==='draft'&&data?.review_state==='not_requested'&&data?.asset_uploaded!=='1';
 const canSubmit=data?.version_state==='draft'&&data?.asset_uploaded==='1'&&data?.review_state==='not_requested';
 return <Card title="视频版本管理" extra={<Space>{canSubmit&&<Button type="primary" aria-label="提交视频审核" loading={busy} onClick={submit}>提交审核</Button>}<Button aria-label="返回视频列表" onClick={leave}>返回列表</Button></Space>} data-testid="video-detail">
  <Alert type="info" showIcon style={{marginBottom:12}} message="上传只写入商家私有草稿。提交审核不等于通过或发布。"/>
  {notice&&<Alert type="success" showIcon style={{marginBottom:12}} message={notice}/>}
  {error&&<Alert type="error" showIcon style={{marginBottom:12}} message={error}/>}
  {!data&&!error?<Spin/>:data&&<>
   <Descriptions bordered size="small" column={2} items={[
    {key:'id',label:'版本编号',children:data.id},
    {key:'merchant',label:'商家编号',children:data.merchant_public_id},
    {key:'content',label:'内容编号',children:data.content_key},
    {key:'version',label:'版本',children:data.version_key},
    {key:'title',label:'标题',children:data.title},
    {key:'version_state',label:'版本状态',children:label(data.version_state)},
    {key:'review_state',label:'审核状态',children:label(data.review_state)},
    {key:'review_id',label:'审核编号',children:data.review_id||'—'},
    {key:'asset',label:'已上传素材',children:data.asset_uploaded==='1'?'是':'否'},
    {key:'created',label:'创建时间',children:data.created_at||'—'}
   ]}/>
   {canUpload&&<div style={{marginTop:16}}>
    <label className="editor-field">选择 MP4 文件 <input aria-label="选择视频文件" type="file" accept="video/mp4" disabled={busy} onChange={e=>setFile(e.target.files?.[0]||null)}/></label>
    <div style={{marginTop:12}}><Button type="primary" aria-label="上传视频素材" disabled={!file||busy} loading={busy} onClick={upload}>上传素材</Button></div>
   </div>}
  </>}
 </Card>;
}
