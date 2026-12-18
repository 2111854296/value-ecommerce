import json,os,urllib.request,urllib.error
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
root='merchant/products/v2/review-candidates'
platform='admin/products/v2/review-candidates'
drafts='merchant/products/v2/drafts'
a=login('provider-test-merchant','merchant','ci-shop-a')
admin=login('admin','admin')
req(root,401)
req(root,403,admin)
req(platform,403,a)
if os.environ.get('VALUE_CI_MERCHANT_REVIEWS')!='1':
    assert req(root,503,a)['code']=='MERCHANT_REVIEWS_DISABLED'
    assert req(root+'/submit',503,a,{})['code']=='MERCHANT_REVIEWS_DISABLED'
    assert req(platform,503,admin)['code']=='MERCHANT_REVIEWS_DISABLED'
    assert req(platform+'/decide',503,admin,{'merchant_id':'101','candidate_id':'1','revision':'1','decision':'accept_candidate','idempotency_key':'a'*32})['code']=='MERCHANT_REVIEWS_DISABLED'
    print('Merchant review intake default disabled: passed')
    raise SystemExit(0)
b=login('merchant-b','merchant','ci-shop-b')
staff=login('staff','merchant','ci-shop-a')
req(root,403,staff)
req(root+'/submit',403,staff,{})
assert req(root,200,a)['total']==0
assert req(platform,200,admin)['total']==0
items=req(drafts,200,a)['items']
d=next(x for x in items if x['name']=='Merchant proposal revised')
assert d['revision']=='2'
body={'draft_id':d['draft_id'],'revision':'2','idempotency_key':'merchant-review-ci-0001'}
req(root+'/submit',404,b,body)
req(root+'/submit',422,a,dict(body,state='approved'))
req(root+'/submit',422,a,dict(body,revision=2))
req(root+'/submit?merchant_id=101',422,a,body)
assert req(root+'/submit',409,a,dict(body,revision='1'))['code']=='VERSION_CONFLICT'
s=req(root+'/submit',200,a,body)
assert s['state']=='review_candidate' and s['publication_allowed'] is False and s['replayed'] is False
assert req(root+'/submit',200,a,body)==dict(s,replayed=True)
assert req(root+'/submit',409,a,dict(body,revision='1'))['code']=='IDEMPOTENCY_CONFLICT'
assert req(root+'/submit',409,a,dict(body,idempotency_key='merchant-review-ci-0002'))['code']=='REVIEW_CANDIDATE_EXISTS'
cid=s['candidate_id']
decide={'merchant_id':'101','candidate_id':cid,'revision':'2','decision':'accept_candidate','idempotency_key':'a'*32}
assert req(platform+'/decide',403,a,decide)['code']=='FORBIDDEN'
dec=req(platform+'/decide',200,admin,decide)
assert dec['publication_allowed'] is False and dec['replayed'] is False and dec['decision']=='accept_candidate'
assert req(platform+'/decide',200,admin,decide)['replayed'] is True
assert req(platform+'/decide',409,admin,dict(decide,decision='reject_candidate'))['code']=='REVIEW_DECISION_CONFLICT'
q='/detail?candidate_id='+cid
req(root+q,404,b)
req(root+'?merchant_id=102',422,a)
req(platform+'?page_size=101',422,admin)
assert req(root,200,b)['total']==0
assert req(root,200,a)['total']==1
assert req(platform+'?page=1&page_size=1',200,admin)['items'][0]['candidate_id']==cid
snapshot=req(platform+q,200,admin)
assert snapshot==req(root+q,200,a) and snapshot['is_current']
assert snapshot['payload']['name']=='Merchant proposal revised'
assert 'request_key' not in snapshot and 'actor_user_id' not in snapshot and 'payload_sha256' not in snapshot
p=req(drafts+'/detail?draft_id='+d['draft_id'],200,a)['payload']
# Read projection deliberately includes null product_id for a new-product draft.
# Write contract requires absent product_id, not explicit null; preserve that
# rejection and serialize the same way as the independent editor.
assert 'product_id' in p and p['product_id'] is None
p.pop('product_id')
for sku in p['skus']:
    if sku.get('id') is None: sku.pop('id',None)
p.update(draft_id=d['draft_id'],expected_version='2',idempotency_key='merchant-review-next-001',name='Merchant after candidate')
req(drafts+'/save',422,a,dict(p,product_id=None))
assert req(drafts+'/detail?draft_id='+d['draft_id'],200,a)['revision']=='2'
assert req(drafts+'/save',200,a,p)['revision']=='3'
now=req(platform+q,200,admin)
assert now['payload']==snapshot['payload'] and now['revision']=='2' and now['current_revision']=='3' and not now['is_current']
assert req(root+'/submit',200,a,body)==dict(s,replayed=True)
req(root+'/submit',409,a,dict(body,idempotency_key='merchant-review-stale-001'))
req('admin/products/v2/publication/execute',403,a,{})
req('auth/logout',200,a,{})
req(root,401,a)
print(f'Merchant catalog review intake HTTP: {count} checks passed (role, tenant, immutable revision, replay, stale candidate, no approval)')
