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
root='admin/users/v2/business'
a=login('admin','admin')
m=login('provider-test-merchant','merchant','ci-shop-a')
target='ci-user-business-a'
other='ci-user-business-b'
def read(user=target,section='overview',status=200,**params):
    return req(root+'?'+urllib.parse.urlencode(dict(public_id=user,section=section,**params)),status,a)
req(root+'?public_id='+target,401)
req(root+'?public_id='+target,403,m)
req(root,422,a)
for q in ['section=unknown','section=orders&page=0','section=orders&page_size=101','merchant_id=101','role=admin','account_id=1','page=1']:
    req(root+'?public_id='+target+'&'+q,422,a)
read('does-not-exist',status=404)
if os.environ.get('VALUE_CI_USE_V2')!='1':
    read(status=503)
    print('Admin user business read legacy overview: safe 503')
    raise SystemExit(0)
d=read()
assert d['public_id']==target
assert d['contribution_account']['balance_units']=='9007199254740993'
assert d['voucher_account']['balance_units']=='0'
assert d['record_counts']=={'orders':'2','contribution_entries':'1','voucher_intents':'1','referral_requests':'1','team_memberships':'1'}
orders=read(section='orders',page=1,page_size=1)
assert orders['total']==2 and orders['items'][0]['total_amount']=='31.50'
assert orders['items'][0]['public_id']=='CI-BUSINESS-A2'
assert read(section='orders',page=2,page_size=1)['items'][0]['total_amount']=='12.34'
assert read(section='orders',page=3,page_size=1)['items']==[]
e=read(section='contribution_entries')['items'][0]
assert e['delta_units']==e['after_units']=='9007199254740993' and e['before_units']=='0'
v=read(section='voucher_intents')['items'][0]
assert v['planned_units']=='7' and v['state']=='draft'
r=read(section='referral_requests')['items'][0]
assert r['referrer_public_id']==other and r['state']=='draft'
t=read(section='team_memberships')['items'][0]
assert t['team_name']=='CI Business Team' and t['provider_public_id']==other
b=read(other)
assert b['contribution_account'] is None and b['voucher_account'] is None
assert all(x=='0' for x in b['record_counts'].values())
for section in d['record_counts']:
    assert read(other,section)['items']==[]
for item in [d,e,v,r,t,orders]:
    s=json.dumps(item)
    for key in ['actor_user_id','event_key','request_key','idempotency_key','phone_e164','password_hash','merchant_id','user_id','reason_code']:
        assert '"'+key+'"' not in s
req('auth/logout',200,a,{})
req(root+'?public_id='+target,401,a)
print(f'Admin user business read HTTP: {count} checks passed (owner scope, exact units, orders, draft referral, direct team, paging, privacy)')
