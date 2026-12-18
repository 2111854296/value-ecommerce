const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
const validId=v=>typeof v==='string'&&/^[1-9][0-9]{0,19}$/.test(v)&&(v.length<20||v<='18446744073709551615');
const ownerType=v=>['user','merchant'].includes(v)?v:'';

export function parseContributionRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/contribution'&&!path.startsWith('#/contribution/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size')),owner=ownerType(params.get('owner_type')||'');
 if(path==='#/contribution')return {id:null,page,size,owner_type:owner};
 const id=path.slice('#/contribution/'.length);
 return {id:validId(id)?id:null,page,size,owner_type:owner,invalid:!validId(id)};
}
export function contributionRoute(id=null,page=1,size=10,owner=''){
 if(id!==null&&!validId(id))throw Error('INVALID_ACCOUNT_ID');
 const q=new URLSearchParams({page:String(pageNum(page)),size:String(pageSize(size))});
 if(owner)q.set('owner_type',ownerType(owner));
 return '#/contribution'+(id===null?'':'/'+id)+'?'+q.toString();
}

export function parseVoucherRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/vouchers'&&!path.startsWith('#/vouchers/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size')),owner=ownerType(params.get('owner_type')||'');
 if(path==='#/vouchers')return {id:null,page,size,owner_type:owner};
 const id=path.slice('#/vouchers/'.length);
 return {id:validId(id)?id:null,page,size,owner_type:owner,invalid:!validId(id)};
}
export function voucherRoute(id=null,page=1,size=10,owner=''){
 if(id!==null&&!validId(id))throw Error('INVALID_ACCOUNT_ID');
 const q=new URLSearchParams({page:String(pageNum(page)),size:String(pageSize(size))});
 if(owner)q.set('owner_type',ownerType(owner));
 return '#/vouchers'+(id===null?'':'/'+id)+'?'+q.toString();
}

export function parseReconRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/reconciliation'&&!path.startsWith('#/reconciliation/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size'));
 const state=params.get('state')==='draft'?'draft':'';
 if(path==='#/reconciliation')return {id:null,page,size,state};
 const id=path.slice('#/reconciliation/'.length);
 return {id:validId(id)?id:null,page,size,state,invalid:!validId(id)};
}
export function reconRoute(id=null,page=1,size=10,state=''){
 if(id!==null&&!validId(id))throw Error('INVALID_DRAFT_ID');
 const q=new URLSearchParams({page:String(pageNum(page)),size:String(pageSize(size))});
 if(state==='draft')q.set('state','draft');
 return '#/reconciliation'+(id===null?'':'/'+id)+'?'+q.toString();
}
