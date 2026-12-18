import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {parseShipmentRoute,shipmentRoute} from './shipment-route.mjs';

const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':e.status===503?'发货物流资料暂不可用':'服务暂不可用，请稍后重试';
const stateLabels={draft:'草稿',shipped:'已发货',delivered:'已送达',paid:'已支付',received:'已收货',reserved:'已预占'};
const label=v=>stateLabels[v]??String(v??'—');
const STATE_OPTS=['','draft','shipped','delivered'];

export function ShipmentWorkspace({token,onExpired}){
 const [route,setRoute]=useState(()=>parseShipmentRoute(location.hash)||{id:null,page:1,size:10,state:''});
 const go=useCallback((next,replace=false)=>{history[replace?'replaceState':'pushState'](null,'',next);setRoute(parseShipmentRoute(location.hash)||{id:null,page:1,size:10,state:''});},[]);
 useEffect(()=>{if(!parseShipmentRoute(location.hash))go(shipmentRoute(null,1,10,''),true);const sync=()=>setRoute(parseShipmentRoute(location.hash)||{id:null,page:1,size:10,state:''});window.addEventListener('hashchange',sync);window.addEventListener('popstate',sync);return()=>{window.removeEventListener('hashchange',sync);window.removeEventListener('popstate',sync);};},[go]);
 if(route.invalid)return <Card title="发货物流"><Alert type="error" showIcon message="发货编号无效"/><Button aria-label="返回发货列表" onClick={()=>go(shipmentRoute(null,route.page,route.size,route.state))}>返回列表</Button></Card>;
 if(route.id)return <ShipmentDetail id={route.id} token={token} onExpired={onExpired} onBack={()=>go(shipmentRoute(null,route.page,route.size,route.state))}/>;
 return <ShipmentList route={route} token={token} onExpired={onExpired} onOpen={(id,page,size,state)=>go(shipmentRoute(id,page,size,state))} onPage={(page,size,state)=>go(shipmentRoute(null,page,size,state),true)}/>;
}

function ShipmentList({route,token,onExpired,onOpen,onPage}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 const page=route?.page||1,size=route?.size||10,state=route?.state||'';
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  const q='admin/shipments?page='+page+'&page_size='+size+(state?'&state='+encodeURIComponent(state):'');
  api(q,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,state,refresh,onExpired]);
 const columns=[{title:'发货编号',dataIndex:'id'},{title:'商家编号',dataIndex:'merchant_public_id'},{title:'订单编号',dataIndex:'order_public_id'},{title:'订单状态',dataIndex:'order_status',render:label},{title:'承运商',dataIndex:'carrier_code'},{title:'运单号',dataIndex:'tracking_number'},{title:'发货状态',dataIndex:'state',render:label},{title:'发货时间',dataIndex:'shipped_at'},{title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'查看发货详情 '+r.id} onClick={()=>onOpen(r.id,page,size,state)}>查看详情</Button>}];
 return <Card title="发货物流" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="平台只读物流视图。运单登记不等于承运商已核验签收；不伪造送达或结算。"/>
  <Space wrap style={{marginBottom:12}}><label>状态筛选 <select aria-label="发货状态筛选" value={state} disabled={busy} onChange={e=>onPage(1,size,e.target.value)}>{STATE_OPTS.map(s=><option key={s||'all'} value={s}>{s?label(s):'全部'}</option>)}</select></label></Space>
  {error&&<Alert type="error" showIcon message={error}/>}
  <Table scroll={{x:'max-content'}} rowKey="id" loading={busy} columns={columns} dataSource={rows} pagination={false}/>
  <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size,state)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size,state)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value),state)}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
 </Card>;
}

function ShipmentDetail({id,token,onExpired,onBack}){
 const [data,setData]=useState(null),[error,setError]=useState('');
 useEffect(()=>{const ctrl=new AbortController();api('admin/shipments/detail?shipment_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired]);
 return <Card title="发货详情" extra={<Button aria-label="返回发货列表" onClick={onBack}>返回列表</Button>} data-testid="shipment-detail">
  <Alert type="info" showIcon style={{marginBottom:12}} message="只读运营视图。carrier_verified 恒为否；不授权重发承运商指令。"/>
  {error?<Alert type="error" message={error}/>:!data?<Spin/>:<>
   <Descriptions bordered size="small" column={2} items={[
    {key:'id',label:'发货编号',children:data.shipment.id},{key:'merchant',label:'商家编号',children:data.shipment.merchant_public_id},
    {key:'order',label:'订单编号',children:data.shipment.order_public_id},{key:'order_status',label:'订单状态',children:label(data.shipment.order_status)},
    {key:'carrier',label:'承运商',children:data.shipment.carrier_code||'—'},{key:'tracking',label:'运单号',children:data.shipment.tracking_number||'—'},
    {key:'state',label:'发货状态',children:label(data.shipment.state)},{key:'verified',label:'承运商核验',children:data.carrier_verified?'已核验':'未核验'},
    {key:'actor',label:'操作人',children:data.shipment.actor_public_id},{key:'shipped',label:'发货时间',children:data.shipment.shipped_at||'—'}
   ]}/>
   {data.truncated&&<Alert type="warning" style={{marginTop:12}} message="部分明细未显示（最多100条）"/>}
   <h3>发货明细</h3>
   <Table size="small" rowKey="order_item_id" pagination={false} dataSource={data.items} columns={[{title:'商品快照',dataIndex:'sku_name_snapshot'},{title:'数量',dataIndex:'quantity'}]}/>
   <h3>物流事件</h3>
   <Table size="small" rowKey="id" pagination={false} dataSource={data.events} columns={[{title:'事件',dataIndex:'event_kind'},{title:'来源',dataIndex:'event_source'},{title:'发生时间',dataIndex:'occurred_at'},{title:'核验时间',dataIndex:'verified_at',render:v=>v||'—'}]}/>
  </>}
 </Card>;
}
