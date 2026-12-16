import json, urllib.request, urllib.error, sys
import hmac, hashlib
from concurrent.futures import ThreadPoolExecutor
from threading import Lock
base="http://127.0.0.1:18766/api/app/v1/orders/"
count=0
counter_lock=Lock()
def post(path,body,status,token=None,code=None,peer=False):
    global count
    with counter_lock:
        count+=1
    headers={"Content-Type":"application/json"}
    if token: headers["Authorization"]="Bearer "+token
    url=(base.rsplit('orders/',1)[0]+path[3:] if path.startswith('../') else base+path)
    if peer: url=url.replace(':18766/',':18767/')
    try: r=urllib.request.urlopen(urllib.request.Request(url,data=json.dumps(body).encode(),headers=headers,method="POST"),timeout=10)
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
    post("drafts",{**body,"quote_fingerprint":"bad","confirmation_token":"0"*64,"idempotency_key":"ci"},422,owner,"INVALID_REQUEST")
    post("0123456789abcdef0123456789abcdef/cancel",{"idempotency_key":"ci"},404,owner,"NOT_FOUND")
    post("quote",{**body,"merchant_id":"9223372036854775807"},404,owner,"NOT_FOUND")
    # A synthetic address for each buyer and real catalog offer.
    address={"recipient_name":"CI Transaction","recipient_phone":"12345678901","country_code":"CN","province_name":"CI Province","city_name":"CI City","district_name":"CI District","street_address":"CI Street"}
    other="2"*64
    own=post("../addresses",address,201,owner)["record"]["id"]
    foreign=post("../addresses",address,201,other)["record"]["id"]
    selected={"merchant_id":"994001","store_id":"994001","address_id":own,"items":[{"sku_id":"994001","quantity":1}]}
    post("quote",{**selected,"address_id":foreign},404,owner,"NOT_FOUND")
    quote=post("quote",selected,200,owner)
    assert quote["merchandise_subtotal"] is not None and quote["payable_amount"] is None and quote["can_pay"] is False
    assert "buyer_id" not in quote and "delivery_address" not in quote
    draft={**selected,"quote_fingerprint":quote["quote_fingerprint"],"confirmation_token":quote["confirmation_token"],"idempotency_key":"ci-http-confirmed-draft"}
    post("drafts",{**draft,"confirmation_token":"0"*64},409,owner,"CHECKOUT_CHANGED")
    post("drafts",draft,409,other,"CHECKOUT_CHANGED")
    stale="0"*64
    stale_token=hmac.new(("Bearer "+owner).encode(),("consumer-checkout-confirmation-v1:"+stale).encode(),hashlib.sha256).hexdigest()
    post("drafts",{**draft,"quote_fingerprint":stale,"confirmation_token":stale_token},409,owner,"QUOTE_CHANGED")
    created=post("drafts",draft,200,owner)
    assert created["status"]=="draft" and created["replayed"] is False and created["merchandise_subtotal"]==quote["merchandise_subtotal"]
    assert created["payable_amount"] is None and created["can_pay"] is False
    replay=post("drafts",draft,200,owner)
    assert replay["public_id"]==created["public_id"] and replay["replayed"] is True
    post("drafts",{**draft,"items":[{"sku_id":"994001","quantity":2}]},409,owner,"IDEMPOTENCY_CONFLICT")
    path=created["public_id"]+"/cancel"
    cancel={"idempotency_key":"ci-http-cancel"}
    post(path,cancel,404,other,"NOT_FOUND")
    cancelled=post(path,cancel,200,owner)
    assert cancelled["status"]=="cancelled" and cancelled["replayed"] is False
    assert post(path,cancel,200,owner)["replayed"] is True
    post(path,{"idempotency_key":"ci-http-cancel-new"},409,owner,"INVALID_STATE")
    # Two independent PHP processes share MySQL. Concurrent replay must create one order.
    race={**draft,"idempotency_key":"ci-http-race-draft"}
    with ThreadPoolExecutor(max_workers=2) as pool:
        a=pool.submit(post,"drafts",race,200,owner)
        b=pool.submit(post,"drafts",race,200,owner,None,True)
        pair=[a.result(),b.result()]
    assert pair[0]["public_id"]==pair[1]["public_id"]
    assert sorted(x["replayed"] for x in pair)==[False,True]
    path=pair[0]["public_id"]+"/cancel"
    with ThreadPoolExecutor(max_workers=2) as pool:
        a=pool.submit(post,path,{"idempotency_key":"ci-http-race-cancel"},200,owner)
        b=pool.submit(post,path,{"idempotency_key":"ci-http-race-cancel"},200,owner,None,True)
        pair=[a.result(),b.result()]
    assert all(x["status"]=="cancelled" for x in pair)
    assert sorted(x["replayed"] for x in pair)==[False,True]
    def payment_result(public,status,token=None,endpoint='result'):
        global count
        count+=1
        headers={"Accept":"application/json"}
        if token: headers["Authorization"]="Bearer "+token
        url=base.rsplit("orders/",1)[0]+"payments/"+endpoint+"?order_public_id="+public
        try: r=urllib.request.urlopen(urllib.request.Request(url,headers=headers),timeout=10)
        except urllib.error.HTTPError as e: r=e
        assert r.status==status,(r.status,status)
        assert r.headers.get("Cache-Control")=="no-store"
        return json.load(r)
    payment_result(created["public_id"],401)
    payment_result(created["public_id"],404,other)
    payment_result("bad",422,owner)
    result=payment_result(created["public_id"],200,owner)["data"]
    assert result["payment_state"]=="not_confirmed" and result["intent_state"] is None and result["payable_amount"] is None and result["can_pay"] is False
    payment_result(created["public_id"],401,None,"preview")
    payment_result(created["public_id"],404,other,"preview")
    payment_result("bad",422,owner,"preview")
    preview=payment_result(created["public_id"],200,owner,"preview")["data"]
    assert preview["order_status"]=="cancelled" and preview["merchandise_subtotal"]==quote["merchandise_subtotal"]
    assert preview["available_methods"]==[] and preview["payable_amount"] is None and preview["can_pay"] is False
print("C-04 transaction HTTP",sys.argv[1],count,"requests passed")
