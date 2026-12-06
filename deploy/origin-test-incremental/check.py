#!/usr/bin/env python3
import json,pathlib,sys,urllib.request,urllib.error,urllib.parse
password_path=pathlib.Path(sys.argv[1]); assert password_path.stat().st_mode&0o777==0o600
password=password_path.read_text().strip()
root=pathlib.Path(sys.argv[2])
def request(base,path,status=200,token=None,body=None):
    h={'Host':'b.aikissgo.com','Accept-Encoding':'identity','Cache-Control':'no-cache'}
    if token: h['Authorization']='Bearer '+token
    if body is not None: h['Content-Type']='application/json'
    req=urllib.request.Request(base+path,headers=h,data=None if body is None else json.dumps(body).encode())
    try:
        with urllib.request.urlopen(req,timeout=15) as r: code,b=r.status,r.read()
    except urllib.error.HTTPError as e: code,b=e.code,e.read()
    assert code==status,(path,code,status)
    return b
api='/api/v1/'
mode=sys.argv[3] if len(sys.argv)>3 else 'public'
assert mode in ('private','public')
for base in (('http://127.0.0.1:18767',) if mode=='private' else ('http://127.0.0.1:18765','http://127.0.0.1:8080')):
    def call(path,status=200,token=None,body=None):
        return json.loads(request(base,api+path,status,token,body))['data'] if status==200 else request(base,api+path,status,token,body)
    assert request(base,'/admin/')==(root/'index.html').read_bytes()
    for asset in (root/'assets').rglob('*'):
        if asset.is_file(): assert request(base,'/admin/'+asset.relative_to(root).as_posix())==asset.read_bytes()
    assert call('health')['service']=='value-ecommerce-api'
    call('admin/users/v2',401);call('admin/users/v2/tiers',401);call('admin/products/v2/expanded',401)
    call('admin/products/v2/expanded/image?record_id=1&kind=cover',401)
    request(base,api+'admin/products/v2/publication/execute',404,body={})
    request(base,api+'merchant/stores',404)
    token=call('auth/login',body={'login':'admin','password':password,'portal':'admin'})['access_token']
    try:
        for path in ('admin/users','admin/users/v2','admin/merchants','admin/stores','admin/products','admin/inventory','admin/orders'):
            call(path,token=token)
        tiers=call('admin/users/v2/tiers?page=1&page_size=20',token=token)
        assert isinstance(tiers['items'],list) and isinstance(tiers['total'],int) and tiers['total']>=len(tiers['items'])
        assert all(set(row)=={'id','tier_code','tier_name','description','sort_order','status','created_at','updated_at','record_count'} for row in tiers['items'])
        call('admin/users/v2/tiers?page=0',422,token)
        users=call('admin/users/v2?page=1&page_size=10',token=token)
        assert users['items']
        uid=urllib.parse.urlencode({'public_id':users['items'][0]['public_id']})
        call('admin/users/v2/profile?'+uid,token=token)
        business=call('admin/users/v2/business?'+uid+'&section=overview',token=token)
        assert business['public_id']==users['items'][0]['public_id']
        assert 'contribution_account' in business and 'voucher_account' in business
        call('admin/users/v2/business?'+uid+'&section=orders&page=1&page_size=20',token=token)
        merchants=call('admin/products/v2/drafts/options?kind=merchant&page=1&page_size=20',token=token)
        assert isinstance(merchants['items'],list)
        products=call('admin/products/v2/expanded',token=token)
        assert isinstance(products['items'],list) and products['items']
        item=products['items'][0]
        detail=call('admin/products/v2/expanded/detail?'+urllib.parse.urlencode({'record_id':str(item['id'])}),token=token)
        assert str(detail['record']['id'])==str(item['id'])
        assert isinstance(detail['skus'],list)
        call('admin/products/v2/expanded/image?record_id=18446744073709551615&kind=cover',404,token)
    finally:
        call('auth/logout',token=token,body={})
    call('admin/users',401,token)
    call('admin/users/v2/tiers',401,token)
    print('Local current admin HTML/assets, real login, expanded products/details, users, merchants, stores, orders, inventory, membership tiers, account business, draft options, protected routes and logout verified',base)
