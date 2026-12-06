import copy, json, os, urllib.request, urllib.error
base='http://127.0.0.1:18761/api/v1/'
route='admin/products/v2/drafts/save'
count=0
def request(path, expected, payload, token=None):
    global count
    headers={'Accept':'application/json','Content-Type':'application/json'}
    if token: headers['Authorization']='Bearer '+token
    req=urllib.request.Request(base+path,data=json.dumps(payload,ensure_ascii=False).encode(),headers=headers)
    try: response=urllib.request.urlopen(req,timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        body=json.load(response)
        assert response.status==expected,(path,response.status,expected,body.get('code'))
        assert response.headers.get('Cache-Control')=='no-store'
    count+=1
    return body.get('data',body)
def login(name,portal,merchant=None):
    p={'login':name,'portal':portal,'password':os.environ['VALUE_CI_PASSWORD']}
    if merchant: p['merchant']=merchant
    return request('auth/login',200,p)['access_token']
admin=login('admin','admin')
merchant=login('provider-test-merchant','merchant','ci-shop-a')
p={'merchant_public_id':'ci-shop-a','category_id':'101','platform_category_id':'703','brand_id':'801','name':'CI 草稿','idempotency_key':'catalog-ci-create-001','skus':[{'sku_code':'CI-DRAFT-NEW','price':'12.50','list_price':'999999999999.99'}]}
def save(expected,changes=None,token=admin):
    data=copy.deepcopy(p)
    if changes: data.update(changes)
    return request(route,expected,data,token)
read_count=0
def read(path,expected,token=admin):
    global read_count
    headers={'Accept':'application/json'}
    if token: headers['Authorization']='Bearer '+token
    req=urllib.request.Request(base+'admin/products/v2/drafts'+path,headers=headers)
    try: response=urllib.request.urlopen(req,timeout=10)
    except urllib.error.HTTPError as e: response=e
    with response:
        body=json.load(response)
        assert response.status==expected,(path,response.status,expected,body.get('code'))
        assert response.headers.get('Cache-Control')=='no-store'
    read_count+=1
    return body.get('data',body)
a='?merchant_public_id=ci-shop-a'
b='?merchant_public_id=ci-shop-b'
prepare='/prepare'+a+'&product_id=101'
if os.environ.get('VALUE_CI_LEGACY_MEDIA_PROBE')=='1':
    old=read(prepare,200)
    assert old['revision']=='2'
    payload=old['payload']
    assert payload['skus'][-1]['price']=='15.00'
    assert payload['media']=={'cover_key':'demo-products/apple.jpg','gallery':[{'object_key':'demo-products/apple.jpg','alt_text':'Synthetic image'},{'object_key':'demo-products/orange.jpg','alt_text':'Second synthetic image'}],'detail':[],'sku_images':[{'sku_code':'SKU-A-DETAIL','object_key':'demo-products/apple.jpg'}]}
    detail='/detail'+a+'&draft_id='+old['draft_id']
    assert read(detail,200)==old
    read('/detail'+b+'&draft_id='+old['draft_id'],404)
    body=dict(payload,draft_id=old['draft_id'],expected_version='2',idempotency_key='catalog-ci-legacy-media-repair')
    omitted=dict(body);del omitted['media']
    assert request(route,409,omitted,admin)['code']=='MEDIA_REQUIRED'
    assert read(detail,200)==old
    saved=request(route,200,body,admin)
    assert saved['revision']=='3'
    assert request(route,200,body,admin)==dict(saved,replayed=True)
    assert read(detail,200)['payload']==payload
    assert request(route,409,dict(body,idempotency_key='catalog-ci-legacy-media-stale'),admin)['code']=='VERSION_CONFLICT'
    print('Catalog legacy draft media: read fallback, tenant, omission, explicit save, replay and stale version checks passed')
    raise SystemExit(0)
if os.environ.get('VALUE_CI_MEDIA_ROLE_PROBE')=='1':
    seed=read(prepare,200)
    assert seed['draft_id'] is None and seed['revision'] is None
    media=seed['payload']['media']
    assert media['gallery']==[{'object_key':'demo-products/apple.jpg','alt_text':'Synthetic image'}]
    assert media['detail']==[{'object_key':'demo-products/orange.jpg','alt_text':'Second synthetic image'}]
    assert media['cover_key']=='demo-products/apple.jpg'
    assert media['sku_images']==[{'sku_code':'SKU-A-DETAIL','object_key':'demo-products/apple.jpg'}]
    read('/prepare'+b+'&product_id=101',404)
    print('Catalog image role candidate: historical NULL, explicit detail and tenant isolation passed')
    raise SystemExit(0)
if os.environ.get('VALUE_CI_MEDIA_WRITE_PROBE')=='1':
    import pathlib
    old=read(prepare,200)
    assert old['revision']=='3'
    detail='/detail'+a+'&draft_id='+old['draft_id']
    assert read(detail,200)==old
    body=dict(copy.deepcopy(old['payload']),draft_id=old['draft_id'],expected_version='3',idempotency_key='catalog-ci-role-write-001')
    media=body['media']
    media['gallery'].reverse()
    media['detail']=[{'object_key':'demo-products/orange.jpg','alt_text':'Detail first'},{'object_key':'demo-products/apple.jpg','alt_text':'Detail second'}]
    assert media['cover_key']==old['payload']['media']['cover_key']
    assert media['sku_images']==old['payload']['media']['sku_images']
    request(route,403,body,merchant)
    request(route,401,body)
    request(route,404,dict(body,merchant_public_id='ci-shop-b'),admin)
    omitted=copy.deepcopy(body)
    omitted['skus']=[s for s in omitted['skus'] if s['id']!='201']
    omitted['specifications']['sku_details']=[s for s in omitted['specifications']['sku_details'] if s['sku_code']!='SKU-A-DETAIL']
    omitted['media']['sku_images']=[]
    assert request(route,409,omitted,admin)['code']=='PREFILL_INCOMPLETE'
    foreign=copy.deepcopy(body)
    foreign['media']['detail'][0]['object_key']='demo-products/banana.jpg'
    assert request(route,409,foreign,admin)['code']=='MEDIA_NOT_AVAILABLE'
    duplicate=copy.deepcopy(body)
    duplicate['media']['detail'].append(copy.deepcopy(duplicate['media']['detail'][0]))
    request(route,422,duplicate,admin)
    omitted_media=dict(body);del omitted_media['media']
    assert request(route,409,omitted_media,admin)['code']=='MEDIA_REQUIRED'
    legacy_path=pathlib.Path(os.environ['VALUE_CATALOG_LEGACY_IMAGE_ROOT'])/'orange.jpg'
    original=legacy_path.read_bytes()
    backup=legacy_path.with_suffix('.role-probe-backup')
    legacy_path.rename(backup)
    try:
        assert request(route,503,body,admin)['code']=='SERVICE_UNAVAILABLE'
    finally:
        backup.rename(legacy_path)
    legacy_path.write_bytes(b'x'*len(original))
    try:
        assert request(route,503,body,admin)['code']=='SERVICE_UNAVAILABLE'
    finally:
        legacy_path.write_bytes(original)
    assert legacy_path.read_bytes()==original
    assert read(detail,200)==old
    saved=request(route,200,body,admin)
    assert saved=={'draft_id':old['draft_id'],'revision':'4','replayed':False}
    expected=copy.deepcopy(old)
    expected['revision']='4'
    expected['payload']['media']=copy.deepcopy(media)
    assert read(detail,200)==expected
    assert read(prepare,200)==expected
    assert request(route,200,body,admin)==dict(saved,replayed=True)
    changed=copy.deepcopy(body)
    changed['media']['detail'].reverse()
    assert request(route,409,changed,admin)['code']=='IDEMPOTENCY_CONFLICT'
    assert request(route,409,dict(body,idempotency_key='catalog-ci-role-stale-001'),admin)['code']=='VERSION_CONFLICT'
    assert read(detail,200)==expected
    print(f'Catalog classified draft write: {count} HTTP requests, {read_count} read checks; order, cover/SKU association, tenant, integrity rollback, replay and stale version passed')
    raise SystemExit(0)
if os.environ.get('VALUE_CI_PREFILL_INVALID_PROBE')=='1':
    assert read(prepare,409)['code']=='PREFILL_INCOMPLETE'
    print('Catalog historical invalid image prefill: rejected')
    raise SystemExit(0)
for path in ['', '/detail'+a+'&draft_id=1', prepare, '/options?kind=merchant']:
    read(path,401,None)
    read(path,403,merchant)
save(401,token=None)
save(403,token=merchant)
if os.environ.get('VALUE_CI_USE_V2')!='1':
    save(503)
    for path in ['', '/detail'+a+'&draft_id=1',prepare,'/options?kind=merchant']:
        read(path,503)
    print(f'Catalog draft read V1: {read_count} HTTP checks passed')
    print(f'Catalog draft HTTP V1 boundary: {count} checks passed')
else:
    assert read('',200)['total']==0
    assert read(a,200)['items']==[]
    read('/detail'+a+'&draft_id=99999999',404)
    read('/prepare'+b+'&product_id=101',404)
    read('/prepare'+a+'&product_id=0',422)
    read('/prepare'+a+'&product_id=18446744073709551616',422)
    read('?page_size=101',422)
    read('?page=0',422)
    read('?merchant_id=101',422)
    read('?role=platform-admin',422)
    read('?merchant_public_id=unknown',404)
    read('/options?kind=invalid',422)
    read('/options?kind=brand',422)
    read('/options?kind=merchant&merchant_public_id=ci-shop-a',422)
    assert 'ci-shop-a' in [i['value'] for i in read('/options?kind=merchant',200)['items']]
    brands=read('/options'+a+'&kind=brand',200)
    assert brands['items']==[{'value':'801','label':'Brand A'}]
    assert read('/options'+b+'&kind=brand',200)['items']==[{'value':'802','label':'Brand B'}]
    assert '101' in [i['value'] for i in read('/options'+a+'&kind=merchant_category',200)['items']]
    assert read('/options?kind=platform_category',200)['items']==[{'value':'703','label':'Root / Parent / Leaf'}]
    seed=read(prepare,200)
    assert seed['draft_id'] is None and seed['revision'] is None and not seed['truncated']
    assert seed['payload']['product_id']=='101' and seed['payload']['category_id']=='101'
    # Earlier order_draft.php regression adds 101, 102 and 104 for product 101.
    # Assert the complete ordered tenant projection, not the position of the original fixture.
    skus=seed['payload']['skus']
    assert [s['id'] for s in skus]==['101','102','104','201']
    assert all(set(s)=={'id','sku_code','spec_label','price','list_price'} for s in skus)
    assert [(s['sku_code'],s['price']) for s in skus]==[
        ('ci-sku-a','20.00'),('ci-sku-b','0.10'),
        ('ci-expensive','999999999999.99'),('SKU-A-DETAIL','12.50')]
    assert skus[-1]['spec_label']=='Synthetic spec'
    assert seed['payload']['media']=={'cover_key':'demo-products/apple.jpg','gallery':[{'object_key':'demo-products/apple.jpg','alt_text':'Synthetic image'},{'object_key':'demo-products/orange.jpg','alt_text':'Second synthetic image'}],'detail':[],'sku_images':[{'sku_code':'SKU-A-DETAIL','object_key':'demo-products/apple.jpg'}]}
    live_attributes=seed['payload']['attributes']
    assert live_attributes=={'spu_code':'CI-LIVE-SPU','barcode':'00012345','manufacturer_name':'Synthetic manufacturer','origin_country_code':'CN','search_keywords':'Synthetic keywords','warranty_summary':'Synthetic warranty','parameters':[{'parameter_name':'Storage','parameter_value':'Cool'},{'parameter_name':'Capacity','parameter_value':'500g'}]}
    live_specs=seed['payload']['specifications']
    assert live_specs['options']==[{'option_name':'Size','values':['Extra','Large','Medium','Small']}]
    assert [s['sku_code'] for s in live_specs['sku_details']]==[s['sku_code'] for s in skus]
    assert [s['selections'][0]['value_label'] for s in live_specs['sku_details']]==['Small','Medium','Large','Extra']
    assert live_specs['sku_details'][-1]=={'sku_code':'SKU-A-DETAIL','barcode':'000201','weight_grams':'0','length_mm':'4294967295','width_mm':'12','height_mm':None,'selections':[{'option_name':'Size','value_label':'Extra'}]}
    assert read('/prepare'+b+'&product_id=102',409)['code']=='PREFILL_INCOMPLETE'
    save(422,{'status':1})
    save(404,{'merchant_public_id':'missing-shop'})
    save(404,{'category_id':'102'})
    save(404,{'brand_id':'802'})
    save(422,{'platform_category_id':'701'})
    save(422,{'platform_category_id':'702'})
    save(409,{'skus':[{'sku_code':'SKU-A-DETAIL','price':'1.00'}]})
    created=save(200)
    assert created['revision']=='1' and created['replayed'] is False
    assert save(200)==dict(created,replayed=True)
    assert save(409,{'name':'不同请求'})['code']=='IDEMPOTENCY_CONFLICT'
    attributes={'spu_code':'CI-SPU-DRAFT','barcode':'0012345678905','search_keywords':'测试 商品','manufacturer_name':'CI 生产商','origin_country_code':'CN','warranty_summary':'CI 保障','parameters':[{'parameter_name':'净含量','parameter_value':'500g'},{'parameter_name':'储存方式','parameter_value':'阴凉处'}]}
    save(422,{'attributes':{'cost_price':'0.01'}})
    # Reusing the successful creation key must reject a changed request before
    # resource validation. A fresh key isolates the actual live SPU conflict.
    assert save(409,{'attributes':{'spu_code':'CI-LIVE-SPU'}})['code']=='IDEMPOTENCY_CONFLICT'
    spu_conflict=save(409,{'idempotency_key':'catalog-ci-spu-conflict-001','attributes':{'spu_code':'CI-LIVE-SPU'}})
    assert spu_conflict['code']=='SPU_CODE_CONFLICT',spu_conflict['code']
    save(422,{'attributes':{'parameters':[{'parameter_name':'size','parameter_value':'S'},{'parameter_name':'SIZE','parameter_value':'M'}]}})
    specifications={'options':[{'option_name':'颜色','values':['红','蓝']},{'option_name':'容量','values':['500g','1kg']}],
        'sku_details':[{'sku_code':'CI-DRAFT-NEW','barcode':'0012345','weight_grams':'500','length_mm':'4294967295','width_mm':'0','height_mm':None,
            'selections':[{'option_name':'颜色','value_label':'红'},{'option_name':'容量','value_label':'500g'}]}]}
    invalid=copy.deepcopy(specifications)
    invalid['sku_details'][0]['weight_grams']='4294967296'
    save(422,{'specifications':invalid})
    invalid=copy.deepcopy(specifications)
    invalid['sku_details'][0]['selections'][0]['value_label']='绿'
    save(422,{'specifications':invalid})
    invalid=copy.deepcopy(specifications)
    invalid['sku_details'][0]['sku_code']='FOREIGN-SKU'
    save(422,{'specifications':invalid})
    invalid=copy.deepcopy(specifications)
    invalid['sku_details'].append(dict(invalid['sku_details'][0],sku_code='CI-DRAFT-SECOND'))
    save(422,{'specifications':invalid,'skus':p['skus']+[{'sku_code':'CI-DRAFT-SECOND','price':'1.00'}]})
    update={'draft_id':created['draft_id'],'expected_version':'1','idempotency_key':'catalog-ci-update-001','name':'CI 新版本','attributes':attributes,'specifications':specifications}
    updated=save(200,update)
    assert updated==dict(created,revision='2')
    detail='/detail'+a+'&draft_id='+created['draft_id']
    latest=read(detail,200)
    assert latest['revision']=='2' and latest['payload']['name']=='CI 新版本'
    assert latest['payload']['skus'][0]['price']=='12.50'
    assert latest['payload']['skus'][0]['list_price']=='999999999999.99'
    assert set(latest)=={'draft_id','revision','payload','truncated'}
    assert set(latest['payload'])=={'merchant_public_id','product_id','category_id','platform_category_id','brand_id','name','subtitle','summary','unit_name','skus','attributes','specifications'}
    assert latest['payload']['attributes']==attributes
    assert latest['payload']['specifications']==specifications
    assert save(409,{'draft_id':created['draft_id'],'expected_version':'2','idempotency_key':'catalog-ci-legacy-001'})['code']=='ATTRIBUTES_REQUIRED'
    assert save(409,{'draft_id':created['draft_id'],'expected_version':'2','idempotency_key':'catalog-ci-legacy-spec-001','attributes':attributes})['code']=='SPECIFICATIONS_REQUIRED'
    assert read(detail,200)==latest
    reordered=copy.deepcopy(update)
    reordered['specifications']['sku_details'][0]['selections'].reverse()
    assert save(200,reordered)==dict(updated,replayed=True)
    changed=copy.deepcopy(update)
    changed['specifications']['sku_details'][0]['weight_grams']='501'
    assert save(409,changed)['code']=='IDEMPOTENCY_CONFLICT'
    assert save(409,dict(update,attributes=dict(attributes,barcode='0012345678906')))['code']=='IDEMPOTENCY_CONFLICT'
    read('/detail'+b+'&draft_id='+created['draft_id'],404)
    read(detail+'&revision=1',422)
    assert save(200,update)==dict(updated,replayed=True)
    assert save(200)==dict(created,replayed=True)
    assert save(409,dict(update,idempotency_key='catalog-ci-stale-001'))['code']=='VERSION_CONFLICT'
    save(404,dict(update,merchant_public_id='ci-shop-b',idempotency_key='catalog-ci-other-001',category_id='102',brand_id='802'))
    edit={'product_id':'101','idempotency_key':'catalog-ci-edit-001','skus':[{'id':'201','sku_code':'SKU-A-DETAIL','price':'15.00'}]}
    save(404,dict(edit,product_id='102'))
    save(404,dict(edit,skus=[{'id':'202','sku_code':'SKU-B-DETAIL','price':'1.00'}]))
    assert save(409,edit)['code']=='ATTRIBUTES_REQUIRED'
    assert save(409,dict(edit,attributes=live_attributes))['code']=='SPECIFICATIONS_REQUIRED'
    partial_specs=copy.deepcopy(live_specs)
    partial_specs['sku_details']=partial_specs['sku_details'][-1:]
    assert save(409,dict(edit,attributes=live_attributes,specifications=partial_specs))['code']=='PREFILL_INCOMPLETE'
    edit['skus']=copy.deepcopy(skus)
    edit['skus'][-1]['price']='15.00'
    edit['attributes']=live_attributes
    edit['specifications']=live_specs
    assert save(409,edit)['code']=='MEDIA_REQUIRED'
    media={'cover_key':'demo-products/apple.jpg','gallery':[{'object_key':'demo-products/apple.jpg','alt_text':'Front'},{'object_key':'demo-products/orange.jpg','alt_text':'Side'}],'detail':[{'object_key':'demo-products/orange.jpg','alt_text':None}],'sku_images':[{'sku_code':'SKU-A-DETAIL','object_key':'demo-products/apple.jpg'}]}
    assert save(409,{'idempotency_key':'catalog-ci-media-new-001','media':dict(media,sku_images=[])})['code']=='MEDIA_NOT_AVAILABLE'
    for key in ['demo-products/banana.jpg','demo-products/unknown.jpg']:
        assert save(409,dict(edit,media=dict(media,cover_key=key)))['code']=='MEDIA_NOT_AVAILABLE'
    save(422,dict(edit,media=dict(media,cover_key='../private/secret.jpg')))
    save(422,dict(edit,media=dict(media,sku_images=[{'sku_code':'UNKNOWN','object_key':'demo-products/apple.jpg'}])))
    edit['media']=media
    saved=save(200,edit)
    assert saved['revision']=='1' and saved['draft_id']!=created['draft_id']
    existing=read(prepare,200)
    assert existing['draft_id']==saved['draft_id'] and existing['revision']=='1'
    assert existing['payload']['skus'][-1]['price']=='15.00'
    assert existing['payload']['attributes']==live_attributes
    assert existing['payload']['specifications']==live_specs
    assert [s['id'] for s in existing['payload']['skus']]==['101','102','104','201']
    assert existing['payload']['media']==media
    assert read('/detail'+a+'&draft_id='+saved['draft_id'],200)==existing
    assert save(200,edit)==dict(saved,replayed=True)
    media_update=dict(edit,draft_id=saved['draft_id'],expected_version='1',idempotency_key='catalog-ci-media-update-001')
    omitted=dict(media_update);del omitted['media']
    assert save(409,omitted)['code']=='MEDIA_REQUIRED'
    reordered_media=copy.deepcopy(media)
    reordered_media['cover_key']='demo-products/orange.jpg'
    reordered_media['gallery'].reverse()
    reordered_media['detail']=[]
    reordered_media['sku_images']=[]
    media_update['media']=reordered_media
    updated_media=save(200,media_update)
    assert updated_media==dict(saved,revision='2')
    after_media=read('/detail'+a+'&draft_id='+saved['draft_id'],200)
    assert after_media['payload']['media']==reordered_media and after_media['revision']=='2'
    assert after_media['payload']['attributes']==live_attributes and after_media['payload']['specifications']==live_specs
    assert save(200,media_update)==dict(updated_media,replayed=True)
    assert save(409,dict(media_update,media=media))['code']=='IDEMPOTENCY_CONFLICT'
    page1=read(a+'&page_size=1&page=1',200)
    page2=read(a+'&page_size=1&page=2',200)
    assert page1['total']==page2['total']==2
    assert [page1['items'][0]['draft_id'],page2['items'][0]['draft_id']]==[saved['draft_id'],created['draft_id']]
    assert read(a+'&page_size=1&page=3',200)['items']==[]
    assert read(b,200)['total']==0
    assert read('',200)['total']==2
    save(409,dict(edit,idempotency_key='catalog-ci-edit-002'))
    save(422,{'idempotency_key':'catalog-ci-bad-001','skus':[{'sku_code':'BAD','price':1.5}]})
    print(f'Catalog draft read V2: {read_count} HTTP checks passed (pagination, scoped options, latest revision, existing product prefill)')
    print(f'Catalog draft HTTP V2: {count} checks passed (authorization, ownership, replay, stale revision, existing product draft)')
