import {blankDetail} from './product-extensions.mjs';
const empty=v=>v===null||v===undefined||v==='';
export function blankSku(options=[]){return {sku_code:'',spec_label:'',price:'',list_price:'',imageKey:'',detail:{...blankDetail(),selected:options.map(()=>'')}};}
const fail=m=>{throw Error(m);};
export function generateSkuMatrix(form){
 if(!form.specEnabled||!form.options.length)fail('请先填写规格组和规格值');
 let count=1;const names=new Set();
 for(const o of form.options){
  if(!o.option_name.trim()||o.option_name!==o.option_name.trim()||names.has(o.option_name.toLowerCase()))fail('规格组名称不能为空或重复');
  names.add(o.option_name.toLowerCase());
  if(!o.values.length||o.values.some(v=>!v.trim()||v!==v.trim())||new Set(o.values.map(v=>v.toLowerCase())).size!==o.values.length)fail('规格值不能为空或重复');
  count*=o.values.length;if(count>100)fail('规格组合超过100条，请减少规格值');
 }
 const pristine=s=>!s.id&&['sku_code','spec_label','price','list_price','imageKey'].every(k=>empty(s[k]))&&Object.entries(s.detail).every(([k,v])=>k==='selected'?v.every(empty):empty(v));
 const existing=form.skus.length===1&&pristine(form.skus[0])?[]:form.skus;
 const seen=new Set();
 for(const row of existing){
  const s=row.detail.selected;
  if(s.length!==form.options.length||s.some((v,i)=>typeof v!=='string'||!/^(0|[1-9][0-9]*)$/.test(v)||!Object.hasOwn(form.options[i].values,v)))fail('请先为已有SKU选齐规格，避免覆盖原资料');
  const key=JSON.stringify(s);if(seen.has(key))fail('已有SKU规格组合重复，请先调整');seen.add(key);
 }
 let combos=[[]];for(const o of form.options)combos=combos.flatMap(a=>o.values.map((_,i)=>[...a,String(i)]));
 const added=combos.filter(c=>!seen.has(JSON.stringify(c))).map(c=>{
  const label=c.map((v,i)=>form.options[i].values[Number(v)]).join(' / ');
  return {...blankSku(form.options),spec_label:Array.from(label).length<=255?label:'',detail:{...blankDetail(),selected:c}};
 });
 return {...form,skus:[...existing,...added]};
}
export function applySkuBatch(form,indices,key,value){
 if(!['price','list_price','weight_grams','length_mm','width_mm','height_mm'].includes(key))fail('不支持此批量字段');
 if(!indices.length||new Set(indices).size!==indices.length||indices.some(i=>!Number.isInteger(i)||i<0||i>=form.skus.length))fail('请选择有效SKU');
 const physical=!['price','list_price'].includes(key);
 if(physical){
  if(!form.specEnabled||!/^(0|[1-9][0-9]{0,9})$/.test(value)||value.length===10&&value>'4294967295')fail('请输入有效的非负整数');
 }else if(!/^(0|[1-9][0-9]{0,11})\.[0-9]{2}$/.test(value))fail('请输入精确两位小数金额');
 const picked=new Set(indices);
 return {...form,skus:form.skus.map((s,i)=>!picked.has(i)?s:physical?{...s,detail:{...s.detail,[key]:value}}:{...s,[key]:value})};
}
