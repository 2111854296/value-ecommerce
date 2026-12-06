import test from 'node:test';
import assert from 'node:assert/strict';
import {parseProductRoute,productRoute} from '../src/product-route.mjs';
test('merchant independent product route and pagination',()=>{
 assert.deepEqual(parseProductRoute(productRoute('101',2,20)),{id:'101',page:2,size:20,invalid:false});
 assert.deepEqual(parseProductRoute(productRoute(null,2,20)),{id:null,page:2,size:20});
 assert.equal(parseProductRoute('#/products/18446744073709551616').invalid,true);
 assert.equal(parseProductRoute('#/products/../admin').invalid,true);
 assert.equal(parseProductRoute('#/other'),null);
 assert.throws(()=>productRoute('0'));
 assert.deepEqual(parseProductRoute('#/products?merchant=other&page=0&size=999'),{id:null,page:1,size:10});
});
