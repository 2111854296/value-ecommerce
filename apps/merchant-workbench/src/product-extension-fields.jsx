import React from 'react';
import {Button,Card,Space} from 'antd';
import {attributeFields,physicalFields,blankAttributes,addGroup,removeGroup,removeValue} from './product-extensions.mjs';
const confirmRemoval=message=>window.confirm(message);
export function ProductAttributes({form,change,disabled}){
 const a=form.attributes;
 const update=(key,value)=>change({...form,attributes:{...a,[key]:value}});
 return <Card title="商品扩展资料" extra={!a&&<Button disabled={disabled} onClick={()=>change({...form,attributes:blankAttributes()})}>填写扩展资料</Button>}>
 {!a?<p className="product-detail-note">尚未填写扩展资料。启用后可保存 SPU、条码、搜索关键词、生产商、产地、保障及参数。</p>:<fieldset disabled={disabled} className="editor-grid">
 {attributeFields.map(([label,key,max])=><label className="editor-field" key={key}>{label}<input aria-label={label} value={a[key]??''} maxLength={max} onChange={e=>update(key,e.target.value)}/></label>)}
 <div className="editor-wide editor-skus"><div className="editor-sku-head"><strong>商品参数（最多50条）</strong><Button disabled={disabled||a.parameters.length>=50} onClick={()=>update('parameters',[...a.parameters,{parameter_name:'',parameter_value:''}])}>增加参数</Button></div>
 {a.parameters.map((p,i)=><div className="editor-sku" key={i}><div className="editor-sku-head"><strong>参数 {i+1}</strong><Button disabled={disabled} onClick={()=>{if(confirmRemoval('移除参数 '+(i+1)+'？'))update('parameters',a.parameters.filter((_,n)=>n!==i));}}>移除参数 {i+1}</Button></div><div className="editor-grid">
 {[['参数名称','parameter_name',120],['参数值','parameter_value',500]].map(([label,k,max])=><label className="editor-field" key={k}>{label} {i+1}<input aria-label={label+' '+(i+1)} required maxLength={max} value={p[k]} onChange={e=>update('parameters',a.parameters.map((item,n)=>n===i?{...item,[k]:e.target.value}:item))}/></label>)}
 </div></div>)}</div></fieldset>}
 </Card>;
}
export function ProductOptions({form,change,disabled}){
 const edit=(index,next)=>change({...form,options:form.options.map((o,i)=>i===index?next:o)});
 return <Card title="规格组配置" extra={form.specEnabled?<Button disabled={disabled||form.options.length>=8} onClick={()=>change(addGroup(form))}>增加规格组</Button>:<Button disabled={disabled} onClick={()=>change({...form,specEnabled:true})}>填写规格及物理属性</Button>}>
 {!form.specEnabled?<p className="product-detail-note">启用后可为每条 SKU 填写条码、重量尺寸及规格组合。</p>:<fieldset disabled={disabled} className="editor-skus">
 <p>最多8组，每组最多50个值。只保存实际选择的组合，不自动生成全部 SKU。不需要规格组时可只填物理属性。</p>
 {form.options.map((o,i)=><div className="editor-sku" key={i}><div className="editor-sku-head"><strong>规格组 {i+1}</strong><Button disabled={disabled} onClick={()=>{if(confirmRemoval('移除规格组 '+(i+1)+'，同时移除该组的SKU选择？'))change(removeGroup(form,i));}}>移除规格组 {i+1}</Button></div>
 <label className="editor-field">规格组名称 {i+1}<input aria-label={'规格组名称 '+(i+1)} value={o.option_name} maxLength={100} required onChange={e=>edit(i,{...o,option_name:e.target.value})}/></label>
 <div className="editor-grid editor-values">{o.values.map((v,n)=><div className="editor-field" key={n}><label className="editor-field">规格值 {i+1}.{n+1}<input aria-label={'规格值 '+(i+1)+'.'+(n+1)} required maxLength={120} value={v} onChange={e=>edit(i,{...o,values:o.values.map((item,j)=>j===n?e.target.value:item)})}/></label><Button disabled={disabled||o.values.length<=1} onClick={()=>{if(confirmRemoval('移除规格值 '+(i+1)+'.'+(n+1)+'？关联SKU须重新选择。'))change(removeValue(form,i,n));}}>移除规格值 {i+1}.{n+1}</Button></div>)}</div>
 <Button disabled={disabled||o.values.length>=50} onClick={()=>edit(i,{...o,values:[...o.values,'']})}>增加规格值 {i+1}</Button></div>)}
 </fieldset>}
 </Card>;
}
export function SkuExtension({sku,index,options,onChange}){
 const d=sku.detail;
 const label=(s)=>s+' '+(index+1);
 return <>
 {physicalFields.map(([name,key,max])=><label className="editor-field" key={key}>{label(name)}<input aria-label={label(name)} value={d[key]??''} maxLength={max} inputMode={key==='barcode'?'text':'numeric'} onChange={e=>onChange({...d,[key]:e.target.value})}/></label>)}
 {options.map((o,i)=><label className="editor-field" key={i}>SKU {index+1} · 规格组 {i+1} {o.option_name}<select aria-label={'SKU '+(index+1)+' 规格组 '+(i+1)} required value={d.selected[i]??''} onChange={e=>onChange({...d,selected:options.map((_,n)=>n===i?e.target.value:d.selected[n]??'')})}><option value="">请选择规格值</option>{o.values.map((v,n)=><option key={n} value={String(n)}>{v||'未填写规格值 '+(n+1)}</option>)}</select></label>)}
 </>;
}
