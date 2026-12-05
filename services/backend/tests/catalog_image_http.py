# Real HTTP with locally constructed synthetic PNG; never print image bytes.
import os, json, urllib.request, urllib.error, struct, zlib, hashlib, pathlib, stat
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
upload(401,token=None)
upload(403,token=merchant)
root=pathlib.Path(os.environ['VALUE_CATALOG_IMAGE_ROOT'])
if os.environ.get('VALUE_CI_USE_V2')!='1':
    upload(503)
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
print(f'Catalog image upload HTTP: {count} checks passed (private filesystem, path-only DB candidate, tenant and MIME boundary)')
