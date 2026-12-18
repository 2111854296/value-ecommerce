export class ApiError extends Error {
  constructor(status,code){super(code);this.status=status;}
}
export async function api(path,{token,body,signal}={}){
  const headers={Accept:'application/json'};
  if(token)headers.Authorization='Bearer '+token;
  if(body!==undefined)headers['Content-Type']='application/json';
  const response=await fetch('/api/v1/'+path,{method:body===undefined?'GET':'POST',headers,body:body===undefined?undefined:JSON.stringify(body),cache:'no-store',credentials:'same-origin',signal});
  const data=await response.json().catch(()=>null);
  if(!response.ok)throw new ApiError(response.status,data?.code||'REQUEST_FAILED');
  if(!data||!Object.hasOwn(data,'data'))throw new ApiError(502,'INVALID_RESPONSE');
  return data.data;
}
export const portal="admin";
export const livePages={"users-1":["admin/users","用户列表"],"merchants-2":["admin/merchants","商家列表"],"orders-1":["admin/orders","订单列表"],"products-2":["admin/inventory","库存查询"],"contribution-1":["admin/contribution-accounts","账户列表"],"contribution-2":["admin/contribution-entries","流水记录"],"vouchers-1":["admin/voucher-accounts","代金券账户"],"vouchers-2":["admin/voucher-batches","派发计划草稿"],"vouchers-3":["admin/voucher-intents","生命周期草稿"],"providers-1":["admin/providers","服务商列表"],"providers-2":["admin/rank-definitions","职级版本草稿"],"providers-3":["admin/rank-reviews","晋升审核草稿"],"grid-1":["admin/regions","区域管理"],"grid-2":["admin/teams","团队管理"],"tasks-1":["admin/tasks","任务配置草稿"],"tasks-2":["admin/task-submissions","待验证任务记录"],"ads-1":["admin/ad-placements","广告位草稿"],"ads-2":["admin/ad-reviews","广告待审核"],"ads-3":["admin/ad-view-reports","待验证观看记录"],"video-1":["admin/video-reviews","视频待审核"],"video-3":["admin/video-content","视频内容草稿"],"video-4":["admin/video-versions","历史版本"],"video-5":["admin/video-products","关联商品"],"risk-1":["admin/risk-cases","风险审核案件"],"risk-3":["admin/risk-events","审核操作日志"]};

Object.assign(livePages,{"products-4":["admin/supply-suppliers","供应商档案"],"products-5":["admin/supply-mappings","供应链商品映射"],"products-6":["admin/supply-sync-drafts","供应链同步草稿"],"products-7":["admin/supply-audit-events","供应链操作审计"]});

Object.assign(livePages,{"finance-2":["admin/reconciliation-drafts","未验证对账草稿"]});

Object.assign(livePages,{"orders-2":["admin/refund-requests","退款审核"]});
Object.assign(livePages,{"orders-3":["admin/shipments","发货物流"]});

Object.assign(livePages,{"merchants-3":["admin/stores","门店管理"],"products-1":["admin/products","商品管理"]});
Object.assign(livePages,{"merchants-1":["admin/merchant-onboarding-requests","入驻审核"]});

Object.assign(livePages,{"users-2":["admin/users/v2/tiers","会员等级"],"users-3":["admin/users/v2","账户详情"]});
export const pagePermission=key=>['users-2','users-3'].includes(key)?'admin-users':livePages[key]?.[0].replace('/','-');
