import json
import subprocess
import sys
import urllib.error
import urllib.request

base = 'http://127.0.0.1:18766/api/app/v1/'
owner, other = '1'*64, '2'*64
count = 0

def req(method,path,status,token=owner,body=None,code=None):
    global count
    headers = {'Accept':'application/json'}
    if token: headers['Authorization'] = 'Bearer '+token
    raw = None
    if body is not None:
        headers['Content-Type']='application/json'
        raw=json.dumps(body).encode()
    try: r=urllib.request.urlopen(urllib.request.Request(base+path,data=raw,headers=headers,method=method),timeout=10)
    except urllib.error.HTTPError as e: r=e
    with r:
        assert r.status==status,(method,path,r.status,status,r.read())
        assert r.headers.get('Cache-Control')=='no-store'
        result=json.load(r)
        if code: assert result['code']==code,(path,result)
        count+=1
        return result.get('data',result)

def fixture(action):
    return subprocess.check_output(['php','../tests/consumer/checkout_preview_fixture.php',action],text=True).strip()

def preview(address,status=200,token=owner,code=None):
    return req('POST','cart/checkout-preview',status,token,{'address_id':address},code)

if sys.argv[1]=='disabled':
    preview('1',503,code='CAPABILITY_DISABLED')
    req('POST','cart/checkout-confirmation',503,body={'address_id':'1','snapshot_token':'0'*64},code='CAPABILITY_DISABLED')
else:
    address={'recipient_name':'CI Recipient','recipient_phone':'12345678901','country_code':'CN','province_name':'CI Province','city_name':'CI City','district_name':'CI District','street_address':'CI Street'}
    own=req('POST','addresses',201,body=address)['record']['id']
    foreign=req('POST','addresses',201,token=other,body=address)['record']['id']
    for token in [None,'a'*64,'b'*64,'c'*64,'d'*64,'e'*64,'f'*64]:
        preview(own,401,token=token,code='UNAUTHENTICATED')
    for bad in [{},{'address_id':1},{'address_id':'0'},{'address_id':'18446744073709551616'},{'address_id':own,'price':'0.00'},{'address_id':own,'user_id':'1'}]:
        req('POST','cart/checkout-preview',422,body=bad,code='INVALID_REQUEST')
    req('POST','cart/checkout-preview?user_id=1',422,body={'address_id':own},code='INVALID_REQUEST')
    preview(foreign,404,code='NOT_FOUND')
    preview(own,404,token=other,code='NOT_FOUND')
    preview(own,409,code='EMPTY_SELECTION')
    small={'sku_id':'994001','store_id':'994001','quantity':3}
    large={'sku_id':'994013','store_id':'994001','quantity':2}
    req('POST','cart/items',200,body=small|{'selected':False})
    preview(own,409,code='EMPTY_SELECTION')
    req('POST','cart/items',200,body=large)
    req('POST','cart/items',200,token=other,body=small)
    before=fixture('snapshot')
    p=preview(own)
    assert p['goods_amount']=='1999999999999.98' and len(p['items'])==1
    assert p['items'][0]['unit_price']=='999999999999.99' and p['items'][0]['line_amount']==p['goods_amount']
    assert p['address_id']==own and p['store_id']=='994001' and p['merchant_public_id']=='catalog-ci-merchant'
    assert p['status']=='subtotal_only' and p['delivery_status']=='unverified' and p['can_create_order'] is False
    assert all(p[k] is None for k in ['shipping_amount','discount_amount','voucher_amount','payable_amount'])
    assert preview(foreign,token=other)['goods_amount']=='37.02'
    assert preview(own)==p
    def confirm(snapshot,status=200,token=owner,address_id=own,code=None):
        return req('POST','cart/checkout-confirmation',status,token,{'address_id':address_id,'snapshot_token':snapshot},code)
    token=p['snapshot_token']
    assert len(token)==64 and confirm(token)==p
    confirm('0'*64,409,code='CHECKOUT_CHANGED')
    confirm('invalid',422,code='INVALID_REQUEST')
    confirm(token,401,token=None,code='UNAUTHENTICATED')
    confirm(token,404,token=other,code='NOT_FOUND')
    confirm(token,409,token=other,address_id=foreign,code='CHECKOUT_CHANGED')
    assert fixture('snapshot')==before
    # Country and postal code participate even when optional for an address.
    req('PATCH','addresses/'+own,200,body={'postal_code':'100000'})
    before=fixture('snapshot')
    confirm(token,409,code='CHECKOUT_CHANGED')
    postal_token=preview(own)['snapshot_token']
    assert confirm(postal_token)['snapshot_token']==postal_token
    assert fixture('snapshot')==before
    req('PATCH','addresses/'+own,200,body={'country_code':'US'})
    before=fixture('snapshot')
    confirm(postal_token,409,code='CHECKOUT_CHANGED')
    country_token=preview(own)['snapshot_token']
    assert confirm(country_token)['snapshot_token']==country_token
    assert fixture('snapshot')==before
    req('POST','cart/items',200,body=small)
    before=fixture('snapshot')
    assert preview(own)['goods_amount']=='2000000000037.00'
    confirm(country_token,409,code='CHECKOUT_CHANGED')
    new_token=preview(own)['snapshot_token']
    assert fixture('snapshot')==before
    fixture('price-change')
    before=fixture('snapshot')
    assert preview(own)['goods_amount']=='2000000000000.28'
    confirm(new_token,409,code='CHECKOUT_CHANGED')
    current=preview(own)
    assert confirm(current['snapshot_token'])==current
    assert fixture('snapshot')==before
    fixture('low-stock')
    before=fixture('snapshot')
    preview(own,409,code='INSUFFICIENT_STOCK')
    assert fixture('snapshot')==before
    fixture('restore')
    fixture('off-shelf')
    before=fixture('snapshot')
    preview(own,409,code='SKU_UNAVAILABLE')
    assert fixture('snapshot')==before
    fixture('restore')
    # Batch selection must be atomic even when an existing item becomes unavailable.
    req('POST','cart/select-all',200,body={'selected':False})
    fixture('low-stock')
    before=fixture('snapshot')
    req('POST','cart/select-all',409,body={'selected':True},code='INSUFFICIENT_STOCK')
    assert fixture('snapshot')==before
    req('POST','cart/stores/994001/select',409,body={'selected':True},code='INSUFFICIENT_STOCK')
    assert fixture('snapshot')==before
    assert all(not row['selected'] for row in req('GET','cart',200)['items'])
    assert all(row['selected'] for row in req('GET','cart',200,token=other)['items'])
    fixture('restore')
    req('POST','cart/select-all',200,body={'selected':True})
    fixture('off-shelf')
    assert req('POST','cart/select-all',200,body={'selected':False})['selected'] is False
    before=fixture('snapshot')
    req('POST','cart/stores/994001/select',409,body={'selected':True},code='SKU_UNAVAILABLE')
    assert fixture('snapshot')==before
    fixture('restore')
    req('POST','cart/select-all',200,body={'selected':True})
    fixture('second-store')
    req('POST','cart/items',200,body=large|{'store_id':'994002'})
    before=fixture('snapshot')
    preview(own,409,code='MULTI_STORE_UNSUPPORTED')
    assert fixture('snapshot')==before
    req('POST','cart/stores/994002/select',200,body={'selected':False})
    req('DELETE','addresses/'+own,200)
    before=fixture('snapshot')
    preview(own,404,code='NOT_FOUND')
    assert fixture('snapshot')==before
print(f'C checkout preview {sys.argv[1]}: {count} real HTTP requests passed; enabled mode includes database invariants')
