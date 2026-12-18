import React,{useState,useEffect} from 'react';
import {Card,Form,Input,Button,Alert,Table,Tag,Space,Drawer,Descriptions,Spin} from 'antd';
import {api,portal,livePages} from './api.mjs';
const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':'服务暂不可用，请稍后重试';
export function Login({title,onLogin}){
 const [busy,setBusy]=useState(false),[error,setError]=useState('');
 async function submit(values){setBusy(true);setError('');let token;try{const data=await api('auth/login',{body:{...values,portal}});token=data.access_token;if(typeof token!=='string'||! /^[a-f0-9]{64}$/.test(token))throw new Error('INVALID_TOKEN');const me=await api('auth/me',{token});if(me.portal!==portal)throw new Error('WRONG_PORTAL');onLogin({token,me});}catch(e){if(token)await api('auth/logout',{token,body:{}}).catch(()=>{});setError(messageFor(e));}finally{setBusy(false);}}
 return <main className="login-wrap"><Card className="login-card"><h1>价值电商平台</h1><p>{title} · 账户登录</p>{error&&<Alert type="error" showIcon message={error} role="alert"/>}<Form layout="vertical" onFinish={submit} requiredMark={false}><Form.Item label="账号" name="login" rules={[{required:true}]}><Input autoComplete="username" maxLength={100}/></Form.Item><Form.Item label="密码" name="password" rules={[{required:true}]}><Input.Password autoComplete="current-password" maxLength={72}/></Form.Item>{portal==='merchant'&&<Form.Item label="商家编号" name="merchant" rules={[{required:true}]}><Input maxLength={36}/></Form.Item>}<Button type="primary" htmlType="submit" aria-label="登录" autoInsertSpace={false} block loading={busy}>登录</Button></Form><p className="muted">使用已授权的账户。经营总览仅显示已授权的记录统计。</p></Card></main>;
}
const stateLabel=s=>({draft:'草稿',reserved:'已预占',paid:'已支付',shipped:'已发货',received:'已收货',cancelled:'已取消',expired:'已过期'}[s]??String(s??'—'));
export function LiveList({page,token,onExpired,initialPage=1,initialSize=10,onOpenProduct,onOpenOrder,draftEnabled,onOpenEditor}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[refresh,setRefresh]=useState(0);
 const [path,label]=livePages[page];
 const [pageNumber,setPageNumber]=useState(initialPage),[pageSize,setPageSize]=useState(initialSize),[total,setTotal]=useState(0);
 const [legacy,setLegacy]=useState(false);
 const [orderStatus,setOrderStatus]=useState('');
 const isProduct=path==='merchant/products';
 const isOrder=path.endsWith('/orders');
 useEffect(()=>{const ctrl=new AbortController();setRows([]);setBusy(true);setError('');
 const q='?page='+pageNumber+'&page_size='+pageSize+(isOrder&&orderStatus?'&status='+encodeURIComponent(orderStatus):'');
 (async()=>{if(!isProduct)return api(path+q,{token,signal:ctrl.signal});try{const d=await api(path+'/v2'+q,{token,signal:ctrl.signal});if(!ctrl.signal.aborted)setLegacy(false);return d;}catch(e){if(e.status!==503||ctrl.signal.aborted)throw e;const d=await api(path+q,{token,signal:ctrl.signal});if(!ctrl.signal.aborted)setLegacy(true);return d;}})().then(d=>{if(!ctrl.signal.aborted){if(!Array.isArray(d.items))throw new Error('INVALID_LIST');if(!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_TOTAL');setTotal(d.total);if(pageNumber>Math.max(1,Math.ceil(d.total/pageSize))){setPageNumber(Math.max(1,Math.ceil(d.total/pageSize)));return;}setRows(d.items);}}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});return()=>ctrl.abort();},[path,token,refresh,onExpired,pageNumber,pageSize,isProduct,isOrder,orderStatus]);

 const isInventory=path.endsWith('/inventory');
 const kind=path.split('/')[1];
 const financeColumns={
 'reconciliation-drafts':[["记录编号","id"],["商家编号","merchant_public_id"],["订单编号","order_public_id"],["订单金额快照","order_amount_snapshot"],["未验证报告金额","reported_amount"],["状态","state"],["创建时间","created_at"]],
 'supply-suppliers':[["商家编号","merchant_public_id"],["供应商编号","id"],["供应商名称","supplier_name"],["状态","state"],["创建时间","created_at"]],
 'supply-mappings':[["商家编号","merchant_public_id"],["供应商名称","supplier_name"],["外部SKU","external_sku_key"],["平台SKU","sku_code"],["平台商品","product_name"],["供应商当前状态","supplier_state"],["创建时间","created_at"]],
 'supply-sync-drafts':[["商家编号","merchant_public_id"],["同步编号","id"],["供应商名称","supplier_name"],["供应商当前状态","supplier_state"],["同步状态","state"],["创建时间","created_at"]],
 'supply-audit-events':[["商家编号","merchant_public_id"],["供应商名称","supplier_name"],["操作类型","operation"],["记录时间","created_at"]],
 'video-content':[["商家编号","merchant_public_id"],["内容编号","content_key"],["创作者类型","creator_kind"],["版本数量","version_count"],["内容状态","state"],["创建时间","created_at"]],
 'video-versions':[["商家编号","merchant_public_id"],["内容编号","content_key"],["版本","version_key"],["标题","title"],["创作者类型","creator_kind"],["版本状态","state"],["审核状态","review_state"],["创建时间","created_at"]],
 'video-products':[["商家编号","merchant_public_id"],["内容编号","content_key"],["版本","version_key"],["视频标题","title"],["关联商品","product_name"],["商品当前状态","product_status"]],
 'video-reviews':[["商家编号","merchant_public_id"],["内容编号","content_key"],["版本","version_key"],["标题","title"],["审核状态","state"],["申请时间","created_at"]],
 'tasks':[["任务编号","task_key"],["任务类型","kind"],["名称","title"],["状态","state"],["创建时间","created_at"]],
 'task-submissions':[["任务名称","title"],["类型","kind"],["用户编号","user_public_id"],["验证状态","state"],["提交时间","created_at"]],
 'ad-placements':[["广告位编号","placement_key"],["广告位名称","title"],["状态","state"],["创建时间","created_at"]],
 'ad-reviews':[["商家编号","merchant_public_id"],["内容名称","title"],["版本","version_key"],["广告位","placement_title"],["审核状态","state"],["申请时间","created_at"]],
 'ad-content':[["商家编号","merchant_public_id"],["内容名称","title"],["版本","version_key"],["广告位","placement_title"],["内容状态","state"],["审核状态","review_state"],["创建时间","created_at"]],
 'ad-view-reports':[["商家编号","merchant_public_id"],["内容名称","title"],["版本","version_key"],["验证状态","state"],["记录时间","created_at"]],
 'providers':[["服务商编号","id"],["用户编号","user_public_id"],["状态","status"],["关联区域数","region_count"],["团队数","team_count"]],
 'regions':[["区域编码","code"],["区域名称","name"],["层级","level"],["上级区域","parent_code"]],
 'teams':[["团队名称","name"],["服务商用户编号","provider_public_id"],["上级团队","parent_name"],["成员数","member_count"]],
 'rank-definitions':[["版本","version_key"],["序号","ordinal"],["职衔","label"],["状态","state"],["创建时间","created_at"]],
 'rank-reviews':[["申请用户","user_public_id"],["版本","version_key"],["目标职级","label"],["序号","ordinal"],["状态","state"],["创建时间","created_at"]],
 'concession-drafts':[["商家编号","merchant_public_id"],["版本","version_key"],["状态","state"],["创建时间","created_at"]],
 'tip-intents':[["商家编号","merchant_public_id"],["订单编号","order_public_id"],["配置版本","version_key"],["状态","state"],["创建时间","created_at"]],
 'contribution-accounts':[['账户编号','account_id'],['主体类型','owner_type'],['主体编号','owner_public_id'],['余额（内部单位）','balance_units'],['版本','revision'],['创建时间','created_at']],
 'contribution-entries':[['账户编号','account_id'],['主体编号','owner_public_id'],['版本','revision'],['变动（内部单位）','delta_units'],['变动前','before_units'],['变动后','after_units'],['记录时间','created_at']],
 'voucher-accounts':[['账户编号','account_id'],['主体类型','owner_type'],['主体编号','owner_public_id'],['余额（内部单位）','balance_units'],['创建时间','created_at']],
 'voucher-batches':[['批次编号','batch_key'],['计划数量','planned_units'],['已分配计划量','allocated_units'],['状态','state'],['创建时间','created_at']],
 'voucher-intents':[['账户编号','account_id'],['主体编号','owner_public_id'],['意图类型','event_kind'],['计划数量','planned_units'],['状态','state'],['创建时间','created_at']]
 };
 const finance=financeColumns[kind];
 const financeLabels={disabled:'已停用',supplier_create:'创建供应商',sku_map:'商品映射',sync_draft:'创建同步草稿',supplier_disable:'停用供应商',creator:'达人',checkin:'签到',browse:'浏览',share:'分享',unverified:'待验证',pending_review:'待审核',not_requested:'未申请审核',user:'用户',merchant:'商家',draft:'草稿（未执行）',dispatch:'派发意图',release:'释放意图',ownership:'确权意图',redeem:'核销意图',destroy:'销毁意图'};
 const columns=finance?finance.map(([title,dataIndex])=>({title,dataIndex,render:v=>['owner_type','state','supplier_state','operation','event_kind','kind','review_state','creator_kind'].includes(dataIndex)?(financeLabels[v]??String(v)):['status','product_status'].includes(dataIndex)?(Number(v)===1?'启用':Number(v)===0?'未启用':String(v)):String(v??'—')})):isInventory?[...(portal==='admin'?[{title:'商家',dataIndex:'merchant_name'}]:[]),{title:'门店',dataIndex:'store_name'},{title:'商品',dataIndex:'product_name'},{title:'SKU',dataIndex:'sku_code'},{title:'库存总量',dataIndex:'quantity'},{title:'预占数量',dataIndex:'reserved_quantity'},{title:'可用数量',dataIndex:'available_quantity'}]:isOrder?[{title:'订单编号',dataIndex:'public_id'},...(portal==='admin'?[{title:'商家',dataIndex:'merchant_name'}]:[]),{title:'订单金额',dataIndex:'total_amount'},{title:'创建时间',dataIndex:'created_at'}]:path==='admin/users'?[{title:'用户编号',dataIndex:'public_id'},{title:'创建时间',dataIndex:'created_at'}]:[{title:'编号',dataIndex:portal==='admin'?'public_id':'id'},{title:'名称',dataIndex:'name'}];
 if(!finance&&!isInventory)columns.push({title:'状态',dataIndex:'status',render:s=><Tag color={!isOrder&&Number(s)===1?'green':'default'}>{isOrder?(stateLabel(s)):Number(s)===1?'启用':'其他状态'}</Tag>});
 if(isProduct){
  if(!legacy)columns.push({title:'SPU编码',dataIndex:'spu_code',render:v=>String(v??'—')},{title:'商家分类',dataIndex:'category_name',render:v=>String(v??'—')},{title:'平台三级分类',dataIndex:'platform_category_name',render:v=>String(v??'—')},{title:'品牌',dataIndex:'catalog_brand_name',render:v=>String(v??'—')});
  columns.push({title:'操作',key:'product-detail',render:(_,r)=><Button type="link" aria-label={'查看商品详情 '+r.id} onClick={()=>onOpenProduct(r.id,pageNumber,pageSize)}>查看详情</Button>});
 }
 if(isOrder)columns.push({title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'查看详情 '+r.public_id} onClick={()=>onOpenOrder(r.public_id,pageNumber,pageSize)}>查看详情</Button>});
 return <Card title={label} extra={<Space wrap><Tag color="green">真实 API · 只读</Tag>{isProduct&&<><Button disabled={!draftEnabled} onClick={()=>onOpenEditor('new',null,pageNumber,pageSize)}>新增商品草稿</Button><Button disabled={!draftEnabled} onClick={()=>onOpenEditor('drafts',null,pageNumber,pageSize)}>商品草稿列表</Button></>}<Button aria-label="刷新" autoInsertSpace={false} onClick={()=>setRefresh(x=>x+1)} disabled={busy}>刷新</Button></Space>}>{error&&<Alert type="error" message={error} showIcon/>}{isProduct&&!draftEnabled&&<Alert type="info" message="商家商品草稿暂不可用或未获授权"/>}{isProduct&&legacy&&<Alert type="warning" showIcon message="V2扩展资料暂不可用，当前显示旧版基础商品列表。"/>}{isOrder&&<Space wrap style={{marginBottom:12}}><label>状态筛选 <select aria-label="订单状态筛选" value={orderStatus} disabled={busy} onChange={e=>{setOrderStatus(e.target.value);setPageNumber(1);}}>{['','draft','reserved','paid','shipped','received','cancelled','expired'].map(s=><option key={s||'all'} value={s}>{s?stateLabel(s):'全部'}</option>)}</select></label></Space>}{finance&&<Alert type="info" showIcon message={kind==='reconciliation-drafts'?'仅为未验证对账草稿，金额为订单快照及报告值，未核验币种或支付渠道；即使金额一致也不代表到账、付款确认、结算或可提现。':kind.startsWith('supply-')?'供应链内部档案、映射、同步草稿和操作记录，仅供查询；不代表真实采购、同步成功、库存变更或支付。':kind.startsWith('video-')?'仅为视频元数据和审核草稿，不代表已上传、已发布、商品可售、真实流量或分佣。':['tasks','task-submissions','ad-placements','ad-reviews','ad-content','ad-view-reports'].includes(kind)?'任务及广告仅为草稿、待审核或待验证记录，不代表有效完成、真实曝光、投放、计费或奖励。':['rank-definitions','rank-reviews','concession-drafts','tip-intents'].includes(kind)?'仅为审核准备草稿，不代表正式配置、晋升、打赏或奖励。':['providers','regions','teams'].includes(kind)?'真实基础数据，只读；编辑、完整归属与审核流程待开发。':kind.startsWith('voucher-')?'代金券仅为账户及计划草稿，不代表正式发放、核销或可兑换金额。':'内部整数单位，非现金金额；正式业务入账规则待确认。'} style={{marginBottom:12}}/>}<Table scroll={finance||isProduct||isOrder?{x:'max-content'}:undefined} rowKey={r=>r.public_id??r.id} loading={busy} columns={columns} dataSource={rows} pagination={false}/><Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {pageNumber} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||pageNumber===1} onClick={()=>setPageNumber(n=>n-1)}>上一页</Button><Button aria-label="下一页" disabled={busy||pageNumber>=Math.min(10000,Math.ceil(total/pageSize))} onClick={()=>setPageNumber(n=>n+1)}>下一页</Button><label>每页 <select aria-label="每页条数" value={pageSize} disabled={busy} onChange={e=>{setPageSize(Number(e.target.value));setPageNumber(1);}}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space><p className="muted">服务端分页 · 只读查询（最多每页100条，最多10000页）。</p></Card>;
}
