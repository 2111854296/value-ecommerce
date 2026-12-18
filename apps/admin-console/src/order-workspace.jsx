import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Space,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {parseOrderRoute,orderRoute} from './order-route.mjs';
import {OrderDetailPage} from './order-detail-page.jsx';

const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':e.status===503?'订单资料暂不可用':'服务暂不可用，请稍后重试';
const stateLabel=s=>({draft:'草稿',reserved:'已预占',paid:'已支付',shipped:'已发货',received:'已收货',cancelled:'已取消',expired:'已过期'}[s]??String(s??'—'));
const STATUS_OPTS=['','draft','reserved','paid','shipped','received','cancelled','expired'];

export function OrderWorkspace({token,onExpired}){
 const [route,setRoute]=useState(()=>parseOrderRoute(location.hash)||{id:null,page:1,size:10,status:''});
 const go=useCallback((next,replace=false)=>{history[replace?'replaceState':'pushState'](null,'',next);setRoute(parseOrderRoute(location.hash)||{id:null,page:1,size:10,status:''});},[]);
 useEffect(()=>{if(!parseOrderRoute(location.hash))go(orderRoute(null,1,10,''),true);const sync=()=>setRoute(parseOrderRoute(location.hash)||{id:null,page:1,size:10,status:''});window.addEventListener('hashchange',sync);window.addEventListener('popstate',sync);return()=>{window.removeEventListener('hashchange',sync);window.removeEventListener('popstate',sync);};},[go]);
 if(route.invalid)return <Card title="订单列表"><Alert type="error" showIcon message="订单编号无效"/><Button aria-label="返回订单列表" onClick={()=>go(orderRoute(null,route.page,route.size,route.status))}>返回列表</Button></Card>;
 if(route.id)return <OrderDetailPage id={route.id} token={token} onExpired={onExpired} onBack={()=>go(orderRoute(null,route.page,route.size,route.status))}/>;
 return <OrderList route={route} token={token} onExpired={onExpired} onOpen={(id,page,size,status)=>go(orderRoute(id,page,size,status))} onPage={(page,size,status)=>go(orderRoute(null,page,size,status),true)}/>;
}

function OrderList({route,token,onExpired,onOpen,onPage}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 const page=route?.page||1,size=route?.size||10,status=route?.status||'';
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  const q='admin/orders?page='+page+'&page_size='+size+(status?'&status='+encodeURIComponent(status):'');
  api(q,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,status,refresh,onExpired]);
 const columns=[{title:'订单编号',dataIndex:'public_id'},{title:'商家',dataIndex:'merchant_name'},{title:'订单金额',dataIndex:'total_amount'},{title:'状态',dataIndex:'status',render:stateLabel},{title:'创建时间',dataIndex:'created_at'},{title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'查看详情 '+r.public_id} onClick={()=>onOpen(r.public_id,page,size,status)}>查看详情</Button>}];
 return <Card title="订单列表" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="平台订单只读。状态含支付/发货/收货；物流登记不等于承运商核验签收。"/>
  <Space wrap style={{marginBottom:12}}><label>状态筛选 <select aria-label="订单状态筛选" value={status} disabled={busy} onChange={e=>onPage(1,size,e.target.value)}>{STATUS_OPTS.map(s=><option key={s||'all'} value={s}>{s?stateLabel(s):'全部'}</option>)}</select></label></Space>
  {error&&<Alert type="error" showIcon message={error}/>}
  <Table scroll={{x:'max-content'}} rowKey="public_id" loading={busy} columns={columns} dataSource={rows} pagination={false}/>
  <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size,status)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size,status)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value),status)}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
 </Card>;
}
