"""Local-only end-to-end API verification of synthetic fixtures."""
import json, pathlib, sys, urllib.request, urllib.error
base = 'http://127.0.0.1:8080'
password = pathlib.Path(sys.argv[1]).read_text().strip()
def req(path, status=200, data=None, token=None):
    headers = {'Accept':'application/json'}
    if data is not None: headers['Content-Type']='application/json'
    if token: headers['Authorization']='Bearer '+token
    try:
        with urllib.request.urlopen(urllib.request.Request(base+'/api/v1/'+path,headers=headers,data=json.dumps(data).encode() if data is not None else None),timeout=15) as r:
            code,body=r.status,r.read()
    except urllib.error.HTTPError as e:
        code,body=e.code,e.read()
    assert code==status,(path,code,status)
    return json.loads(body).get('data')
req('admin/users',401)
token=req('auth/login',data={'login':'admin','password':password,'portal':'admin'})['access_token']
try:
    expected={'users':240,'merchants':24,'orders':360,'inventory':480,'providers':12,'regions':18,'teams':36,'contribution-accounts':264,'contribution-entries':528,'voucher-accounts':264,'voucher-batches':12,'voucher-intents':72,'rank-definitions':24,'rank-reviews':48,'tasks':12,'task-submissions':96,'ad-placements':6,'ad-reviews':48,'ad-view-reports':144,'video-content':48,'video-versions':96,'video-products':96,'video-reviews':48,'risk-cases':72,'risk-events':72,'supply-suppliers':24,'supply-mappings':48,'supply-sync-drafts':24,'supply-audit-events':96,'reconciliation-drafts':72}
    me=req('auth/me',token=token)
    assert me['portal']=='admin'
    for path,minimum in expected.items():
        assert 'admin-'+path in me['permissions'],path
        data=req('admin/'+path+'?page=1&page_size=10',token=token)
        assert type(data['total']) is int and data['total']>=minimum and isinstance(data['items'],list) and 0<len(data['items'])<=10,path
        if data['total']>10:
            nxt=req('admin/'+path+'?page=2&page_size=10',token=token)
            assert nxt['total']==data['total'] and nxt['items'] and nxt['items']!=data['items'],path
        print('Real API '+path+' total='+str(data['total'])+' seed_min='+str(minimum))
    detail=req('admin/orders/detail?public_id=DEMO-O-0001',token=token)
    assert detail['order']['public_id']=='DEMO-O-0001' and detail['order']['status']=='draft'
    assert len(detail['items'])==1 and len(detail['events'])==1 and detail['reservations']==[]
    risk=req('admin/risk-cases/detail?case_id=600003',token=token)
    assert risk['case']['state']=='closed' and len(risk['events'])==2
    print('30 real API lists and pagination; synthetic order and risk details verified')
finally:
    req('auth/logout',data={},token=token)
req('admin/users',401,token=token)
print('Existing administrator login/logout and authorization preserved')
