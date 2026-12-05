import React,{useEffect,useState} from 'react';
import {Alert,Button,Descriptions,Drawer,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
export const masterTitles={users:'用户',merchants:'商家',stores:'门店',products:'商品'};
export const masterFields={
 users:[['用户编号','public_id'],['创建时间','created_at']],
 merchants:[['商家编号','public_id'],['名称','name']],
 stores:[['门店编号','id'],['商家编号','merchant_public_id'],['所属商家','merchant_name'],['名称','name']],
 products:[['商品编号','id'],['商家编号','merchant_public_id'],['所属商家','merchant_name'],['分类','category_name'],['名称','name']]
};
const extras={users:[['关联订单记录数','order_count']],merchants:[['创建时间','created_at'],['门店记录数','store_count'],['商品记录数','product_count']],stores:[['库存记录数','inventory_count']],products:[['SKU记录数','sku_count']]};
export function masterDetailId(kind,row){return ['users','merchants'].includes(kind)?row.public_id:row.id;}
const statusLabel=v=>Number(v)===1?'启用':Number(v)===0?'未启用':String(v??'—');
export function MasterDetail({kind,id,token,onClose,onExpired}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[attempt,retry]=useState(0);
 const title=masterTitles[kind];
 useEffect(()=>{
  const ctrl=new AbortController();setData(null);setError('');
  const param=['users','merchants'].includes(kind)?'public_id':'record_id';
  api('admin/'+kind+'/detail?'+param+'='+encodeURIComponent(id),{token,signal:ctrl.signal})
   .then(d=>{if(ctrl.signal.aborted)return;if(!d?.record||!Array.isArray(d.skus)||typeof d.truncated!=='boolean')throw new Error('INVALID_DETAIL');setData(d);})
   .catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401||e.status===403){onExpired();return;}setError(e.status===404?'记录不存在或已不可见':e.status===422?'记录编号无效':'读取失败，请重试');});
  return()=>ctrl.abort();
 },[kind,id,token,attempt,onExpired]);
 return <Drawer title={title+'详情'} open width="min(720px, 100vw)" onClose={onClose} extra={<Button aria-label="关闭基础详情" onClick={onClose}>关闭详情</Button>}>
 <div data-testid="master-detail">
 {error?<Alert type="error" showIcon message={error} action={<Button onClick={()=>retry(n=>n+1)}>重试</Button>}/>:!data?<div role="status"><Spin/> 正在读取详情</div>:<>
 <Descriptions bordered size="small" column={{xs:1,sm:1,md:2}} items={[...masterFields[kind],...extras[kind]].map(([label,key])=>({key,label,children:String(data.record[key]??'—')})).concat([{key:'status',label:'记录状态',children:<Tag>{statusLabel(data.record.status)}</Tag>}])}/>
 {kind==='products'&&<><h3>商品 SKU</h3><Alert type="info" showIcon message="当前目录价格记录，不代表实际成交价或已上架状态。" style={{marginBottom:12}}/>{data.truncated&&<Alert type="warning" message="仅显示前100条SKU记录"/>}<Table scroll={{x:'max-content'}} size="small" rowKey="id" pagination={false} dataSource={data.skus} columns={[{title:'SKU编号',dataIndex:'sku_code'},{title:'目录价格',dataIndex:'price'}]}/></>}
 <p className="muted">真实数据库查询 · 只读详情。未开放编辑、审核或资金操作。</p></>}
 </div></Drawer>;
}
