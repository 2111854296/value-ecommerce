import test from 'node:test';
import assert from 'node:assert/strict';
import {parseProviderRoute,providerRoute} from '../src/provider-route.mjs';

test('provider route round-trip and validation',()=>{
 assert.deepEqual(parseProviderRoute('#/providers?page=2&size=20&status=1'),{id:null,page:2,size:20,status:'1'});
 assert.equal(providerRoute('301',2,20,'0'),'#/providers/301?page=2&size=20&status=0');
 assert.equal(parseProviderRoute('#/providers/301?page=2&size=20&status=0').id,'301');
 assert.equal(parseProviderRoute('#/providers/0').invalid,true);
 assert.equal(parseProviderRoute('#/onboarding'),null);
 assert.throws(()=>providerRoute('0'));
});
