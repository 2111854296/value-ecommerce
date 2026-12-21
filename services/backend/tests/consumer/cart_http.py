import json, sys, urllib.request, urllib.error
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
    try: r=urllib.request.urlopen(urllib.request.Request(base+path, data=raw, headers=headers, method=method),timeout=10)
    except urllib.error.HTTPError as e: r=e
    with r:
        assert r.status==status,(method,path,r.status,status)
        assert r.headers.get('Cache-Control')=='no-store'
        result=json.load(r)
        if code: assert result['code']==code,(path,result)
        count+=1
        return result.get('data',result)
item={'sku_id':'994013','store_id':'994001','quantity':2}
if sys.argv[1]=='disabled':
    for method,path,body in [('GET','cart',None),('POST','cart/items',item),('PATCH','cart/items/1',{'quantity':1}),('DELETE','cart/items/1',None)]:
        req(method,path,503,body=body,code='CAPABILITY_DISABLED')
else:
    for token in [None,'a'*64,'b'*64,'c'*64,'d'*64,'e'*64,'f'*64]:
        req('GET','cart',401,token=token,code='UNAUTHENTICATED')
    assert req('GET','cart',200)['total']=='0'
    for bad in [{'quantity':0},{'quantity':1001},{'quantity':'2'},{'selected':1},{'user_id':'1'},{'sku_id':994013}]:
        req('POST','cart/items',422,body=item|bad,code='INVALID_REQUEST')
    req('POST','cart/items',409,body=item|{'quantity':6},code='INSUFFICIENT_STOCK')
    req('POST','cart/items',409,body=item|{'sku_id':'994002'},code='SKU_UNAVAILABLE')
    row=req('POST','cart/items',200,body=item)
    ident=row['id']
    assert row['quantity']==2 and row['selected'] and row['available'] and row['price']=='999999999999.99'
    assert req('POST','cart/items',200,body=item)['id']==ident
    assert req('GET','cart',200)['total']=='1'
    assert req('GET','cart?page=2&page_size=1',200)['items']==[]
    assert req('GET','cart',200,token=other)['total']=='0'
    req('PATCH','cart/items/'+ident,404,token=other,body={'quantity':1},code='NOT_FOUND')
    req('DELETE','cart/items/'+ident,404,token=other,code='NOT_FOUND')
    req('PATCH','cart/items/'+ident,422,body={},code='INVALID_REQUEST')
    req('PATCH','cart/items/'+ident,409,body={'quantity':6},code='INSUFFICIENT_STOCK')
    row=req('PATCH','cart/items/'+ident,200,body={'quantity':3,'selected':False})
    assert row['quantity']==3 and not row['selected']
    assert req('PATCH','cart/items/'+ident,200,body={'selected':True})['selected']
    assert req('DELETE','cart/items/'+ident,200)['deleted']
    req('DELETE','cart/items/'+ident,404,code='NOT_FOUND')
    assert req('GET','cart',200)['total']=='0'
if sys.argv[1]=='disabled':
    for method,path,body in [('POST','cart/select-all',{'selected':True}),('POST','cart/stores/994001/select',{'selected':True}),('DELETE','cart/selected',None)]:
        req(method,path,503,body=body,code='CAPABILITY_DISABLED')
else:
    row=req('POST','cart/items',200,body=item)
    other_row=req('POST','cart/items',200,token=other,body=item)
    assert req('POST','cart/stores/994001/select',200,body={'selected':False})=={'matched_count':'1','selected':False}
    assert not req('GET','cart',200)['items'][0]['selected']
    assert req('GET','cart',200,token=other)['items'][0]['selected']
    assert req('DELETE','cart/selected',200)['deleted_count']=='0'
    req('POST','cart/select-all',422,body={'selected':1},code='INVALID_REQUEST')
    assert req('POST','cart/select-all',200,body={'selected':True})['matched_count']=='1'
    assert req('DELETE','cart/selected',200)['deleted_count']=='1'
    assert req('GET','cart',200,token=other)['total']=='1'
    assert req('DELETE','cart/selected',200,token=other)['deleted_count']=='1'
print(f'C cart {sys.argv[1]}: {count} real HTTP requests passed')
