const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
const validId=v=>typeof v==='string'&&/^[1-9][0-9]{0,19}$/.test(v)&&(v.length<20||v<='18446744073709551615');
export function parseShipmentRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/shipments'&&!path.startsWith('#/shipments/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size'));
 if(path==='#/shipments')return {id:null,page,size};
 const id=path.slice('#/shipments/'.length);
 return {id:validId(id)?id:null,page,size,invalid:!validId(id)};
}
export function shipmentRoute(id=null,page=1,size=10){
 if(id!==null&&!validId(id))throw Error('INVALID_SHIPMENT_ID');
 return '#/shipments'+(id===null?'':'/'+id)+'?page='+pageNum(page)+'&size='+pageSize(size);
}
