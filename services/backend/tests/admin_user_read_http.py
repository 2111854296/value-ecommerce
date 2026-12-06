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
root='admin/users/v2'
profile=root+'/profile?public_id=ci-no-role'
a=login('admin','admin')
m=login('provider-test-merchant','merchant','ci-shop-a')
req(root,401);req(profile,401);req(root,403,m);req(profile,403,m)
tiers=root+'/tiers'
req(tiers,401);req(tiers,403,m)
for q in ['page=0','page_size=101','keyword=','merchant_id=101','role=platform-admin','keyword[]=a']:
    req(tiers+'?'+q,422,a)
for q in ['page=0','page_size=101','status=-1','status=256','keyword=','role=platform-admin','merchant_id=101','phone_e164=x','public_id=ci-admin','keyword[]=a']:
    req(root+'?'+q,422,a)
req(root+'/profile',422,a)
req(profile+'&page=1',422,a)
legacy=req('admin/users? page_size=1'.replace(' ',''),200,a)
assert set(legacy['items'][0])=={'public_id','status','created_at'}
if os.environ.get('VALUE_CI_USE_V2')!='1':
    req(root,503,a);req(profile,503,a);req(tiers,503,a)
    print('Admin user expanded read legacy schema: safe 503; original list unchanged')
    raise SystemExit(0)
def search(q):
    return req(root+'?'+urllib.parse.urlencode(q),200,a)
x=search({'keyword':'ci-no-role'})
assert x['total']==1
u=x['items'][0]
assert u['nickname']=='CI User %_ Nick' and u['display_name']=='CI Display User'
assert u['phone_masked']=='***0123' and u['email_masked']=='***@***'
assert u['registration_channel']=='synthetic' and u['last_login_at']=='2026-01-01 00:00:00'
# Earlier order/stock tests commit additional orders for this same buyer.
# Compare with an independent SQL count captured immediately before this suite.
expected_orders=os.environ['VALUE_CI_ADMIN_USER_ORDER_COUNT']
assert expected_orders.isdigit() and int(expected_orders)>2
assert u['order_count']==expected_orders, ('order_count',u['order_count'],expected_orders)
assert u['membership_record_count']=='2', ('membership_record_count',u['membership_record_count'])
assert u['label_count']=='1', ('label_count',u['label_count'])
assert u['latest_membership_tier_name']=='CI Draft Tier' and u['latest_membership_record_status']=='draft'
assert u['latest_membership_tier_status']=='draft'
assert u['has_avatar']==1
assert search({'keyword':'%_'})['total']==1
assert search({'keyword':'CI Display'})['total']==1
assert search({'keyword':"' OR 1=1 --"})['total']==0
assert search({'keyword':'secret@example.invalid'})['total']==0
assert search({'keyword':'ci-no-role','status':1})['total']==1
assert search({'keyword':'ci-no-role','status':0})['total']==0
p1=search({'page':1,'page_size':1});p2=search({'page':2,'page_size':1})
assert p1['total']==p2['total'] and p1['items'][0]['public_id']!=p2['items'][0]['public_id']
assert search({'page':10000,'page_size':1})['items']==[]
d=req(profile,200,a)
assert d['record']==u and len(d['membership_records'])==2 and len(d['labels'])==1 and len(d['security_events'])==1 and not d['truncated']
assert d['membership_records'][0]['tier_name']=='CI Draft Tier'
level=req(tiers+'?'+urllib.parse.urlencode({'keyword':'CI Draft Tier'}),200,a)
assert level['total']==1 and level['items'][0]['tier_name']=='CI Draft Tier'
# Fixture inserts two records for the same user, one in EACH distinct tier.
assert level['items'][0]['tier_code']=='CI-DRAFT-TIER'
assert level['items'][0]['record_count']=='1', ('draft tier record count',level['items'][0]['record_count'])
assert level['items'][0]['status']=='draft'
old_level=req(tiers+'?keyword=CI-OLD-TIER',200,a)
assert old_level['total']==1 and old_level['items'][0]['tier_code']=='CI-OLD-TIER'
assert old_level['items'][0]['record_count']=='1', ('old tier record count',old_level['items'][0]['record_count'])
assert old_level['items'][0]['status']=='draft'
assert sum(int(x['items'][0]['record_count']) for x in [level,old_level])==int(u['membership_record_count'])
assert set(level['items'][0])=={'id','tier_code','tier_name','description','sort_order','status','created_at','updated_at','record_count'}
assert req(tiers+'?keyword=definitely-no-tier',200,a)['items']==[]
assert d['labels'][0]['label_name']=='CI Label'
assert d['security_events']==[{'event_kind':'synthetic_login','outcome':'success','channel':'synthetic','created_at':'2026-01-02 03:04:05'}]
assert d['record']['created_at']!=d['security_events'][0]['created_at']
# A user without relations must still have a valid profile, not a SQL error.
empty_profile=req(root+'/profile?public_id=ci-staff',200,a)
assert empty_profile['record']['public_id']=='ci-staff'
assert empty_profile['membership_records']==[] and empty_profile['labels']==[] and empty_profile['security_events']==[] and not empty_profile['truncated']
serialized=json.dumps(d)
for s in ['+10000000123','secret@example.invalid','private-note','private/avatar.png','private-security-reason','private-event-key','actor_user_id','record_key','password_hash','token_hash','birth_date','admin_note','avatar_key','phone_e164']:
    assert s not in serialized
empty=search({'keyword':'ci-staff'})['items'][0]
assert empty['latest_membership_tier_name'] is None and empty['membership_record_count']=='0' and empty['phone_masked'] is None
req(root+'/profile?public_id=does-not-exist',404,a)
assert set(req(root+'/detail?public_id=ci-admin',200,a)['record'])=={'public_id','status','display_name','nickname'}
req('auth/logout',200,a,{})
req(root,401,a)
print(f'Admin user expanded read HTTP: {count} checks passed (fields, masked contact, literal search, paging, roles, membership history, legacy contract)')
