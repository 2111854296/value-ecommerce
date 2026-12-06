import React,{useEffect,useRef,useState} from 'react';
import {Button,Card,Space,Spin} from 'antd';

export function LinkedImagePreview({recordId,selection,token,onExpired,onClose}){
 const [url,setUrl]=useState(''),[error,setError]=useState(''),[attempt,retry]=useState(0);
 const heading=useRef(null);
 const kind=selection.kind,target=selection.target;
 useEffect(()=>{heading.current?.focus();},[]);
 useEffect(()=>{
  const ctrl=new AbortController();let local='';
  setUrl('');setError('');
  const params=new URLSearchParams({record_id:recordId,kind});
  if(kind!=='cover')params.set('target_id',target);
  (async()=>{
   const response=await fetch('/api/v1/admin/products/v2/expanded/image?'+params,{headers:{Accept:'image/jpeg, image/png',Authorization:'Bearer '+token},credentials:'same-origin',cache:'no-store',signal:ctrl.signal});
   if(!response.ok){const e=Error('IMAGE_REQUEST_FAILED');e.status=response.status;throw e;}
   if(!['image/jpeg','image/png'].includes(response.headers.get('Content-Type')))throw Error('INVALID_IMAGE');
   const blob=await response.blob();
   if(!blob.size||blob.size>2097152)throw Error('INVALID_IMAGE');
   if(ctrl.signal.aborted)return;
   local=URL.createObjectURL(blob);setUrl(local);
  })().catch(e=>{
   if(ctrl.signal.aborted)return;
   if(e.status===401){onExpired();return;}
   setError(e.status===403?'没有图片访问权限':e.status===404?'图片未关联或不可读取':e.status===503?'图片资源暂不可用或完整性校验失败':'图片读取失败，请重试');
  });
  return()=>{ctrl.abort();if(local)URL.revokeObjectURL(local);};
 },[recordId,kind,target,token,onExpired,attempt]);
 return <Card data-testid="linked-image-panel" title={<h2 ref={heading} tabIndex={-1} className="linked-image-title">授权图片预览</h2>} extra={<Button htmlType="button" onClick={onClose}>关闭图片预览</Button>}>
  <p>{selection.label}</p>
  <div className="linked-image-stage" aria-live="polite">{error?<Space direction="vertical"><span role="alert">{error}</span><Button htmlType="button" onClick={()=>retry(n=>n+1)}>重试图片</Button></Space>:url?<img data-testid="linked-image-preview" src={url} alt={selection.label} onError={()=>setError('图片解码失败')}/>:<span role="status"><Spin size="small"/> 正在读取图片</span>}</div>
 </Card>;
}
