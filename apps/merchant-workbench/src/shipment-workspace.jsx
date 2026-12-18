import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Form,Input,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {parseShipmentRoute,shipmentRoute} from './shipment-route.mjs';

const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息或订单状态':e.status===503?'发货物流资料暂不可用':'服务暂不可用，请稍后重试';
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
 const [shipBusy,setShipBusy]=useState(false),[shipNotice,setShipNotice]=useState(''),[shipError,setShipError]=useState('');
 const [form]=Form.useForm();
 const page=route?.page||1,size=route?.size||10,state=route?.state||'';
 useEffect(()=>{try{const pref=sessionStorage.getItem('ship_order_public_id');if(pref&&/^[a-f0-9]{32}$/.test(pref)){form.setFieldsValue({order_public_id:pref});sessionStorage.removeItem('ship_order_public_id');}}catch(_){/* ignore */}},[form]);
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  const q='merchant/shipments?page='+page+'&page_size='+size+(state?'&state='+encodeURIComponent(state):'');
  api(q,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,state,refresh,onExpired]);
 async function onShip(values){
  setShipBusy(true);setShipError('');setShipNotice('');
  try{
   const result=await api('merchant/shipments/ship',{token,body:values});
   setShipNotice(result.replayed?'发货记录已存在（幂等重放）':'发货已登记');
   form.resetFields();
   setRefresh(x=>x+1);
  }catch(e){setShipError(messageFor(e));if(e.status===401||e.status===403)onExpired();}
  finally{setShipBusy(false);}
 }
 const columns=[{title:'发货编号',dataIndex:'id'},{title:'订单编号',dataIndex:'order_public_id'},{title:'订单状态',dataIndex:'order_status',render:label},{title:'承运商',dataIndex:'carrier_code'},{title:'运单号',dataIndex:'tracking_number'},{title:'发货状态',dataIndex:'state',render:label},{title:'发货时间',dataIndex:'shipped_at'},{title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'查看发货详情 '+r.id} onClick={()=>onOpen(r.id,page,size,state)}>查看详情</Button>}];
 return <>
  <Card title="登记发货" style={{marginBottom:16}} data-testid="shipment-ship-form">
   <Alert type="info" showIcon style={{marginBottom:12}} message="仅整单快递发货。须已核验支付且有配送快照；不调用承运商、不伪造签收。"/>
   {shipNotice&&<Alert type="success" showIcon style={{marginBottom:12}} message={shipNotice}/>}
   {shipError&&<Alert type="error" showIcon style={{marginBottom:12}} message={shipError}/>}
   <Form form={form} layout="vertical" onFinish={onShip} disabled={shipBusy} style={{maxWidth:520}}>
    <Form.Item name="order_public_id" label="订单编号" rules={[{required:true,pattern:/^[a-f0-9]{32}$/,message:'须为32位小写十六进制订单编号'}]}><Input aria-label="发货订单编号" autoComplete="off"/></Form.Item>
    <Form.Item name="shipment_key" label="发货键" rules={[{required:true,pattern:/^[a-z0-9_-]{1,60}$/,message:'仅小写字母数字下划线短横线'}]}><Input aria-label="发货键" autoComplete="off"/></Form.Item>
    <Form.Item name="carrier_code" label="承运商代码" rules={[{required:true,pattern:/^[A-Za-z0-9_-]{1,64}$/,message:'承运商代码格式不正确'}]}><Input aria-label="承运商代码" autoComplete="off"/></Form.Item>
    <Form.Item name="tracking_number" label="运单号" rules={[{required:true,pattern:/^[A-Za-z0-9_-]{1,100}$/,message:'运单号格式不正确'}]}><Input aria-label="运单号" autoComplete="off"/></Form.Item>
    <Button type="primary" htmlType="submit" aria-label="提交发货" loading={shipBusy}>提交发货</Button>
   </Form>
  </Card>
  <Card title="发货物流" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
   <Alert type="info" showIcon style={{marginBottom:12}} message="仅本商家发货记录。运单登记不等于承运商已核验签收。"/>
   <Space wrap style={{marginBottom:12}}><label>状态筛选 <select aria-label="发货状态筛选" value={state} disabled={busy} onChange={e=>onPage(1,size,e.target.value)}>{STATE_OPTS.map(s=><option key={s||'all'} value={s}>{s?label(s):'全部'}</option>)}</select></label></Space>
   {error&&<Alert type="error" showIcon message={error}/>}
   <Table scroll={{x:'max-content'}} rowKey="id" loading={busy} columns={columns} dataSource={rows} pagination={false}/>
   <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size,state)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size,state)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value),state)}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
  </Card>
 </>;
}

function ShipmentDetail({id,token,onExpired,onBack}){
 const [data,setData]=useState(null),[error,setError]=useState('');
 useEffect(()=>{const ctrl=new AbortController();api('merchant/shipments/detail?shipment_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired]);
 return <Card title="发货详情" extra={<Button aria-label="返回发货列表" onClick={onBack}>返回列表</Button>} data-testid="shipment-detail">
  <Alert type="info" showIcon style={{marginBottom:12}} message="商家发货详情。承运商核验未接入前恒为未核验。"/>
  {error?<Alert type="error" message={error}/>:!data?<Spin/>:<>
   <Descriptions bordered size="small" column={2} items={[
    {key:'id',label:'发货编号',children:data.shipment.id},{key:'order',label:'订单编号',children:data.shipment.order_public_id},
    {key:'order_status',label:'订单状态',children:label(data.shipment.order_status)},{key:'carrier',label:'承运商',children:data.shipment.carrier_code||'—'},
    {key:'tracking',label:'运单号',children:data.shipment.tracking_number||'—'},{key:'state',label:'发货状态',children:label(data.shipment.state)},
    {key:'verified',label:'承运商核验',children:data.carrier_verified?'已核验':'未核验'},{key:'shipped',label:'发货时间',children:data.shipment.shipped_at||'—'}
   ]}/>
   <h3>发货明细</h3>
   <Table size="small" rowKey="order_item_id" pagination={false} dataSource={data.items} columns={[{title:'商品快照',dataIndex:'sku_name_snapshot'},{title:'数量',dataIndex:'quantity'}]}/>
   <h3>物流事件</h3>
   <Table size="small" rowKey="id" pagination={false} dataSource={data.events} columns={[{title:'事件',dataIndex:'event_kind'},{title:'来源',dataIndex:'event_source'},{title:'发生时间',dataIndex:'occurred_at'},{title:'核验时间',dataIndex:'verified_at',render:v=>v||'—'}]}/>
  </>}
 </Card>;
}
