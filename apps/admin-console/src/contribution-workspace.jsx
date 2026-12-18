import React,{useCallback,useEffect,useState} from 'react';
import {Alert,Button,Card,Descriptions,Space,Spin,Table,Tag} from 'antd';
import {api} from './api.mjs';
import {parseContributionRoute,contributionRoute} from './ledger-route.mjs';

const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':e.status===503?'贡献值资料暂不可用':'服务暂不可用，请稍后重试';
const ownerLabel=v=>({user:'用户',merchant:'商家'}[v]??String(v??'—'));
const OWNER_OPTS=['','user','merchant'];

export function ContributionWorkspace({token,onExpired,portal='admin'}){
 const [route,setRoute]=useState(()=>parseContributionRoute(location.hash)||{id:null,page:1,size:10,owner_type:''});
 const go=useCallback((next,replace=false)=>{history[replace?'replaceState':'pushState'](null,'',next);setRoute(parseContributionRoute(location.hash)||{id:null,page:1,size:10,owner_type:''});},[]);
 useEffect(()=>{if(!parseContributionRoute(location.hash))go(contributionRoute(null,1,10,''),true);const sync=()=>setRoute(parseContributionRoute(location.hash)||{id:null,page:1,size:10,owner_type:''});window.addEventListener('hashchange',sync);window.addEventListener('popstate',sync);return()=>{window.removeEventListener('hashchange',sync);window.removeEventListener('popstate',sync);};},[go]);
 if(route.invalid)return <Card title="贡献值账户"><Alert type="error" showIcon message="账户编号无效"/><Button aria-label="返回账户列表" onClick={()=>go(contributionRoute(null,route.page,route.size,route.owner_type))}>返回列表</Button></Card>;
 if(route.id)return <AccountDetail id={route.id} token={token} onExpired={onExpired} portal={portal} onBack={()=>go(contributionRoute(null,route.page,route.size,route.owner_type))}/>;
 return <AccountList route={route} token={token} onExpired={onExpired} portal={portal} onOpen={(id,page,size,owner)=>go(contributionRoute(id,page,size,owner))} onPage={(page,size,owner)=>go(contributionRoute(null,page,size,owner),true)}/>;
}

function AccountList({route,token,onExpired,portal,onOpen,onPage}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 const page=route?.page||1,size=route?.size||10,owner=route?.owner_type||'';
 useEffect(()=>{const ctrl=new AbortController();setBusy(true);setError('');
  const q=portal+'/contribution-accounts?page='+page+'&page_size='+size+(portal==='admin'&&owner?'&owner_type='+encodeURIComponent(owner):'');
  api(q,{token,signal:ctrl.signal}).then(d=>{if(ctrl.signal.aborted)return;if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');setTotal(d.total);setRows(d.items);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});
  return()=>ctrl.abort();},[token,page,size,owner,refresh,onExpired,portal]);
 const columns=[{title:'账户编号',dataIndex:'account_id'},{title:'主体类型',dataIndex:'owner_type',render:ownerLabel},{title:'主体编号',dataIndex:'owner_public_id'},{title:'余额（内部单位）',dataIndex:'balance_units'},{title:'版本',dataIndex:'revision'},{title:'创建时间',dataIndex:'created_at'},{title:'操作',key:'detail',render:(_,r)=><Button type="link" aria-label={'查看贡献值账户 '+r.account_id} onClick={()=>onOpen(r.account_id,page,size,owner)}>查看详情</Button>}];
 return <Card title="贡献值账户" extra={<Space><Tag color="green">真实 API</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}>
  <Alert type="info" showIcon style={{marginBottom:12}} message="内部整数单位，非现金。不代表可兑换、可提现或已执行奖励。"/>
  {portal==='admin'&&<Space wrap style={{marginBottom:12}}><label>主体筛选 <select aria-label="贡献值主体筛选" value={owner} disabled={busy} onChange={e=>onPage(1,size,e.target.value)}>{OWNER_OPTS.map(s=><option key={s||'all'} value={s}>{s?ownerLabel(s):'全部'}</option>)}</select></label></Space>}
  {error&&<Alert type="error" showIcon message={error}/>}
  <Table scroll={{x:'max-content'}} rowKey="account_id" loading={busy} columns={columns} dataSource={rows} pagination={false}/>
  <Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>onPage(page-1,size,owner)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size)||1)} onClick={()=>onPage(page+1,size,owner)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>onPage(1,Number(e.target.value),owner)}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space>
 </Card>;
}

function AccountDetail({id,token,onExpired,portal,onBack}){
 const [data,setData]=useState(null),[error,setError]=useState('');
 useEffect(()=>{const ctrl=new AbortController();api(portal+'/contribution-accounts/detail?account_id='+encodeURIComponent(id),{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted)setData(d);}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}});return()=>ctrl.abort();},[id,token,onExpired,portal]);
 return <Card title="贡献值账户详情" extra={<Button aria-label="返回账户列表" onClick={onBack}>返回列表</Button>} data-testid="contribution-detail">
  <Alert type="info" showIcon style={{marginBottom:12}} message="只读技术账本。funds_executable / cash_convertible 恒为否；不开放入账写入。"/>
  {error?<Alert type="error" message={error}/>:!data?<Spin/>:<>
   <Descriptions bordered size="small" column={2} items={[
    {key:'id',label:'账户编号',children:data.account.account_id},{key:'owner',label:'主体',children:ownerLabel(data.account.owner_type)+' · '+data.account.owner_public_id},
    {key:'balance',label:'余额（内部单位）',children:data.account.balance_units},{key:'revision',label:'版本',children:data.account.revision},
    {key:'exec',label:'可执行资金',children:data.funds_executable?'是':'否'},{key:'cash',label:'可兑现金',children:data.cash_convertible?'是':'否'}
   ]}/>
   {data.truncated&&<Alert type="warning" style={{marginTop:12}} message="部分流水未显示（最多100条）"/>}
   <h3>最近流水</h3>
   <Table size="small" rowKey="id" pagination={false} dataSource={data.entries} columns={[{title:'版本',dataIndex:'revision'},{title:'变动',dataIndex:'delta_units'},{title:'变动前',dataIndex:'before_units'},{title:'变动后',dataIndex:'after_units'},{title:'时间',dataIndex:'created_at'}]} locale={{emptyText:'暂无流水'}}/>
  </>}
 </Card>;
}
