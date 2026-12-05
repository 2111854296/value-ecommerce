import test from 'node:test';
import assert from 'node:assert/strict';
import {menus,allowedMenus} from '../src/menu.mjs';
test('only approved read-only baseline entries and unique keys',()=>{
 assert.deepEqual(menus.map(m=>m.key),['overview','regions','teams']);
 assert.equal(new Set(menus.map(m=>m.key)).size,menus.length);
 assert.deepEqual(allowedMenus([]).map(m=>m.key),['overview']);
 assert.deepEqual(allowedMenus(['provider-regions']).map(m=>m.key),['overview','regions']);
 assert.deepEqual(allowedMenus(['admin-regions','merchant-products']).map(m=>m.key),['overview']);
});
