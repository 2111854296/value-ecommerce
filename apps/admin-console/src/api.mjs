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
export const livePages={"users-1":["admin/users","用户列表"],"merchants-2":["admin/merchants","商家列表"],"orders-1":["admin/orders","订单列表"],"products-2":["admin/inventory","库存查询"]};

export const pagePermission=key=>livePages[key]?.[0].replace('/','-');
