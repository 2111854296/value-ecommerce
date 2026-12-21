const pageNum=v=>/^[1-9][0-9]{0,4}$/.test(String(v))&&Number(v)<=10000?Number(v):1;
const pageSize=v=>[10,20,50,100].includes(Number(v))?Number(v):10;
const validId=v=>typeof v==='string'&&/^[1-9][0-9]{0,19}$/.test(v)&&(v.length<20||v<='18446744073709551615');
export function parseVideoRoute(hash){
 const [path,query='']=String(hash).split('?');
 if(path!=='#/video-reviews'&&!path.startsWith('#/video-reviews/'))return null;
 const params=new URLSearchParams(query),page=pageNum(params.get('page')),size=pageSize(params.get('size'));
 if(path==='#/video-reviews')return {id:null,page,size};
 const id=path.slice('#/video-reviews/'.length);
 return {id:validId(id)?id:null,page,size,invalid:!validId(id)};
}
export function videoRoute(id=null,page=1,size=10){
 if(id!==null&&!validId(id))throw Error('INVALID_VIDEO_ID');
 const q=new URLSearchParams({page:String(pageNum(page)),size:String(pageSize(size))});
 return '#/video-reviews'+(id===null?'':'/'+id)+'?'+q.toString();
}
