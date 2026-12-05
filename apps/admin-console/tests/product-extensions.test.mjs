import test from 'node:test';
import assert from 'node:assert/strict';
import {blankAttributes,hydrateExtensions,serializeExtensions,addGroup,removeGroup,removeValue} from '../src/product-extensions.mjs';
const skus=[{sku_code:'A'},{sku_code:'B'}];
const attributes={...blankAttributes(),barcode:'00123',origin_country_code:'CN',parameters:[{parameter_name:'容量',parameter_value:'500g'}]};
const specs={options:[{option_name:'颜色',values:['红','蓝','绿']},{option_name:'容量',values:['500g','1kg']}],sku_details:[
 {sku_code:'A',barcode:'0001',weight_grams:'0',length_mm:'4294967295',width_mm:null,height_mm:null,selections:[{option_name:'颜色',value_label:'蓝'},{option_name:'容量',value_label:'500g'}]},
 {sku_code:'B',barcode:null,weight_grams:null,length_mm:null,width_mm:null,height_mm:null,selections:[{option_name:'颜色',value_label:'绿'},{option_name:'容量',value_label:'1kg'}]}
]};
const form=()=>hydrateExtensions({attributes,specifications:specs},skus);
test('legacy draft omits absent extensions',()=>assert.deepEqual(serializeExtensions(hydrateExtensions({},skus)),{}));
test('extension roundtrip preserves data, null and leading zero',()=>{
 const f=form(),p=serializeExtensions(f);
 assert.deepEqual(p.specifications,specs);
 assert.equal(p.attributes.barcode,'00123');assert.equal(p.attributes.warranty_summary,null);
 assert.deepEqual(p.attributes.parameters,attributes.parameters);
});
test('rename SKU or option value keeps association, remove value clears affected choice only',()=>{
 let f=form();f.skus[0].sku_code='A-NEW';f.options[0].values[1]='深蓝';
 assert.equal(serializeExtensions(f).specifications.sku_details[0].sku_code,'A-NEW');
 assert.equal(serializeExtensions(f).specifications.sku_details[0].selections[0].value_label,'深蓝');
 f=removeValue(f,0,1);
 assert.equal(f.skus[0].detail.selected[0],'');assert.equal(f.skus[1].detail.selected[0],'1');
 assert.throws(()=>serializeExtensions(f),/请选择/);
 f=removeGroup(f,0);assert.equal(serializeExtensions(f).specifications.sku_details[1].selections[0].value_label,'1kg');
 f=addGroup(f);assert.equal(f.skus[0].detail.selected[1],'');
});
test('incomplete, duplicate combinations and invalid measures reject',()=>{
 let f=form();f.skus[1].detail.selected=[...f.skus[0].detail.selected];assert.throws(()=>serializeExtensions(f),/组合重复/);
 f=form();f.skus[0].detail.weight_grams='4294967296';assert.throws(()=>serializeExtensions(f),/整数/);
 f=form();f.attributes.parameters.push({parameter_name:'容量',parameter_value:'x'});assert.throws(()=>serializeExtensions(f),/参数名称重复/);
 assert.throws(()=>hydrateExtensions({specifications:{...specs,sku_details:[]}},skus),/不完整/);
});
