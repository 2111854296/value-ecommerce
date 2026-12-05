import React,{useEffect,useState} from 'react';
import {Alert,Button,Card,Col,Empty,Row,Space,Spin,Tag} from 'antd';
import {TeamOutlined,ShopOutlined,ApartmentOutlined,ShoppingCartOutlined,AppstoreOutlined,BarChartOutlined,GiftOutlined,SafetyOutlined} from '@ant-design/icons';
import {api,livePages} from './api.mjs';
import {authorizedMetrics,checkedTotal,featureGroups,metricLabels} from './dashboard-model.mjs';
const symbols=[TeamOutlined,ShopOutlined,ApartmentOutlined,ShoppingCartOutlined,AppstoreOutlined,BarChartOutlined,GiftOutlined,SafetyOutlined];
export function Dashboard({token,permissions,onNavigate,onExpired}){
 const keys=authorizedMetrics(permissions);
 const [results,setResults]=useState({});
 const [revision,refresh]=useState(0);
 useEffect(()=>{
  const ctrl=new AbortController();
  setResults({});
  for(const key of authorizedMetrics(permissions)){
   api(livePages[key][0]+'?page=1&page_size=1',{token,signal:ctrl.signal})
    .then(data=>{const value=checkedTotal(data);if(!ctrl.signal.aborted)setResults(old=>({...old,[key]:{value}}));})
    .catch(error=>{
     if(ctrl.signal.aborted)return;
     if(error.status===401||error.status===403){onExpired();return;}
     setResults(old=>({...old,[key]:{error:true}}));
    });
  }
  return()=>ctrl.abort();
 },[token,permissions,revision,onExpired]);
 const groups=featureGroups(permissions);
 const ready=keys.filter(key=>results[key]&&Number.isSafeInteger(results[key].value)).length;
 const failed=keys.filter(key=>results[key]?.error).length;
 const connected=groups.reduce((n,g)=>n+g.children.filter(c=>c.status==='read').length,0);
 const pending=groups.reduce((n,g)=>n+g.children.filter(c=>c.status==='pending').length,0);
 return <div data-testid="real-dashboard">
  <div className="head"><div><h1>经营总览</h1><p>当前数据库记录总量 · 仅统计已授权查询范围</p></div><Space wrap><Tag color="blue">真实接口数据</Tag><Button aria-label="刷新总览" onClick={()=>refresh(n=>n+1)}>刷新总览</Button></Space></div>
  <p role="status" data-testid="dashboard-progress">已读取 {ready} / {keys.length} 项指标{failed>0?' · '+failed+' 项读取失败':''}</p>
  {failed>0&&<Alert type="warning" showIcon message="部分数据读取失败，未显示为零，请刷新重试。" style={{marginBottom:12}}/>}
  {keys.length===0?<Empty description="当前账户暂无可查询指标"/>:<Row gutter={[12,12]}>{keys.map((key,i)=>{
   const Icon=symbols[i%symbols.length],result=results[key];
   return <Col xs={24} sm={12} xl={6} key={key}><Card className="metric" data-testid={'metric-'+key}><div className="metric-icon"><Icon aria-hidden="true"/></div><div style={{minWidth:0}}><div className="metric-label">{metricLabels[key]}</div><div className="metric-value" data-testid={'metric-value-'+key}>{!result?<Spin size="small"/>:result.error?'—':result.value.toLocaleString('zh-CN')}</div><div className="metric-note">{result?.error?'读取失败':!result?'读取中':'全部记录 · 非今日业绩'}</div><Button type="link" style={{paddingInline:0}} onClick={()=>onNavigate(key)}>查看列表</Button></div></Card></Col>
  })}</Row>}
  <Row gutter={[12,12]} className="section-grid"><Col xs={24}><Card title="功能工作台" extra={<Space wrap><Tag color="blue">已接入只读 {connected}</Tag><Tag>待开发 {pending}</Tag></Space>}>
   <p className="muted">直接进入已授权的真实业务列表。待开发功能保留说明，不提供虚假的操作结果。</p>
   <Row gutter={[12,12]}>{groups.map(group=><Col xs={24} sm={12} xl={8} key={group.key}><Card size="small" title={group.label} className="dashboard-group">{group.children.map(c=><div className="status-row" key={c.key}><span>{c.label}</span>{c.status==='read'?<Button size="small" type="link" aria-label={'进入'+c.label} onClick={()=>onNavigate(c.key)}>进入</Button>:<Tag>{c.status==='pending'?'待开发':'未授权'}</Tag>}</div>)}</Card></Col>)}</Row>
  </Card></Col><Col xs={24}><Alert type="info" showIcon message="交易及资金指标待正式口径确认" description="实际消费额、支付成功额、毛利、贡献值新增、券释放核销及时间趋势尚未接入已核验的统计接口，不显示演示值。订单记录不代表已支付订单，草稿不代表已执行。"/></Col></Row>
 </div>;
}
