// Route contains only public-facing numeric product identifier and pagination.
const validId=v=>typeof v==='string'&&/^[1-9][0-9]{0,19}$/.test(v)&&(v.length<20||v<='18446744073709551615');
const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
export function parseProductRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/products'&&!path.startsWith('#/products/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size'));
 if(path==='#/products')return {id:null,page,size};
 if(path==='#/products/new'||path==='#/products/drafts')return {id:null,page,size,mode:path.endsWith('/new')?'new':'drafts'};
 const match=path.match(/^#\/products\/(edit|draft)\/([^/]+)$/);
 if(match)return validId(match[2])?{id:match[2],page,size,mode:match[1]}:{id:null,page,size,invalid:true};
 const id=path.slice('#/products/'.length);
 return {id:validId(id)?id:null,page,size,invalid:!validId(id)};
}
export function productRoute(id=null,page=1,size=10){
 if(id!==null&&!validId(String(id)))throw Error('INVALID_PRODUCT_ID');
 return '#/products'+(id===null?'':'/'+id)+'?page='+pageNum(page)+'&size='+pageSize(size);
}

const validOrder=v=>typeof v==='string'&&/^[A-Za-z0-9_-]{1,36}$/.test(v);
export function parseOrderRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/orders'&&!path.startsWith('#/orders/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size'));
 if(path==='#/orders')return {kind:'orders',id:null,page,size};
 const id=path.slice('#/orders/'.length);
 return {kind:'orders',id:validOrder(id)?id:null,page,size,invalid:!validOrder(id)};
}
export function orderRoute(id=null,page=1,size=10){
 if(id!==null&&!validOrder(id))throw Error('INVALID_ORDER_ID');
 return '#/orders'+(id===null?'':'/'+id)+'?page='+pageNum(page)+'&size='+pageSize(size);
}

export function productEditorRoute(mode,id=null,page=1,size=10){
 if(!['new','drafts','edit','draft'].includes(mode))throw Error('INVALID_MODE');
 const record=mode==='edit'||mode==='draft';
 if(record&&!validId(id))throw Error('INVALID_RECORD');
 return '#/products/'+mode+(record?'/'+id:'')+'?page='+pageNum(page)+'&size='+pageSize(size);
}
