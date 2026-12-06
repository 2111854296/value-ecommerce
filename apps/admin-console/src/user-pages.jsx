import React,{useEffect,useRef,useState} from 'react';
import {Alert,Button,Card,Descriptions,Empty,Input,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {UserBusiness} from './user-business.jsx';
const text=v=>v===null||v===undefined||v===''?'—':String(v);
const status=v=>Number(v)===1?'启用':Number(v)===0?'未启用':'状态 '+text(v);
const errorText=e=>e.status===404?'记录不存在或已不可见':e.status===422?'查询条件无效':'读取失败，请重试';
const field=(label,key)=>({title:label,dataIndex:key,render:text});
const listFields=[['用户编号','public_id'],['昵称','nickname'],['展示姓名','display_name'],['手机号（脱敏）','phone_masked'],['邮箱（脱敏）','email_masked'],['最新会员记录等级','latest_membership_tier_name'],['会员记录状态','latest_membership_record_status'],['关联订单记录数','order_count'],['标签数','label_count'],['注册渠道','registration_channel'],['注册时间','created_at'],['最近登录','last_login_at']];
const baseFields=[['用户编号','public_id'],['创建时间','created_at']];
const detailFields=[['用户编号','public_id'],['昵称','nickname'],['展示姓名','display_name'],['手机号（脱敏）','phone_masked'],['邮箱（脱敏）','email_masked'],['手机核验时间','phone_verified_at'],['邮箱核验时间','email_verified_at'],['注册渠道','registration_channel'],['注册时间','created_at'],['最近登录','last_login_at'],['资料更新时间','updated_at'],['注销时间','closed_at'],['语言地区','locale'],['时区','timezone_name']];
export function UserList({route,filters,onFilters,onPage,onOpen,token,onExpired,accountMode=false}){
 const [rows,setRows]=useState([]),[total,setTotal]=useState(0),[busy,setBusy]=useState(true),[error,setError]=useState(''),[legacy,setLegacy]=useState(false),[refresh,retry]=useState(0);
 const [keyword,setKeyword]=useState(filters.keyword),[state,setState]=useState(filters.status);
 const page=route?.page||1,size=route?.size||10;
 useEffect(()=>{
  const ctrl=new AbortController();setRows([]);setBusy(true);setError('');
  const params=new URLSearchParams({page:String(page),page_size:String(size)});
  if(filters.keyword)params.set('keyword',filters.keyword);
  if(filters.status!=='')params.set('status',filters.status);
  (async()=>{
   let d,old=false;
   try{d=await api('admin/users/v2?'+params,{token,signal:ctrl.signal});}
   catch(e){if(e.status!==503||ctrl.signal.aborted)throw e;if(filters.keyword||filters.status!=='')throw e;old=true;d=await api('admin/users?page='+page+'&page_size='+size,{token,signal:ctrl.signal});}
   if(ctrl.signal.aborted)return;
   if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw Error('INVALID_LIST');
   setLegacy(old);setTotal(d.total);setRows(d.items);
   if(page>Math.max(1,Math.ceil(d.total/size)))onPage(Math.max(1,Math.ceil(d.total/size)),size);
  })().catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401||e.status===403){onExpired();return;}setTotal(0);setError(errorText(e));}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();
 },[token,onExpired,page,size,filters.keyword,filters.status,refresh,onPage]);
 const columns=[...(legacy?baseFields:listFields).map(([l,k])=>field(l,k)),{title:'状态',dataIndex:'status',render:v=><Tag color={Number(v)===1?'green':'default'}>{status(v)}</Tag>},{title:'操作',key:'actions',fixed:'right',render:(_,r)=><Button type="link" aria-label={'查看用户详情 '+r.public_id} onClick={()=>onOpen(r.public_id,page,size)}>{accountMode?'查看账户':'查看详情'}</Button>}];
 return <section className="user-workspace" data-testid="admin-user-list"><div className="head"><h1>{accountMode?'账户详情 · 选择用户':'用户列表'}</h1><Tag>真实 API · 只读</Tag></div>
 <Card><form className="user-search" onSubmit={e=>{e.preventDefault();onFilters({keyword:keyword.trim(),status:state});}}>
 <label>关键词<Input aria-label="用户关键词" value={keyword} maxLength={120} placeholder="用户编号 / 昵称 / 展示姓名" disabled={legacy||busy} onChange={e=>setKeyword(e.target.value)}/></label>
 <label>账户状态<select aria-label="用户状态筛选" value={state} disabled={legacy||busy} onChange={e=>setState(e.target.value)}><option value="">全部</option><option value="1">启用</option><option value="0">未启用</option></select></label>
 <Space wrap><Button type="primary" htmlType="submit" disabled={legacy||busy} aria-label="查询用户">查询</Button><Button htmlType="button" aria-label="重置用户筛选" disabled={busy} onClick={()=>{setKeyword('');setState('');onFilters({keyword:'',status:''});}}>重置</Button><Button htmlType="button" aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>retry(n=>n+1)}>刷新</Button></Space>
 </form>{legacy&&<Alert type="warning" showIcon message="V2扩展资料暂不可用，当前显示旧版基础资料。旧库不支持扩展筛选。"/>}{error&&<Alert type="error" showIcon message={error}/>}
 {!legacy&&<p>最新会员记录仅表示数据库中的历史或草稿记录，不代表当前有效会员等级。联系方式已脱敏。</p>}
 <Table rowKey="public_id" scroll={{x:'max-content'}} loading={busy} dataSource={rows} columns={columns} pagination={false} locale={{emptyText:error?'读取失败':<Empty description="暂无匹配用户"/>}}/>
 <Space wrap style={{marginTop:16}}><span data-testid="page-summary">{error?'总数未读取':'第 '+page+' 页 · 共 '+total+' 条'}</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size))} onClick={()=>onPage(page+1,size)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value))}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space></Card></section>;
}
export function UserDetail({id,token,onExpired,onBack}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[refresh,retry]=useState(0);
 const heading=useRef(null);
 useEffect(()=>{heading.current?.focus();},[]);
 useEffect(()=>{
  const ctrl=new AbortController();setData(null);setError('');
  const q='?public_id='+encodeURIComponent(id);
  (async()=>{
   let d,legacy=false;
   try{d=await api('admin/users/v2/profile'+q,{token,signal:ctrl.signal});}
   catch(e){if(e.status!==503||ctrl.signal.aborted)throw e;legacy=true;d=await api('admin/users/detail'+q,{token,signal:ctrl.signal});}
   if(ctrl.signal.aborted)return;
   if(!d?.record||(!legacy&&(!Array.isArray(d.membership_records)||!Array.isArray(d.labels)||!Array.isArray(d.security_events))))throw Error('INVALID_DETAIL');
   setData({...d,legacy});
  })().catch(e=>{if(ctrl.signal.aborted)return;if(e.status===401||e.status===403){onExpired();return;}setError(errorText(e));});
  return()=>ctrl.abort();
 },[id,token,onExpired,refresh]);
 const r=data?.record;
 const descriptions=fields=><Descriptions bordered size="small" column={{xs:1,sm:1,md:2,lg:3}} items={fields.map(([label,key])=>({label,key,children:text(r[key])}))}/>;
 const table=(title,rows,fields)=><Card title={title}><Table scroll={{x:'max-content'}} size="small" rowKey={(row,index)=>row.id??String(index)} pagination={false} columns={fields.map(([l,k])=>field(l,k))} dataSource={rows} locale={{emptyText:<Empty description="暂无记录"/>}}/></Card>;
 return <section className="user-workspace product-detail-page" data-testid="master-detail"><div className="head"><div><h1 ref={heading} tabIndex={-1}>用户详情</h1><p>用户管理 / 用户列表 / {id}</p></div><Space wrap><Tag>真实 API · 只读</Tag><Button onClick={onBack}>返回用户列表</Button></Space></div>
 {error?<Alert type="error" showIcon message={error} action={<Button onClick={()=>retry(n=>n+1)}>重试</Button>}/>:!r?<div role="status"><Spin/> 正在读取详情</div>:<>
 {data.legacy&&<Alert type="warning" showIcon message="V2扩展资料暂不可用，当前显示旧版基础资料。"/>}
 <Card title="基础资料">{descriptions(data.legacy?baseFields:detailFields)}<p>账户状态：<Tag>{status(r.status)}</Tag>{!data.legacy&&<>　头像：{r.has_avatar?'已登记资源（尚未开放预览）':'未登记'}</>}</p></Card>
 <Card title="关联记录概览">{descriptions(data.legacy?[['关联订单记录数','order_count']]:[['关联订单记录数','order_count'],['会员记录数','membership_record_count'],['标签数','label_count'],['最新会员记录等级','latest_membership_tier_name'],['最新会员记录状态','latest_membership_record_status'],['等级配置状态','latest_membership_tier_status']])}<p>订单记录数量不等于已支付订单或消费金额；会员记录不代表当前有效等级。</p></Card>
 {!data.legacy&&<>{data.truncated&&<Alert type="warning" showIcon message="部分关联记录未显示，每类最多100条。"/>}{table('会员等级历史',data.membership_records,[['等级编码','tier_code'],['等级名称','tier_name'],['配置状态','tier_status'],['记录状态','status'],['来源','source_kind'],['开始时间','starts_at'],['结束时间','ends_at'],['审核时间','reviewed_at'],['创建时间','created_at']])}{table('用户标签',data.labels,[['标签编码','label_code'],['标签名称','label_name'],['状态','status'],['关联时间','created_at']])}{table('账户安全记录',data.security_events,[['事件类型','event_kind'],['结果','outcome'],['渠道','channel'],['时间','created_at']])}</>}
 {data.legacy?<Card title="账户与业务管理"><Alert showIcon type="warning" message="旧库预览暂不提供完整资产与关联业务资料。未读取的数据不显示为零。"/></Card>:<UserBusiness key={id} id={id} token={token} onExpired={onExpired}/>}</>}
 </section>;
}
