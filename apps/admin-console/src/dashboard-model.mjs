import {livePages,pagePermission} from './api.mjs';
import {menus} from './menu.mjs';

// Exact list totals, not payments, financial balances, or daily business metrics.
export const metricKeys=['users-1','merchants-2','providers-1','orders-1','products-2','contribution-1','vouchers-1','risk-1'];
export const metricLabels={
 'users-1':'用户记录','merchants-2':'商家记录','providers-1':'服务商记录','orders-1':'订单记录',
 'products-2':'库存记录','contribution-1':'贡献值账户','vouchers-1':'代金券账户','risk-1':'风险案件记录'
};
export function authorizedMetrics(permissions){
 return metricKeys.filter(key=>Array.isArray(permissions)&&permissions.includes(pagePermission(key)));
}
export function checkedTotal(data){
 if(!data||!Number.isSafeInteger(data.total)||data.total<0||!Array.isArray(data.items))throw new Error('INVALID_TOTAL');
 return data.total;
}
export function featureGroups(permissions){
 const allowed=new Set(Array.isArray(permissions)?permissions:[]);
 return menus.filter(m=>m.children.length).map(m=>({key:m.key,label:m.label,children:m.children.map(c=>({
   ...c,status:!livePages[c.key]?'pending':allowed.has(pagePermission(c.key))?'read':'restricted'
 }))}));
}
