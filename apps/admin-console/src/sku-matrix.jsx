import React,{useState} from 'react';
import {Alert,Button,Card,Checkbox,Input,Select,Space} from 'antd';
import {physicalFields} from './product-extensions.mjs';
import {blankSku,generateSkuMatrix,applySkuBatch} from './sku-matrix.mjs';
const fields=[['SKU编码','sku_code',64,true],['规格名称','spec_label',255,false],['目录价格','price',15,true],['标价','list_price',15,false]];
export function SkuMatrix({form,change,disabled}){
 const [picked,setPicked]=useState([]),[batch,setBatch]=useState('price'),[value,setValue]=useState(''),[error,setError]=useState('');
 const selected=picked.filter(i=>i<form.skus.length);
 const apply=()=>{try{change(applySkuBatch(form,selected,batch,value));setError('');}catch(e){setError(e.message);}};
 const generate=()=>{try{change(generateSkuMatrix(form));setPicked([]);setError('');}catch(e){setError(e.message);}};
 const update=(i,k,v)=>change({...form,skus:form.skus.map((s,n)=>n===i?{...s,[k]:v}:s)});
 const detail=(i,k,v)=>update(i,'detail',{...form.skus[i].detail,[k]:v});
 const physical=form.specEnabled?physicalFields:[];
 return <Card title="规格与价格" extra={<Space wrap>{form.specEnabled&&form.options.length>0&&<Button htmlType="button" disabled={disabled} onClick={generate}>生成全部规格组合</Button>}<Button htmlType="button" disabled={disabled||form.skus.length>=100} onClick={()=>{change({...form,skus:[...form.skus,blankSku(form.options)]});setPicked([]);}}>增加 SKU</Button></Space>}>
 <p className="product-detail-note">共 {form.skus.length} 条 SKU · 生成仅追加缺少的组合，保留已有编号、价格、图片与物理属性。库存须关联实际门店或仓库，不能在草稿中直接修改。</p>
 <div className="sku-batch-bar"><Checkbox checked={selected.length===form.skus.length} indeterminate={selected.length>0&&selected.length<form.skus.length} disabled={disabled} onChange={e=>setPicked(e.target.checked?form.skus.map((_,i)=>i):[])}>全选</Checkbox><span>已选 {selected.length} 条</span>
 <Select aria-label="批量设置字段" value={batch} disabled={disabled} onChange={setBatch} options={[{value:'price',label:'目录价格'},{value:'list_price',label:'标价'},...(form.specEnabled?physicalFields.slice(1).map(([label,value])=>({label,value})):[])]}/>
 <Input aria-label="批量设置值" value={value} disabled={disabled} placeholder="输入批量值" onChange={e=>setValue(e.target.value)}/><Button htmlType="button" disabled={disabled||!selected.length} onClick={apply}>应用至选中 SKU</Button></div>
 {error&&<Alert type="error" showIcon message={error}/>}
 <fieldset disabled={disabled} className="sku-table-fieldset"><div className="sku-table-scroll" tabIndex={0} role="region" aria-label="SKU编辑表格"><table className="sku-edit-table"><thead><tr><th scope="col">选择</th><th scope="col">序号</th>{form.specEnabled&&form.options.map((o,i)=><th key={'option'+i} scope="col">{o.option_name||'规格组 '+(i+1)}</th>)}{fields.map(([label,key])=><th scope="col" key={key}>{label}</th>)}{physical.map(([label,key])=><th scope="col" key={key}>{label}</th>)}<th scope="col">操作</th></tr></thead><tbody>
 {form.skus.map((s,i)=><tr key={s.id??i}><td><Checkbox aria-label={'选择 SKU '+(i+1)} checked={selected.includes(i)} disabled={disabled} onChange={e=>setPicked(p=>e.target.checked?[...p,i]:p.filter(n=>n!==i))}/></td><td>{i+1}{s.id&&<small>已有</small>}</td>
 {form.specEnabled&&form.options.map((o,n)=><td key={'option'+n}><select aria-label={'SKU '+(i+1)+' 规格组 '+(n+1)} required value={s.detail.selected[n]??''} onChange={e=>detail(i,'selected',form.options.map((_,j)=>j===n?e.target.value:s.detail.selected[j]??''))}><option value="">请选择</option>{o.values.map((v,j)=><option key={j} value={String(j)}>{v||'未填写规格值 '+(j+1)}</option>)}</select></td>)}
 {fields.map(([label,k,max,required])=><td key={k}><input aria-label={label+' '+(i+1)} value={s[k]??''} maxLength={max} required={required} inputMode={k==='price'||k==='list_price'?'decimal':'text'} onChange={e=>update(i,k,e.target.value)}/></td>)}
 {physical.map(([label,k,max])=><td key={k}><input aria-label={label+' '+(i+1)} value={s.detail[k]??''} maxLength={max} inputMode={k==='barcode'?'text':'numeric'} onChange={e=>detail(i,k,e.target.value)}/></td>)}
 <td><Button htmlType="button" disabled={disabled||form.skus.length===1||!!s.id} onClick={()=>{if(window.confirm('移除该草稿SKU？')){change({...form,skus:form.skus.filter((_,n)=>n!==i)});setPicked([]);}}}>移除 SKU {i+1}</Button></td></tr>)}
 </tbody></table></div></fieldset><p className="product-detail-note">金额使用精确两位小数，例如 12.50；价格与物理属性支持选中行批量修改。已有正式SKU不能删除。</p></Card>;
}
