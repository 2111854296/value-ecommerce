import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {parseProviderRoute,providerRoute} from './provider-route.mjs';

const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':e.status===503?'服务商资料暂不可用':'服务暂不可用，请稍后重试';
const statusLabel=v=>Number(v)===1?'启用':Number(v)===0?'停用':String(v??'—');

export function ProviderWorkspace({token,onExpired}){
 const [route,setRoute]=useState(()=>parseProviderRoute(location.hash)||{id:null,page:1,size:10,status:''});
 const go=useCallback((next,replace=false)=>{history[replace?'replaceState':'pushState'](null,'',next);setRoute(parseProviderRoute(location.hash)||{id:null,page:1,size:10,status:''});},[]);
 useEffect(()=>{if(!parseProviderRoute(location.hash))go(providerRoute(null,1,10,''),true);const sync=()=>setRoute(parseProviderRoute(location.hash)||{id:null,page:1,size:10,status:''});window.addEventListener('hashchange',sync);window.addEventListener('popstate',sync);return()=>{window.removeEventListener('hashchange',sync);window.removeEventListener('popstate',sync);};},[go]);
 if(route.invalid)return <Card title="服务商列表"><Alert type="error" showIcon message="服务商编号无效"/><Button aria-label="返回服务商列表" onClick={()=>go(providerRoute(null,route.page,route.size,route.status))}>返回列表</Button></Card>;
 if(route.id)return <ProviderDetail id={route.id} page={route.page} size={route.size} status={route.status} token={token} onExpired={onExpired} onBack={()=>go(providerRoute(null,route.page,route.size,route.status))} onChanged={()=>go(providerRoute(route.id,route.page,route.size,route.status),true)}/>;
 return <ProviderList route={route} token={token} onExpired={onExpired} onOpen={(id,page,size,status)=>go(providerRoute(id,page,size,status))} onPage={(page,size,status)=>go(providerRoute(null,page,size,status),true)}/>;
}

function ProviderList({route,token,onExpired,onOpen,onPage}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 const page=route?.page||1,size=route?.size||10,status=route?.status||'';
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  const q='admin/providers?page='+page+'&page_size='+size+(status!==''?'&status='+encodeURIComponent(status):'');
  api(q,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,status,refresh,onExpired]);
 const columns=[{title:'服务商编号',dataIndex:'id'},{title:'用户编号',dataIndex:'user_public_id'},{title:'状态',dataIndex:'status',render:statusLabel},{title:'关联区域数',dataIndex:'region_count'},{title:'团队数',dataIndex:'team_count'},{title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'查看服务商详情 '+r.id} onClick={()=>onOpen(r.id,page,size,status)}>查看详情</Button>}];
 return <Card title="服务商列表" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="可启用/停用服务商主体；不开放分佣、职级奖励、结算打款或区域树写入。"/>
  <Space wrap style={{marginBottom:12}}><label>状态筛选 <select aria-label="服务商状态筛选" value={status} disabled={busy} onChange={e=>onPage(1,size,e.target.value)}><option value="">全部</option><option value="1">启用</option><option value="0">停用</option></select></label></Space>
  {error&&<Alert type="error" showIcon message={error}/>}
  <Table scroll={{x:'max-content'}} rowKey="id" loading={busy} columns={columns} dataSource={rows} pagination={false}/>
  <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size,status)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size,status)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value),status)}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
 </Card>;
}

function ProviderDetail({id,token,onExpired,onBack,onChanged}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[busy,setBusy]=useState(false),[actionError,setActionError]=useState('');
 const load=useCallback(()=>{const ctrl=new AbortController();api('admin/providers/detail?provider_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired]);
 useEffect(()=>load(),[load]);
 async function setStatus(status){
  setBusy(true);setActionError('');
  try{
   await api('admin/providers/status',{token,body:{provider_id:id,status,reason_code:status===1?'platform_enable':'platform_disable'}});
   setData(null);onChanged();load();
  }catch(e){setActionError(messageFor(e));if(e.status===401||e.status===403)onExpired();}
  finally{setBusy(false);}
 }
 return <Card title="服务商详情" extra={<Button aria-label="返回服务商列表" onClick={onBack}>返回列表</Button>} data-testid="provider-detail">
  <Alert type="info" showIcon style={{marginBottom:12}} message="启用/停用仅变更服务商主体状态；commission_executable / settlement_ready / funds_moved 恒为否。"/>
  {error?<Alert type="error" message={error}/>:!data?<Spin/>:<>
   <Descriptions bordered size="small" column={2} items={[
    {key:'id',label:'服务商编号',children:data.provider.id},{key:'user',label:'用户编号',children:data.provider.user_public_id},
    {key:'status',label:'状态',children:statusLabel(data.provider.status)},{key:'regions',label:'区域数',children:data.provider.region_count},
    {key:'teams',label:'团队数',children:data.provider.team_count},{key:'members',label:'成员关联数',children:data.provider.membership_count}
   ]}/>
   {data.truncated&&<Alert type="warning" style={{marginTop:12}} message="部分区域/团队未显示（最多100条）"/>}
   <h3>关联区域</h3>
   <Table size="small" rowKey="id" pagination={false} dataSource={data.regions} columns={[{title:'编码',dataIndex:'code'},{title:'名称',dataIndex:'name'},{title:'层级',dataIndex:'level'}]} locale={{emptyText:'暂无区域'}}/>
   <h3>团队</h3>
   <Table size="small" rowKey="id" pagination={false} dataSource={data.teams} columns={[{title:'名称',dataIndex:'name'},{title:'上级',dataIndex:'parent_name'},{title:'成员数',dataIndex:'membership_count'}]} locale={{emptyText:'暂无团队'}}/>
   <Card size="small" style={{marginTop:16}} title="主体状态">
    {actionError&&<Alert type="error" showIcon message={actionError} style={{marginBottom:12}}/>}
    <Space wrap>
     <Button type="primary" disabled={busy||Number(data.provider.status)===1} aria-label="启用服务商" onClick={()=>setStatus(1)}>启用</Button>
     <Button danger disabled={busy||Number(data.provider.status)===0} aria-label="停用服务商" onClick={()=>setStatus(0)}>停用</Button>
    </Space>
   </Card>
  </>}
 </Card>;
}
