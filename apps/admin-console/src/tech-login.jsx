import React,{useState,useRef} from 'react';
import {Form,Input,Button,Checkbox,Alert} from 'antd';
import {UserOutlined,LockOutlined,ArrowRightOutlined,ShoppingOutlined,ProfileOutlined,TeamOutlined,BarChartOutlined,DatabaseOutlined} from '@ant-design/icons';
import {api,portal} from './api.mjs';
import scene from './login-scene.svg';
import './tech-login.css';

const storageKey='ve-admin-remembered-account';
function readAccount(){try{return localStorage.getItem(storageKey)||'';}catch{return '';}}
function BrandMark(){return <svg viewBox="0 0 88 52" aria-hidden="true" className="tech-brand-mark"><defs><linearGradient id="ve-brand-gradient" x2="1" y2="1"><stop stopColor="#25f5e6"/><stop offset="1" stopColor="#006dff"/></linearGradient></defs><g stroke="url(#ve-brand-gradient)" strokeWidth="7" strokeLinecap="round" strokeLinejoin="round" fill="none"><path d="M17 8h13l12 27h31L84 10M35 19h43M4 19h18M10 29h15"/><path d="M40 35h33"/></g><circle cx="46" cy="45" r="5" fill="#12bdff"/><circle cx="70" cy="45" r="5" fill="#1677ff"/></svg>}
const features=[[ShoppingOutlined,'商品管理'],[ProfileOutlined,'订单管理'],[TeamOutlined,'用户管理'],[BarChartOutlined,'营销推广'],[DatabaseOutlined,'数据分析']];
const messageFor=e=>e.status===401?'登录凭据错误或会话已失效':e.status===403?'没有访问权限':e.status===422?'请核对输入信息':'服务暂不可用，请稍后重试';

export function Login({title,onLogin}){
 const [account]=useState(readAccount);
 const [remember,setRemember]=useState(Boolean(account));
 const [busy,setBusy]=useState(false),[error,setError]=useState(''),[help,setHelp]=useState(false);
 const inFlight=useRef(false);
 async function submit({login,password}){
  if(inFlight.current)return;
  inFlight.current=true;setBusy(true);setError('');setHelp(false);
  let token;
  try{
   const data=await api('auth/login',{body:{login,password,portal}});
   token=data.access_token;
   if(typeof token!=='string'||! /^[a-f0-9]{64}$/.test(token))throw new Error('INVALID_TOKEN');
   const me=await api('auth/me',{token});
   if(me.portal!==portal)throw new Error('WRONG_PORTAL');
   try{if(remember)localStorage.setItem(storageKey,login);else localStorage.removeItem(storageKey);}catch{}
   onLogin({token,me});
  }catch(e){
   if(token)await api('auth/logout',{token,body:{}}).catch(()=>{});
   setError(messageFor(e));
  }finally{inFlight.current=false;setBusy(false);}
 }
 return <main className="tech-login" data-testid="tech-login">
  <div className="tech-sky" aria-hidden="true"/>
  <div className="tech-earth" aria-hidden="true"/>
  <div className="tech-floor" aria-hidden="true"/>
  <header className="tech-header"><BrandMark/><strong>价值电商</strong><span className="tech-header-divider"/><span>后台管理系统</span></header>
  <div className="tech-layout">
   <div className="tech-art" aria-hidden="true"><img src={scene} alt="" draggable="false"/></div>
   <section className="tech-panel" aria-labelledby="tech-login-title">
    <span className="tech-panel-glow" aria-hidden="true"/>
    <span className="tech-panel-notches" aria-hidden="true"><i/><i/><i/></span>
    <div className="tech-panel-content">
     <div className="tech-title"><BrandMark/><h1 id="tech-login-title">价值电商</h1></div>
     <div className="tech-subtitle"><span/>后台管理系统<span/></div>
     <Form layout="vertical" initialValues={{login:account}} onFinish={submit} requiredMark={false} className="tech-form" aria-label={title+'登录'}>
      <Form.Item label="账号" name="login" rules={[{required:true,message:'请输入管理员账号'}]}>
       <Input prefix={<UserOutlined/>} placeholder="请输入管理员账号" autoComplete="username" maxLength={100} disabled={busy}/>
      </Form.Item>
      <Form.Item label="密码" name="password" rules={[{required:true,message:'请输入登录密码'}]}>
       <Input.Password prefix={<LockOutlined/>} placeholder="请输入登录密码" autoComplete="current-password" maxLength={72} disabled={busy}/>
      </Form.Item>
      <div className="tech-options"><Checkbox checked={remember} onChange={e=>{setRemember(e.target.checked);if(!e.target.checked)try{localStorage.removeItem(storageKey);}catch{}}} disabled={busy}>记住账号</Checkbox><button type="button" className="tech-help" onClick={()=>setHelp(v=>!v)} aria-expanded={help}>忘记密码？</button></div>
      {help&&<Alert type="info" showIcon message="请联系平台管理员重置密码。" role="status"/>}
      {error&&<Alert type="error" showIcon message={error} role="alert"/>}
      <Button className="tech-submit" type="primary" htmlType="submit" aria-label="登录" autoInsertSpace={false} block loading={busy}><span>登 录</span><ArrowRightOutlined className="tech-submit-arrow"/></Button>
     </Form>
    </div>
   </section>
  </div>
  <footer className="tech-footer" aria-label="平台功能">{features.map(([Icon,label])=><span key={label}><Icon aria-hidden="true"/>{label}</span>)}</footer>
 </main>;
}
