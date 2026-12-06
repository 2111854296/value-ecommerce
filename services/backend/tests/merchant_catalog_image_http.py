# Synthetic bounded raw-image HTTP tests. Never emit image bytes or tokens.
import os,json,urllib.request,urllib.error,urllib.parse,struct,zlib,hashlib,pathlib,stat
BASE='http://127.0.0.1:18761/api/v1/'
root='merchant/products/v2/images'
count=0
def req(path,status,token=None,data=None,mime=None,binary=False):
    global count
    headers={'Accept':'image/png,image/jpeg' if binary else 'application/json'}
    if token: headers['Authorization']='Bearer '+token
    if isinstance(data,dict): data=json.dumps(data).encode();mime='application/json'
    if mime: headers['Content-Type']=mime
    request=urllib.request.Request(BASE+path,headers=headers,data=data)
    try: response=urllib.request.urlopen(request,timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        assert response.status==status,(path,response.status,status)
        assert response.headers.get('Cache-Control')=='no-store'
        raw=response.read()
        if binary and status==200:
            assert response.headers.get('Content-Type') in ('image/png','image/jpeg')
            assert response.headers.get('X-Content-Type-Options')=='nosniff'
            assert response.headers.get('Cross-Origin-Resource-Policy')=='same-origin'
            assert int(response.headers['Content-Length'])==len(raw)
            result=raw
        else:
            result=json.loads(raw);result=result.get('data',result)
    count+=1
    return result
def login(name,portal,merchant=None):
    data={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: data['merchant']=merchant
    return req('auth/login',200,data=data)['access_token']
def chunk(tag,data):
    return struct.pack('>I',len(data))+tag+data+struct.pack('>I',zlib.crc32(tag+data)&0xffffffff)
def png(w,h):
    return b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>IIBBBBB',w,h,8,2,0,0,0))+chunk(b'tEXt',b'Comment\x00MERCHANT_SYNTHETIC_PRIVATE')+chunk(b'IDAT',zlib.compress((b'\0'+b'\x31\x9a\x77'*w)*h))+chunk(b'IEND',b'')
image=png(7,5)
def upload(status,token,data=image,mime='image/png',suffix=''):
    return req(root+'/upload'+suffix,status,token,data,mime)
def content(status,token,key,product=None):
    params={'object_key':key}
    if product is not None: params['product_id']=product
    return req(root+'/content?'+urllib.parse.urlencode(params),status,token,binary=True)
a=login('provider-test-merchant','merchant','ci-shop-a')
admin=login('admin','admin')
req(root,401)
upload(401,None)
req(root,403,admin)
upload(403,admin)
if os.environ.get('VALUE_CI_MERCHANT_IMAGES')!='1':
    assert req(root,503,a)['code']=='MERCHANT_IMAGES_DISABLED'
    assert upload(503,a)['code']=='MERCHANT_IMAGES_DISABLED'
    print('Merchant image API default disabled: passed')
    raise SystemExit(0)
assert os.environ['RUNNER_ENVIRONMENT']=='github-hosted' and os.environ['VALUE_DB_NAME']=='value_ecommerce_ci'
b=login('merchant-b','merchant','ci-shop-b')
staff=login('staff','merchant','ci-shop-a')
req(root,403,staff)
upload(403,staff)
req(root+'?merchant_public_id=ci-shop-b',422,a)
upload(422,a,suffix='?merchant_public_id=ci-shop-b')
upload(422,a,b'not an image')
upload(422,a,image,'image/jpeg')
upload(422,a,b'<svg/>','image/svg+xml')
upload(422,a,png(2049,1))
upload(422,a,b'x'*(2097152+1))
old_a=req(root,200,a)
old_b=req(root,200,b)
first=upload(200,a)
assert first['replayed'] is False and first['width_px']==7 and first['height_px']==5
key=first['object_key']
assert upload(200,a)==dict(first,replayed=True)
second=upload(200,b)
assert second['replayed'] is False and second['object_key']!=key and second['content_sha256']==first['content_sha256']
assert len(req(root,200,a)['items'])==len(old_a['items'])+1
assert len(req(root,200,b)['items'])==len(old_b['items'])+1
assert all(r['object_key']!=second['object_key'] for r in req(root,200,a)['items'])
assert all(r['object_key']!=key for r in req(root,200,b)['items'])
content(404,b,key)
content(404,a,second['object_key'])
content(401,None,key)
content(403,staff,key)
content(403,admin,key)
content(422,a,'../secret.jpg')
content(422,a,key,'101')
content(404,b,'demo-products/apple.jpg','101')
saved=content(200,a,key)
assert saved==content(200,b,second['object_key'])
assert b'MERCHANT_SYNTHETIC_PRIVATE' not in saved
assert hashlib.sha256(saved).hexdigest()==first['content_sha256']
path=pathlib.Path(os.environ['VALUE_CATALOG_IMAGE_ROOT'])/key.split('/')[-1]
assert path.read_bytes()==saved and stat.S_IMODE(path.stat().st_mode)==0o600
moved=path.with_suffix('.backup')
path.rename(moved)
try:
    content(503,a,key)
    upload(503,a)
finally: moved.rename(path)
assert content(200,a,key)==saved
# Candidate write must accept only a verified same-tenant reference.
p={'merchant_public_id':'ci-shop-a','category_id':'101','platform_category_id':'703','brand_id':'801','name':'Merchant image proposal only','idempotency_key':'merchant-image-ci-001','skus':[{'sku_code':'MERCHANT-IMAGE-CI-001','price':'7.00'}],'media':{'cover_key':key,'gallery':[{'object_key':key,'alt_text':'Synthetic'}],'detail':[],'sku_images':[{'sku_code':'MERCHANT-IMAGE-CI-001','object_key':key}]}}
drafts='merchant/products/v2/drafts'
foreign=dict(p,media=dict(p['media'],cover_key=second['object_key']))
assert req(drafts+'/save',409,a,foreign)['code']=='MEDIA_NOT_AVAILABLE'
d=req(drafts+'/save',200,a,p)
assert req(drafts+'/detail?draft_id='+d['draft_id'],200,a)['payload']['media']['cover_key']==key
req('admin/products/v2/images?merchant_public_id=ci-shop-a',403,a)
req('auth/logout',200,a,{})
req(root,401,a)
content(401,a,key)
print(f'Merchant isolated image HTTP: {count} checks passed (owner, scope, raw media, dedup, private bytes, draft linkage, no publication)')
