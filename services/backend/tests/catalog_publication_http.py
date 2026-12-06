import copy,json,os,urllib.request,urllib.error,urllib.parse
base='http://127.0.0.1:18761/api/v1/'
count=0
def req(path,status,token=None,payload=None):
    global count
    headers={'Accept':'application/json'}
    if token: headers['Authorization']='Bearer '+token
    if payload is not None: headers['Content-Type']='application/json'
    r=urllib.request.Request(base+path,headers=headers,data=None if payload is None else json.dumps(payload).encode())
    try: response=urllib.request.urlopen(r,timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        body=json.load(response)
        assert response.status==status,(path,response.status,status,body.get('code'))
        assert response.headers.get('Cache-Control')=='no-store'
    count+=1
    return body.get('data',body)
def login(name,portal,merchant=None):
    p={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: p['merchant']=merchant
    return req('auth/login',200,payload=p)['access_token']
admin=login('admin','admin')
merchant=login('provider-test-merchant','merchant','ci-shop-a')
route='admin/products/v2/publication/preflight'
drafts='admin/products/v2/drafts'
def pre(draft,revision,status=200,token=admin,shop='ci-shop-a',extra=None):
    query={'merchant_public_id':shop,'draft_id':draft,'revision':revision}
    if extra: query.update(extra)
    return req(route+'?'+urllib.parse.urlencode(query),status,token)
edit=req(drafts+'/prepare?merchant_public_id=ci-shop-a&product_id=101',200,admin)
assert edit['revision']=='9'
eid=edit['draft_id']
req(route,401)
pre(eid,'9',403,merchant)
pre(eid,'9',422,extra={'actor_user_id':'101'})
pre(eid,'09',422)
if os.environ.get('VALUE_CI_PUBLICATION_OLD_SCHEMA')=='1':
    # Missing candidate tables: the endpoint is unavailable even for admin.
    pre(eid,'9',503)
    print('Catalog publication preflight missing schema: fail closed')
    raise SystemExit(0)
pre(eid,'8',409)
pre(eid,'9',404,shop='ci-shop-b')
result=pre(eid,'9')
assert result['mode']=='edit' and result['product_id']=='101' and result['approval_required'] is True and result['execution_allowed'] is False
assert set(result)=={'mode','product_id','approval_required','execution_allowed','draft_id','revision','catalog_fingerprint','draft_fingerprint'}
assert len(result['catalog_fingerprint'])==64 and len(result['draft_fingerprint'])==64 and pre(eid,'9')==result
items=req(drafts+'?merchant_public_id=ci-shop-a&page_size=100',200,admin)['items']
created=next(x for x in items if x['name']=='CI complete new product')
cid=created['draft_id']
info=pre(cid,'1')
assert info['mode']=='created' and info['product_id'] and info['created_revision']=='1' and not info['execution_allowed']
assert 'fingerprint' not in info and 'receipt_ref' not in info
original=req(drafts+'/detail?merchant_public_id=ci-shop-a&draft_id='+cid,200,admin)
body=copy.deepcopy(original['payload']);body.pop('product_id',None)
for sku in body['skus']: sku.pop('id',None)
body.update(draft_id=cid,expected_version='1',idempotency_key='catalog-ci-created-resave-001',name='Must not overwrite')
assert req(drafts+'/save',409,admin,body)['code']=='CATALOG_ALREADY_CREATED'
assert req(drafts+'/detail?merchant_public_id=ci-shop-a&draft_id='+cid,200,admin)==original
assert pre(cid,'1')==info
# A new, not consumed draft can be preflighted but never issued a receipt.
fresh={'merchant_public_id':'ci-shop-a','category_id':'101','platform_category_id':'703','brand_id':'801','name':'CI pending publication preflight','idempotency_key':'catalog-ci-pending-preflight-001','skus':[{'sku_code':'CI-PENDING-PREFLIGHT-SKU','price':'12.50'}]}
new=req(drafts+'/save',200,admin,fresh)
scope=pre(new['draft_id'],new['revision'])
assert scope['mode']=='create' and scope['product_id'] is None and scope['approval_required'] and not scope['execution_allowed'] and len(scope['fingerprint'])==64
assert pre(new['draft_id'],new['revision'])==scope
# No mutation entry point exists. Revoked sessions cannot inspect.
req('auth/logout',200,admin,{})
pre(eid,'9',401,admin)
print(f'Catalog authenticated publication preflight HTTP: {count} requests passed (edit/create/created, tenant, role, stale, revoked session, immutable created draft; no publication)')
