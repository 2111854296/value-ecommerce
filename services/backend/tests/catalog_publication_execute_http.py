import json,os,urllib.request,urllib.error,urllib.parse,hashlib,subprocess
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
route='admin/products/v2/publication/execute'
drafts='admin/products/v2/drafts'
def scope(draft,revision):
    return req('admin/products/v2/publication/preflight?'+urllib.parse.urlencode({'merchant_public_id':'ci-shop-a','draft_id':draft,'revision':revision}),200,admin)
def sql(query):
    # Only synthetic fixed CI identifiers, no account password or raw logs.
    assert os.environ['VALUE_DB_NAME']=='value_ecommerce_ci' and os.environ['RUNNER_ENVIRONMENT']=='github-hosted'
    return subprocess.check_output(['docker','exec','-i',os.environ['DB_CONTAINER'],'mysql','-uroot','-N','-B','value_ecommerce_ci','-e',query],text=True).strip()
def receipt(body):
    mode=body['mode']
    args=['catalog-create-v1' if mode=='create' else 'catalog-edit-v1','101','101']
    if mode=='edit': args.append(body['product_id'])
    args.extend([body['draft_id'],body['revision']])
    args.extend([body['fingerprint']] if mode=='create' else [body['catalog_fingerprint'],body['draft_fingerprint']])
    args.extend([body['request_key'],body['receipt_ref']])
    digest=hashlib.sha256(json.dumps(args,separators=(',',':')).encode()).hexdigest()
    table='catalog_product_creation_receipts' if mode=='create' else 'catalog_publication_receipts'
    sql(f"INSERT INTO {table}(receipt_ref,actor_user_id,request_hash,expires_at) VALUES ('{body['receipt_ref']}',101,'{digest}',UTC_TIMESTAMP()+INTERVAL 1 HOUR)")
req(route,401,payload={})
req(route,403,merchant,{})
if os.environ.get('VALUE_CI_CATALOG_EXECUTE')!='1':
    assert req(route,503,admin,{})['code']=='PUBLICATION_DISABLED'
    print('Catalog publication execution default disabled: passed')
    raise SystemExit(0)
items=req(drafts+'?merchant_public_id=ci-shop-a&page_size=100',200,admin)['items']
new=next(x for x in items if x['name']=='CI pending publication preflight')
pre=scope(new['draft_id'],new['revision'])
body={'mode':'create','merchant_public_id':'ci-shop-a','draft_id':new['draft_id'],'revision':new['revision'],'fingerprint':pre['fingerprint'],'request_key':'catalog-ci-http-create-001','receipt_ref':'catalog-ci-http-create-ref'}
assert req(route,409,admin,body)['code']=='PUBLICATION_APPROVAL_REQUIRED'
req(route,422,admin,dict(body,actor_user_id='101'))
receipt(body)
result=req(route,200,admin,body)
assert result['product_id'] and not result['replayed']
assert req(route,200,admin,body)==dict(result,replayed=True)
assert scope(new['draft_id'],new['revision'])['mode']=='created'
assert sql("SELECT status FROM products WHERE id="+result['product_id'])=='0'
# Existing product with a fresh change of name, same SKU and associations.
prepared=req(drafts+'/prepare?merchant_public_id=ci-shop-a&product_id=101',200,admin)
data=prepared['payload']
data.update(draft_id=prepared['draft_id'],expected_version=prepared['revision'],idempotency_key='catalog-ci-http-edit-draft',name='CI authenticated edit')
saved=req(drafts+'/save',200,admin,data)
pre=scope(saved['draft_id'],saved['revision'])
body={'mode':'edit','merchant_public_id':'ci-shop-a','product_id':'101','draft_id':saved['draft_id'],'revision':saved['revision'],'catalog_fingerprint':pre['catalog_fingerprint'],'draft_fingerprint':pre['draft_fingerprint'],'request_key':'catalog-ci-http-edit-001','receipt_ref':'catalog-ci-http-edit-ref'}
receipt(body)
assert req(route,409,admin,dict(body,draft_fingerprint='0'*64))['code']=='PUBLICATION_APPROVAL_REQUIRED'
result=req(route,200,admin,body)
assert result['product_id']=='101' and not result['replayed']
assert req(route,200,admin,body)==dict(result,replayed=True)
assert sql("SELECT name FROM products WHERE id=101")=='CI authenticated edit'
req('auth/logout',200,admin,{})
req(route,401,admin,body)
print(f'Catalog receipt-bound execution HTTP: {count} requests passed (disabled default, isolated create/edit, approval, scope, session, replay; no lifecycle change)')
