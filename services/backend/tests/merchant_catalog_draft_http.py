import json,os,urllib.request,urllib.error,urllib.parse
base='http://127.0.0.1:18761/api/v1/'
count=0
def req(path,status,token=None,body=None):
    global count
    headers={'Accept':'application/json'}
    if token: headers['Authorization']='Bearer '+token
    if body is not None: headers['Content-Type']='application/json'
    r=urllib.request.Request(base+path,headers=headers,data=None if body is None else json.dumps(body).encode())
    try: response=urllib.request.urlopen(r,timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        value=json.load(response)
        assert response.status==status,(path,response.status,status,value.get('code'))
        assert response.headers.get('Cache-Control')=='no-store'
    count+=1
    return value.get('data',value)
def login(name,portal,merchant=None):
    body={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: body['merchant']=merchant
    return req('auth/login',200,body=body)['access_token']
root='merchant/products/v2/drafts'
admin=login('admin','admin')
a=login('provider-test-merchant','merchant','ci-shop-a')
req(root,401)
req(root,403,admin)
if os.environ.get('VALUE_CI_MERCHANT_DRAFTS')!='1':
    assert req(root,503,a)['code']=='MERCHANT_DRAFTS_DISABLED'
    print('Merchant catalog proposals default disabled: passed')
    raise SystemExit(0)
b=login('merchant-b','merchant','ci-shop-b')
staff=login('staff','merchant','ci-shop-a')
req(root,403,staff)
req(root+'/save',403,staff,{})
assert req(root,200,a)['total']==0
assert req(root,200,b)['total']==0
assert req(root+'/options?kind=merchant',200,a)['items']==[{'value':'ci-shop-a','label':req(root+'/options?kind=merchant',200,a)['items'][0]['label']}]
req(root+'?merchant_public_id=ci-shop-b',404,a)
req(root+'/options?kind=brand&merchant_public_id=ci-shop-b',404,a)
req(root+'/prepare?product_id=102',404,a)
req(root+'/prepare?product_id=101',404,b)
before=req('admin/products/v2/drafts?page_size=100',200,admin)
p={'merchant_public_id':'ci-shop-a','category_id':'101','platform_category_id':'703','brand_id':'801','name':'Merchant proposal only','idempotency_key':'merchant-ci-create-001','skus':[{'sku_code':'MERCHANT-PROPOSAL-001','price':'12.50','list_price':'15.00'}]}
req(root+'/save',404,b,p)
req(root+'/save',422,a,dict(p,role='platform-admin'))
saved=req(root+'/save',200,a,p)
assert saved['revision']=='1' and not saved['replayed']
assert req(root+'/save',200,a,p)==dict(saved,replayed=True)
req(root+'/save',409,a,dict(p,name='different'))
d=saved['draft_id']
detail=root+'/detail?draft_id='+d
req(detail,404,b)
old=req(detail,200,a)
assert old['payload']['skus'][0]['price']=='12.50' and old['payload']['merchant_public_id']=='ci-shop-a'
assert req(root,200,a)['total']==1 and req(root,200,b)['total']==0
edit=dict(p,draft_id=d,expected_version='1',idempotency_key='merchant-ci-edit-001',name='Merchant proposal revised')
assert req(root+'/save',200,a,edit)['revision']=='2'
req(root+'/save',409,a,dict(edit,idempotency_key='merchant-ci-stale-001'))
assert req(detail,200,a)['payload']['name']=='Merchant proposal revised'
assert req('admin/products/v2/drafts?page_size=100',200,admin)==before
req('admin/products/v2/publication/preflight?merchant_public_id=ci-shop-a&draft_id='+d+'&revision=2',403,a)
req('admin/products/v2/publication/execute',403,a,{})
# Existing product preparation ignores platform draft and uses formal data.
live=req(root+'/prepare?product_id=101',200,a)
assert live['draft_id'] is None and live['payload']['product_id']=='101'
body=live['payload']
for sku in body['skus']:
    if sku.get('id') is None: sku.pop('id',None)
body.update(idempotency_key='merchant-ci-live-proposal',name='Merchant existing edit proposal')
assert req(root+'/save',200,a,body)['revision']=='1'
assert req(root+'/prepare?product_id=101',200,a)['payload']['name']==body['name']
assert req('admin/products/v2/drafts?page_size=100',200,admin)==before
assert req('merchant/products/v2/detail?record_id=101',200,a)['record']['name']!=body['name']
req('auth/logout',200,a,{})
req(root,401,a)
print(f'Merchant isolated catalog proposal HTTP: {count} requests passed (tenant, owner, independent revisions, exact amounts, replay, no publication)')
