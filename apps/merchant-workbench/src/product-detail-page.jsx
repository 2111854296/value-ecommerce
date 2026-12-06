import React,{useEffect,useRef,useState} from 'react';
import {Alert,Button,Card,Descriptions,Empty,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
const text=v=>String(v??'—');
const item=(label,key,row)=>({key,label,children:text(row[key])});
export function ProductDetailPage({id,token,onExpired,onBack,draftEnabled,onEdit}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[attempt,retry]=useState(0);
 const heading=useRef(null);
 useEffect(()=>{heading.current?.focus();},[id]);
 useEffect(()=>{
  const ctrl=new AbortController();setData(null);setError('');
  const query='?record_id='+encodeURIComponent(id);
  (async()=>{
   let d,legacy=false;
   try{d=await api('merchant/products/v2/detail'+query,{token,signal:ctrl.signal});}
   catch(e){if(e.status!==503||ctrl.signal.aborted)throw e;legacy=true;d=await api('merchant/products/detail'+query,{token,signal:ctrl.signal});}
   if(!d?.record||!Array.isArray(d.skus)||typeof d.truncated!=='boolean'||(!legacy&&!Array.isArray(d.media)))throw Error('INVALID_DETAIL');
   if(!ctrl.signal.aborted)setData({...d,legacy});
  })().catch(e=>{
   if(ctrl.signal.aborted)return;
   if(e.status===401){onExpired();return;}
   setError(e.status===403?'没有商品详情访问权限':e.status===404?'记录不存在或已不可见':e.status===422?'记录编号无效':'读取失败，请重试');
  });
  return()=>ctrl.abort();
 },[id,token,attempt,onExpired]);
 const r=data?.record;
 const category=r?[r.platform_root_name,r.platform_parent_name,r.platform_category_name].filter(Boolean).join(' / '):'';
 const skuColumns=[{title:'SKU编号',dataIndex:'sku_code'},{title:'目录价格',dataIndex:'price',render:text},...(!data?.legacy?[{title:'规格',dataIndex:'spec_label',render:text},{title:'标价',dataIndex:'list_price',render:text},{title:'重量（克）',dataIndex:'weight_grams',render:text},{title:'图片关联',dataIndex:'image_key',render:v=>v?'已关联（待资源发布）':'未返回关联'}]:[])];
 return <section className="product-detail-page" data-testid="merchant-product-detail" aria-labelledby="product-detail-title">
  <div className="head"><div><h1 id="product-detail-title" ref={heading} tabIndex={-1}>商品详情</h1><p>商品管理 / 商品详情 / {id}</p></div><Space wrap><Tag>真实 API · 只读</Tag>{data&&!data.legacy&&<Button disabled={!draftEnabled||data.truncated} onClick={onEdit}>编辑商品草稿</Button>}<Button htmlType="button" onClick={onBack}>返回商品列表</Button></Space></div>
  {error?<Alert type="error" showIcon message={error} action={<Button onClick={()=>retry(n=>n+1)}>重试</Button>}/>:!data?<Card><div role="status"><Spin/> 正在读取详情</div></Card>:<>
   {data.legacy&&<Alert type="warning" showIcon message="V2扩展资料暂不可用，当前显示旧版基础资料。"/>}
   <Card title="基础资料">
    <Descriptions bordered size="small" column={{xs:1,sm:1,md:2}} items={[
     ...[['商品编号','id'],['商品名称','name'],['所属商家','merchant_name'],['商家编号','merchant_public_id'],['商家分类','category_name']].map(([l,k])=>item(l,k,r)),
     {key:'status',label:'记录状态',children:<Tag>{Number(r.status)===1?'启用':Number(r.status)===0?'未启用':text(r.status)}</Tag>},
     ...(!data.legacy?[{key:'platform',label:'平台三级分类',children:category||'—'},...[['SPU编码','spu_code'],['品牌','catalog_brand_name'],['商品类型','product_kind'],['单位','unit_name'],['副标题','subtitle'],['审核状态','review_status'],['商品摘要','summary']].map(([l,k])=>item(l,k,r))]:[item('SKU记录数','sku_count',r)])
    ]}/>
   </Card>
   <Card title="商品 SKU"><Alert type="info" showIcon message="目录价格不代表实际成交价或已上架状态。" style={{marginBottom:12}}/>{data.truncated&&<Alert type="warning" message="部分关联记录未显示（每类最多100条）"/>}<Table size="small" scroll={{x:'max-content'}} pagination={false} rowKey="id" dataSource={data.skus} columns={skuColumns}/></Card>
   {!data.legacy&&<Card title="商品图片与媒体"><Alert type="info" showIcon message="当前接口仅返回受支持的历史图片关联，不代表完整图片库；不显示未经授权图片或外链。"/><p>主图：{r.cover_key?'已关联（待资源发布）':'未关联'}</p>{data.media.length?<Table size="small" scroll={{x:'max-content'}} rowKey="id" pagination={false} dataSource={data.media} columns={[{title:'图片说明',dataIndex:'alt_text',render:text},{title:'关联状态',render:()=> '已关联（待资源发布）'},{title:'排序',dataIndex:'sort_order'}]}/>:<Empty description="当前接口未返回媒体关联"/>}</Card>}
   <p className="product-detail-note">当前正式商品仅查询；独立草稿权限由服务端判定，不代表已上架或已提审。</p>
  </>}
 </section>;
}
