import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {parseReconRoute,reconRoute} from './ledger-route.mjs';

const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':e.status===503?'对账资料暂不可用':'服务暂不可用，请稍后重试';
const stateLabel=v=>({draft:'草稿（未执行）'}[v]??String(v??'—'));
const STATE_OPTS=['','draft'];

export function ReconciliationWorkspace({token,onExpired,portal='admin'}){
 const [route,setRoute]=useState(()=>parseReconRoute(location.hash)||{id:null,page:1,size:10,state:''});
 const go=useCallback((next,replace=false)=>{history[replace?'replaceState':'pushState'](null,'',next);setRoute(parseReconRoute(location.hash)||{id:null,page:1,size:10,state:''});},[]);
 useEffect(()=>{if(!parseReconRoute(location.hash))go(reconRoute(null,1,10,''),true);const sync=()=>setRoute(parseReconRoute(location.hash)||{id:null,page:1,size:10,state:''});window.addEventListener('hashchange',sync);window.addEventListener('popstate',sync);return()=>{window.removeEventListener('hashchange',sync);window.removeEventListener('popstate',sync);};},[go]);
 if(route.invalid)return <Card title="未验证对账草稿"><Alert type="error" showIcon message="对账编号无效"/><Button aria-label="返回对账列表" onClick={()=>go(reconRoute(null,route.page,route.size,route.state))}>返回列表</Button></Card>;
 if(route.id)return <DraftDetail id={route.id} token={token} onExpired={onExpired} portal={portal} onBack={()=>go(reconRoute(null,route.page,route.size,route.state))}/>;
 return <DraftList route={route} token={token} onExpired={onExpired} portal={portal} onOpen={(id,page,size,state)=>go(reconRoute(id,page,size,state))} onPage={(page,size,state)=>go(reconRoute(null,page,size,state),true)}/>;
}

function DraftList({route,token,onExpired,portal,onOpen,onPage}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 const page=route?.page||1,size=route?.size||10,state=route?.state||'';
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  const q=portal+'/reconciliation-drafts?page='+page+'&page_size='+size+(state?'&state='+encodeURIComponent(state):'');
  api(q,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,state,refresh,onExpired,portal]);
 const columns=[{title:'记录编号',dataIndex:'id'},...(portal==='admin'?[{title:'商家编号',dataIndex:'merchant_public_id'}]:[]),{title:'订单编号',dataIndex:'order_public_id'},{title:'订单金额快照',dataIndex:'order_amount_snapshot'},{title:'未验证报告金额',dataIndex:'reported_amount'},{title:'状态',dataIndex:'state',render:stateLabel},{title:'创建时间',dataIndex:'created_at'},{title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'查看对账详情 '+r.id} onClick={()=>onOpen(r.id,page,size,state)}>查看详情</Button>}];
 return <Card title="未验证对账草稿" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="仅为未验证对账草稿。金额一致也不代表到账、结算或可提现。"/>
  <Space wrap style={{marginBottom:12}}><label>状态筛选 <select aria-label="对账状态筛选" value={state} disabled={busy} onChange={e=>onPage(1,size,e.target.value)}>{STATE_OPTS.map(s=><option key={s||'all'} value={s}>{s?stateLabel(s):'全部'}</option>)}</select></label></Space>
  {error&&<Alert type="error" showIcon message={error}/>}
  <Table scroll={{x:'max-content'}} rowKey="id" loading={busy} columns={columns} dataSource={rows} pagination={false}/>
  <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size,state)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size,state)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value),state)}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
 </Card>;
}

function DraftDetail({id,token,onExpired,portal,onBack}){
 const [data,setData]=useState(null),[error,setError]=useState('');
 useEffect(()=>{const ctrl=new AbortController();api(portal+'/reconciliation-drafts/detail?draft_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired,portal]);
 return <Card title="对账草稿详情" extra={<Button aria-label="返回对账列表" onClick={onBack}>返回列表</Button>} data-testid="reconciliation-detail">
  <Alert type="info" showIcon style={{marginBottom:12}} message="settlement_ready / funds_moved / channel_verified 恒为否。未开放结算执行。"/>
  {error?<Alert type="error" message={error}/>:!data?<Spin/>:
   <Descriptions bordered size="small" column={2} items={[
    {key:'id',label:'记录编号',children:data.draft.id},{key:'merchant',label:'商家编号',children:data.draft.merchant_public_id},
    {key:'order',label:'订单编号',children:data.draft.order_public_id},{key:'state',label:'状态',children:stateLabel(data.draft.state)},
    {key:'snap',label:'订单金额快照',children:data.draft.order_amount_snapshot},{key:'report',label:'未验证报告金额',children:data.draft.reported_amount},
    {key:'match',label:'快照与报告一致',children:data.amount_snapshot_matches_report?'是':'否'},{key:'settle',label:'可结算',children:data.settlement_ready?'是':'否'},
    {key:'funds',label:'资金已动',children:data.funds_moved?'是':'否'},{key:'channel',label:'渠道已核验',children:data.channel_verified?'是':'否'}
   ]}/>}
 </Card>;
}
