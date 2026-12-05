import json, os, urllib.request, urllib.error, pathlib, subprocess
from provider_contract import validate_response, self_test
self_test()
contract_checks=0
base='http://127.0.0.1:18761/api/v1/'
password=os.environ['VALUE_CI_PASSWORD']
count=0
def request(path, expected, data=None, token=None):
    global count, contract_checks
    headers={'Accept':'application/json'}
    if token: headers['Authorization']='Bearer '+token
    if data is not None: headers['Content-Type']='application/json'
    req=urllib.request.Request(base+path,data=None if data is None else json.dumps(data).encode(),headers=headers)
    try: response=urllib.request.urlopen(req,timeout=10)
    except urllib.error.HTTPError as exc: response=exc
    with response:
        body=json.load(response)
        assert response.status==expected,(path,response.status,expected,body.get('code'))
        assert response.headers.get('Cache-Control')=='no-store',path
        if path.startswith('provider/'):
            validate_response(path,response.status,body,response.headers.get('Cache-Control'))
            contract_checks+=1
    count+=1
    return body.get('data',body)
def login(user, expected=200, portal='provider', **extra):
    data={'login':user,'password':password,'portal':portal,**extra}
    return request('auth/login',expected,data).get('access_token')
for user in ['provider-disabled','provider-no-role','role-no-provider','admin','staff']:
    login(user,403)
login('provider-a',403,portal='admin')
login('provider-a',403,portal='merchant',merchant='ci-shop-a')
login('provider-a',422,provider_id=402)
login('provider-a',422,role='platform-admin')
login('provider-a',422,merchant='ci-shop-a')
a=login('provider-a')
b=login('provider-b')
admin=login('admin',portal='admin')
for token,name in [(a,'ci-provider-a'),(b,'ci-provider-b')]:
    assert request('auth/me',200,token=token)=={'user':name,'portal':'provider','permissions':['provider-overview','provider-regions','provider-teams']}
    for path in ['admin/users','admin/providers','merchant/stores','merchant/reconciliation-drafts']:
        request(path,403,token=token)
request('provider/overview',401)
request('provider/overview',403,token=admin)
assert request('provider/overview',200,token=a)=={'region_count':'1','team_count':'2','membership_count':'3'}
assert request('provider/overview',200,token=b)=={'region_count':'1','team_count':'1','membership_count':'0'}
for token in [a,b]:
    for param in ['provider_id=402','region_id=402','team_id=403','merchant_id=102','role=platform-admin']:
        request('provider/overview?'+param,422,token=token)
for resource in ['regions','teams']:
    path='provider/'+resource
    request(path,401)
    request(path,403,token=admin)
    for token,suffix in [(a,'A'),(b,'B')]:
        result=request(path,200,token=token)
        if resource=='regions':
            assert result['total']==1 and [r['name'] for r in result['items']]==['Provider Region '+suffix]
            assert all(set(r)=={'id','code','name','level'} for r in result['items'])
        else:
            names=['Provider Team A','Provider Team A Child'] if suffix=='A' else ['Provider Team B']
            assert result['total']==len(names) and [r['name'] for r in result['items']]==names
            assert all(set(r)=={'id','name','parent_name','membership_count'} for r in result['items'])
            assert [r['membership_count'] for r in result['items']]==(['2','1'] if suffix=='A' else ['0'])
            if suffix=='A': assert result['items'][1]['parent_name']=='Provider Team A'
        assert all(isinstance(r['id'],str) for r in result['items'])
        assert request(path+'?page=4&page_size=1',200,token=token)['items']==[]
        for param in ['provider_id=402','region_id=402','team_id=403','merchant_id=102','role=platform-admin','page=0','page_size=101']:
            request(path+'?'+param,422,token=token)
    if resource=='teams':
        first=request(path+'?page=1&page_size=1',200,token=a)
        second=request(path+'?page=2&page_size=1',200,token=a)
        assert first['total']==second['total']==2 and first['items'][0]['id']!=second['items'][0]['id']
# Detail lookup must not expand assigned scope through a parent/child relationship.
for resource in ['region-detail','team-detail']:
    path='provider/'+resource
    request(path+'?record_id=401',401)
    request(path+'?record_id=401',403,token=admin)
    for token in [a,b]:
        for value in ['', '0','01','-1','1e2','18446744073709551616','1%20OR%201%3D1']:
            request(path+'?record_id='+value,422,token=token)
        request(path,422,token=token)
        request(path+'?record_id[]=401',422,token=token)
        for param in ['provider_id=402','region_id=402','team_id=403','merchant_id=102','role=platform-admin']:
            request(path+'?record_id=401&'+param,422,token=token)
    request(path+'?record_id=999999',404,token=a)
    request(path+'?record_id=401',404,token=b)
    request(path+'?record_id=403',404,token=a)
    if resource=='region-detail':
        request(path+'?record_id=402',404,token=a)
        for token,rid in [(a,'401'),(b,'402')]:
            d=request(path+'?record_id='+rid,200,token=token)
            assert set(d)=={'record','children','truncated'} and d['record']['id']==rid
            assert set(d['record'])=={'id','code','name','level'}
            assert d['children']==[] and d['truncated'] is False
    else:
        root=request(path+'?record_id=401',200,token=a)
        assert root['record']['name']=='Provider Team A' and root['record']['membership_count']=='2'
        assert [r['id'] for r in root['children']]==['402'] and root['children'][0]['membership_count']=='1'
        assert root['truncated'] is False
        assert all(set(r)=={'id','name','parent_name','membership_count'} for r in [root['record']]+root['children'])
        child=request(path+'?record_id=402',200,token=a)
        assert child['record']['parent_name']=='Provider Team A' and child['children']==[]
        other=request(path+'?record_id=403',200,token=b)
        assert other['record']['membership_count']=='0' and other['children']==[]
        request(path+'?record_id=402',404,token=b)
        request(path+'?record_id=404',404,token=b)
# A valid merchant session must not gain provider rights.
merchant=login('provider-test-merchant',portal='merchant',merchant='ci-shop-a')
request('provider/region-detail?record_id=401',403,token=merchant)
request('provider/team-detail?record_id=401',403,token=merchant)
request('provider/overview',403,token=merchant)
request('provider/regions',403,token=merchant)
request('provider/teams',403,token=merchant)
login('provider-test-merchant',403)
script=str(pathlib.Path(__file__).with_name('seed_provider_auth.php').resolve())
subprocess.run(['php',script,'disable-b'],check=True)
request('auth/me',403,token=b)
request('provider/region-detail?record_id=402',403,token=b)
request('provider/overview',403,token=b)
request('provider/regions',403,token=b)
login('provider-b',403)
subprocess.run(['php',script,'revoke-a'],check=True)
request('auth/me',403,token=a)
request('provider/team-detail?record_id=401',403,token=a)
request('provider/overview',403,token=a)
request('provider/teams',403,token=a)
login('provider-a',403)
request('auth/logout',200,{},a)
request('provider/team-detail?record_id=401',401,token=a)
request('provider/overview',401,token=a)
request('provider/teams',401,token=a)
print(f'Provider auth HTTP: {count} checks passed (portal, active role, provider scope, pagination, revocation, logout)')

assert contract_checks>0
print(f'Provider contract real HTTP: {contract_checks} response checks passed')
