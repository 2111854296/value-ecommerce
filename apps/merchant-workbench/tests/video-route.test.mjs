import test from 'node:test';
import assert from 'node:assert/strict';
import {parseVideoRoute,videoRoute} from '../src/video-route.mjs';
test('merchant independent video route and pagination',()=>{
 assert.deepEqual(parseVideoRoute(videoRoute('101',2,20)),{id:'101',page:2,size:20,invalid:false});
 assert.deepEqual(parseVideoRoute(videoRoute(null,2,20)),{id:null,page:2,size:20});
 assert.equal(parseVideoRoute('#/videos/18446744073709551616').invalid,true);
 assert.equal(parseVideoRoute('#/videos/../admin').invalid,true);
 assert.equal(parseVideoRoute('#/other'),null);
 assert.throws(()=>videoRoute('0'));
 assert.deepEqual(parseVideoRoute('#/videos?merchant=other&page=0&size=999'),{id:null,page:1,size:10});
});
