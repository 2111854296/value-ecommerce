import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Empty,Input,Space,Spin,Table,Tag} from 'antd';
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
  if(e.message==='VIDEO_OPERATION_DISABLED')return '视频审核或发布未开放';
  if(e.message==='VIDEO_POLICY_UNAVAILABLE')return '当前环境未授权审核或发布';
  return '视频服务暂不可用';
 }
 return '服务暂不可用，请稍后重试';
};

export function VideoWorkspace({token,onExpired,onDirty}){
 const [route,setRoute]=useState(()=>parseVideoRoute(location.hash)||{id:null,page:1,size:10});
 const go=useCallback((next,replace=false)=>{history[replace?'replaceState':'pushState'](null,'',next);setRoute(parseVideoRoute(location.hash)||{id:null,page:1,size:10});},[]);
 useEffect(()=>{if(!parseVideoRoute(location.hash))go(videoRoute(null,1,10),true);const sync=()=>setRoute(parseVideoRoute(location.hash)||{id:null,page:1,size:10});window.addEventListener('hashchange',sync);window.addEventListener('popstate',sync);return()=>{window.removeEventListener('hashchange',sync);window.removeEventListener('popstate',sync);};},[go]);
 if(route.invalid)return <Card title="视频审核"><Alert type="error" showIcon message="视频版本编号无效"/><Button aria-label="返回视频审核列表" onClick={()=>go(videoRoute(null,route.page,route.size))}>返回列表</Button></Card>;
 if(route.id)return <VideoDetail id={route.id} token={token} onExpired={onExpired} onDirty={onDirty} onBack={()=>go(videoRoute(null,route.page,route.size))}/>;
 return <VideoList route={route} token={token} onExpired={onExpired} onOpen={(id,page,size)=>go(videoRoute(id,page,size))} onPage={(page,size)=>go(videoRoute(null,page,size),true)}/>;
}

function VideoList({route,token,onExpired,onOpen,onPage}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 const page=route?.page||1,size=route?.size||10;
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  api('admin/video-lifecycle?page='+page+'&page_size='+size,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,refresh,onExpired]);
 const columns=[
  {title:'版本编号',dataIndex:'id'},
  {title:'商家编号',dataIndex:'merchant_public_id'},
  {title:'内容编号',dataIndex:'content_key'},
  {title:'版本',dataIndex:'version_key'},
  {title:'标题',dataIndex:'title'},
  {title:'版本状态',dataIndex:'version_state',render:label},
  {title:'审核状态',dataIndex:'review_state',render:label},
  {title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'审核视频版本 '+r.id} onClick={()=>onOpen(r.id,page,size)}>审核</Button>}
 ];
 return <Card title="视频待审核" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="审核通过不会自动发布。发布与紧急下架需单独操作，不执行奖励，也不签发消费者播放地址。"/>
  {error&&<Alert type="error" showIcon style={{marginBottom:12}} message={error} action={<Button size="small" aria-label="重试加载视频审核列表" onClick={()=>setRefresh(x=>x+1)}>重试</Button>}/>}
  <Table scroll={{x:'max-content'}} rowKey="id" loading={busy} columns={columns} dataSource={rows} pagination={false} locale={{emptyText:busy?'加载中':error?'视频审核列表加载失败':<Empty description="暂无视频版本"/>}}/>
  <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value))}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
 </Card>;
}

function VideoDetail({id,token,onExpired,onDirty,onBack}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[busy,setBusy]=useState(false),[notice,setNotice]=useState(''),[reason,setReason]=useState(''),[tick,setTick]=useState(0);
 useEffect(()=>{const ctrl=new AbortController();setData(null);setError('');api('admin/video-lifecycle?version_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d.item);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired,tick]);
 useEffect(()=>{onDirty?.(!!reason.trim());return()=>onDirty?.(false);},[reason,onDirty]);
 async function decide(decision){
  if(!data?.review_id)return;
  const text=reason.trim();
  if(!text){setError('请填写审核原因');return;}
  if(!window.confirm(decision==='approved'?'确认通过该视频审核？通过后仍需单独发布。':'确认拒绝该视频审核？'))return;
  setBusy(true);setError('');setNotice('');
  try{
   const result=await api('admin/video-reviews/decide',{token,body:{review_id:data.review_id,decision,reason:text}});
   setNotice(result.state==='approved'?'已通过审核，尚未发布':result.state==='rejected'?'已拒绝审核':'审核结果已记录');
   setReason('');onDirty?.(false);setTick(x=>x+1);
  }catch(e){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}
  finally{setBusy(false);}
 }
 async function publish(action){
  if(!data?.review_id)return;
  if(!window.confirm(action==='publish'?'确认正式发布该视频？发布后仍不签发消费者播放地址。':'确认紧急下架该视频？下架后新的播放解析会被拒绝。'))return;
  setBusy(true);setError('');setNotice('');
  try{
   const result=await api('admin/video-publication/'+action,{token,body:{review_id:data.review_id}});
   setNotice(result.state==='published'?'已发布':result.state==='unpublished'?'已下架':'发布状态已更新');
   setTick(x=>x+1);
  }catch(e){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}
  finally{setBusy(false);}
 }
 const leave=()=>{if(reason.trim()&&!window.confirm('有未提交的审核原因，确定离开？'))return;onDirty?.(false);onBack();};
 const canDecide=data?.review_state==='pending_review'&&data?.review_id;
 const canPublish=data?.review_state==='approved'&&data?.version_state!=='published'&&data?.review_id;
 const canUnpublish=data?.version_state==='published'&&data?.review_id;
 return <Card title="视频审核详情" extra={<Space>
  {canDecide&&<><Button type="primary" aria-label="通过视频审核" loading={busy} onClick={()=>decide('approved')}>通过</Button><Button danger aria-label="拒绝视频审核" loading={busy} onClick={()=>decide('rejected')}>拒绝</Button></>}
  {canPublish&&<Button type="primary" aria-label="发布视频" loading={busy} onClick={()=>publish('publish')}>发布</Button>}
  {canUnpublish&&<Button danger aria-label="下架视频" loading={busy} onClick={()=>publish('unpublish')}>紧急下架</Button>}
  <Button aria-label="返回视频审核列表" onClick={leave}>返回列表</Button>
 </Space>} data-testid="video-review-detail">
  <Alert type="info" showIcon style={{marginBottom:12}} message="平台审核、发布和下架以服务端状态为准。当前环境未授权时接口会拒绝，页面不会伪造成功。"/>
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
   {canDecide&&<div style={{marginTop:16}}><label>审核原因 <Input.TextArea aria-label="审核原因" maxLength={500} value={reason} onChange={e=>setReason(e.target.value)} rows={3}/></label></div>}
  </>}
 </Card>;
}
