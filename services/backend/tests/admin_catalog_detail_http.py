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
root='admin/products/v2/expanded/detail'
a=login('admin','admin')
m=login('provider-test-merchant','merchant','ci-shop-a')
req(root+'?record_id=101',401);req(root+'?record_id=101',403,m)
for q in ['', '?record_id=0','?record_id=01','?record_id=18446744073709551616','?record_id[]=101','?record_id=101&merchant_id=102','?record_id=101&role=platform-admin','?record_id=101&page=2']:
    req(root+q,422,a)
req('admin/products/detail?record_id=101',200,a)
if os.environ.get('VALUE_CI_USE_V2')!='1':
    req(root+'?record_id=101',503,a)
    print('Admin expanded catalog detail legacy schema: safe 503; original detail available')
    raise SystemExit(0)
def detail(id): return req(root+'?record_id='+id,200,a)
lst=req('admin/products/v2/expanded?keyword=CI%20Expanded',200,a)
ids={x['spu_code']:x['id'] for x in lst['items']}
d=detail(ids['CI-EXPANDED-A'])
assert d['record']['barcode']=='0000123' and d['record']['manufacturer_name']=='Synthetic Maker'
assert d['record']['catalog_brand_name']=='CI Expanded Brand' and d['record']['has_cover']==1
assert len(d['parameters'])==1 and d['parameters'][0]['parameter_value']=='Synthetic cotton'
assert len(d['options'])==1 and len(d['option_values'])==1 and d['option_values'][0]['option_id']==d['options'][0]['id']
s=next(x for x in d['skus'] if x['sku_code']=='CI-EXPANDED-SKU-1')
assert s['barcode']=='0000456' and s['weight_grams']=='0' and s['length_mm']=='4294967295' and s['width_mm'] is None
assert s['price']=='0.01' and len(d['skus'])==2 and d['skus'][1]['price']=='999999999999.99'
assert d['sku_options']==[{'sku_id':s['id'],'option_id':d['options'][0]['id'],'option_value_id':d['option_values'][0]['id']}]
assert len(d['inventory'])==1 and d['inventory'][0]['sku_id']==s['id'] and d['inventory'][0]['quantity']=='0' and d['inventory'][0]['reserved_quantity']=='0'
assert d['shipping_template']['template_code']=='CI-DETAIL-SHIP' and d['shipping_template']['revision']=='1'
assert len(d['media'])==1 and d['media'][0]['has_resource']==1 and not any(d['truncated'].values())
for forbidden in ['cost_price','member_price','object_key','cover_key','image_key','private/detail-hidden.jpg','private/not-served.jpg','actor_user_id','merchant_id','123.45']:
    assert forbidden not in json.dumps(d)
empty=detail(ids['CI-EXPANDED-B'])
for k in ['skus','options','option_values','sku_options','parameters','inventory','media']:
    assert empty[k]==[]
assert empty['shipping_template'] is None
other=detail(ids['CI-EXPANDED-C'])
assert len(other['skus'])==1 and other['inventory'][0]['quantity']=='8' and other['shipping_template'] is None
assert other['parameters']==[] and other['options']==[] and other['media']==[]
req(root+'?record_id=18446744073709551615',404,a)
old=req('admin/products/v2/detail?record_id='+ids['CI-EXPANDED-A'],200,a)
assert 'parameters' not in old and 'inventory' not in old
req('auth/logout',200,a,{})
req(root+'?record_id=101',401,a)
print(f'Admin expanded catalog detail HTTP: {count} checks passed (exact fields, options, store stock, template link, scope, legacy shape)')
