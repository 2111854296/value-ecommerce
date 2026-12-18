const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
const validId=v=>typeof v==='string'&&/^[1-9][0-9]{0,19}$/.test(v)&&(v.length<20||v<='18446744073709551615');
const validState=v=>['submitted','approved','rejected','dispatch_pending','verified_refunded'].includes(v)?v:'';
export function parseRefundRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/refunds'&&!path.startsWith('#/refunds/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size')),state=validState(params.get('state')||'');
 if(path==='#/refunds')return {id:null,page,size,state};
 const id=path.slice('#/refunds/'.length);
 return {id:validId(id)?id:null,page,size,state,invalid:!validId(id)};
}
export function refundRoute(id=null,page=1,size=10,state=''){
 if(id!==null&&!validId(id))throw Error('INVALID_REFUND_ID');
 const q=new URLSearchParams({page:String(pageNum(page)),size:String(pageSize(size))});
 if(state)q.set('state',validState(state));
 return '#/refunds'+(id===null?'':'/'+id)+'?'+q.toString();
}
