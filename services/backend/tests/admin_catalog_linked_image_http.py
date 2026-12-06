# Authorized formal image association, original/registered bytes; never log image data.
import os,json,urllib.request,urllib.error,urllib.parse,pathlib,hashlib
base='http://127.0.0.1:18761/api/v1/'
count=0
def req(path,status,token=None,body=None,image=False):
    global count
    headers={'Accept':'image/jpeg, image/png' if image else 'application/json'}
    if token: headers['Authorization']='Bearer '+token
    if body is not None: headers['Content-Type']='application/json'
    try: response=urllib.request.urlopen(urllib.request.Request(base+path,headers=headers,data=None if body is None else json.dumps(body).encode()),timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        assert response.status==status,(path,response.status,status)
        assert response.headers.get('Cache-Control')=='no-store'
        data=response.read()
        if status==200 and image:
            assert response.headers.get('Content-Type') in ('image/jpeg','image/png')
            assert response.headers.get('X-Content-Type-Options')=='nosniff'
            assert response.headers.get('Cross-Origin-Resource-Policy')=='same-origin'
            assert int(response.headers.get('Content-Length'))==len(data)
            result=data
        else:
            obj=json.loads(data);result=obj.get('data',obj)
    count+=1
    return result
def login(name,portal,merchant=None):
    b={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: b['merchant']=merchant
    return req('auth/login',200,body=b)['access_token']
a=login('admin','admin')
m=login('provider-test-merchant','merchant','ci-shop-a')
root='admin/products/v2/expanded/image'
def get(status=200,token=a,**q):
    return req(root+'?'+urllib.parse.urlencode(q),status,token,image=True)
get(401,None,record_id='101',kind='cover')
get(403,m,record_id='101',kind='cover')
for q in [
    {},{'record_id':'0','kind':'cover'},{'record_id':'18446744073709551616','kind':'cover'},
    {'record_id':'101','kind':'file'},{'record_id':'101','kind':'cover','target_id':'201'},
    {'record_id':'101','kind':'sku'},{'record_id':'101','kind':'media','target_id':'0'},
    {'record_id':'101','kind':'cover','object_key':'../private'},
    {'record_id':'101','kind':'cover','merchant_public_id':'ci-shop-b'}]:
    get(422,**q)
if os.environ.get('VALUE_CI_USE_V2')!='1':
    get(503,record_id='101',kind='cover')
    print('Admin linked image legacy schema: safe 503')
    raise SystemExit(0)
lst=req('admin/products/v2/expanded?keyword=CI%20Expanded',200,a)
ids={x['spu_code']:x['id'] for x in lst['items']}
p=ids['CI-EXPANDED-A'];other=ids['CI-EXPANDED-C'];bad=ids['CI-EXPANDED-B']
def detail(id): return req('admin/products/v2/expanded/detail?record_id='+id,200,a)
d=detail(p);e=detail(other)
sku=next(x for x in d['skus'] if x['sku_code']=='CI-EXPANDED-SKU-1')['id']
empty_sku=next(x for x in d['skus'] if x['sku_code']=='CI-EXPANDED-SKU-2')['id']
media={x['alt_text']:x['id'] for x in d['media']}
asset=req('admin/products/v2/images?merchant_public_id=ci-shop-a',200,a)['items'][0]
legacy_path=pathlib.Path(os.environ['VALUE_CATALOG_LEGACY_IMAGE_ROOT'])/'apple.jpg'
original=legacy_path.read_bytes()
assert get(record_id=p,kind='cover')==original
assert get(record_id=p,kind='media',target_id=media['Linked legacy'])==original
registered=get(record_id=p,kind='sku',target_id=sku)
assert hashlib.sha256(registered).hexdigest()==asset['content_sha256']
get(404,record_id=p,kind='sku',target_id=empty_sku)
get(404,record_id=other,kind='sku',target_id=sku)
get(404,record_id=p,kind='media',target_id=e['media'][0]['id'])
get(404,record_id=p,kind='media',target_id=media['Not an image'])
get(404,record_id=p,kind='media',target_id=media['Synthetic detail'])
get(404,record_id=bad,kind='cover')
get(404,record_id='18446744073709551615',kind='cover')
legacy_path.write_bytes(b'x'*len(original))
try: get(503,record_id=p,kind='cover')
finally: legacy_path.write_bytes(original)
assert get(record_id=p,kind='cover')==original
path=pathlib.Path(os.environ['VALUE_CATALOG_IMAGE_ROOT'])/asset['object_key'].split('/')[-1]
backup=path.with_suffix('.linked-backup')
path.rename(backup)
try: get(503,record_id=p,kind='sku',target_id=sku)
finally: backup.rename(path)
assert get(record_id=p,kind='sku',target_id=sku)==registered
req('auth/logout',200,a,{})
get(401,record_id=p,kind='cover')
print(f'Admin linked product image HTTP: {count} checks passed (formal association, scope, original bytes, integrity, missing and revoked)')
