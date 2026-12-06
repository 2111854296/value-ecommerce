import test from 'node:test';
import assert from 'node:assert/strict';
import {parseProductRoute,productEditorRoute} from '../src/product-route.mjs';
import {hydrateExtensions,serializeExtensions} from '../src/product-extensions.mjs';
import {hydrateMedia,serializeMedia} from '../src/product-media.mjs';
test('merchant editor routes never encode merchant or tokens',()=>{
 for(const mode of ['new','drafts','edit','draft']){
  const id=['edit','draft'].includes(mode)?'101':null;
  const hash=productEditorRoute(mode,id,2,20);
  assert.deepEqual(parseProductRoute(hash),{id,page:2,size:20,mode});
  assert.ok(!hash.includes('merchant='));
 }
 assert.equal(parseProductRoute('#/products/edit/0').invalid,true);
 assert.throws(()=>productEditorRoute('draft','../admin'));
});
test('merchant existing draft preserves extensions and image relations across SKU rename',()=>{
 const p={attributes:{spu_code:'SPU',barcode:'0001',search_keywords:null,manufacturer_name:null,origin_country_code:null,warranty_summary:null,parameters:[]},specifications:{options:[{option_name:'Size',values:['S']}],sku_details:[{sku_code:'A',barcode:'0002',weight_grams:'0',length_mm:'4294967295',width_mm:null,height_mm:null,selections:[{option_name:'Size',value_label:'S'}]}]},media:{cover_key:'demo-products/apple.jpg',gallery:[{object_key:'demo-products/apple.jpg',alt_text:'Apple'}],detail:[],sku_images:[{sku_code:'A',object_key:'demo-products/apple.jpg'}]},skus:[{id:'201',sku_code:'A',price:'12.50'}]};
 const e=hydrateExtensions(p,p.skus),f={...e,...hydrateMedia(p,e.skus)};
 assert.deepEqual(serializeExtensions(f),{attributes:p.attributes,specifications:p.specifications});
 assert.deepEqual(serializeMedia(f),{media:p.media});
 f.skus[0].sku_code='B';
 assert.equal(serializeMedia(f).media.sku_images[0].sku_code,'B');
 assert.equal(serializeExtensions(f).specifications.sku_details[0].barcode,'0002');
});
