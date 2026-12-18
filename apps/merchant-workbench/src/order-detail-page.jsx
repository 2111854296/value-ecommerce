import React,{useEffect,useRef,useState} from 'react';
import {Alert,Button,Card,Descriptions,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
const text=v=>String(v??'—');
const stateLabel=s=>({draft:'草稿',reserved:'已预占',paid:'已支付',shipped:'已发货',received:'已收货',cancelled:'已取消',expired:'已过期'}[s]??text(s));
export function OrderDetailPage({id,token,onBack,onExpired,onShip}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[attempt,retry]=useState(0);
 const heading=useRef(null);
 useEffect(()=>{heading.current?.focus();},[id]);
 useEffect(()=>{const ctrl=new AbortController();setData(null);setError('');
 api('merchant/orders/detail?public_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{
  if(!d?.order||d.order.public_id!==id||!Array.isArray(d.items)||!Array.isArray(d.reservations)||!Array.isArray(d.events)||typeof d.truncated!=='boolean')throw Error('INVALID_ORDER');
  if(!ctrl.signal.aborted)setData(d);
 }).catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401)onExpired();else setError(e.status===403?'没有订单访问权限':e.status===404?'订单不存在或不可访问':e.status===422?'订单编号无效':'读取失败，请重试');});
 return()=>ctrl.abort();},[id,token,attempt,onExpired]);
 const canShip=data?.order?.status==='paid'&&Array.isArray(data.shipments)&&data.shipments.length===0&&/^[a-f0-9]{32}$/.test(id);
 return <section className="product-detail-page" data-testid="order-detail" aria-labelledby="order-detail-title">
  <div className="head"><div><h1 id="order-detail-title" ref={heading} tabIndex={-1}>订单详情</h1><p>订单管理 / 订单详情 / {id}</p></div><Space wrap><Tag>真实 API · 只读</Tag>{canShip&&onShip&&<Button type="primary" aria-label="去发货" onClick={()=>onShip(id)}>去发货</Button>}<Button aria-label="关闭详情" onClick={onBack}>返回订单列表</Button></Space></div>
  {error?<Alert type="error" message={error} showIcon action={<Button onClick={()=>retry(n=>n+1)}>重试</Button>}/>:!data?<Card><div role="status"><Spin/> 正在读取订单</div></Card>:<>
   <Card title="订单资料"><Descriptions bordered size="small" column={{xs:1,sm:1,md:2}} items={[{key:'id',label:'订单编号',children:data.order.public_id},{key:'status',label:'状态',children:stateLabel(data.order.status)},{key:'store',label:'门店',children:text(data.order.store_name)},{key:'total',label:'订单金额快照',children:text(data.order.total_amount)},{key:'merchant',label:'商家',children:text(data.order.merchant_name)},{key:'time',label:'创建时间',children:text(data.order.created_at)},{key:'carrier',label:'承运商核验',children:data.carrier_verified?'已核验':'未核验'}]}/></Card>
   <Alert type="info" showIcon message="订单金额及预占记录不代表已支付结算；发货登记不等于承运商签收。"/>
   {data.truncated&&<Alert type="warning" message="部分关联记录未显示（每类最多100条）"/>}
   <Card title="商品明细"><Table scroll={{x:'max-content'}} size="small" rowKey="id" pagination={false} dataSource={data.items} columns={[{title:'商品快照',dataIndex:'sku_name_snapshot'},{title:'数量',dataIndex:'quantity',render:text},{title:'单价',dataIndex:'unit_price',render:text}]}/></Card>
   <Card title="库存预占记录"><Table scroll={{x:'max-content'}} size="small" rowKey="sku_id" pagination={false} dataSource={data.reservations} columns={[{title:'SKU编号',dataIndex:'sku_id'},{title:'数量',dataIndex:'quantity',render:text},{title:'释放状态',dataIndex:'released_at',render:v=>v?'已释放':'预占中'}]}/></Card>
   <Card title="发货物流"><Table scroll={{x:'max-content'}} size="small" rowKey="id" pagination={false} dataSource={data.shipments||[]} locale={{emptyText:'暂无发货记录'}} columns={[{title:'发货编号',dataIndex:'id'},{title:'承运商',dataIndex:'carrier_code'},{title:'运单号',dataIndex:'tracking_number'},{title:'状态',dataIndex:'state',render:stateLabel},{title:'发货时间',dataIndex:'shipped_at',render:text}]}/></Card>
   {(data.shipments||[]).map(s=><Card key={'ev-'+s.id} title={'物流事件 · '+s.id} size="small"><Table size="small" rowKey="id" pagination={false} dataSource={s.events||[]} columns={[{title:'事件',dataIndex:'event_kind'},{title:'来源',dataIndex:'event_source'},{title:'发生时间',dataIndex:'occurred_at'},{title:'核验时间',dataIndex:'verified_at',render:v=>v||'—'}]}/></Card>)}
   <Card title="状态日志"><Table scroll={{x:'max-content'}} size="small" rowKey="id" pagination={false} dataSource={data.events} columns={[{title:'原状态',dataIndex:'from_status',render:stateLabel},{title:'新状态',dataIndex:'to_status',render:stateLabel},{title:'时间',dataIndex:'created_at'}]}/></Card>
  </>}
 </section>;
}
