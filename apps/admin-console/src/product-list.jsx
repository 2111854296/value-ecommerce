import React,{useEffect,useState} from 'react';
import {Alert,Button,Card,Empty,Input,Space,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {filterFields,cleanFilters,catalogQuery,displayValue,priceRange,stockValue,validExpandedRow} from './product-list-model.mjs';
const col=(title,dataIndex)=>({title,dataIndex,render:displayValue});
const baseFields=[['商品编号','id'],['所属商家','merchant_name'],['商家编号','merchant_public_id'],['分类','category_name'],['商品名称','name']];
const extraFields=[['SPU编码','spu_code'],['副标题','subtitle'],['商家分类编号','category_id'],['平台分类编号','platform_category_id'],['品牌','catalog_brand_name'],['品牌编号','brand_id'],['类型','product_kind'],['单位','unit_name'],['审核原状态','review_status'],['SKU数量','sku_count']];
const emptyFilters={};
export function ProductList({route,filters=emptyFilters,onFilters,onPage,onOpen,onOpenEditor,token,onExpired}){
 const [draft,setDraft]=useState(filters),[rows,setRows]=useState([]),[total,setTotal]=useState(null),[busy,setBusy]=useState(true),[error,setError]=useState(''),[legacy,setLegacy]=useState(false),[refresh,retry]=useState(0);
 const page=route?.page||1,size=route?.size||10;
 const query=catalogQuery(page,size,filters);
 useEffect(()=>{
  const ctrl=new AbortController();setRows([]);setTotal(null);setBusy(true);setError('');setLegacy(false);
  (async()=>{
   let data,old=false;
   try{data=await api('admin/products/v2/expanded?'+query,{token,signal:ctrl.signal});}
   catch(e){if(e.status!==503||ctrl.signal.aborted||Object.keys(cleanFilters(filters)).length)throw e;old=true;data=await api('admin/products?page='+page+'&page_size='+size,{token,signal:ctrl.signal});}
   if(ctrl.signal.aborted)return;
   if(!Array.isArray(data?.items)||!Number.isSafeInteger(data.total)||data.total<0||(!old&&!data.items.every(validExpandedRow)))throw Error('INVALID_LIST');
   setLegacy(old);setTotal(data.total);setRows(data.items);
   const last=Math.max(1,Math.ceil(data.total/size));if(page>last)onPage(last,size);
  })().catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401||e.status===403){onExpired();return;}setError(e.status===422?'查询条件无效，请核对编号及状态':e.status===503?'商品扩展查询暂不可用，已保留筛选条件；重试或重置筛选。':'商品列表读取失败，请重试');}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();
 },[query,page,size,token,onExpired,onPage,refresh]);
 const columns=[...baseFields.map(([l,k])=>col(l,k)),...(!legacy?[...extraFields.map(([l,k])=>col(l,k)),
 {title:'平台三级分类',key:'hierarchy',render:(_,r)=>[r.platform_root_name,r.platform_parent_name,r.platform_category_name].filter(Boolean).join(' / ')||'—'},
 {title:'目录价格区间',key:'price',render:(_,r)=>priceRange(r.catalog_price_min,r.catalog_price_max)},
 {title:'已记录库存数量',dataIndex:'recorded_stock_quantity',render:stockValue},
 {title:'已记录预留数量',dataIndex:'recorded_reserved_quantity',render:stockValue},
 {title:'库存覆盖SKU / 总SKU',key:'coverage',render:(_,r)=>r.inventory_sku_count+' / '+r.sku_count},
 {title:'库存记录数',dataIndex:'inventory_row_count',render:displayValue},
 {title:'主图登记',dataIndex:'has_cover',render:v=>v===1?'已登记（未核验）':'未登记'},
 ...[['创建时间','created_at'],['更新时间','updated_at'],['上架记录时间','published_at'],['归档时间','archived_at']].map(([l,k])=>col(l,k))]:[]),
 {title:'商品原状态',dataIndex:'status',render:v=><Tag>{displayValue(v)}</Tag>},
 {title:'操作',key:'actions',fixed:'right',render:(_,r)=><Button type="link" aria-label={'查看商品详情 '+r.id} onClick={()=>onOpen(r.id,page,size)}>查看详情</Button>}];
 return <section className="catalog-workspace" data-testid="admin-product-list">
 <div className="head"><h1>商品管理</h1><Space wrap><Tag>真实 API · 只读列表</Tag><Button onClick={()=>onOpenEditor('new',null,null,page,size)}>新增商品</Button><Button onClick={()=>onOpenEditor('drafts',null,null,page,size)}>商品草稿</Button></Space></div>
 <Card><form className="catalog-search" onSubmit={e=>{e.preventDefault();onFilters(cleanFilters(draft));}}>
 {filterFields.map(([key,label,maxLength,placeholder])=><label key={key}>{label}<Input aria-label={label} value={draft[key]??''} maxLength={maxLength} placeholder={placeholder} disabled={busy||legacy} onChange={e=>setDraft(v=>({...v,[key]:e.target.value}))}/></label>)}
 <Space wrap><Button type="primary" htmlType="submit" aria-label="查询商品" disabled={busy||legacy}>查询</Button><Button htmlType="button" aria-label="重置商品筛选" disabled={busy} onClick={()=>{setDraft({});onFilters({});}}>重置</Button><Button htmlType="button" aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>retry(n=>n+1)}>刷新</Button></Space>
 </form>
 {legacy&&<Alert type="warning" showIcon message="V2商品扩展暂不可用，当前显示旧版基础资料。旧库不支持扩展筛选。"/>}
 {error&&<Alert type="error" showIcon message={error}/>}
 {!legacy&&<p>目录价格为全部SKU记录值，不是成交价；库存仅汇总已登记记录，覆盖不足不代表缺失SKU库存为零，也不是可售数量。状态按服务端原值显示。</p>}
 <Table size="small" scroll={{x:'max-content'}} rowKey="id" columns={columns} dataSource={rows} loading={busy} pagination={false} locale={{emptyText:error?'读取失败':busy?'正在读取':<Empty description="暂无匹配商品"/>}}/>
 <Space wrap style={{marginTop:16}}><span data-testid="page-summary">{total===null?'总数未读取':'第 '+page+' 页 · 共 '+total+' 条'}</span><Button aria-label="上一页" disabled={busy||total===null||page===1} onClick={()=>onPage(page-1,size)}>上一页</Button><Button aria-label="下一页" disabled={busy||total===null||page>=Math.min(10000,Math.ceil(total/size))} onClick={()=>onPage(page+1,size)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value))}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space></Card></section>;
}
