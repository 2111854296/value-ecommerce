import copy, json, os, urllib.request, urllib.error
base='http://127.0.0.1:18761/api/v1/'
route='admin/products/v2/drafts/save'
count=0
def request(path, expected, payload, token=None):
    global count
    headers={'Accept':'application/json','Content-Type':'application/json'}
    if token: headers['Authorization']='Bearer '+token
    req=urllib.request.Request(base+path,data=json.dumps(payload,ensure_ascii=False).encode(),headers=headers)
    try: response=urllib.request.urlopen(req,timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        body=json.load(response)
        assert response.status==expected,(path,response.status,expected,body.get('code'))
        assert response.headers.get('Cache-Control')=='no-store'
    count+=1
    return body.get('data',body)
def login(name,portal,merchant=None):
    p={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: p['merchant']=merchant
    return request('auth/login',200,p)['access_token']
admin=login('admin','admin')
merchant=login('provider-test-merchant','merchant','ci-shop-a')
p={'merchant_public_id':'ci-shop-a','category_id':'101','platform_category_id':'703','brand_id':'801','name':'CI 草稿','idempotency_key':'catalog-ci-create-001','skus':[{'sku_code':'CI-DRAFT-NEW','price':'12.50','list_price':'999999999999.99'}]}
def save(expected,changes=None,token=admin):
    data=copy.deepcopy(p)
    if changes: data.update(changes)
    return request(route,expected,data,token)
save(401,token=None)
save(403,token=merchant)
if os.environ.get('VALUE_CI_USE_V2')!='1':
    save(503)
    print(f'Catalog draft HTTP V1 boundary: {count} checks passed')
else:
    save(422,{'status':1})
    save(404,{'merchant_public_id':'missing-shop'})
    save(404,{'category_id':'102'})
    save(404,{'brand_id':'802'})
    save(422,{'platform_category_id':'701'})
    save(422,{'platform_category_id':'702'})
    save(409,{'skus':[{'sku_code':'SKU-A-DETAIL','price':'1.00'}]})
    created=save(200)
    assert created['revision']=='1' and created['replayed'] is False
    assert save(200)==dict(created,replayed=True)
    assert save(409,{'name':'不同请求'})['code']=='IDEMPOTENCY_CONFLICT'
    update={'draft_id':created['draft_id'],'expected_version':'1','idempotency_key':'catalog-ci-update-001','name':'CI 新版本'}
    updated=save(200,update)
    assert updated==dict(created,revision='2')
    assert save(200,update)==dict(updated,replayed=True)
    assert save(200)==dict(created,replayed=True)
    assert save(409,dict(update,idempotency_key='catalog-ci-stale-001'))['code']=='VERSION_CONFLICT'
    save(404,dict(update,merchant_public_id='ci-shop-b',idempotency_key='catalog-ci-other-001',category_id='102',brand_id='802'))
    edit={'product_id':'101','idempotency_key':'catalog-ci-edit-001','skus':[{'id':'201','sku_code':'SKU-A-DETAIL','price':'15.00'}]}
    save(404,dict(edit,product_id='102'))
    save(404,dict(edit,skus=[{'id':'202','sku_code':'SKU-B-DETAIL','price':'1.00'}]))
    saved=save(200,edit)
    assert saved['revision']=='1' and saved['draft_id']!=created['draft_id']
    save(409,dict(edit,idempotency_key='catalog-ci-edit-002'))
    save(422,{'idempotency_key':'catalog-ci-bad-001','skus':[{'sku_code':'BAD','price':1.5}]})
    print(f'Catalog draft HTTP V2: {count} checks passed (authorization, ownership, replay, stale revision, existing product draft)')
