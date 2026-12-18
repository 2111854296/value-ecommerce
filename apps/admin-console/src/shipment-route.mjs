const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
const validId=v=>typeof v==='string'&&/^[1-9][0-9]{0,19}$/.test(v)&&(v.length<20||v<='18446744073709551615');
const validState=v=>['draft','shipped','delivered'].includes(v)?v:'';
export function parseShipmentRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/shipments'&&!path.startsWith('#/shipments/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size')),state=validState(params.get('state')||'');
 if(path==='#/shipments')return {id:null,page,size,state};
 const id=path.slice('#/shipments/'.length);
 return {id:validId(id)?id:null,page,size,state,invalid:!validId(id)};
}
export function shipmentRoute(id=null,page=1,size=10,state=''){
 if(id!==null&&!validId(id))throw Error('INVALID_SHIPMENT_ID');
 const q=new URLSearchParams({page:String(pageNum(page)),size:String(pageSize(size))});
 if(state)q.set('state',validState(state));
 return '#/shipments'+(id===null?'':'/'+id)+'?'+q.toString();
}
