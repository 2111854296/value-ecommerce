// Object keys only, never client URLs or binary image data in a draft.
export const uploadedKey=k=>typeof k==='string'&&/^catalog-images\/[0-9a-f]{32}\.(jpg|png)$/.test(k);
const safeKey=k=>uploadedKey(k)||(typeof k==='string'&&/^demo-products\/[a-z0-9-]{1,80}\.jpg$/.test(k));
const fail=message=>{throw Error(message);};
export const emptyMedia=()=>({cover_key:'',gallery:[],detail:[]});
export function hydrateMedia(payload,skus){
 const m=payload.media;
 if(!m)return {mediaForm:null,skus:skus.map(s=>({...s,imageKey:''}))};
 if(!Array.isArray(m.gallery)||!Array.isArray(m.detail)||!Array.isArray(m.sku_images))fail('图片草稿结构不完整');
 const mapping=new Map();
 for(const row of m.sku_images){
  if(!skus.some(s=>s.sku_code===row.sku_code)||mapping.has(row.sku_code)||!safeKey(row.object_key))fail('SKU图片关联不完整');
  mapping.set(row.sku_code,row.object_key);
 }
 const f={mediaForm:{cover_key:m.cover_key??'',gallery:m.gallery.map(x=>({...x,alt_text:x.alt_text??''})),detail:m.detail.map(x=>({...x,alt_text:x.alt_text??''}))},skus:skus.map(s=>({...s,imageKey:mapping.get(s.sku_code)||''}))};
 serializeMedia(f);return f;
}
export function serializeMedia(form){
 if(form.mediaForm===null)return {};
 const m=form.mediaForm;
 if(m.cover_key&&!safeKey(m.cover_key))fail('主图资源无效');
 const out={cover_key:m.cover_key||null};
 for(const [kind,max] of [['gallery',20],['detail',50]]){
  const seen=new Set();
  if(!Array.isArray(m[kind])||m[kind].length>max)fail('图片数量超过限制');
  out[kind]=m[kind].map(x=>{
   if(!safeKey(x.object_key)||seen.has(x.object_key))fail('图片无效或重复');
   seen.add(x.object_key);
   const t=x.alt_text??'';
   if(typeof t!=='string'||t.trim()!==t||Array.from(t).length>255||/[\p{C}<>]/u.test(t))fail('图片替代文字格式无效');
   return {object_key:x.object_key,alt_text:t||null};
  });
 }
 out.sku_images=form.skus.filter(s=>s.imageKey).map(s=>{
  if(!safeKey(s.imageKey))fail('SKU图片资源无效');
  return {sku_code:s.sku_code,object_key:s.imageKey};
 });
 return {media:out};
}
export function moveImage(items,i,delta){
 const j=i+delta;
 if(i<0||i>=items.length||j<0||j>=items.length)return items;
 const next=[...items];[next[i],next[j]]=[next[j],next[i]];return next;
}
