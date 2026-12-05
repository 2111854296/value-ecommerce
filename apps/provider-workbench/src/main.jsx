import React,{useState,useCallback,useEffect} from 'react';
import {createRoot} from 'react-dom/client';
import {Alert,Avatar,Breadcrumb,Button,Card,ConfigProvider,Form,Input,Layout,Menu,Space,Table,Tag} from 'antd';
import {ApartmentOutlined,DashboardOutlined,MenuFoldOutlined,MenuUnfoldOutlined,TeamOutlined,UserOutlined} from '@ant-design/icons';
import {api,portal} from './api.mjs';
import {allowedMenus} from './menu.mjs';
import './style.css';
const {Sider,Header,Content}=Layout;
const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':'服务暂不可用，请稍后重试';
function Login({onLogin}){
 const [busy,setBusy]=useState(false),[error,setError]=useState('');
 async function submit(values){setBusy(true);setError('');let token;try{
   const data=await api('auth/login',{body:{...values,portal}});token=data.access_token;
   if(typeof token!=='string'||! /^[a-f0-9]{64}$/.test(token))throw new Error('INVALID_TOKEN');
   const me=await api('auth/me',{token});
   if(me.portal!==portal||!Array.isArray(me.permissions))throw new Error('WRONG_PORTAL');
   onLogin({token,me});
 }catch(e){if(token)await api('auth/logout',{token,body:{}}).catch(()=>{});setError(messageFor(e));}finally{setBusy(false);}}
 return <main className="login-wrap"><Card className="login-card"><h1>价值电商平台</h1><p>服务商工作台 · 独立登录</p>{error&&<Alert role="alert" type="error" showIcon message={error}/>}<Form layout="vertical" onFinish={submit} requiredMark={false}><Form.Item label="账号" name="login" rules={[{required:true}]}><Input autoComplete="username" maxLength={100}/></Form.Item><Form.Item label="密码" name="password" rules={[{required:true}]}><Input.Password autoComplete="current-password" maxLength={72}/></Form.Item><Button type="primary" htmlType="submit" aria-label="登录" autoInsertSpace={false} block loading={busy}>登录</Button></Form><p className="muted">仅已授权且启用的服务商账户可访问。</p></Card></main>;
}
function Overview(){return <><div className="head"><div><h1>服务商工作台</h1><p>区域与团队基础管理</p></div><Tag color="blue">只读基础版</Tag></div><Alert type="info" showIcon message="仅显示当前授权范围。职级、业绩、收益、人员权限及正式功能矩阵待确认；本页不展示虚构经营数据。"/><Card style={{marginTop:16}} title="已接入功能">通过左侧菜单查询已分配区域和本服务商团队。当前不支持写入、扩展区域或结算。</Card></>;}
const fields={regions:[['区域编码','code'],['区域名称','name'],['层级','level']],teams:[['团队名称','name'],['上级团队','parent_name']]};
function ScopedList({entry,token,onExpired}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[page,setPage]=useState(1),[size,setSize]=useState(10),[total,setTotal]=useState(0),[refresh,setRefresh]=useState(0);
 useEffect(()=>{const ctrl=new AbortController();setRows([]);setBusy(true);setError('');api(entry.path+'?page='+page+'&page_size='+size,{token,signal:ctrl.signal}).then(d=>{
  if(ctrl.signal.aborted)return;
  if(!Array.isArray(d.items)||!Number.isSafeInteger(d.total)||d.total<0)throw new Error('INVALID_LIST');
  setTotal(d.total);if(page>Math.max(1,Math.ceil(d.total/size))){setPage(Math.max(1,Math.ceil(d.total/size)));return;}setRows(d.items);
 }).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});return()=>ctrl.abort();},[entry.path,token,onExpired,page,size,refresh]);
 return <Card title={entry.label} extra={<Space><Tag color="green">真实 API · 只读</Tag><Button aria-label="刷新" autoInsertSpace={false} disabled={busy} onClick={()=>setRefresh(x=>x+1)}>刷新</Button></Space>}><Alert className="provider-notice" type="info" showIcon message={entry.key==='regions'?'仅明确分配的区域，不自动扩大到下级区域。':'仅当前服务商自身团队，不包含成员个人资料或其他服务商。'}/>{error&&<Alert role="alert" type="error" message={error}/>}<Table rowKey="id" loading={busy} columns={fields[entry.key].map(([title,dataIndex])=>({title,dataIndex,render:v=>String(v??'—')}))} dataSource={rows} pagination={false} scroll={{x:'max-content'}}/><Space wrap style={{marginTop:16}}><span data-testid="page-summary">第 {page} 页 · 共 {total} 条</span><Button aria-label="上一页" disabled={busy||page===1} onClick={()=>setPage(n=>n-1)}>上一页</Button><Button aria-label="下一页" disabled={busy||page>=Math.min(10000,Math.ceil(total/size))} onClick={()=>setPage(n=>n+1)}>下一页</Button><label>每页 <select aria-label="每页条数" value={size} disabled={busy} onChange={e=>{setSize(Number(e.target.value));setPage(1);}}>{[10,20,50,100].map(n=><option key={n} value={n}>{n}</option>)}</select> 条</label></Space></Card>;
}
const icons={overview:DashboardOutlined,regions:ApartmentOutlined,teams:TeamOutlined};
function App(){
 const [session,setSession]=useState(null),[active,setActive]=useState('overview'),[collapsed,setCollapsed]=useState(false),[logoutBusy,setLogoutBusy]=useState(false),[logoutError,setLogoutError]=useState('');
 const clear=useCallback(()=>{setSession(null);setActive('overview');setLogoutError('');},[]);
 async function logout(){setLogoutBusy(true);try{await api('auth/logout',{token:session.token,body:{}});clear();}catch(e){if(e.status===401)clear();else setLogoutError('退出未确认，请重试');}finally{setLogoutBusy(false);}}
 if(!session)return <Login onLogin={setSession}/>;
 const entries=allowedMenus(session.me.permissions);const entry=entries.find(m=>m.key===active)||entries[0];
 return <Layout className="shell provider-shell"><Sider className="sidebar" width={246} collapsedWidth={72} collapsed={collapsed}><div className="brand"><div className="logo"><TeamOutlined/></div>{!collapsed&&<div><b>价值电商平台</b><small>服务商工作台</small></div>}</div><Menu theme="dark" mode="inline" selectedKeys={[entry.key]} onClick={({key})=>setActive(key)} items={entries.map(m=>({key:m.key,label:<span data-testid={'nav-'+m.key}>{m.label}</span>,icon:React.createElement(icons[m.key])}))}/></Sider><Layout><Header className="topbar"><Space><Button type="text" aria-label="切换菜单" icon={collapsed?<MenuUnfoldOutlined/>:<MenuFoldOutlined/>} onClick={()=>setCollapsed(v=>!v)}/><Breadcrumb items={[{title:'服务商工作台'},{title:entry.label}]}/></Space><Space><Avatar icon={<UserOutlined/>}/><span>{session.me.user}</span><Button aria-label="退出登录" onClick={logout} loading={logoutBusy}>退出登录</Button>{logoutError&&<span role="alert">{logoutError}</span>}</Space></Header><Content className="content provider-content">{entry.key==='overview'?<Overview/>:<ScopedList key={entry.key} entry={entry} token={session.token} onExpired={clear}/>}</Content></Layout></Layout>;
}
createRoot(document.getElementById('root')).render(<ConfigProvider theme={{token:{colorPrimary:'#1677ff',borderRadius:8,fontFamily:'Inter, Microsoft YaHei, system-ui, sans-serif'}}}><App/></ConfigProvider>);
