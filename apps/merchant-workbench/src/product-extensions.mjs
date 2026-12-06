// Draft-only form mapping. Never silently drop a previously stored extension.
export const attributeFields=[
 ['SPU编码','spu_code',64],['商品条码','barcode',64],['搜索关键词','search_keywords',500],
 ['生产商','manufacturer_name',160],['产地编码（两位大写字母）','origin_country_code',2],
 ['售后保障摘要','warranty_summary',500]
];
export const physicalFields=[['SKU条码','barcode',64],['重量（克）','weight_grams',10],['长度（毫米）','length_mm',10],['宽度（毫米）','width_mm',10],['高度（毫米）','height_mm',10]];
export const blankAttributes=()=>({...Object.fromEntries(attributeFields.map(([,k])=>[k,''])),parameters:[]});
export const blankDetail=()=>({...Object.fromEntries(physicalFields.map(([,k])=>[k,''])),selected:[]});
const fail=message=>{throw new Error(message);};
const fold=s=>s.replace(/[A-Z]/g,c=>c.toLowerCase());
const text=(v,max,label,optional=false)=>{
 if(optional&&(v===''||v===null))return null;
 if(typeof v!=='string'||!v||!v.trim()||v.trim()!==v||Array.from(v).length>max||/[\p{C}<>]/u.test(v))fail(label+'格式无效');
 return v;
};
const uint=(v,label)=>{
 if(v===''||v===null)return null;
 if(typeof v!=='string'||!/^(0|[1-9][0-9]{0,9})$/.test(v)||(v.length===10&&v>'4294967295'))fail(label+'必须为0至4294967295的整数');
 return v;
};
export function hydrateExtensions(payload,skus){
 const attributes=payload.attributes==null?null:{...blankAttributes(),...payload.attributes,parameters:payload.attributes.parameters.map(p=>({...p}))};
 const spec=payload.specifications;
 if(!spec)return {attributes,specEnabled:false,options:[],skus:skus.map(s=>({...s,detail:blankDetail()}))};
 if(!Array.isArray(spec.options)||!Array.isArray(spec.sku_details)||spec.sku_details.length!==skus.length)fail('规格草稿不完整，禁止截断保存');
 const options=spec.options.map(o=>({option_name:o.option_name,values:[...o.values]}));
 const details=new Map(spec.sku_details.map(d=>[d.sku_code,d]));
 if(details.size!==skus.length)fail('规格草稿SKU重复');
 const mapped=skus.map(s=>{
  const d=details.get(s.sku_code);
  if(!d||!Array.isArray(d.selections)||d.selections.length!==options.length)fail('规格草稿SKU关联不完整');
  const selected=options.map(o=>{
   const matches=d.selections.filter(x=>x.option_name===o.option_name);
   if(matches.length!==1)fail('规格组关联不完整');
   const n=o.values.indexOf(matches[0].value_label);
   if(n<0)fail('规格值关联无效');
   return String(n);
  });
  return {...s,detail:{...Object.fromEntries(physicalFields.map(([,k])=>[k,d[k]??''])),selected}};
 });
 return {attributes,specEnabled:true,options,skus:mapped};
}
export function serializeExtensions(form){
 const result={};
 if(form.attributes!==null){
  const a=form.attributes,out={};
  for(const [label,k,max] of attributeFields)out[k]=text(a[k],max,label,true);
  if(out.origin_country_code&&!/^[A-Z]{2}$/.test(out.origin_country_code))fail('产地编码必须为两位大写字母');
  if(!Array.isArray(a.parameters)||a.parameters.length>50)fail('商品参数最多50条');
  const seen=new Set();
  out.parameters=a.parameters.map((p,i)=>{
   const name=text(p.parameter_name,120,'参数名称 '+(i+1)),key=fold(name);
   if(seen.has(key))fail('商品参数名称重复：'+name);
   seen.add(key);return {parameter_name:name,parameter_value:text(p.parameter_value,500,'参数值 '+(i+1))};
  });
  result.attributes=out;
 }
 if(form.specEnabled){
  if(form.options.length>8)fail('规格组最多8组');
  const names=new Set();
  const options=form.options.map((o,i)=>{
   const name=text(o.option_name,100,'规格组 '+(i+1)),key=fold(name);
   if(names.has(key))fail('规格组名称重复：'+name);
   names.add(key);
   if(o.values.length<1||o.values.length>50)fail('每个规格组须有1至50个规格值');
   const seen=new Set();
   const values=o.values.map(v=>{const value=text(v,120,name+'规格值'),k=fold(value);if(seen.has(k))fail(name+'规格值重复');seen.add(k);return value;});
   return {option_name:name,values};
  });
  const combinations=new Set(),codes=new Set();
  const sku_details=form.skus.map((sku,i)=>{
   if(codes.has(fold(sku.sku_code)))fail('SKU编码重复');
   codes.add(fold(sku.sku_code));
   const d=sku.detail;
   const selections=options.map((o,n)=>{
    const idx=d.selected[n];
    if(typeof idx!=='string'||!/^(0|[1-9][0-9]*)$/.test(idx)||!Object.hasOwn(o.values,idx))fail('请选择SKU '+(i+1)+'的'+o.option_name);
    return {option_name:o.option_name,value_label:o.values[Number(idx)]};
   });
   if(options.length){const key=JSON.stringify(selections.map(x=>x.value_label));if(combinations.has(key))fail('SKU规格组合重复，请调整SKU '+(i+1));combinations.add(key);}
   const row={sku_code:sku.sku_code,barcode:text(d.barcode,64,'SKU条码 '+(i+1),true)};
   for(const [label,k] of physicalFields.slice(1))row[k]=uint(d[k],label+' SKU '+(i+1));
   return {...row,selections};
  });
  result.specifications={options,sku_details};
 }
 return result;
}
export function addGroup(form){
 if(form.options.length>=8)return form;
 return {...form,options:[...form.options,{option_name:'',values:['']}],skus:form.skus.map(s=>({...s,detail:{...s.detail,selected:[...s.detail.selected,'']}}))};
}
export function removeGroup(form,index){
 return {...form,options:form.options.filter((_,i)=>i!==index),skus:form.skus.map(s=>({...s,detail:{...s.detail,selected:s.detail.selected.filter((_,i)=>i!==index)}}))};
}
export function removeValue(form,group,index){
 if(form.options[group].values.length<=1)return form;
 return {...form,options:form.options.map((o,i)=>i===group?{...o,values:o.values.filter((_,n)=>n!==index)}:o),
  skus:form.skus.map(s=>({...s,detail:{...s.detail,selected:s.detail.selected.map((v,i)=>i!==group||v===''?v:Number(v)===index?'':Number(v)>index?String(Number(v)-1):v)}}))};
}
