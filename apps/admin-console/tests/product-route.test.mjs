import test from 'node:test';
import assert from 'node:assert/strict';
import {parseProductRoute,productRoute} from '../src/product-route.mjs';
test('product route round-trip uses string IDs without credentials',()=>{
 assert.deepEqual(parseProductRoute(productRoute('18446744073709551615',3,50)),{id:'18446744073709551615',page:3,size:50,invalid:false});
 assert.deepEqual(parseProductRoute(productRoute(null,2,20)),{id:null,page:2,size:20});
 assert.equal(parseProductRoute('#/orders'),null);
});
test('invalid IDs and pagination fail closed',()=>{
 for(const id of ['0','../private','18446744073709551616','1e2','-1','%31'])assert.equal(parseProductRoute('#/products/'+id).invalid,true);
 assert.deepEqual(parseProductRoute('#/products?page=0&size=999'),{id:null,page:1,size:10});
 assert.throws(()=>productRoute('../bad'));
});
