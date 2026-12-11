import json, os, urllib.request, urllib.error, urllib.parse
base='http://127.0.0.1:18761/api/v1/'
checks=0
def req(path,status,token=None,body=None):
    global checks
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
    checks+=1
    return value.get('data',value)
def login(name,portal,merchant=None):
    b={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: b['merchant']=merchant
    return req('auth/login',200,body=b)['access_token']
root='admin/notifications'
a=login('admin','admin')
m=login('provider-test-merchant','merchant','ci-shop-a')
req(root,401)
req(root+'/detail?public_id=concurrent-conv',401)
req(root,403,m)
req(root+'/detail?public_id=concurrent-conv',403,m)
for q in ['page=0','page_size=101','page[]=1','merchant_id=101','role=admin','user_id=1','private_messages=1','keyword='+urllib.parse.quote('x'*201)]:
    req(root+'?'+q,422,a)
req(root+'/detail',422,a)
req(root+'/detail?public_id[]=a',422,a)
req(root+'/detail?public_id=concurrent-conv&user_id=1',422,a)
if os.environ.get('VALUE_CI_USE_V2')!='1':
    req(root,503,a)
    req(root+'/detail?public_id=missing',503,a)
    print(f'Admin notification HTTP legacy schema: {checks} checks passed; safe unavailable')
    raise SystemExit(0)
req(root+'/detail?public_id=concurrent-conv',404,a)
req(root+'/detail?public_id=does-not-exist',404,a)
empty=req(root+'?keyword=not-present-ci',200,a)
assert empty['total']=='0' and empty['items']==[]
p=req(root+'?page=1&page_size=1',200,a)
assert p['total']=='3' and p['items'][0]['public_id']=='admin-notice-zero'
assert p['items'][0]['recipient_count']==p['items'][0]['read_count']==p['items'][0]['unread_count']=='0'
p=req(root+'?page=2&page_size=1',200,a)
assert p['items'][0]['public_id']=='admin-notice-literal'
assert p['items'][0]['recipient_count']=='2' and p['items'][0]['read_count']=='1' and p['items'][0]['unread_count']=='1'
assert 'body_text' not in p['items'][0]
assert req(root+'?page=4&page_size=1',200,a)['items']==[]
p=req(root+'?keyword='+urllib.parse.quote('%_!'),200,a)
assert p['total']=='1' and p['items'][0]['public_id']=='admin-notice-literal'
d=req(root+'/detail?public_id=admin-notice-literal',200,a)['record']
assert d['body_text']=='Synthetic literal body' and d['publisher_public_id']=='concurrent-a'
assert d['recipient_count']=='2' and d['read_count']=='1' and d['unread_count']=='1'
for item in [p,d]:
    s=json.dumps(item)
    for key in ['id','user_id','publisher_user_id','publish_key','recipient_ids','request_key','sender_public_id','phone_e164','private_messages']:
        assert '"'+key+'"' not in s
req('auth/logout',200,a,{})
req(root,401,a)
print(f'Admin notification HTTP: {checks} checks passed; real counts, literal search, pagination, privacy and session revocation')
