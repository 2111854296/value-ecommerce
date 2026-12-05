import test from 'node:test';import assert from 'node:assert/strict';import {menus} from '../src/menu.mjs';test('一级菜单完整且入口唯一',()=>{assert.equal(menus.length,17);assert.equal(menus[0].key,'dashboard');const keys=menus.flatMap(m=>[m.key,...m.children.map(c=>c.key)]);assert.equal(new Set(keys).size,keys.length);assert.ok(menus.every(m=>m.label&&m.key));});

import {authorizedMetrics,checkedTotal,featureGroups,metricKeys} from '../src/dashboard-model.mjs';
import {livePages,pagePermission} from '../src/api.mjs';
test('总览指标仅允许已授权的真实列表',()=>{
 assert.deepEqual(authorizedMetrics([]),[]);
 assert.deepEqual(authorizedMetrics(['admin-users','admin-orders']),['users-1','orders-1']);
 assert.deepEqual(authorizedMetrics(metricKeys.map(pagePermission)),metricKeys);
 assert.equal(checkedTotal({items:[],total:0}),0);
 assert.equal(checkedTotal({items:[{}],total:13}),13);
 for(const data of [null,{}, {items:[],total:-1},{items:[],total:'1'},{items:[],total:NaN},{items:[],total:1.1},{total:1}])assert.throws(()=>checkedTotal(data));
});
test('工作台覆盖所有子菜单且区分未实现与权限不足',()=>{
 const groups=featureGroups(Object.keys(livePages).map(pagePermission));
 const children=groups.flatMap(g=>g.children);
 assert.equal(children.length,menus.reduce((n,m)=>n+m.children.length,0));
 assert.equal(children.filter(c=>c.status==='read').length,Object.keys(livePages).length);
 assert.ok(children.some(c=>c.status==='pending'));
 assert.equal(featureGroups([]).flatMap(g=>g.children).filter(c=>c.status==='read').length,0);
});
