import test from 'node:test';
import assert from 'node:assert/strict';
import {authorizedMetrics,checkedTotal,featureGroups} from '../src/dashboard-model.mjs';
import {orderRoute,parseOrderRoute} from '../src/product-route.mjs';
test('merchant dashboard only uses granted list counts',()=>{
 assert.deepEqual(authorizedMetrics(['merchant-products','merchant-stores','admin-orders']),['shop-2','products-1']);
 assert.equal(checkedTotal({total:0,items:[]}),0);
 for(const total of [null,-1,'1',1.2,Infinity])assert.throws(()=>checkedTotal({total,items:[]}));
 const all=featureGroups(['merchant-products']).flatMap(g=>g.children);
 assert.equal(all.find(c=>c.key==='products-1').status,'read');
 assert.equal(all.find(c=>c.key==='orders-1').status,'restricted');
});
test('order route bounded public identifiers and preserved pagination',()=>{
 assert.deepEqual(parseOrderRoute(orderRoute('CI-ORDER-A',2,20)),{kind:'orders',id:'CI-ORDER-A',page:2,size:20,invalid:false});
 assert.equal(parseOrderRoute('#/orders/../admin').invalid,true);
 assert.throws(()=>orderRoute('a/b'));
 assert.deepEqual(parseOrderRoute(orderRoute(null,2,20)),{kind:'orders',id:null,page:2,size:20});
});
