import React,{useState,useEffect} from 'react';
import {Card,Form,Input,Button,Alert,Table,Tag,Space} from 'antd';
import {api,portal,livePages} from './api.mjs';
const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':'服务暂不可用，请稍后重试';
export function Login({title,onLogin}){
 const [busy,setBusy]=useState(false),[error,setError]=useState('');
 async function submit(values){setBusy(true);setError('');let token;try{const data=await api('auth/login',{body:{...values,portal}});token=data.access_token;if(typeof token!=='string'||! /^[a-f0-9]{64}$/.test(token))throw new Error('INVALID_TOKEN');const me=await api('auth/me',{token});if(me.portal!==portal)throw new Error('WRONG_PORTAL');onLogin({token,me});}catch(e){if(token)await api('auth/logout',{token,body:{}}).catch(()=>{});setError(messageFor(e));}finally{setBusy(false);}}
 return <main className="login-wrap"><Card className="login-card"><h1>价值电商平台</h1><p>{title} · 账户登录</p>{error&&<Alert type="error" showIcon message={error} role="alert"/>}<Form layout="vertical" onFinish={submit} requiredMark={false}><Form.Item label="账号" name="login" rules={[{required:true}]}><Input autoComplete="username" maxLength={100}/></Form.Item><Form.Item label="密码" name="password" rules={[{required:true}]}><Input.Password autoComplete="current-password" maxLength={72}/></Form.Item>{portal==='merchant'&&<Form.Item label="商家编号" name="merchant" rules={[{required:true}]}><Input maxLength={36}/></Form.Item>}<Button type="primary" htmlType="submit" aria-label="登录" autoInsertSpace={false} block loading={busy}>登录</Button></Form><p className="muted">使用已授权的账户。当前仪表盘指标仍为演示。</p></Card></main>;
}
export function LiveList({page,token,onExpired}){
 const [rows,setRows]=useState([]),[busy,setBusy]=useState(true),[error,setError]=useState(''),[refresh,setRefresh]=useState(0);
 const [path,label]=livePages[page];
 useEffect(()=>{const ctrl=new AbortController();setRows([]);setBusy(true);setError('');api(path,{token,signal:ctrl.signal}).then(d=>{if(!ctrl.signal.aborted){if(!Array.isArray(d.items))throw new Error('INVALID_LIST');setRows(d.items);}}).catch(e=>{if(!ctrl.signal.aborted){setError(messageFor(e));if(e.status===401||e.status===403)onExpired();}}).finally(()=>{if(!ctrl.signal.aborted)setBusy(false);});return()=>ctrl.abort();},[path,token,refresh,onExpired]);
 const isOrder=path.endsWith('/orders');
 const columns=isOrder?[{title:'订单编号',dataIndex:'public_id'},...(portal==='admin'?[{title:'商家',dataIndex:'merchant_name'}]:[]),{title:'订单金额',dataIndex:'total_amount'},{title:'创建时间',dataIndex:'created_at'}]:path==='admin/users'?[{title:'用户编号',dataIndex:'public_id'},{title:'创建时间',dataIndex:'created_at'}]:[{title:'编号',dataIndex:portal==='admin'?'public_id':'id'},{title:'名称',dataIndex:'name'}];
 columns.push({title:'状态',dataIndex:'status',render:s=><Tag color={!isOrder&&Number(s)===1?'green':'default'}>{isOrder?(s==='draft'?'草稿':String(s)):Number(s)===1?'启用':'其他状态'}</Tag>});
 return <Card title={label} extra={<Space><Tag color="green">真实 API · 只读</Tag><Button aria-label="刷新" autoInsertSpace={false} onClick={()=>setRefresh(x=>x+1)} disabled={busy}>刷新</Button></Space>}>{error&&<Alert type="error" message={error} showIcon/>}<Table rowKey={r=>r.public_id??r.id} loading={busy} columns={columns} dataSource={rows} pagination={{pageSize:10}}/><p className="muted">接口最多返回100条；服务端分页与编辑功能待开发。</p></Card>;
}
