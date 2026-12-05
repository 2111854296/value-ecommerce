import json, pathlib, sys, urllib.request, urllib.error
base, password_file = sys.argv[1:]
password = pathlib.Path(password_file).read_text().strip()
def req(path, status, data=None, token=None):
    headers = {'Content-Type':'application/json'} if data is not None else {}
    if token: headers['Authorization']='Bearer '+token
    try:
        with urllib.request.urlopen(urllib.request.Request(base+path, data=json.dumps(data).encode() if data is not None else None,headers=headers),timeout=12) as r:
            code,body=r.status,r.read()
    except urllib.error.HTTPError as e:
        code,body=e.code,e.read()
    assert code==status,(path,code,status)
    return body
assert b'/admin/assets/' in req('/admin/',200)
assert json.loads(req('/api/v1/health',200))['data']['service']=='value-ecommerce-api'
req('/api/v1/admin/users',401)
token=json.loads(req('/api/v1/auth/login',200,{'login':'admin','password':password,'portal':'admin'}))['data']['access_token']
req('/api/v1/admin/users',200,token=token)
req('/api/v1/auth/logout',200,{},token)
req('/api/v1/admin/users',401,token=token)
req('/api/v1/merchant/stores',404)
print('Actual admin login, authenticated user list, logout and unauthorized denial passed')
