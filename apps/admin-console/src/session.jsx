import React,{useState,useEffect} from 'react';
import {Card,Form,Input,Button,Alert,Table,Tag,Space,Drawer,Descriptions,Spin} from 'antd';
import {api,portal,livePages} from './api.mjs';
const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':'服务暂不可用，请稍后重试';
export {Login} from './tech-login.jsx';

const stateLabel=s=>({draft:'草稿',reserved:'已预占',paid:'已支付',shipped:'已发货',received:'已收货',cancelled:'已取消',expired:'已过期'}[s]??String(s??'—'));
const riskLabels={pending:'待审核',in_review:'审核中',closed:'已归档',manual_check:'人工检查',data_inconsistency:'数据不一致',reported_issue:'报告问题',manual_triage:'人工分流',record_complete:'记录完成',duplicate_record:'重复记录'};
const riskLabel=v=>riskLabels[v]??String(v??'—');
function RiskDetail({id,token,onClose,onExpired}){
 const [data,setData]=useState(null),[error,setError]=useState('');
 useEffect(()=>{const ctrl=new AbortController();api('admin/risk-cases/detail?case_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired]);
 return <Drawer title="风险案件详情" open width={760} onClose={onClose} extra={<Button aria-label="关闭风险详情" onClick={onClose}>关闭详情</Button>}><div data-testid="risk-detail"><Alert type="info" showIcon message="行政审核记录，归档不代表业务批准、交易放行或支付确认。" style={{marginBottom:12}}/>{error?<Alert type="error" message={error}/>:!data?<Spin/>:<><Descriptions bordered size="small" column={2} items={[{key:'id',label:'案件编号',children:data.case.id},{key:'merchant',label:'商家编号',children:data.case.merchant_public_id},{key:'order',label:'订单编号',children:data.case.order_public_id},{key:'category',label:'风险分类',children:riskLabel(data.case.category)},{key:'state',label:'状态',children:riskLabel(data.case.state)},{key:'revision',label:'版本',children:data.case.revision}]}/>{data.truncated&&<Alert type="warning" message="仅显示前100条状态记录"/>}<h3>审核历史</h3><Table size="small" rowKey="id" pagination={false} dataSource={data.events} columns={[{title:'版本',dataIndex:'revision'},{title:'操作人编号',dataIndex:'actor_public_id'},{title:'原状态',dataIndex:'from_state',render:riskLabel},{title:'新状态',dataIndex:'to_state',render:riskLabel},{title:'原因',dataIndex:'reason_code',render:riskLabel},{title:'时间',dataIndex:'created_at'}]}/></>}</div></Drawer>;
}
import {MasterDetail,masterFields,masterDetailId,masterTitles} from './master-detail.jsx';
export function LiveList({page,token,onExpired,initialPage=1,initialSize=10,onOpenProduct,onOpenEditor}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[refresh,setRefresh]=useState(0);
 const [path,label]=livePages[page];
 const [selected,setSelected]=useState(null);
 const [pageNumber,setPageNumber]=useState(initialPage),[pageSize,setPageSize]=useState(initialSize),[total,setTotal]=useState(0);
 useEffect(()=>{const ctrl=new AbortController();setRows([]);setBusy(true);setError('');api(path+'?page='+pageNumber+'&page_size='+pageSize,{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted){if(!Array.isArray(d.items))throw new Error('INVALID_LIST');if(!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_TOTAL');setTotal(d.total);if(pageNumber>Math.max(1,Math.ceil(d.total/pageSize))){setPageNumber(Math.max(1,Math.ceil(d.total/pageSize)));return;}setRows(d.items);}}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});return()=>ctrl.abort();},[path,token,refresh,onExpired,pageNumber,pageSize]);
 const isOrder=path.endsWith('/orders');
 const isInventory=path.endsWith('/inventory');
 const kind=path.split('/')[1];
 const financeColumns={
 'reconciliation-drafts':[["记录编号","id"],["商家编号","merchant_public_id"],["订单编号","order_public_id"],["订单金额快照","order_amount_snapshot"],["未验证报告金额","reported_amount"],["状态","state"],["创建时间","created_at"]],
 'supply-suppliers':[["商家编号","merchant_public_id"],["供应商编号","id"],["供应商名称","supplier_name"],["状态","state"],["创建时间","created_at"]],
 'supply-mappings':[["商家编号","merchant_public_id"],["供应商名称","supplier_name"],["外部SKU","external_sku_key"],["平台SKU","sku_code"],["平台商品","product_name"],["供应商当前状态","supplier_state"],["创建时间","created_at"]],
 'supply-sync-drafts':[["商家编号","merchant_public_id"],["同步编号","id"],["供应商名称","supplier_name"],["供应商当前状态","supplier_state"],["同步状态","state"],["创建时间","created_at"]],
 'supply-audit-events':[["商家编号","merchant_public_id"],["供应商名称","supplier_name"],["操作类型","operation"],["记录时间","created_at"]],
 'risk-cases':[['案件编号','id'],['商家编号','merchant_public_id'],['订单编号','order_public_id'],['分类','category'],['状态','state'],['版本','revision'],['创建时间','created_at']],
 'risk-events':[['案件编号','case_id'],['商家编号','merchant_public_id'],['订单编号','order_public_id'],['操作人编号','actor_public_id'],['版本','revision'],['原状态','from_state'],['新状态','to_state'],['原因','reason_code'],['时间','created_at']],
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
 const master=masterFields[kind];
 const financeLabels={disabled:'已停用',supplier_create:'创建供应商',sku_map:'商品映射',sync_draft:'创建同步草稿',supplier_disable:'停用供应商',creator:'达人',checkin:'签到',browse:'浏览',share:'分享',unverified:'待验证',pending_review:'待审核',not_requested:'未申请审核',user:'用户',merchant:'商家',draft:'草稿（未执行）',dispatch:'派发意图',release:'释放意图',ownership:'确权意图',redeem:'核销意图',destroy:'销毁意图'};
 const columns=master?master.map(([title,dataIndex])=>({title,dataIndex,render:v=>String(v??'—')})):finance?finance.map(([title,dataIndex])=>({title,dataIndex,render:v=>kind.startsWith('risk-')&&['category','state','from_state','to_state','reason_code'].includes(dataIndex)?riskLabel(v):['owner_type','state','supplier_state','operation','event_kind','kind','review_state','creator_kind'].includes(dataIndex)?(financeLabels[v]??String(v)):['status','product_status'].includes(dataIndex)?(Number(v)===1?'启用':Number(v)===0?'未启用':String(v)):String(v??'—')})):isInventory?[...(portal==='admin'?[{title:'商家',dataIndex:'merchant_name'}]:[]),{title:'门店',dataIndex:'store_name'},{title:'商品',dataIndex:'product_name'},{title:'SKU',dataIndex:'sku_code'},{title:'库存总量',dataIndex:'quantity'},{title:'预占数量',dataIndex:'reserved_quantity'},{title:'可用数量',dataIndex:'available_quantity'}]:isOrder?[{title:'订单编号',dataIndex:'public_id'},...(portal==='admin'?[{title:'商家',dataIndex:'merchant_name'}]:[]),{title:'订单金额',dataIndex:'total_amount'},{title:'创建时间',dataIndex:'created_at'}]:path==='admin/users'?[{title:'用户编号',dataIndex:'public_id'},{title:'创建时间',dataIndex:'created_at'}]:[{title:'编号',dataIndex:portal==='admin'?'public_id':'id'},{title:'名称',dataIndex:'name'}];
 if(!finance&&!isInventory)columns.push({title:'状态',dataIndex:'status',render:s=><Tag color={!isOrder&&Number(s)===1?'green':'default'}>{isOrder?(stateLabel(s)):Number(s)===1?'启用':'其他状态'}</Tag>});
 if(master)columns.push({title:'操作',key:'master-detail',render:(_,r)=><Button type="link" aria-label={'查看'+masterTitles[kind]+'详情 '+masterDetailId(kind,r)} onClick={()=>kind==='products'?onOpenProduct(masterDetailId(kind,r),pageNumber,pageSize):setSelected(masterDetailId(kind,r))}>查看详情</Button>});
 if(kind==='risk-cases')columns.push({title:'详情',key:'risk-detail',render:(_,r)=><Button type="link" aria-label={'查看风险详情 '+r.order_public_id} onClick={()=>setSelected(r.id)}>查看详情</Button>});
 return <Card title={label} extra={<Space><Tag color="green">真实 API · 只读</Tag>{kind==='products'&&onOpenEditor&&<><Button onClick={()=>onOpenEditor('new',null,null,pageNumber,pageSize)}>新增商品</Button><Button onClick={()=>onOpenEditor('drafts',null,null,pageNumber,pageSize)}>商品草稿</Button></>}<Button aria-label="刷新" autoInsertSpace={false} onClick={()=>setRefresh(x=>x+1)} disabled={busy}>刷新</Button></Space>}>{error&&<Alert type="error" message={error} showIcon/>}{finance&&<Alert type="info" showIcon message={kind==='reconciliation-drafts'?'仅为未验证对账草稿，金额为订单快照及报告值，未核验币种或支付渠道；即使金额一致也不代表到账、付款确认、结算或可提现。':kind.startsWith('supply-')?'供应链内部档案、映射、同步草稿和操作记录，仅供查询；不代表真实采购、同步成功、库存变更或支付。':kind.startsWith('risk-')?'人工行政审核，只读；归档不代表批准交易、付款或券放行。':kind.startsWith('video-')?'仅为视频元数据和审核草稿，不代表已上传、已发布、商品可售、真实流量或分佣。':['tasks','task-submissions','ad-placements','ad-reviews','ad-content','ad-view-reports'].includes(kind)?'任务及广告仅为草稿、待审核或待验证记录，不代表有效完成、真实曝光、投放、计费或奖励。':['rank-definitions','rank-reviews','concession-drafts','tip-intents'].includes(kind)?'仅为审核准备草稿，不代表正式配置、晋升、打赏或奖励。':['providers','regions','teams'].includes(kind)?'真实基础数据，只读；编辑、完整归属与审核流程待开发。':kind.startsWith('voucher-')?'代金券仅为账户及计划草稿，不代表正式发放、核销或可兑换金额。':'内部整数单位，非现金金额；正式业务入账规则待确认。'} style={{marginBottom:12}}/>}<Table scroll={finance||master?{x:'max-content'}:undefined} rowKey={r=>r.public_id??r.id} loading={busy} columns={columns} dataSource={rows} pagination={false}/><Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {pageNumber} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||pageNumber===1} onClick={()=>setPageNumber(n=>n-1)}>上一页</Button><Button aria-label="下一页" disabled={busy||pageNumber>=Math.min(10000,Math.ceil(total/pageSize))} onClick={()=>setPageNumber(n=>n+1)}>下一页</Button><label>每页 <select aria-label="每页条数" value={pageSize} disabled={busy} onChange={e=>{setPageSize(Number(e.target.value));setPageNumber(1);}}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space><p className="muted">服务端分页 · 只读查询（最多每页100条，最多10000页）。</p>{selected&&(master?<MasterDetail kind={kind} id={selected} token={token} onClose={()=>setSelected(null)} onExpired={onExpired}/>:kind==='risk-cases'?<RiskDetail id={selected} token={token} onClose={()=>setSelected(null)} onExpired={onExpired}/>:null)}</Card>;
}
