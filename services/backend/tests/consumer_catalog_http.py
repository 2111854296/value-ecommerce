# Actual anonymous HTTP; never emit image bytes.
import os,sys,json,hashlib,urllib.request,urllib.error,urllib.parse
base='http://127.0.0.1:18761/api/v1/public/catalog/'
n=0
def req(path,status,**q):
    global n
    url=base+path+('?' + urllib.parse.urlencode(q) if q else '')
    try: r=urllib.request.urlopen(urllib.request.Request(url,headers={'Accept':'application/json, image/jpeg, image/png'}),timeout=10)
    except urllib.error.HTTPError as e: r=e
    with r:
        assert r.status==status,(path,r.status,status)
        assert r.headers.get('Cache-Control')=='no-store'
        body=r.read()
        if status==200 and path=='cover':
            assert r.headers.get('Content-Type') in ('image/jpeg','image/png')
            assert r.headers.get('X-Content-Type-Options')=='nosniff'
            assert r.headers.get('Cross-Origin-Resource-Policy')=='same-origin'
            assert int(r.headers.get('Content-Length'))==len(body)
            data=hashlib.sha256(body).hexdigest()
        else: data=json.loads(body)
    n+=1
    return data
mode=sys.argv[1]
if mode=='disabled':
    for p in ['products','detail','cover']: assert req(p,503)['code']=='CAPABILITY_DISABLED'
elif mode=='revoked':
    p=os.environ['VALUE_CI_PUBLIC_PRODUCT']
    req('detail',404,id=p)
    req('cover',404,id=p)
    assert req('products',200,keyword='CI Expanded %_ A')['data']['total']=='0'
else:
    for q in [{'page':'0'},{'page_size':'101'},{'object_key':'private/test'},{'merchant_id':'101'}]: req('products',422,**q)
    req('detail',422,id='18446744073709551616')
    req('cover',422,id='1',object_key='private/test')
    if os.environ.get('VALUE_CI_USE_V2')!='1':
        req('products',503)
        req('detail',503,id='101')
        req('cover',503,id='101')
    else:
        p=os.environ['VALUE_CI_PUBLIC_PRODUCT'];hidden=os.environ['VALUE_CI_HIDDEN_PRODUCT']
        data=req('products',200,keyword='CI Expanded %_ A',page='1',page_size='1')['data']
        assert data['total']=='1' and data['items'][0]['id']==p
        item=data['items'][0]
        assert item['min_price']=='0.01' and item['max_price']=='0.01'
        assert item['cover_url']=='/api/v1/public/catalog/cover?id='+p
        assert not {'cover_key','cost_price','merchant_id','description'} & item.keys()
        detail=req('detail',200,id=p)['data']
        assert detail['id']==p and detail['skus'] and all('cost_price' not in s for s in detail['skus'])
        assert req('cover',200,id=p)==os.environ['VALUE_CI_PUBLIC_SHA']
        req('detail',404,id=hidden)
        req('cover',404,id=hidden)
        req('cover',404,id='18446744073709551615')
        assert req('products',200,keyword='CI Expanded %_ A',page='2',page_size='1')['data']['items']==[]
print(f'A-CATALOG-01B anonymous HTTP {mode}: {n} requests passed')
