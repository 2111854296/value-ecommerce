// Only public record ID and bounded pagination in the hash; search terms stay in memory.
const validId=v=>typeof v==='string'&&/^[A-Za-z0-9_-]{1,36}$/.test(v);
const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
export function parseUserRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/users'&&!path.startsWith('#/users/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size'));
 if(path==='#/users')return {id:null,page,size};
 const id=path.slice('#/users/'.length);
 return {id:validId(id)?id:null,page,size,invalid:!validId(id)};
}
export function userRoute(id=null,page=1,size=10){
 if(id!==null&&!validId(id))throw Error('INVALID_USER_ID');
 return '#/users'+(id===null?'':'/'+id)+'?page='+pageNum(page)+'&size='+pageSize(size);
}
