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
export const portal="merchant";
export const livePages={"shop-2":["merchant/stores","门店管理"],"products-1":["merchant/products","商品列表"],"orders-1":["merchant/orders","订单列表"],"products-2":["merchant/inventory","库存查询"],"contribution-1":["merchant/contribution-accounts","账户记录"],"contribution-2":["merchant/contribution-entries","流水明细"],"vouchers-1":["merchant/voucher-accounts","代金券账户"],"vouchers-2":["merchant/voucher-intents","生命周期草稿"],"reward-1":["merchant/concession-drafts","让利配置草稿"],"reward-2":["merchant/tip-intents","打赏意图草稿"],"ads-1":["merchant/ad-content","广告内容草稿"],"ads-2":["merchant/ad-view-reports","待验证观看记录"],"video-1":["merchant/video-content","视频内容草稿"],"video-3":["merchant/video-versions","历史版本"],"video-4":["merchant/video-products","关联商品"],"video-5":["merchant/video-reviews","视频待审核"]};

Object.assign(livePages,{"products-4":["merchant/supply-suppliers","供应商档案"],"products-5":["merchant/supply-mappings","供应链商品映射"],"products-6":["merchant/supply-sync-drafts","供应链同步草稿"],"products-7":["merchant/supply-audit-events","供应链操作审计"]});

Object.assign(livePages,{"finance-2":["merchant/reconciliation-drafts","未验证对账草稿"]});

Object.assign(livePages,{"orders-2":["merchant/refund-requests","售后退款"]});
Object.assign(livePages,{"orders-3":["merchant/shipments","发货物流"]});

export const pagePermission=key=>livePages[key]?.[0].replace('/','-');
