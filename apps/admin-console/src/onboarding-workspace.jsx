import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Input,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {parseOnboardingRoute,onboardingRoute} from './onboarding-route.mjs';

const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':e.status===503?'入驻资料暂不可用':'服务暂不可用，请稍后重试';
const statusLabels={draft:'草稿',submitted:'待审核',approved:'已通过',rejected:'已拒绝'};
const label=v=>statusLabels[v]??String(v??'—');
const STATUS_OPTS=['','submitted','approved','rejected','draft'];

export function OnboardingWorkspace({token,onExpired}){
 const [route,setRoute]=useState(()=>parseOnboardingRoute(location.hash)||{id:null,page:1,size:10,status:''});
 const go=useCallback((next,replace=false)=>{history[replace?'replaceState':'pushState'](null,'',next);setRoute(parseOnboardingRoute(location.hash)||{id:null,page:1,size:10,status:''});},[]);
 useEffect(()=>{if(!parseOnboardingRoute(location.hash))go(onboardingRoute(null,1,10,''),true);const sync=()=>setRoute(parseOnboardingRoute(location.hash)||{id:null,page:1,size:10,status:''});window.addEventListener('hashchange',sync);window.addEventListener('popstate',sync);return()=>{window.removeEventListener('hashchange',sync);window.removeEventListener('popstate',sync);};},[go]);
 if(route.invalid)return <Card title="入驻审核"><Alert type="error" showIcon message="申请编号无效"/><Button aria-label="返回入驻列表" onClick={()=>go(onboardingRoute(null,route.page,route.size,route.status))}>返回列表</Button></Card>;
 if(route.id)return <OnboardingDetail id={route.id} page={route.page} size={route.size} status={route.status} token={token} onExpired={onExpired} onBack={()=>go(onboardingRoute(null,route.page,route.size,route.status))} onReviewed={()=>go(onboardingRoute(route.id,route.page,route.size,route.status),true)}/>;
 return <OnboardingList route={route} token={token} onExpired={onExpired} onOpen={(id,page,size,status)=>go(onboardingRoute(id,page,size,status))} onPage={(page,size,status)=>go(onboardingRoute(null,page,size,status),true)}/>;
}

function OnboardingList({route,token,onExpired,onOpen,onPage}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 const page=route?.page||1,size=route?.size||10,status=route?.status||'';
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  const q='admin/merchant-onboarding-requests?page='+page+'&page_size='+size+(status?'&review_status='+encodeURIComponent(status):'');
  api(q,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,status,refresh,onExpired]);
 const columns=[{title:'申请编号',dataIndex:'id'},{title:'商家编号',dataIndex:'merchant_public_id'},{title:'商家名称',dataIndex:'merchant_name'},{title:'登记主体',dataIndex:'legal_name'},{title:'类型',dataIndex:'merchant_kind'},{title:'审核状态',dataIndex:'review_status',render:label},{title:'材料数',dataIndex:'document_count'},{title:'提交时间',dataIndex:'submitted_at'},{title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'查看入驻详情 '+r.id} onClick={()=>onOpen(r.id,page,size,status)}>查看详情</Button>}];
 return <Card title="入驻审核" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="正式入驻审核：通过后启用商家主体与审核状态；不开放结算打款、资金账户或私有材料原文下载。"/>
  <Space wrap style={{marginBottom:12}}><label>状态筛选 <select aria-label="入驻审核状态筛选" value={status} disabled={busy} onChange={e=>onPage(1,size,e.target.value)}>{STATUS_OPTS.map(s=><option key={s||'all'} value={s}>{s?label(s):'全部'}</option>)}</select></label></Space>
  {error&&<Alert type="error" showIcon message={error}/>}
  <Table scroll={{x:'max-content'}} rowKey="id" loading={busy} columns={columns} dataSource={rows} pagination={false}/>
  <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size,status)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size,status)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value),status)}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
 </Card>;
}

function OnboardingDetail({id,page,size,status,token,onExpired,onBack,onReviewed}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[busy,setBusy]=useState(false),[reason,setReason]=useState(''),[actionError,setActionError]=useState('');
 const load=useCallback(()=>{const ctrl=new AbortController();api('admin/merchant-onboarding-requests/detail?request_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired]);
 useEffect(()=>load(),[load]);
 async function decide(decision){
  setBusy(true);setActionError('');
  try{
   await api('admin/merchant-onboarding-requests/review',{token,body:{request_id:id,decision,reason_code:decision==='approved'?'platform_approve':'platform_reject',review_reason:reason.trim()||undefined}});
   setData(null);onReviewed();load();
  }catch(e){setActionError(messageFor(e));if(e.status===401||e.status===403)onExpired();}
  finally{setBusy(false);}
 }
 return <Card title="入驻申请详情" extra={<Button aria-label="返回入驻列表" onClick={onBack}>返回列表</Button>} data-testid="onboarding-detail">
  <Alert type="info" showIcon style={{marginBottom:12}} message="审核通过仅更新入驻与商家审核状态并启用商家；结算就绪、资金操作与私有材料下载保持关闭。"/>
  {error?<Alert type="error" message={error}/>:!data?<Spin/>:<>
   <Descriptions bordered size="small" column={2} items={[
    {key:'id',label:'申请编号',children:data.request.id},{key:'merchant',label:'商家编号',children:data.request.merchant_public_id},
    {key:'name',label:'商家名称',children:data.request.merchant_name},{key:'legal',label:'登记主体',children:data.request.legal_name},
    {key:'kind',label:'类型',children:data.request.merchant_kind||'—'},{key:'status',label:'申请状态',children:label(data.request.review_status)},
    {key:'mstatus',label:'商家状态',children:String(data.request.merchant_status)},{key:'mreview',label:'商家审核状态',children:label(data.request.merchant_review_status)},
    {key:'contact',label:'联系人',children:data.request.contact_name||'—'},{key:'phone',label:'电话（脱敏）',children:data.request.contact_phone_masked||'—'},
    {key:'addr',label:'经营地址',children:data.request.business_address||'—'},{key:'applicant',label:'申请人',children:data.request.applicant_public_id},
    {key:'reviewer',label:'审核人',children:data.request.reviewer_public_id||'—'},{key:'submitted',label:'提交时间',children:data.request.submitted_at||'—'},
    {key:'reviewed',label:'审核时间',children:data.request.reviewed_at||'—'},{key:'reason',label:'审核说明',children:data.request.review_reason||'—'}
   ]}/>
   {data.truncated&&<Alert type="warning" style={{marginTop:12}} message="部分材料未显示（最多100条）"/>}
   <h3>资质材料元数据</h3>
   <Table size="small" rowKey="id" pagination={false} dataSource={data.documents} columns={[{title:'类型',dataIndex:'document_kind'},{title:'材料状态',dataIndex:'review_status',render:label},{title:'有效期',dataIndex:'valid_until'},{title:'已登记对象',dataIndex:'has_object',render:v=>v?'是':'否'},{title:'登记时间',dataIndex:'created_at'}]} locale={{emptyText:'暂无材料登记'}}/>
   {data.request.review_status==='submitted'&&<Card size="small" style={{marginTop:16}} title="平台审核">
    <Space direction="vertical" style={{width:'100%'}}>
     <label>审核说明（可选）<Input.TextArea aria-label="入驻审核说明" rows={3} maxLength={500} value={reason} onChange={e=>setReason(e.target.value)}/></label>
     {actionError&&<Alert type="error" showIcon message={actionError}/>}
     <Space wrap>
      <Button type="primary" disabled={busy} aria-label="通过入驻申请" onClick={()=>decide('approved')}>通过</Button>
      <Button danger disabled={busy} aria-label="拒绝入驻申请" onClick={()=>decide('rejected')}>拒绝</Button>
     </Space>
    </Space>
   </Card>}
  </>}
 </Card>;
}
