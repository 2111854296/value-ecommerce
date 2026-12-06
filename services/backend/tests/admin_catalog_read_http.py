import json, os, urllib.request, urllib.error, urllib.parse
base='http://127.0.0.1:18761/api/v1/'
count=0
def req(path,status,token=None,body=None):
    global count
    h={'Accept':'application/json'}
    if token: h['Authorization']='Bearer '+token
    if body is not None: h['Content-Type']='application/json'
    r=urllib.request.Request(base+path,headers=h,data=None if body is None else json.dumps(body).encode())
    try: response=urllib.request.urlopen(r,timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        value=json.load(response)
        assert response.status==status,(path,response.status,status,value.get('code'))
        assert response.headers.get('Cache-Control')=='no-store'
    count+=1
    return value.get('data',value)
def login(name,portal,merchant=None):
    b={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: b['merchant']=merchant
    return req('auth/login',200,body=b)['access_token']
root='admin/products/v2/expanded'
a=login('admin','admin')
m=login('provider-test-merchant','merchant','ci-shop-a')
req(root,401);req(root,403,m)
for q in ['page=0','page_size=101','status=-1','status=256','keyword=','role=platform-admin','merchant_id=101','brand_id=18446744073709551616','category_id=0','platform_category_id=01','review_status[]=draft','keyword[]=a','merchant_public_id=bad%20id','price=1']:
    req(root+'?'+q,422,a)
req('admin/products?page_size=1',200,a)
if os.environ.get('VALUE_CI_USE_V2')!='1':
    req(root,503,a)
    print('Admin expanded catalog legacy schema: safe 503; original list available')
    raise SystemExit(0)
def search(**q):
    return req(root+'?'+urllib.parse.urlencode(q),200,a)
x=search(keyword='CI Expanded')
assert x['total']==3 and len(x['items'])==3
p={v['spu_code']:v for v in x['items']}
first=p['CI-EXPANDED-A']; empty=p['CI-EXPANDED-B']; other=p['CI-EXPANDED-C']
assert first['sku_count']=='2' and first['catalog_price_min']=='0.01' and first['catalog_price_max']=='999999999999.99'
assert first['inventory_row_count']=='1' and first['inventory_sku_count']=='1'
assert first['recorded_stock_quantity']=='0' and first['recorded_reserved_quantity']=='0'
assert first['has_cover']==1 and first['catalog_brand_name']=='CI Expanded Brand' and first['platform_root_name']=='Root'
assert empty['sku_count']=='0' and empty['catalog_price_min'] is None and empty['catalog_price_max'] is None
assert empty['inventory_row_count']=='0' and empty['inventory_sku_count']=='0'
assert empty['recorded_stock_quantity'] is None and empty['recorded_reserved_quantity'] is None and empty['has_cover']==0
assert other['sku_count']=='1' and other['catalog_price_min']=='1.20' and other['recorded_stock_quantity']=='8' and other['recorded_reserved_quantity']=='2'
assert search(keyword='%_')['total']==1
assert search(keyword=first['id'])['items']==[first]
assert search(keyword='CI-EXPANDED-A')['items']==[first]
assert search(keyword="' OR 1=1 --")['total']==0
assert search(keyword='CI Expanded',merchant_public_id='ci-shop-a')['total']==2
assert search(keyword='CI Expanded',merchant_public_id='ci-shop-b')['items']==[other]
assert search(keyword='CI Expanded',category_id='101')['total']==2
assert search(keyword='CI Expanded',platform_category_id='703')['items']==[first]
assert search(keyword='CI Expanded',brand_id=first['brand_id'])['items']==[first]
assert search(keyword='CI Expanded',merchant_public_id='ci-shop-b',brand_id=first['brand_id'])['total']==0
assert search(keyword='CI Expanded',status=0,review_status='draft')['items']==[empty]
assert search(keyword='CI Expanded',review_status='not-matched')['total']==0
p1=search(keyword='CI Expanded',page=1,page_size=1);p2=search(keyword='CI Expanded',page=2,page_size=1)
assert p1['total']==p2['total']==3 and p1['items'][0]['id']!=p2['items'][0]['id']
assert search(keyword='CI Expanded',page=10000,page_size=1)['items']==[]
serialized=json.dumps(x)
for s in ['private/not-served.jpg','cost_price','member_price','cover_key','description','merchant_id','123.45']:
    assert s not in serialized
legacy=req('admin/products/v2?page_size=1',200,a)
assert 'sku_count' not in legacy['items'][0] and 'cover_key' in legacy['items'][0]
req('auth/logout',200,a,{})
req(root,401,a)
print(f'Admin expanded catalog HTTP: {count} checks passed (literal filters, exact price, stock coverage, unknown vs zero, access, legacy shape)')
