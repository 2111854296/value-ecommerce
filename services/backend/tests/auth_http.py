import json, os, urllib.request, urllib.error, subprocess, pathlib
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
# Private video content must never bypass authentication.
request(
    "admin/video-playback/content?video_id=1",
    401
)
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
# Merchant sessions cannot access platform video playback.
request('admin/video-playback/content?video_id=1',403,token=a)
request('admin/video-playback/content?video_id=1',403,token=b)
request('admin/video-playback/content?video_id=invalid',422,token=admin)
assert request('auth/me',200,token=a)=={'user':'ci-merchant-user','portal':'merchant','permissions':['merchant-ad-content','merchant-ad-view-reports','merchant-concession-drafts','merchant-contribution-accounts','merchant-contribution-entries','merchant-inventory','merchant-onboarding-requests','merchant-orders','merchant-products','merchant-reconciliation-drafts','merchant-refund-events','merchant-refund-requests','merchant-shipment-events','merchant-shipments','merchant-stores','merchant-supply-audit-events','merchant-supply-mappings','merchant-supply-suppliers','merchant-supply-sync-drafts','merchant-tip-intents','merchant-video-content','merchant-video-products','merchant-video-reviews','merchant-video-versions','merchant-voucher-accounts','merchant-voucher-intents']}
users=request('admin/users',200,token=admin)['items']
assert len(users)==5 and all(set(x)=={'public_id','status','created_at'} for x in users)
assert len(request('admin/merchants',200,token=admin)['items'])==2
# Platform master data: scope, exact fields, pagination and detail projections.
for kind,expected,fields in [
 ('stores',{'Store A','Store B'},{'id','merchant_public_id','merchant_name','name','status'}),
 ('products',{'Product A','Product B'},{'id','merchant_public_id','merchant_name','name','category_name','status'})
]:
    route='admin/'+kind
    request(route,401)
    for other in [a,b]: request(route,403,token=other)
    rows=request(route,200,token=admin)
    assert rows['total']==2 and {row['name'] for row in rows['items']}==expected
    assert all(set(row)==fields and isinstance(row['id'],str) for row in rows['items'])
    one=request(route+'?page=1&page_size=1',200,token=admin)
    two=request(route+'?page=2&page_size=1',200,token=admin)
    assert one['total']==two['total']==2 and one['items']+two['items']==rows['items']
    assert request(route+'?page=3&page_size=1',200,token=admin)['items']==[]
    for query in ['page=0','page_size=101','merchant_id=101','role=platform-admin']: request(route+'?'+query,422,token=admin)
details=[
 ('users','public_id','ci-no-role',{'public_id','status','created_at','order_count'}),
 ('merchants','public_id','ci-shop-a',{'public_id','name','status','created_at','store_count','product_count'}),
 ('stores','record_id','101',{'id','merchant_public_id','merchant_name','name','status','inventory_count'}),
 ('products','record_id','101',{'id','merchant_public_id','merchant_name','name','category_name','status','sku_count'})
]
for kind,param,value,fields in details:
    route='admin/'+kind+'/detail'
    query='?'+param+'='+value
    request(route+query,401)
    for other in [a,b]: request(route+query,403,token=other)
    data=request(route+query,200,token=admin)
    assert set(data)=={'record','skus','truncated'} and set(data['record'])==fields and data['truncated'] is False
    assert data['record']['public_id' if param=='public_id' else 'id']==value
    if kind=='products':
        assert data['record']['category_name']=='Category A' and data['record']['sku_count']=='1'
        assert data['skus']==[{'id':'201','sku_code':'SKU-A-DETAIL','price':'12.50'}]
    else:
        assert data['skus']==[]
        if kind=='users': assert data['record']['order_count']==('7' if os.environ.get('VALUE_CI_USE_V2')=='1' else '2')
        if kind=='merchants': assert data['record']['store_count']==data['record']['product_count']=='1'
        if kind=='stores': assert data['record']['inventory_count']=='1'
    request(route,422,token=admin)
    request(route+'?'+param+'[]=101',422,token=admin)
    request(route+query+'&role=platform-admin',422,token=admin)
    request(route+query+'&merchant_id=101',422,token=admin)
    request(route+'?'+param+'='+('missing-master' if param=='public_id' else '18446744073709551615'),404,token=admin)
    request(route+'?'+param+'='+('x%20y' if param=='public_id' else '18446744073709551616'),422,token=admin)
request('admin/users',403,token=a)
request('merchant/stores',403,token=admin)
assert [x['name'] for x in request('merchant/stores',200,token=a)['items']]==['Store A']
assert [x['name'] for x in request('merchant/stores',200,token=b)['items']]==['Store B']
assert [x['name'] for x in request('merchant/products',200,token=a)['items']]==['Product A']
assert [x['name'] for x in request('merchant/products',200,token=b)['items']]==['Product B']
request('merchant/stores?merchant_id=102',422,token=a)
request('merchant/stores?role=platform-admin',422,token=a)
detail=request('merchant/orders/detail?public_id=CI-ORDER-A',200,token=a)
assert detail['order']['total_amount']=='25.00' and detail['order']['status']=='reserved'
assert [x['sku_name_snapshot'] for x in detail['items']]==['Snapshot A']
assert [x['to_status'] for x in detail['events']]==['reserved','draft']
assert int(detail['reservations'][0]['quantity'])==2 and detail['reservations'][0]['released_at'] is None
assert not detail['truncated'] and 'merchant_id' not in detail['order']
request('merchant/orders/detail?public_id=CI-ORDER-B',404,token=a)
request('merchant/orders/detail?public_id=unknown',404,token=a)
request('merchant/orders/detail?public_id[]=CI-ORDER-A',422,token=a)
request('merchant/orders/detail?public_id=CI-ORDER-A&merchant_id=102',422,token=a)
assert request('admin/orders/detail?public_id=CI-ORDER-B',200,token=admin)['items'][0]['sku_name_snapshot']=='Snapshot B'
request('admin/orders/detail?public_id=CI-ORDER-A',403,token=a)
inv=request('merchant/inventory',200,token=a)['items']
assert len(inv)==1 and inv[0]['sku_code']=='SKU-A-DETAIL' and int(inv[0]['available_quantity'])==8
assert {x['sku_code'] for x in request('admin/inventory',200,token=admin)['items']}=={'SKU-A-DETAIL','SKU-B-DETAIL'}
request('admin/inventory',403,token=a)
request('merchant/inventory?merchant_id=102',422,token=a)
_v2_early=os.environ.get('VALUE_CI_USE_V2')=='1'
_admin_orders=7 if _v2_early else 2
_merchant_a_orders=5 if _v2_early else 1
for route,token,total in [('admin/users',admin,5),('admin/merchants',admin,2),('admin/orders',admin,_admin_orders),('admin/inventory',admin,2),('merchant/stores',a,1),('merchant/products',a,1),('merchant/orders',a,_merchant_a_orders),('merchant/inventory',a,1)]:
    first=request(route+'?page=1&page_size=1',200,token=token)
    assert first['total']==total and first['page']==1 and first['page_size']==1 and len(first['items'])==1
    second=request(route+'?page=2&page_size=1',200,token=token)
    assert second['total']==total and second['page']==2 and len(second['items'])==(1 if total>1 else 0)
    if total>1: assert first['items']!=second['items']
for query in ['page=0','page=-1','page=10001','page=1.2','page_size=101','page_size=0','page[]=1','page_size=1%20OR%201=1']:
    request('merchant/orders?'+query,422,token=a)
finance_routes=['contribution-accounts','contribution-entries','voucher-accounts','voucher-intents']
for route in finance_routes:
    request('admin/'+route,401)
    request('admin/'+route,403,token=a)
    request('merchant/'+route,403,token=admin)
    platform=request('admin/'+route+'?page=1&page_size=2',200,token=admin)
    assert platform['total']==3 and len(platform['items'])==2
    remaining=request('admin/'+route+'?page=2&page_size=2',200,token=admin)
    assert len(remaining['items'])==1 and remaining['total']==3
    all_rows=platform['items']+remaining['items']
    assert {x['owner_public_id'] for x in all_rows}=={'ci-shop-a','ci-shop-b','ci-no-role'}
    for token,owner in [(a,'ci-shop-a'),(b,'ci-shop-b')]:
        result=request('merchant/'+route,200,token=token)
        assert result['total']==1 and len(result['items'])==1
        row=result['items'][0]
        assert row['owner_public_id']==owner and row['owner_type']=='merchant'
        assert 'actor_user_id' not in row and 'event_key' not in row and 'batch_id' not in row
        assert isinstance(row['id'],str) and isinstance(row['account_id'],str)
        for k in ['balance_units','delta_units','before_units','after_units','planned_units','revision']:
            if k in row: assert isinstance(row[k],str)
        if route=='contribution-accounts': assert row['balance_units']==('41' if token==a else '52')
        if route=='voucher-accounts': assert row['balance_units']=='0'
        if route=='voucher-intents': assert row['state']=='draft' and row['planned_units']==('11' if token==a else '12')
    request('merchant/'+route+'?merchant_id=102',422,token=a)
    request('merchant/'+route+'?page_size=101',422,token=a)
batch=request('admin/voucher-batches',200,token=admin)
assert batch['total']==1 and batch['items'][0]['batch_key']=='ci-read-batch' and batch['items'][0]['planned_units']=='30' and batch['items'][0]['allocated_units']=='30'
request('admin/voucher-batches',403,token=a)
admin_review_routes=[('providers',2),('regions',2),('teams',3),('rank-definitions',8),('rank-reviews',1)]
for route,total in admin_review_routes:
    request('admin/'+route,401)
    request('admin/'+route,403,token=a)
    first=request('admin/'+route+'?page=1&page_size=1',200,token=admin)
    second=request('admin/'+route+'?page=2&page_size=1',200,token=admin)
    assert first['total']==second['total']==total and len(first['items'])==1
    assert len(second['items'])==(1 if total>1 else 0)
    if total>1: assert first['items'][0]['id']!=second['items'][0]['id']
    request('admin/'+route+'?page=0',422,token=admin)
providers=request('admin/providers',200,token=admin)['items']
assert providers[0]['user_public_id']=='ci-merchant-user' and int(providers[0]['region_count'])==1 and int(providers[0]['team_count'])==2
provider_detail=request('admin/providers/detail?provider_id=301',200,token=admin)
assert provider_detail['provider']['id']=='301' and provider_detail['commission_executable'] is False and provider_detail['settlement_ready'] is False and provider_detail['funds_moved'] is False
assert isinstance(provider_detail['regions'],list) and isinstance(provider_detail['teams'],list)
request('admin/providers/detail?provider_id=0',422,token=admin)
request('admin/providers/detail?provider_id=999999',404,token=admin)
request('admin/providers?status=bogus',422,token=admin)
assert request('admin/providers?status=1',200,token=admin)['total']>=1
assert all(int(r['status'])==1 for r in request('admin/providers?status=1',200,token=admin)['items'])
if os.environ.get('VALUE_CI_USE_V2')=='1':
    status_body={'provider_id':'302','status':1,'reason_code':'platform_enable'}
    request('admin/providers/status',401,data=status_body)
    request('admin/providers/status',403,token=a,data=status_body)
    request('admin/providers/status',422,token=admin,data={**status_body,'status':2})
    enabled=request('admin/providers/status',200,token=admin,data=status_body)
    assert enabled['status']==1 and enabled['replayed'] is False and enabled['commission_executable'] is False
    assert request('admin/providers/status',200,token=admin,data=status_body)['replayed'] is True
    assert request('admin/providers/detail?provider_id=302',200,token=admin)['provider']['status']==1
    disabled=request('admin/providers/status',200,token=admin,data={'provider_id':'302','status':0,'reason_code':'platform_disable'})
    assert disabled['status']==0 and disabled['replayed'] is False
    assert request('admin/providers/detail?provider_id=302',200,token=admin)['provider']['status']==0
regions=request('admin/regions',200,token=admin)['items']
assert regions[1]['parent_code']=='CI-R-A'
teams=request('admin/teams',200,token=admin)['items']
assert teams[1]['parent_name']=='CI Team A' and int(teams[0]['member_count'])==1
ranks=request('admin/rank-definitions',200,token=admin)['items']
assert [int(r['ordinal']) for r in ranks]==list(range(1,9)) and all(r['state']=='draft' for r in ranks)
review=request('admin/rank-reviews',200,token=admin)['items'][0]
assert review['label']=='CI Read Rank 2' and review['user_public_id']=='ci-no-role' and review['state']=='draft'
merchant_review_routes=['concession-drafts','tip-intents']
for route in merchant_review_routes:
    request('merchant/'+route,401)
    request('merchant/'+route,403,token=admin)
    for token,suffix in [(a,'a'),(b,'b')]:
        rows=request('merchant/'+route,200,token=token)
        assert rows['total']==1 and len(rows['items'])==1
        row=rows['items'][0]
        assert row['merchant_public_id']=='ci-shop-'+suffix and row['version_key']=='ci-concession-'+suffix and row['state']=='draft'
        assert 'actor_user_id' not in row and 'event_key' not in row
        if route=='tip-intents': assert row['order_public_id']=='CI-ORDER-'+suffix.upper()
    assert request('merchant/'+route+'?page=2&page_size=1',200,token=a)['items']==[]
    request('merchant/'+route+'?merchant_id=102',422,token=a)
admin_engagement_routes=[('tasks',1),('task-submissions',1),('ad-placements',1),('ad-reviews',1),('ad-view-reports',2)]
for route,total in admin_engagement_routes:
    request('admin/'+route,401)
    request('admin/'+route,403,token=a)
    first=request('admin/'+route+'?page=1&page_size=1',200,token=admin)
    second=request('admin/'+route+'?page=2&page_size=1',200,token=admin)
    assert first['total']==second['total']==total and len(first['items'])==1
    assert len(second['items'])==(1 if total>1 else 0)
    if total>1: assert first['items'][0]['id']!=second['items'][0]['id']
    assert 'actor_user_id' not in first['items'][0] and 'evidence_hash' not in first['items'][0]
    request('admin/'+route+'?page=0',422,token=admin)
assert request('admin/tasks',200,token=admin)['items'][0]['state']=='draft'
assert request('admin/task-submissions',200,token=admin)['items'][0]['state']=='unverified'
assert request('admin/ad-reviews',200,token=admin)['items'][0]['state']=='pending_review'
merchant_engagement_routes=['ad-content','ad-view-reports']
for route in merchant_engagement_routes:
    request('merchant/'+route,401)
    request('merchant/'+route,403,token=admin)
    for token,suffix in [(a,'a'),(b,'b')]:
        rows=request('merchant/'+route,200,token=token)
        assert rows['total']==1 and len(rows['items'])==1
        row=rows['items'][0]
        assert row['merchant_public_id']=='ci-shop-'+suffix and row['title']=='CI Ad '+suffix.upper()
        assert all(k not in row for k in ['actor_user_id','event_key','evidence_hash','user_id','user_public_id','content_hash'])
        if route=='ad-content': assert row['state']=='draft' and row['review_state']==('pending_review' if suffix=='a' else 'not_requested')
        else: assert row['state']=='unverified'
    assert request('merchant/'+route+'?page=2&page_size=1',200,token=a)['items']==[]
    request('merchant/'+route+'?merchant_id=102',422,token=a)
admin_video_routes=[('video-content',2),('video-versions',3),('video-products',2),('video-reviews',2)]
merchant_video_routes=[route for route,_ in admin_video_routes]
for route,total in admin_video_routes:
    request('admin/'+route,401)
    request('admin/'+route,403,token=a)
    first=request('admin/'+route+'?page=1&page_size=1',200,token=admin)
    second=request('admin/'+route+'?page=2&page_size=1',200,token=admin)
    assert first['total']==second['total']==total and len(first['items'])==len(second['items'])==1
    assert first['items'][0]['id']!=second['items'][0]['id']
    request('admin/'+route+'?page=0',422,token=admin)
for route in merchant_video_routes:
    request('merchant/'+route,401)
    request('merchant/'+route,403,token=admin)
    for token,suffix in [(a,'a'),(b,'b')]:
        rows=request('merchant/'+route,200,token=token)
        expected=2 if route=='video-versions' and suffix=='a' else 1
        assert rows['total']==expected and len(rows['items'])==expected
        for row in rows['items']:
            assert row['merchant_public_id']=='ci-shop-'+suffix and row['content_key']=='ci-read-video-'+suffix
            assert all(k not in row for k in ['actor_user_id','creator_user_id','user_id','content_hash','request_key'])
            assert isinstance(row['id'],str)
        if route=='video-content': assert int(rows['items'][0]['version_count'])==(2 if suffix=='a' else 1)
        if route=='video-versions': assert [r['review_state'] for r in rows['items']]==(['pending_review','not_requested'] if suffix=='a' else ['pending_review'])
        if route=='video-products': assert rows['items'][0]['product_name']=='Product '+suffix.upper()
        if route=='video-reviews': assert rows['items'][0]['state']=='pending_review'
    assert request('merchant/'+route+'?page=3&page_size=1',200,token=a)['items']==[]
    request('merchant/'+route+'?merchant_id=102',422,token=a)
request('admin/video-lifecycle',401)
request('admin/video-lifecycle',403,token=a)
request('merchant/video-lifecycle',401)
request('merchant/video-lifecycle',403,token=admin)
admin_life=request('admin/video-lifecycle',200,token=admin)
assert admin_life['total']==3 and len(admin_life['items'])==3
assert all(k not in admin_life['items'][0] for k in ['actor_user_id','content_hash','object_key','request_key'])
assert all(row['asset_uploaded'] in ('0','1') for row in admin_life['items'])
assert {row['title'] for row in admin_life['items']}=={'CI Read Video A','CI Read Video A2','CI Read Video B'}
for token,suffix,expected in [(a,'a',2),(b,'b',1)]:
    rows=request('merchant/video-lifecycle',200,token=token)
    assert rows['total']==expected and len(rows['items'])==expected
    assert all(row['merchant_public_id']=='ci-shop-'+suffix for row in rows['items'])
    assert all(k not in row for row in rows['items'] for k in ['actor_user_id','content_hash','object_key','request_key'])
    assert all(row['asset_uploaded'] in ('0','1') for row in rows['items'])
    detail=request('merchant/video-lifecycle?version_id='+rows['items'][0]['id'],200,token=token)
    assert detail['item']['id']==rows['items'][0]['id']
request('merchant/video-lifecycle?version_id=999999',404,token=a)
request('merchant/video-lifecycle?merchant_id=102',422,token=a)
request('admin/video-lifecycle?page=0',422,token=admin)
for route in ['risk-cases','risk-events']:
    request('admin/'+route,401)
    request('admin/'+route,403,token=a)
    request('admin/'+route,403,token=b)
    first=request('admin/'+route+'?page=1&page_size=1',200,token=admin)
    second=request('admin/'+route+'?page=2&page_size=1',200,token=admin)
    assert first['total']==second['total']==2 and len(first['items'])==len(second['items'])==1 and first['items'][0]['id']!=second['items'][0]['id']
    request('admin/'+route+'?merchant_id=101',422,token=admin)
    request('admin/'+route+'?page_size=101',422,token=admin)
cases=request('admin/risk-cases',200,token=admin)['items']
assert [r['state'] for r in cases]==['closed','pending']
assert [r['revision'] for r in cases]==['2','0']
assert [r['order_public_id'] for r in cases]==['CI-ORDER-A','CI-ORDER-B']
case_id=cases[0]['id']
path='admin/risk-cases/detail?case_id='+case_id
request(path,401)
request(path,403,token=a)
request(path,403,token=b)
detail=request(path,200,token=admin)
assert detail['case']==cases[0] and not detail['truncated']
assert [(e['from_state'],e['to_state'],e['revision']) for e in detail['events']]==[('pending','in_review','1'),('in_review','closed','2')]
assert all(e['actor_public_id']=='ci-admin' and e['case_id']==case_id and e['order_public_id']=='CI-ORDER-A' for e in detail['events'])
assert request('admin/risk-events',200,token=admin)['items']==detail['events']
assert request('admin/risk-cases/detail?case_id='+cases[1]['id'],200,token=admin)['events']==[]
for row in cases+detail['events']:
    assert all(k not in row for k in ['evidence_hash','case_key','event_key','actor_user_id','merchant_id','order_id'])
for bad in ['0','-1','1.0','18446744073709551616','1%20OR%201=1','']:
    request('admin/risk-cases/detail?case_id='+bad,422,token=admin)
request('admin/risk-cases/detail?case_id[]=1',422,token=admin)
request('admin/risk-cases/detail?case_id=18446744073709551615',404,token=admin)
request(path+'&role=platform-admin',422,token=admin)
supply_routes=['supply-suppliers','supply-mappings','supply-sync-drafts','supply-audit-events']
for supply_route in supply_routes:
    expected_total=7 if supply_route=='supply-audit-events' else 2
    request('admin/'+supply_route,401)
    request('admin/'+supply_route,403,token=a)
    first=request('admin/'+supply_route+'?page=1&page_size=1',200,token=admin)
    second=request('admin/'+supply_route+'?page=2&page_size=1',200,token=admin)
    assert first['total']==second['total']==expected_total and len(first['items'])==len(second['items'])==1 and first['items'][0]['id']!=second['items'][0]['id']
    request('admin/'+supply_route+'?page=0',422,token=admin)
    request('admin/'+supply_route+'?merchant_id=101',422,token=admin)
    all_rows=request('admin/'+supply_route,200,token=admin)['items']
    assert {row['merchant_public_id'] for row in all_rows}=={'ci-shop-a','ci-shop-b'}
    request('merchant/'+supply_route,401)
    request('merchant/'+supply_route,403,token=admin)
    for token,suffix in [(a,'a'),(b,'b')]:
        rows=request('merchant/'+supply_route,200,token=token)
        expected=(3 if suffix=='a' else 4) if supply_route=='supply-audit-events' else 1
        assert rows['total']==expected and len(rows['items'])==expected
        for row in rows['items']:
            assert row['merchant_public_id']=='ci-shop-'+suffix and row['supplier_name']=='CI Supply '+suffix.upper()
            assert isinstance(row['id'],str)
            assert all(k not in row for k in ['actor_user_id','merchant_id','supplier_id','input_hash','request_key','event_key','supplier_key'])
        if supply_route=='supply-suppliers': assert rows['items'][0]['state']==('draft' if suffix=='a' else 'disabled')
        if supply_route=='supply-mappings': assert rows['items'][0]['sku_code']=='SKU-'+suffix.upper()+'-DETAIL' and rows['items'][0]['external_sku_key']=='ci-external-'+suffix
        if supply_route=='supply-sync-drafts': assert rows['items'][0]['state']=='draft'
        if supply_route=='supply-audit-events': assert {r['operation'] for r in rows['items']}==({'supplier_create','sku_map','sync_draft'} if suffix=='a' else {'supplier_create','sku_map','sync_draft','supplier_disable'})
    request('merchant/'+supply_route+'?merchant_id=102',422,token=a)
    assert request('merchant/'+supply_route+'?page=10&page_size=1',200,token=a)['items']==[]
recon='reconciliation-drafts'
request('admin/'+recon,401)
request('admin/'+recon,403,token=a)
request('admin/'+recon,403,token=b)
request('merchant/'+recon,401)
request('merchant/'+recon,403,token=admin)
first=request('admin/'+recon+'?page=1&page_size=1',200,token=admin)
second=request('admin/'+recon+'?page=2&page_size=1',200,token=admin)
assert first['total']==second['total']==3 and first['items'][0]['id']!=second['items'][0]['id']
rows=request('admin/'+recon,200,token=admin)['items']
assert [r['order_public_id'] for r in rows]==['CI-ORDER-A','CI-ORDER-A','CI-ORDER-B']
assert [r['order_amount_snapshot'] for r in rows]==['25.00','25.00','31.50']
assert [r['reported_amount'] for r in rows]==['25.00','0.00','31.49']
for row in rows:
    assert row['state']=='draft' and isinstance(row['id'],str)
    assert set(row)=={'id','merchant_public_id','order_public_id','order_amount_snapshot','reported_amount','state','created_at'}
for token,suffix,expected in [(a,'a',2),(b,'b',1)]:
    result=request('merchant/'+recon,200,token=token)
    assert result['total']==expected and len(result['items'])==expected
    assert all(r['merchant_public_id']=='ci-shop-'+suffix and r['order_public_id']=='CI-ORDER-'+suffix.upper() for r in result['items'])
    assert request('merchant/'+recon+'?page=3&page_size=1',200,token=token)['items']==[]
    request('merchant/'+recon+'?merchant_id=101',422,token=token)
    request('merchant/'+recon+'?role=platform-admin',422,token=token)
for portal,token in [('admin',admin),('merchant',a)]:
    request(portal+'/'+recon+'?page=0',422,token=token)
    request(portal+'/'+recon+'?page_size=101',422,token=token)
# Ledger ops detail + filters (no settlement / cash execution).
merchant_accounts=request('admin/contribution-accounts?owner_type=merchant',200,token=admin)
assert merchant_accounts['total']>=1 and all(r['owner_type']=='merchant' for r in merchant_accounts['items'])
request('admin/contribution-accounts?owner_type=bogus',422,token=admin)
ca_id=next(r['account_id'] for r in request('merchant/contribution-accounts',200,token=a)['items'])
ca_detail=request('merchant/contribution-accounts/detail?account_id='+ca_id,200,token=a)
assert ca_detail['account']['account_id']==ca_id and ca_detail['funds_executable'] is False and ca_detail['cash_convertible'] is False
assert isinstance(ca_detail['entries'],list)
request('merchant/contribution-accounts/detail?account_id='+ca_id,404,token=b)
request('admin/contribution-accounts/detail?account_id=0',422,token=admin)
va_id=next(r['account_id'] for r in request('merchant/voucher-accounts',200,token=a)['items'])
va_detail=request('admin/voucher-accounts/detail?account_id='+va_id,200,token=admin)
assert va_detail['account']['account_id']==va_id and va_detail['redeemable'] is False and va_detail['funds_executable'] is False
request('merchant/voucher-accounts/detail?account_id='+va_id,404,token=b)
recon_id=rows[0]['id']
recon_detail=request('admin/reconciliation-drafts/detail?draft_id='+recon_id,200,token=admin)
assert recon_detail['draft']['id']==recon_id and recon_detail['settlement_ready'] is False and recon_detail['funds_moved'] is False and recon_detail['channel_verified'] is False
assert recon_detail['amount_snapshot_matches_report'] is (rows[0]['order_amount_snapshot']==rows[0]['reported_amount'])
request('merchant/reconciliation-drafts/detail?draft_id='+recon_id,404,token=b)
assert request('admin/reconciliation-drafts?state=draft',200,token=admin)['total']==3
request('admin/reconciliation-drafts?state=settled',422,token=admin)
# Additive V2 reads: legacy routes keep their original projections.
v2 = os.environ.get('VALUE_CI_USE_V2') == '1'
for route in ['refund-requests','refund-events','shipments','shipment-events']:
    request('admin/'+route,401)
    request('merchant/'+route,401)
    if not v2:
        request('admin/'+route,503,token=admin)
        request('merchant/'+route,503,token=a)
    else:
        request('admin/'+route,403,token=a)
        request('admin/'+route,403,token=b)
        request('merchant/'+route,403,token=admin)
if v2:
    admin_refunds=request('admin/refund-requests',200,token=admin)
    assert admin_refunds['total']==4 and len(admin_refunds['items'])==4
    assert [r['order_public_id'] for r in admin_refunds['items']].count('CI-ORDER-A')==1
    assert [r['state'] for r in admin_refunds['items']].count('submitted')==3
    assert [r['state'] for r in admin_refunds['items']].count('approved')==1
    assert [r['request_kind'] for r in admin_refunds['items']].count('refund')==1
    for row in admin_refunds['items']:
        assert set(row)=={'id','merchant_public_id','order_public_id','buyer_public_id','request_kind','reason_code','requested_amount','currency_code','state','submitted_at','reviewed_at','created_at'}
        assert all(k not in row for k in ['merchant_id','order_id','buyer_id','payment_intent_id','request_key','event_key'])
    a_rows=request('merchant/refund-requests',200,token=a)
    b_rows=request('merchant/refund-requests',200,token=b)
    assert a_rows['total']==3 and b_rows['total']==1
    assert all(r['merchant_public_id']=='ci-shop-a' for r in a_rows['items'])
    assert all(r['merchant_public_id']=='ci-shop-b' for r in b_rows['items'])
    assert {x['public_id'] for x in request('merchant/orders',200,token=a)['items']}=={'CI-ORDER-A','aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa1','bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb2','cccccccccccccccccccccccccccccccc','eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee'}
    assert request('merchant/refund-requests?page=3&page_size=1',200,token=a)['items']==[]
    request('merchant/refund-requests?merchant_id=101',422,token=a)
    request('admin/refund-requests?page_size=101',422,token=admin)
    detail_id=next(r['id'] for r in a_rows['items'] if r['order_public_id']=='CI-ORDER-A')
    path='admin/refund-requests/detail?refund_id='+detail_id
    request(path,401)
    request(path,403,token=a)
    detail=request(path,200,token=admin)
    assert detail['request']['id']==detail_id and detail['request']['state']=='submitted'
    assert detail['recovery_status']=='awaiting_merchant_review' and detail['may_resend'] is False and detail['funds_moved'] is False
    assert len(detail['events'])>=1 and detail['events'][0]['event_kind']=='submit'
    assert len(detail['return_shipments'])==1 and detail['return_shipments'][0]['tracking_number']=='SFCI0001'
    assert request('merchant/refund-requests/detail?refund_id='+detail_id,200,token=a)['request']['id']==detail_id
    request('merchant/refund-requests/detail?refund_id='+detail_id,404,token=b)
    for bad in ['0','-1','1.0','18446744073709551616','']:
        request('admin/refund-requests/detail?refund_id='+bad,422,token=admin)
    events=request('admin/refund-events',200,token=admin)
    assert events['total']>=3 and all('event_key' not in e for e in events['items'])
    assert request('merchant/refund-events',200,token=a)['total']>=2
    review_row=next(r for r in a_rows['items'] if r['order_public_id']=='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa1')
    review_body={'order_public_id':review_row['order_public_id'],'refund_id':review_row['id'],'decision':'approved','reason_code':'merchant_approve'}
    request('merchant/refund-requests/review',401,data=review_body)
    request('merchant/refund-requests/review',403,token=admin,data=review_body)
    # Cross-merchant review resolves no order in session scope → 404 (no existence leak).
    request('merchant/refund-requests/review',404,token=b,data=review_body)
    request('merchant/refund-requests/review',422,token=a,data={**review_body,'decision':'maybe'})
    approved=request('merchant/refund-requests/review',200,token=a,data=review_body)
    assert approved['state']=='approved' and approved['replayed'] is False
    assert request('merchant/refund-requests/review',200,token=a,data=review_body)['replayed'] is True
    assert request('merchant/refund-requests/detail?refund_id='+review_row['id'],200,token=a)['request']['state']=='approved'
    line_row=next(r for r in a_rows['items'] if r['order_public_id']=='bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb2')
    assert line_row['request_kind']=='refund' and line_row['requested_amount']=='12.34' and line_row['state']=='submitted'
    line_body={'order_public_id':line_row['order_public_id'],'refund_id':line_row['id'],'decision':'approved','reason_code':'merchant_approve'}
    request('merchant/refund-requests/review',404,token=b,data=line_body)
    line_approved=request('merchant/refund-requests/review',200,token=a,data=line_body)
    assert line_approved['state']=='approved' and line_approved['replayed'] is False
    assert request('merchant/refund-requests/review',200,token=a,data=line_body)['replayed'] is True
    line_detail=request('merchant/refund-requests/detail?refund_id='+line_row['id'],200,token=a)
    assert line_detail['request']['state']=='approved' and line_detail['request']['reviewed_at'] and line_detail['request']['request_kind']=='refund'
    assert line_detail['funds_moved'] is False and line_detail['may_resend'] is False
    assert len(line_detail['items'])==1 and line_detail['items'][0]['requested_amount']=='12.34'
    assert request('merchant/orders/detail?public_id='+line_row['order_public_id'],200,token=a)['order']['status']=='shipped'
    request('merchant/refund-requests/review',422,token=a,data={**line_body,'decision':'rejected','reason_code':'merchant_reject'})
    admin_ships=request('admin/shipments',200,token=admin)
    assert admin_ships['total']==2 and len(admin_ships['items'])==2
    assert {r['tracking_number'] for r in admin_ships['items']}=={'SFSHIP0001','YTSHIP0002'}
    for row in admin_ships['items']:
        assert set(row)=={'id','merchant_public_id','order_public_id','order_status','shipment_key','delivery_method','carrier_code','tracking_number','state','shipped_at','delivered_at','created_at'}
        assert all(k not in row for k in ['merchant_id','order_id','actor_user_id','event_key'])
    a_ships=request('merchant/shipments',200,token=a)
    b_ships=request('merchant/shipments',200,token=b)
    assert a_ships['total']==1 and b_ships['total']==1
    assert a_ships['items'][0]['merchant_public_id']=='ci-shop-a' and a_ships['items'][0]['tracking_number']=='SFSHIP0001'
    assert b_ships['items'][0]['merchant_public_id']=='ci-shop-b'
    request('merchant/shipments?merchant_id=101',422,token=a)
    request('admin/shipments?page_size=101',422,token=admin)
    ship_id=a_ships['items'][0]['id']
    ship_path='admin/shipments/detail?shipment_id='+ship_id
    request(ship_path,401)
    request(ship_path,403,token=a)
    ship_detail=request(ship_path,200,token=admin)
    assert ship_detail['shipment']['id']==ship_id and ship_detail['carrier_verified'] is False and ship_detail['funds_moved'] is False
    assert len(ship_detail['items'])==1 and ship_detail['items'][0]['sku_name_snapshot']=='Ship Snapshot A'
    assert len(ship_detail['events'])>=1 and ship_detail['events'][0]['event_kind']=='shipped'
    assert request('merchant/shipments/detail?shipment_id='+ship_id,200,token=a)['shipment']['id']==ship_id
    request('merchant/shipments/detail?shipment_id='+ship_id,404,token=b)
    for bad in ['0','-1','1.0','18446744073709551616','']:
        request('admin/shipments/detail?shipment_id='+bad,422,token=admin)
    assert request('admin/shipment-events',200,token=admin)['total']>=2
    assert request('merchant/shipment-events',200,token=a)['total']>=1
    ship_body={'order_public_id':'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee','shipment_key':'ci-ship-write-a','carrier_code':'ZTO','tracking_number':'ZTOSHIP0003'}
    request('merchant/shipments/ship',401,data=ship_body)
    request('merchant/shipments/ship',403,token=admin,data=ship_body)
    request('merchant/shipments/ship',404,token=b,data=ship_body)
    request('merchant/shipments/ship',422,token=a,data={**ship_body,'tracking_number':'bad tracking'})
    shipped=request('merchant/shipments/ship',200,token=a,data=ship_body)
    assert shipped['order_status']=='shipped' and shipped['replayed'] is False and shipped['shipment_id']
    assert request('merchant/shipments/ship',200,token=a,data=ship_body)['replayed'] is True
    assert request('merchant/shipments',200,token=a)['total']==2
    assert request('merchant/shipments/detail?shipment_id='+shipped['shipment_id'],200,token=a)['shipment']['tracking_number']=='ZTOSHIP0003'
    submitted=request('admin/refund-requests?state=submitted',200,token=admin)
    assert submitted['total']>=1 and all(r['state']=='submitted' for r in submitted['items'])
    request('admin/refund-requests?state=bogus',422,token=admin)
    shipped_only=request('admin/shipments?state=shipped',200,token=admin)
    assert shipped_only['total']>=1 and all(r['state']=='shipped' for r in shipped_only['items'])
    request('admin/shipments?state=bogus',422,token=admin)
    onboard=request('admin/merchant-onboarding-requests',200,token=admin)
    assert onboard['total']==4 and len(onboard['items'])==4
    assert [r['legal_name'] for r in onboard['items']].count('CI Legal A')==1
    assert [r['review_status'] for r in onboard['items']].count('submitted')==2
    assert [r['review_status'] for r in onboard['items']].count('approved')==1
    assert [r['review_status'] for r in onboard['items']].count('draft')==1
    for row in onboard['items']:
        assert set(row)=={'id','merchant_public_id','merchant_name','legal_name','merchant_kind','review_status','submitted_at','reviewed_at','created_at','document_count'}
        assert 'private_object_key' not in row and 'contact_phone' not in row
    a_onboard=request('merchant/onboarding-requests',200,token=a)
    b_onboard=request('merchant/onboarding-requests',200,token=b)
    assert a_onboard['total']==3 and b_onboard['total']==1
    assert all(r['merchant_public_id']=='ci-shop-a' for r in a_onboard['items'])
    assert all(r['merchant_public_id']=='ci-shop-b' for r in b_onboard['items'])
    request('merchant/onboarding-requests?merchant_id=101',422,token=a)
    request('admin/merchant-onboarding-requests?review_status=bogus',422,token=admin)
    submitted=request('admin/merchant-onboarding-requests?review_status=submitted',200,token=admin)
    assert submitted['total']==2 and all(r['review_status']=='submitted' for r in submitted['items'])
    review_row=next(r for r in submitted['items'] if r['legal_name']=='CI Legal Review')
    detail=request('admin/merchant-onboarding-requests/detail?request_id='+review_row['id'],200,token=admin)
    assert detail['request']['id']==review_row['id'] and detail['settlement_ready'] is False and detail['funds_moved'] is False
    assert detail['private_documents_readable'] is False
    assert detail['request']['contact_phone_masked']=='*******7003'
    assert 'contact_phone' not in detail['request']
    assert len(detail['documents'])==1 and detail['documents'][0]['has_object'] is True and 'private_object_key' not in detail['documents'][0]
    assert request('merchant/onboarding-requests/detail?request_id='+review_row['id'],200,token=a)['request']['id']==review_row['id']
    request('merchant/onboarding-requests/detail?request_id='+review_row['id'],404,token=b)
    for bad in ['0','','18446744073709551616']:
        request('admin/merchant-onboarding-requests/detail?request_id='+bad,422,token=admin)
    review_body={'request_id':review_row['id'],'decision':'approved','reason_code':'platform_approve','review_reason':'docs_ok'}
    request('admin/merchant-onboarding-requests/review',401,data=review_body)
    request('admin/merchant-onboarding-requests/review',403,token=a,data=review_body)
    request('admin/merchant-onboarding-requests/review',422,token=admin,data={**review_body,'decision':'maybe'})
    approved=request('admin/merchant-onboarding-requests/review',200,token=admin,data=review_body)
    assert approved['review_status']=='approved' and approved['replayed'] is False and approved['settlement_ready'] is False and approved['funds_moved'] is False
    assert request('admin/merchant-onboarding-requests/review',200,token=admin,data=review_body)['replayed'] is True
    assert request('admin/merchant-onboarding-requests/detail?request_id='+review_row['id'],200,token=admin)['request']['review_status']=='approved'
    draft_row=next(r for r in a_onboard['items'] if r['review_status']=='draft')
    submit_body={'request_id':draft_row['id'],'idempotency_key':'ci-onboard-submit-0001'}
    request('merchant/onboarding-requests/submit',401,data=submit_body)
    request('merchant/onboarding-requests/submit',403,token=admin,data=submit_body)
    request('merchant/onboarding-requests/submit',404,token=b,data=submit_body)
    submitted_draft=request('merchant/onboarding-requests/submit',200,token=a,data=submit_body)
    assert submitted_draft['review_status']=='submitted' and submitted_draft['replayed'] is False
    assert request('merchant/onboarding-requests/submit',200,token=a,data=submit_body)['replayed'] is True
    assert request('merchant/onboarding-requests/detail?request_id='+draft_row['id'],200,token=a)['request']['review_status']=='submitted'
    paid=request('admin/orders?status=paid',200,token=admin)
    assert all(r['status']=='paid' for r in paid['items'])
    request('admin/orders?status=bogus',422,token=admin)
    ship_order=request('merchant/orders/detail?public_id=eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee',200,token=a)
    assert ship_order['carrier_verified'] is False and isinstance(ship_order.get('shipments'),list) and len(ship_order['shipments'])>=1
    assert ship_order['shipments'][0]['tracking_number']=='ZTOSHIP0003'
vp='admin/products/v2'
mp='merchant/products/v2'
up='admin/users/v2/detail?public_id=ci-admin'
request(vp,401)
request(vp,403,token=a)
request(mp,403,token=admin)
request(up,403,token=a)
request(vp+'?merchant_id=101',422,token=admin)
request(mp+'?role=platform-admin',422,token=a)
if v2:
    result=request(vp+'?page=1&page_size=1',200,token=admin)
    assert result['total']==2 and len(result['items'])==1
    assert result['items'][0]['cover_key']=='demo-products/apple.jpg'
    assert result['items'][0]['platform_category_name']=='Leaf'
    assert result['items'][0]['platform_parent_name']=='Parent' and result['items'][0]['platform_root_name']=='Root'
    assert request(vp+'?page=2&page_size=1',200,token=admin)['items'][0]['cover_key'] is None
    r=request(vp+'/detail?record_id=101',200,token=admin)
    assert r['record']['summary']=='Synthetic summary' and r['record']['cover_key']=='demo-products/apple.jpg'
    assert r['skus'][0]['price']=='12.50' and r['skus'][0]['spec_label']=='Synthetic spec' and 'cost_price' not in r['skus'][0]
    assert len(r['media'])==1 and r['media'][0]['object_key']=='demo-products/apple.jpg' and not r['truncated']
    assert request(mp,200,token=a)['total']==1
    assert request(mp+'/detail?record_id=101',200,token=a)==r
    request(mp+'/detail?record_id=102',404,token=a)
    request(mp+'/detail?record_id=101',404,token=b)
    request(vp+'/detail?record_id=999999',404,token=admin)
    request(vp+'/detail?record_id=18446744073709551616',422,token=admin)
    request(vp+'?page_size=101',422,token=admin)
    assert request(up,200,token=admin)['record']=={'public_id':'ci-admin','status':1,'display_name':'Synthetic Name','nickname':'Synthetic Nick'}
else:
    request(vp,503,token=admin)
    request(mp+'/detail?record_id=101',503,token=a)
    request(up,503,token=admin)
legacy='merchant/products/detail?record_id='
request(legacy+'101',401)
request(legacy+'101',403,token=admin)
request(legacy+'102',404,token=a)
request(legacy+'101',404,token=b)
request(legacy+'101&merchant_id=102',422,token=a)
request(legacy+'18446744073709551616',422,token=a)
r=request(legacy+'101',200,token=a)
assert r['record']['merchant_public_id']=='ci-shop-a' and r['record']['name']=='Product A'
assert r['skus'][0]['sku_code']=='SKU-A-DETAIL' and isinstance(r['skus'][0]['price'],str)
assert 'cost_price' not in r['skus'][0] and not r['truncated']
assert request(legacy+'102',200,token=b)['record']['name']=='Product B'
print('V2 catalog read projection, legacy isolation and tenant checks passed')
request('auth/logout',200,{},a)
request('auth/me',401,token=a)
for i in range(5): login('merchant-a','merchant','ci-shop-a',401,'invalid')
login('merchant-a','merchant','ci-shop-a',401)
staff=login('staff','merchant','ci-shop-a')
assert request('auth/me',200,token=staff)['permissions']==['merchant-products','merchant-stores']
assert [x['name'] for x in request('merchant/stores',200,token=staff)['items']]==['Store A']
request('merchant/orders',403,token=staff)
request('merchant/orders/detail?public_id=CI-ORDER-A',403,token=staff)
if v2:
    request('merchant/refund-requests',403,token=staff)
    request('merchant/refund-events',403,token=staff)
    request('merchant/refund-requests/review',403,token=staff,data={'order_public_id':'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa1','refund_id':'1','decision':'approved','reason_code':'x'})
    request('merchant/shipments',403,token=staff)
    request('merchant/shipment-events',403,token=staff)
    request('merchant/shipments/ship',403,token=staff,data={'order_public_id':'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee','shipment_key':'x','carrier_code':'SF','tracking_number':'1'})
    request('merchant/onboarding-requests',403,token=staff)
    request('merchant/onboarding-requests/submit',403,token=staff,data={'request_id':'1','idempotency_key':'ci-onboard-key-0001'})
request('merchant/inventory',403,token=staff)
request('merchant/'+recon,403,token=staff)
request('admin/'+recon,403,token=staff)
for supply_route in supply_routes:
    request('merchant/'+supply_route,403,token=staff)
    request('admin/'+supply_route,403,token=staff)
for route in finance_routes+merchant_review_routes+merchant_engagement_routes+merchant_video_routes: request('merchant/'+route,403,token=staff)
for route,_ in admin_review_routes+admin_engagement_routes+admin_video_routes: request('admin/'+route,403,token=staff)
for route in ['risk-cases','risk-events']: request('admin/'+route,403,token=staff)
request(path,403,token=staff)
request('admin/voucher-batches',403,token=staff)
assert request('merchant/orders/detail?public_id=CI-ORDER-B',200,token=b)['items'][0]['sku_name_snapshot']=='Snapshot B'
request('merchant/orders/detail?public_id=CI-ORDER-A',404,token=b)
assert [x['sku_code'] for x in request('merchant/inventory',200,token=b)['items']]==['SKU-B-DETAIL']
orders=request('admin/orders',200,token=admin)['items']
expected_admin_orders={'CI-ORDER-A','CI-ORDER-B'}
if v2:
    expected_admin_orders.update({'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa1','bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb2','cccccccccccccccccccccccccccccccc','dddddddddddddddddddddddddddddddd','eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee'})
assert {x['public_id'] for x in orders}==expected_admin_orders
assert all(isinstance(x['total_amount'],str) for x in orders)
assert set(x['public_id'] for x in request('merchant/orders',200,token=b)['items'])==({'CI-ORDER-B','dddddddddddddddddddddddddddddddd'} if v2 else {'CI-ORDER-B'})
request('admin/orders',403,token=b)
request('merchant/orders?merchant_id=101',422,token=b)
request('auth/me',401,token='e'*64)
script=str(pathlib.Path(__file__).with_name('auth_boundary.php').resolve())
subprocess.run(['php',script,'revoke-staff'],check=True)
request('auth/me',403,token=staff)
request('merchant/products',403,token=staff)
subprocess.run(['php',script,'disable-b'],check=True)
request('auth/me',401,token=b)
print(f'Auth HTTP: {count} checks passed (login, scope, data isolation, spoof rejection, logout, lockout)')
