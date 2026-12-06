import test from 'node:test';
import assert from 'node:assert/strict';
import {blankSku,generateSkuMatrix,applySkuBatch} from '../src/sku-matrix.mjs';
const options=[{option_name:'颜色',values:['黑','白']},{option_name:'尺码',values:['M','L','XL']}];
const form=()=>({specEnabled:true,options,skus:[blankSku(options)]});
test('2×3 combinations, repeat does not add duplicates and preserves exact data',()=>{
 let f=generateSkuMatrix(form());assert.equal(f.skus.length,6);assert.deepEqual(f.skus.map(s=>s.detail.selected),[['0','0'],['0','1'],['0','2'],['1','0'],['1','1'],['1','2']]);
 f.skus[0]={...f.skus[0],id:'9007199254740993',sku_code:'KEEP',price:'12.50',imageKey:'demo-products/apple.jpg'};
 assert.deepEqual(generateSkuMatrix(f),f);
 assert.deepEqual(generateSkuMatrix({...f,skus:[f.skus[0]]}).skus[0],f.skus[0]);
});
test('reject overflow, invalid/duplicate choices and do not discard existing SKU',()=>{
 assert.throws(()=>generateSkuMatrix({...form(),options:[{option_name:'a',values:Array.from({length:11},(_,i)=>String(i))},{option_name:'b',values:Array.from({length:10},(_,i)=>String(i))}]}),/超过100/);
 let f=form();f.skus[0].sku_code='KEPT';assert.throws(()=>generateSkuMatrix(f),/已有SKU/);
 f=generateSkuMatrix(form());f.skus[1].detail.selected=f.skus[0].detail.selected;assert.throws(()=>generateSkuMatrix(f),/重复/);
});
test('selected batch exact prices and physical values, no unsupported inventory',()=>{
 let f=generateSkuMatrix(form());let r=applySkuBatch(f,[0,5],'price','999999999999.99');
 assert.equal(r.skus[0].price,'999999999999.99');assert.equal(r.skus[1].price,'');assert.equal(r.skus[5].price,'999999999999.99');
 r=applySkuBatch(r,[1],'weight_grams','0');assert.equal(r.skus[1].detail.weight_grams,'0');
 for(const v of ['1','1e2','-1.00'])assert.throws(()=>applySkuBatch(f,[0],'price',v));
 assert.throws(()=>applySkuBatch(f,[0],'inventory','1'));assert.throws(()=>applySkuBatch(f,[0],'weight_grams','4294967296'));
 assert.throws(()=>applySkuBatch(f,[0,0],'price','1.00'));
});
