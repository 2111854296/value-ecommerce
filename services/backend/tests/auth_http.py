import json, os, urllib.request, urllib.error
base='http://127.0.0.1:18761/api/v1/'
password=os.environ['VALUE_CI_PASSWORD']
count=0
def request(path, expected, data=None, token=None):
    global count
    headers={'Accept':'application/json'}
    if token: headers['Authorization']='Bearer '+token
    if data is not None: headers['Content-Type']='application/json'
    req=urllib.request.Request(base+path, data=None if data is None else json.dumps(data).encode(),headers=headers)
    try:
        response=urllib.request.urlopen(req, timeout=10)
    except urllib.error.HTTPError as exc: response=exc
    with response:
        status=response.status
        body=json.load(response)
        assert status==expected, (path,status,expected,body.get('code'))
        assert response.headers.get('Cache-Control')=='no-store', path
    count+=1
    return body.get('data',body)
def login(user, portal, merchant=None, expected=200, pw=None):
    data={'login':user,'password':password if pw is None else pw,'portal':portal}
    if merchant is not None: data['merchant']=merchant
    result=request('auth/login',expected,data)
    return result.get('access_token')
request('admin/users',401)
request('merchant/stores',401,token='0'*64)
login('admin','admin',expected=401,pw='invalid')
login('merchant-a','admin',expected=403)
login('merchant-a','merchant','ci-shop-b',403)
login('no-role','admin',expected=403)
login('no-role','merchant','ci-shop-b',403)
admin=login('admin','admin')
a=login('merchant-a','merchant','ci-shop-a')
b=login('merchant-b','merchant','ci-shop-b')
assert len(admin)==len(a)==len(b)==64
assert request('auth/me',200,token=a)=={'user':'ci-merchant-user','portal':'merchant'}
users=request('admin/users',200,token=admin)['items']
assert len(users)==4 and all(set(x)=={'public_id','status','created_at'} for x in users)
assert len(request('admin/merchants',200,token=admin)['items'])==2
request('admin/users',403,token=a)
request('merchant/stores',403,token=admin)
assert [x['name'] for x in request('merchant/stores',200,token=a)['items']]==['Store A']
assert [x['name'] for x in request('merchant/stores',200,token=b)['items']]==['Store B']
assert [x['name'] for x in request('merchant/products',200,token=a)['items']]==['Product A']
assert [x['name'] for x in request('merchant/products',200,token=b)['items']]==['Product B']
request('merchant/stores?merchant_id=102',422,token=a)
request('merchant/stores?role=platform-admin',422,token=a)
request('auth/logout',200,{},a)
request('auth/me',401,token=a)
for i in range(5): login('merchant-a','merchant','ci-shop-a',401,'invalid')
login('merchant-a','merchant','ci-shop-a',401)
print(f'Auth HTTP: {count} checks passed (login, scope, data isolation, spoof rejection, logout, lockout)')
