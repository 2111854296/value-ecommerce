import test from 'node:test';
import assert from 'node:assert/strict';
import {parseUserRoute,userRoute} from '../src/user-route.mjs';
test('independent user routes accept only bounded public identifiers and page metadata',()=>{
 assert.deepEqual(parseUserRoute(userRoute('ci-admin',2,20)),{id:'ci-admin',page:2,size:20});
 assert.deepEqual(parseUserRoute('#/users?page=10001&size=101&keyword=secret'),{id:null,page:1,size:10});
 assert.equal(parseUserRoute('#/products'),null);
 assert.equal(parseUserRoute('#/users/../private').invalid,true);
 assert.throws(()=>userRoute('bad/id'));
 assert.equal(userRoute(null,2,50),'#/users?page=2&size=50');
});
