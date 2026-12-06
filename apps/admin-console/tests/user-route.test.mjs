import test from 'node:test';
import assert from 'node:assert/strict';
import {parseUserRoute,userRoute} from '../src/user-route.mjs';
test('independent user routes accept only bounded public identifiers and page metadata',()=>{
 assert.deepEqual(parseUserRoute(userRoute('ci-admin',2,20)),{id:'ci-admin',page:2,size:20,invalid:false});
 assert.deepEqual(parseUserRoute('#/users?page=10001&size=101&keyword=secret'),{id:null,page:1,size:10});
 assert.equal(parseUserRoute('#/products'),null);
 assert.deepEqual(parseUserRoute('#/users/../private'),{id:null,page:1,size:10,invalid:true});
 assert.deepEqual(parseUserRoute('#/users/'+ 'a'.repeat(36)),{id:'a'.repeat(36),page:1,size:10,invalid:false});
 assert.deepEqual(parseUserRoute('#/users/'+ 'a'.repeat(37)),{id:null,page:1,size:10,invalid:true});
 assert.throws(()=>userRoute('bad/id'));
 assert.equal(userRoute(null,2,50),'#/users?page=2&size=50');
});
