import React,{useEffect,useRef,useState} from 'react';
import {Alert,Button,Card,Descriptions,Empty,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {LinkedImagePreview} from './linked-image-preview.jsx';
import {ProductStatusPanel} from './product-status-panel.jsx';
const text=v=>String(v??'—');
const item=(label,key,row)=>({key,label,children:text(row[key])});
export function ProductDetailPage({id,page,size,token,onExpired,onBack,onEdit}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[attempt,retry]=useState(0);
 const [selection,setSelection]=useState(null);
 const heading=useRef(null);
 useEffect(()=>{heading.current?.focus();},[id]);
 useEffect(()=>{
  const ctrl=new AbortController();setData(null);setError('');setSelection(null);
  const query='?record_id='+encodeURIComponent(id);
  (async()=>{
   let d,legacy=false,expanded=true;
   try{d=await api('admin/products/v2/expanded/detail'+query,{token,signal:ctrl.signal});}
   catch(e){
    if(e.status!==503||ctrl.signal.aborted)throw e;
    expanded=false;
    try{d=await api('admin/products/v2/detail'+query,{token,signal:ctrl.signal});}
    catch(e2){if(e2.status!==503||ctrl.signal.aborted)throw e2;legacy=true;d=await api('admin/products/detail'+query,{token,signal:ctrl.signal});}
   }
   if(!d?.record||String(d.record.id)!==String(id)||!Array.isArray(d.skus)||(!legacy&&!Array.isArray(d.media)))throw Error('INVALID_DETAIL');
   if(expanded){
    const sections=['parameters','options','option_values','skus','sku_options','inventory','media'];
    if(!sections.every(k=>Array.isArray(d[k])&&typeof d.truncated?.[k]==='boolean')||!(d.shipping_template===null||(d.shipping_template&&typeof d.shipping_template.id==='string')))throw Error('INVALID_DETAIL');
   }else if(typeof d.truncated!=='boolean')throw Error('INVALID_DETAIL');
   if(!ctrl.signal.aborted)setData({...d,legacy,expanded});
  })().catch(e=>{
   if(ctrl.signal.aborted)return;
   if(e.status===401){onExpired();return;}
   setError(e.status===403?'没有商品详情访问权限':e.status===404?'记录不存在或已不可见':e.status===422?'记录编号无效':'读取失败，请重试');
  });
  return()=>ctrl.abort();
 },[id,token,attempt,onExpired]);
 const r=data?.record;
 const category=r?[r.platform_root_name,r.platform_parent_name,r.platform_category_name].filter(Boolean).join(' / '):'';
 const expanded=data?.expanded===true;
 const optionNames=new Map((expanded?data.options:[]).map(x=>[x.id,x.option_name]));
 const valueNames=new Map((expanded?data.option_values:[]).map(x=>[x.id,x.value_label]));
 const combinations=new Map();
 if(expanded)for(const x of data.sku_options){
  const entries=combinations.get(x.sku_id)||[];
  entries.push((optionNames.get(x.option_id)??'未显示规格组')+'：'+(valueNames.get(x.option_value_id)??'未显示规格值'));
  combinations.set(x.sku_id,entries);
 }
 const columns=fields=>fields.map(([title,dataIndex])=>({title,dataIndex,render:text}));
 const warning=keys=>expanded&&keys.some(k=>data.truncated[k])?<Alert type="warning" showIcon message="部分关联记录未显示，当前列表不完整。"/>:null;
 const skuColumns=[{title:'SKU编号',dataIndex:'sku_code'},{title:'目录价格',dataIndex:'price',render:text},...(!data?.legacy?[{title:'规格',dataIndex:'spec_label',render:text},{title:'标价',dataIndex:'list_price',render:text},{title:'重量（克）',dataIndex:'weight_grams',render:text},{title:'图片关联',dataIndex:expanded?'has_image':'image_key',render:(v,row)=>v?(expanded?<Button htmlType="button" aria-label={'预览SKU图片 '+row.sku_code} onClick={()=>setSelection({kind:'sku',target:row.id,label:'SKU '+row.sku_code+' 图片'})}>预览SKU图</Button>:'已关联（待资源发布）'):'未关联'}]:[]),...(expanded?[...columns([['SKU条码','barcode'],['长度（毫米）','length_mm'],['宽度（毫米）','width_mm'],['高度（毫米）','height_mm'],['销售原状态','sale_status']]),{title:'规格组合',render:(_,row)=>combinations.get(row.id)?.join(' / ')??'未记录'}]:[])];
 return <section className="product-detail-page" data-testid="master-detail" aria-labelledby="product-detail-title">
  <div className="head"><div><h1 id="product-detail-title" ref={heading} tabIndex={-1}>商品详情</h1><p>商品管理 / 商品详情 / {id}</p></div><Space wrap><Tag>真实 API</Tag>{r&&onEdit&&<Button onClick={()=>onEdit(id,r.merchant_public_id)}>编辑商品</Button>}<Button htmlType="button" onClick={onBack}>返回商品列表</Button></Space></div>
  {error?<Alert type="error" showIcon message={error} action={<Button onClick={()=>retry(n=>n+1)}>重试</Button>}/>:!data?<Card><div role="status"><Spin/> 正在读取详情</div></Card>:<>
   {data.legacy&&<Alert type="warning" showIcon message="V2扩展资料暂不可用，当前显示旧版基础资料。"/>}{!data.legacy&&!expanded&&<Alert type="warning" showIcon message="完整详情扩展暂不可用，当前仅显示基础V2资料。"/>}
   <Card title="基础资料">
    <Descriptions bordered size="small" column={{xs:1,sm:1,md:2}} items={[
     ...[['商品编号','id'],['商品名称','name'],['所属商家','merchant_name'],['商家编号','merchant_public_id'],['商家分类','category_name']].map(([l,k])=>item(l,k,r)),
     {key:'status',label:'记录状态',children:<Tag>{Number(r.status)===1?'启用':Number(r.status)===0?'未启用':text(r.status)}</Tag>},
     ...(!data.legacy?[{key:'platform',label:'平台三级分类',children:category||'—'},...[['SPU编码','spu_code'],['品牌','catalog_brand_name'],['商品类型','product_kind'],['单位','unit_name'],['副标题','subtitle'],['审核状态','review_status'],['商品摘要','summary']].map(([l,k])=>item(l,k,r))]:[item('SKU记录数','sku_count',r)]),...(expanded?[[ '商品条码','barcode'],['规格模式','spec_mode'],['产地编码','origin_country_code'],['生产商','manufacturer_name'],['保障摘要','warranty_summary'],['配送模式','shipping_mode'],['包邮原标记','free_shipping'],['创建时间','created_at'],['更新时间','updated_at'],['上架记录时间','published_at'],['归档时间','archived_at']].map(([l,k])=>item(l,k,r)):[])
    ]}/>
   </Card>
   {expanded&&<>
    <Card title="商品参数" data-testid="product-detail-parameters">{warning(['parameters'])}<Table size="small" scroll={{x:'max-content'}} rowKey="id" pagination={false} dataSource={data.parameters} columns={columns([['参数名称','parameter_name'],['参数值','parameter_value']])} locale={{emptyText:'暂无参数记录'}}/></Card>
    <Card title="规格组与规格值" data-testid="product-detail-options">{warning(['options','option_values'])}<Table size="small" scroll={{x:'max-content'}} rowKey="id" pagination={false} dataSource={data.options} columns={[...columns([['规格组','option_name']]),{title:'规格值',render:(_,row)=>data.option_values.filter(v=>v.option_id===row.id).map(v=>v.value_label).join(' / ')||'未显示规格值'}]} locale={{emptyText:'暂无规格组记录'}}/></Card>
   </>}
   <Card title="商品 SKU"><Alert type="info" showIcon message="目录价格不代表实际成交价或已上架状态。" style={{marginBottom:12}}/>{expanded?warning(['skus','sku_options','options','option_values']):data.truncated&&<Alert type="warning" message="部分关联记录未显示（每类最多100条）"/>}<Table size="small" scroll={{x:'max-content'}} pagination={false} rowKey="id" dataSource={data.skus} columns={skuColumns}/></Card>
   {expanded&&<>
    <Card title="门店库存记录" data-testid="product-detail-inventory">{warning(['inventory'])}<Alert type="info" showIcon message="仅展示已有门店库存记录；未登记不等于零，不推算可售库存或仓库归属。"/><Table size="small" scroll={{x:'max-content'}} rowKey={row=>row.store_id+':'+row.sku_id} pagination={false} dataSource={data.inventory} columns={columns([['门店','store_name'],['SKU记录编号','sku_id'],['记录库存','quantity'],['预留数量','reserved_quantity'],['安全库存','safety_stock'],['最后盘点','last_counted_at']])} locale={{emptyText:'暂无门店库存记录'}}/></Card>
    <Card title="运费模板关联" data-testid="product-detail-shipping"><Alert type="info" showIcon message="仅展示商品已登记的模板关联，不计算实际运费。"/>{data.shipping_template?<Descriptions bordered size="small" column={{xs:1,md:2}} items={[[ '模板编码','template_code'],['模板名称','template_name'],['版本','revision'],['计费依据','charge_basis'],['币种','currency_code'],['原状态','status']].map(([l,k])=>item(l,k,data.shipping_template))}/>:<Empty description="暂无运费模板关联"/>}</Card>
   </>}
   {!data.legacy&&<Card title="商品图片与媒体">{warning(['media'])}<Alert type="info" showIcon message={expanded?'按需授权读取正式关联图片，不开放公共图片路径；登记不等于资源可读。':'仅显示数据库关联记录；图片访问路径尚未发布，不显示假图或外链。'}/><Space wrap><span>主图：{(expanded?r.has_cover:r.cover_key)?(expanded?'已登记关联':'已关联（待资源发布）'):'未关联'}</span>{expanded&&!!r.has_cover&&<Button htmlType="button" onClick={()=>setSelection({kind:'cover',label:'商品主图'})}>预览主图</Button>}</Space>{data.media.length?<Table size="small" scroll={{x:'max-content'}} rowKey="id" pagination={false} dataSource={data.media} columns={[{title:'图片说明',dataIndex:'alt_text',render:text},...(expanded?columns([['媒体类型','media_kind']]):[]),{title:'关联状态',render:(_,row)=>!expanded?'已关联（待资源发布）':!row.has_resource?'未登记资源':row.media_kind!=='image'?'非图片资源':<Button htmlType="button" aria-label={'预览关联图片 '+row.id} onClick={()=>setSelection({kind:'media',target:row.id,label:row.alt_text||'关联图片 '+row.id})}>预览图片</Button>},{title:'排序',dataIndex:'sort_order'}]}/>:<Empty description="暂无媒体关联"/>}</Card>}
   {expanded&&selection&&<LinkedImagePreview key={id+':'+selection.kind+':'+(selection.target??'')} recordId={id} selection={selection} token={token} onExpired={onExpired} onClose={()=>setSelection(null)}/>}
   <ProductStatusPanel productId={id} token={token} onExpired={onExpired} onChanged={()=>retry(n=>n+1)}/>
   <p className="product-detail-note">编辑仅保存独立草稿；正式审核与上下架走独立门禁，不解除隔离执行或伪造库存。</p>
  </>}
 </section>;
}
