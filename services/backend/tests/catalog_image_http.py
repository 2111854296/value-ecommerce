# Real HTTP with locally constructed synthetic PNG; never print image bytes.
import copy, os, json, urllib.request, urllib.error, urllib.parse, struct, zlib, hashlib, pathlib, stat
BASE='http://127.0.0.1:18761/api/v1/'
count=0
def req(path, expected, data, mime='application/json', token=None):
    global count
    headers={'Accept':'application/json','Content-Type':mime}
    if token: headers['Authorization']='Bearer '+token
    r=urllib.request.Request(BASE+path,data=data,headers=headers)
    try: response=urllib.request.urlopen(r,timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        body=json.load(response)
        assert response.status==expected,(path,response.status,expected,body.get('code'))
        assert response.headers.get('Cache-Control')=='no-store'
    count+=1
    return body.get('data',body)
def login(name,portal,merchant=None):
    data={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: data['merchant']=merchant
    return req('auth/login',200,json.dumps(data).encode())['access_token']
def chunk(tag, data):
    return struct.pack('>I',len(data))+tag+data+struct.pack('>I',zlib.crc32(tag+data)&0xffffffff)
def png(w,h):
    return b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>IIBBBBB',w,h,8,2,0,0,0))+chunk(b'tEXt',b'Comment\x00SYNTHETIC_PRIVATE_MARKER')+chunk(b'IDAT',zlib.compress((b'\0'+b'\x80\x20\x40'*w)*h))+chunk(b'IEND',b'')
admin=login('admin','admin')
merchant=login('provider-test-merchant','merchant','ci-shop-a')
image=png(3,2)
route='admin/products/v2/images/upload?merchant_public_id='
def upload(expected, data=image, mime='image/png', token=admin, shop='ci-shop-a'):
    return req(route+shop,expected,data,mime,token)
def read_image(expected,shop='ci-shop-a',key=None,token=admin,product=None):
    global count
    params={'merchant_public_id':shop}
    if key is not None: params['object_key']=key
    if product is not None: params['product_id']=product
    url=BASE+'admin/products/v2/images'+('/content' if key is not None else '')+'?'+urllib.parse.urlencode(params)
    headers={'Accept':'image/png, image/jpeg' if key is not None else 'application/json'}
    if token: headers['Authorization']='Bearer '+token
    try: response=urllib.request.urlopen(urllib.request.Request(url,headers=headers),timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        assert response.status==expected,(response.status,expected)
        assert response.headers.get('Cache-Control')=='no-store'
        data=response.read()
        if expected==200 and key is not None:
            assert response.headers.get('Content-Type')==('image/jpeg' if key.endswith('.jpg') else 'image/png')
            assert response.headers.get('X-Content-Type-Options')=='nosniff'
            assert response.headers.get('Cross-Origin-Resource-Policy')=='same-origin'
            assert int(response.headers.get('Content-Length'))==len(data)
        else:
            body=json.loads(data);data=body.get('data',body)
    count+=1
    return data
upload(401,token=None)
upload(403,token=merchant)
root=pathlib.Path(os.environ['VALUE_CATALOG_IMAGE_ROOT'])
if os.environ.get('VALUE_CI_USE_V2')!='1':
    upload(503)
    read_image(503)
    read_image(503,key='catalog-images/'+'a'*32+'.png')
    assert not list(root.iterdir())
else:
    upload(404,shop='no-such-tenant')
    upload(422,shop='ci-shop-a&role=admin')
    upload(422,b'not an image')
    upload(422,image,mime='image/jpeg')
    upload(422,b'<svg xmlns="http://www.w3.org/2000/svg"/>','image/svg+xml')
    upload(422,png(2049,1))
    upload(422,b'x'*(2097152+1))
    first=upload(200)
    assert set(first)=={'object_key','mime_type','width_px','height_px','byte_size','content_sha256','replayed'}
    assert first['width_px']==3 and first['height_px']==2 and first['mime_type']=='image/png' and not first['replayed']
    key=first['object_key']
    assert key.startswith('catalog-images/') and key.endswith('.png')
    path=root/key.split('/')[-1]
    saved=path.read_bytes()
    assert len(saved)==first['byte_size'] and hashlib.sha256(saved).hexdigest()==first['content_sha256']
    assert b'SYNTHETIC_PRIVATE_MARKER' not in saved and stat.S_IMODE(path.stat().st_mode)==0o600
    assert upload(200)==dict(first,replayed=True)
    second=upload(200,shop='ci-shop-b')
    assert not second['replayed'] and second['object_key']!=key and second['content_sha256']==first['content_sha256']
    assert (root/second['object_key'].split('/')[-1]).read_bytes()==saved
    assert len(list(root.iterdir()))==2
    # Replays fail closed if the registered file is missing, then recover.
    moved=path.with_suffix('.backup')
    path.rename(moved)
    try: upload(503)
    finally: moved.rename(path)
    assert upload(200)==dict(first,replayed=True)
    assert len(list(root.iterdir()))==2
    read_image(401,token=None)
    read_image(403,token=merchant)
    read_image(401,key=key,token=None)
    read_image(403,key=key,token=merchant)
    read_image(404,shop='no-such-tenant')
    assert read_image(200)=={'items':[{k:v for k,v in first.items() if k!='replayed'}],'truncated':False}
    assert read_image(200,shop='ci-shop-b')['items'][0]['object_key']==second['object_key']
    assert read_image(200,key=key)==saved
    assert read_image(200,shop='ci-shop-b',key=second['object_key'])==saved
    read_image(404,shop='ci-shop-b',key=key)
    read_image(404,key=second['object_key'])
    read_image(404,key='catalog-images/'+'a'*32+'.png')
    read_image(422,key='../private/secret.jpg')
    legacy='demo-products/apple.jpg'
    legacy_root=pathlib.Path(os.environ['VALUE_CATALOG_LEGACY_IMAGE_ROOT'])
    legacy_path=legacy_root/'apple.jpg'
    original=legacy_path.read_bytes()
    read_image(401,key=legacy,product='101',token=None)
    read_image(403,key=legacy,product='101',token=merchant)
    read_image(422,key=legacy)
    read_image(422,key=legacy,product='0')
    read_image(404,key=legacy,product='102')
    read_image(404,key=legacy,product='101',shop='ci-shop-b')
    read_image(404,key='demo-products/banana.jpg',product='101')
    read_image(422,key=key,product='101')
    assert read_image(200,key=legacy,product='101')==original
    legacy_path.rename(legacy_root/'apple.backup')
    try:
        read_image(503,key=legacy,product='101')
        legacy_path.symlink_to(legacy_root/'apple.backup')
        try: read_image(503,key=legacy,product='101')
        finally: legacy_path.unlink()
    finally: (legacy_root/'apple.backup').rename(legacy_path)
    legacy_path.write_bytes(b'x'*len(original))
    try: read_image(503,key=legacy,product='101')
    finally: legacy_path.write_bytes(original)
    assert read_image(200,key=legacy,product='101')==original
    print('Catalog historical JPEG: original bytes, scope, missing, symlink, corrupt and recovery checks passed')
    # A fresh revision referencing a legacy image must verify the file, even if
    # the old revision and the formal association both still exist.
    legacy_detail=BASE+'admin/products/v2/drafts/prepare?'+urllib.parse.urlencode({'merchant_public_id':'ci-shop-a','product_id':'101'})
    with urllib.request.urlopen(urllib.request.Request(legacy_detail,headers={'Authorization':'Bearer '+admin,'Accept':'application/json'}),timeout=10) as response:
        old=json.load(response)['data']
    assert old['revision']=='2'
    # Preserve the independent read-back baseline, including nested media.
    legacy_body=dict(copy.deepcopy(old['payload']),draft_id=old['draft_id'],expected_version=old['revision'],idempotency_key='catalog-ci-legacy-integrity-001')
    # Negative probes only: no new revision, no change to existing persistence counts.
    legacy_body['media']['cover_key']=legacy
    legacy_path.rename(legacy_root/'apple.backup')
    try:
        assert req('admin/products/v2/drafts/save',503,json.dumps(legacy_body).encode(),token=admin)['code']=='SERVICE_UNAVAILABLE'
    finally: (legacy_root/'apple.backup').rename(legacy_path)
    legacy_path.write_bytes(b'x'*len(original))
    try:
        assert req('admin/products/v2/drafts/save',503,json.dumps(legacy_body).encode(),token=admin)['code']=='SERVICE_UNAVAILABLE'
    finally: legacy_path.write_bytes(original)
    with urllib.request.urlopen(urllib.request.Request(legacy_detail,headers={'Authorization':'Bearer '+admin,'Accept':'application/json'}),timeout=10) as response:
        assert json.load(response)['data']==old
    assert read_image(200,key=legacy,product='101')==original
    print('Catalog legacy draft integrity: missing and corrupted bytes rejected without revision change')
    # New product draft references only verified assets of its own merchant.
    body={'merchant_public_id':'ci-shop-a','category_id':'101','platform_category_id':'703','brand_id':'801','name':'CI uploaded image draft','idempotency_key':'catalog-ci-upload-draft-001','skus':[{'sku_code':'CI-UPLOADED-SKU','price':'7.00'}],
          'media':{'cover_key':key,'gallery':[{'object_key':key,'alt_text':'Front'}],'detail':[],'sku_images':[{'sku_code':'CI-UPLOADED-SKU','object_key':key}]}}
    def save_draft(expected):
        return req('admin/products/v2/drafts/save',expected,json.dumps(body).encode(),token=admin)
    body['media']['cover_key']=second['object_key']
    assert save_draft(409)['code']=='MEDIA_NOT_AVAILABLE'
    body['media']['cover_key']=key
    path.rename(moved)
    try:
        read_image(503,key=key)
        assert save_draft(503)['code']=='SERVICE_UNAVAILABLE'
    finally:
        moved.rename(path)
    result=save_draft(200)
    assert result['revision']=='1' and not result['replayed']
    assert save_draft(200)==dict(result,replayed=True)
    detail_url=BASE+'admin/products/v2/drafts/detail?'+urllib.parse.urlencode({'merchant_public_id':'ci-shop-a','draft_id':result['draft_id']})
    with urllib.request.urlopen(urllib.request.Request(detail_url,headers={'Authorization':'Bearer '+admin,'Accept':'application/json'}),timeout=10) as response:
        assert response.status==200
        assert json.load(response)['data']['payload']['media']==body['media']
    count+=1
    # Corrupted content cannot be served, even if the file still exists.
    path.write_bytes(b'x'*len(saved))
    try: read_image(503,key=key)
    finally: path.write_bytes(saved)
    assert read_image(200,key=key)==saved
print(f'Catalog image upload HTTP: {count} checks passed (private filesystem, path-only DB candidate, tenant and MIME boundary)')
