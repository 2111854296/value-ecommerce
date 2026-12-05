// No credentials or role information in route state. Accept only bounded numeric IDs and pagination.
const validId=id=>typeof id==='string'&&/^[1-9][0-9]{0,19}$/.test(id)&&(id.length<20||id<='18446744073709551615');
const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
export function parseProductRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/products'&&!path.startsWith('#/products/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size'));
 if(path==='#/products')return {id:null,page,size};
 const id=path.slice('#/products/'.length);
 return {id:validId(id)?id:null,page,size,invalid:!validId(id)};
}
export function productRoute(id=null,page=1,size=10){
 if(id!==null&&!validId(String(id)))throw new Error('INVALID_PRODUCT_ID');
 return '#/products'+(id===null?'':'/'+id)+'?page='+pageNum(page)+'&size='+pageSize(size);
}
