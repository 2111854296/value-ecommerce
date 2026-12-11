# Real anonymous directory requests; same eligible goods and store stock.
import os,sys,json,urllib.request,urllib.error,urllib.parse
base='http://127.0.0.1:18761/api/v1/public/catalog/'
n=0
def req(path,status,**q):
    global n
    url=base+path+('?' + urllib.parse.urlencode(q) if q else '')
    try: r=urllib.request.urlopen(url,timeout=10)
    except urllib.error.HTTPError as e: r=e
    with r:
        assert r.status==status,(path,r.status,status)
        assert r.headers.get('Cache-Control')=='no-store'
        body=json.loads(r.read())
    n+=1
    return body.get('data',body)
mode=sys.argv[1]
routes=['categories','merchants','merchants/detail','stores','stores/detail']
if mode=='disabled':
    for path in routes: assert req(path,503)['code']=='CAPABILITY_DISABLED'
elif mode=='revoked':
    assert req('merchants/detail',404,merchant_public_id='ci-shop-a')['code']=='NOT_FOUND'
    req('stores/detail',404,id='101')
    assert req('products',200,store_id='101')['total']=='0'
    assert req('categories',200,merchant_public_id='ci-shop-a')['total']=='0'
else:
    req('categories',422,page='0')
    req('stores',422,object_key='private')
    req('merchants/detail',422)
    req('stores/detail',422,id='0')
    req('products',422,store_id='18446744073709551616')
    if os.environ.get('VALUE_CI_USE_V2')!='1':
        for path in ['categories','merchants','stores']:req(path,503)
        req('merchants/detail',503,merchant_public_id='ci-shop-a')
        req('stores/detail',503,id='101')
        req('products',503,store_id='101')
    else:
        p=os.environ['VALUE_CI_PUBLIC_PRODUCT']
        merchant=req('merchants/detail',200,merchant_public_id='ci-shop-a')
        assert merchant['id']=='ci-shop-a' and merchant['product_count']=='1'
        assert set(merchant)=={'id','name','product_count'}
        assert req('merchants',200,merchant_public_id='ci-shop-a')['total']=='1'
        store=req('stores/detail',200,id='101')
        assert store['merchant_public_id']=='ci-shop-a' and store['product_count']=='1'
        assert set(store)=={'id','name','merchant_public_id','product_count'}
        assert req('stores',200,merchant_public_id='ci-shop-a')['total']=='1'
        assert req('stores',200,merchant_public_id='ci-shop-a',page='2',page_size='1')['items']==[]
        cats=req('categories',200,merchant_public_id='ci-shop-a')
        assert cats['total']=='1' and cats['items'][0]['product_count']=='1'
        assert set(cats['items'][0])=={'id','name','merchant_public_id','product_count'}
        products=req('products',200,store_id='101',category_id=cats['items'][0]['id'],merchant_public_id='ci-shop-a',keyword='CI Expanded %_ A')
        assert products['total']=='1' and products['items'][0]['id']==p and products['items'][0]['min_price']=='0.01'
        assert req('products',200,store_id='18446744073709551615')['total']=='0'
        req('stores/detail',404,id='18446744073709551615')
        req('merchants/detail',404,merchant_public_id='does-not-exist')
print(f'A-CATALOG-02 anonymous directory HTTP {mode}: {n} requests passed')
