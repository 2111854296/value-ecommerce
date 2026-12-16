import json, urllib.request, urllib.error, sys
base="http://127.0.0.1:18766/api/app/v1/orders/"
count=0
def post(path,body,status,token=None,code=None):
    global count
    count+=1
    headers={"Content-Type":"application/json"}
    if token: headers["Authorization"]="Bearer "+token
    try: r=urllib.request.urlopen(urllib.request.Request(base+path,data=json.dumps(body).encode(),headers=headers,method="POST"),timeout=10)
    except urllib.error.HTTPError as e: r=e
    raw=r.read()
    assert r.status==status,(path,r.status,r.headers.get('Content-Type'))
    assert 'application/json' in r.headers.get('Content-Type',''),(path,r.status,r.headers.get('Content-Type'))
    data=json.loads(raw)
    assert r.status==status,(path,r.status,data)
    assert r.headers.get("Cache-Control")=="no-store"
    if code: assert data["code"]==code,data
    return data.get("data")
owner="1"*64
body={"merchant_id":"1","store_id":"1","address_id":"1","items":[{"sku_id":"1","quantity":1}]}
if sys.argv[1]=="disabled":
    for path,b in [("quote",body),("drafts",body),("0123456789abcdef0123456789abcdef/cancel",{"idempotency_key":"ci"})]: post(path,b,503,owner,"CAPABILITY_DISABLED")
else:
    post("quote",body,401,None,"UNAUTHENTICATED")
    post("quote",body,401,"a"*64,"UNAUTHENTICATED")
    post("quote",{**body,"buyer_id":"1"},422,owner,"INVALID_REQUEST")
    post("drafts",{**body,"quote_fingerprint":"bad","idempotency_key":"ci"},422,owner,"INVALID_REQUEST")
    post("0123456789abcdef0123456789abcdef/cancel",{"idempotency_key":"ci"},404,owner,"NOT_FOUND")
    post("quote",{**body,"merchant_id":"9223372036854775807"},404,owner,"NOT_FOUND")
print("C-04 transaction HTTP",sys.argv[1],count,"requests passed")
