import test from 'node:test';
import assert from 'node:assert/strict';
import {parseOnboardingRoute,onboardingRoute} from '../src/onboarding-route.mjs';

test('onboarding route round-trip and validation',()=>{
 assert.deepEqual(parseOnboardingRoute('#/onboarding?page=2&size=20&status=submitted'),{id:null,page:2,size:20,status:'submitted'});
 assert.equal(onboardingRoute('12',2,20,'submitted'),'#/onboarding/12?page=2&size=20&status=submitted');
 assert.equal(parseOnboardingRoute('#/onboarding/12?page=2&size=20&status=submitted').id,'12');
 assert.equal(parseOnboardingRoute('#/onboarding/0').invalid,true);
 assert.equal(parseOnboardingRoute('#/orders'),null);
 assert.throws(()=>onboardingRoute('0'));
});
