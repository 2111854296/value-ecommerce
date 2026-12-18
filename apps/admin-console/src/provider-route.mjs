const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
const validId=v=>typeof v==='string'&&/^[1-9][0-9]{0,19}$/.test(v)&&(v.length<20||v<='18446744073709551615');
const validStatus=v=>v==='0'||v==='1'?v:'';
export function parseProviderRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/providers'&&!path.startsWith('#/providers/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size')),status=validStatus(params.get('status')||'');
 if(path==='#/providers')return {id:null,page,size,status};
 const id=path.slice('#/providers/'.length);
 return {id:validId(id)?id:null,page,size,status,invalid:!validId(id)};
}
export function providerRoute(id=null,page=1,size=10,status=''){
 if(id!==null&&!validId(id))throw Error('INVALID_PROVIDER_ID');
 const q=new URLSearchParams({page:String(pageNum(page)),size:String(pageSize(size))});
 if(status)q.set('status',validStatus(status));
 return '#/providers'+(id===null?'':'/'+id)+'?'+q.toString();
}
