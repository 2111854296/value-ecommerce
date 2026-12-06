#!/usr/bin/env bash
set -euo pipefail
test "${RUNNER_ENVIRONMENT:-}" = github-hosted
test "$(id -u)" != 0
umask 077
work="${1:?}"
test -d "$work/site/admin"
authpid=
gatepid=
cleanup(){
 for p in "$gatepid" "$authpid"; do
  if test -n "$p"; then kill "$p" 2>/dev/null || true; wait "$p" 2>/dev/null || true; fi
 done
}
trap cleanup EXIT
mkdir -p "$work"/gate-{client,proxy,fastcgi,uwsgi,scgi}
sed "s|@WORK@|$work|g" deploy/admin-preview/nginx.gate.ci.conf.in > "$work/gate-nginx.conf"
export VALUE_PREVIEW_GATE_COOKIE="$(openssl rand -hex 32)"
# Synthetic identity verifier ONLY. No public login, token issuance or real user data.
python3 - <<'PY' &
import hmac, os
from http.server import HTTPServer, BaseHTTPRequestHandler
from http.cookies import SimpleCookie, CookieError
secret = os.environ['VALUE_PREVIEW_GATE_COOKIE']
class Auth(BaseHTTPRequestHandler):
    def log_message(self, *args): pass
    def do_GET(self):
        cookie = SimpleCookie()
        try:
            cookie.load(self.headers.get('Cookie', ''))
            value = cookie['ve_preview'].value if 've_preview' in cookie else ''
        except CookieError:
            value = ''
        allowed = self.path == '/check' and hmac.compare_digest(value.encode(), secret.encode())
        self.send_response(204 if allowed else 403)
        self.end_headers()
HTTPServer(('127.0.0.1', 18768), Auth).serve_forever()
PY
authpid=$!
/usr/sbin/nginx -p "$work/" -c "$work/gate-nginx.conf" -t
/usr/sbin/nginx -p "$work/" -c "$work/gate-nginx.conf" -g 'daemon off;' >"$work/gate-start.log" 2>&1 &
gatepid=$!
for i in $(seq 1 20); do
 if test "$(curl -s --max-time 2 -o /dev/null -w '%{http_code}' http://127.0.0.1:18767/admin/ || true)" = 403; then break; fi
 sleep 1
done
python3 - <<'PY'
import urllib.request, urllib.error, pathlib, os
base='http://127.0.0.1:18767'
checks=0
def req(path, expected, headers=None, data=None):
    global checks
    try:
        with urllib.request.urlopen(urllib.request.Request(base+path, headers=headers or {}, data=data), timeout=5) as r:
            status,body=r.status,r.read()
    except urllib.error.HTTPError as e:
        status,body=e.code,e.read()
    assert status==expected, (path,status,expected)
    checks+=1
    return body
assert req('/',200)==pathlib.Path('site/index.html').read_bytes()
for path in ['/admin/','/admin/assets/unknown.js','/api/v1/health','/api/v1/admin/users','/api/v1/admin/users/v2','/api/v1/admin/users/v2/profile?public_id=ci-admin','/api/v1/admin/users/v2/business?public_id=ci-admin','/api/v1/admin/products/v2/expanded','/api/v1/admin/products/v2/expanded/detail?record_id=101','/api/v1/admin/products/v2/expanded/image?record_id=101&kind=cover']:
    req(path,403)
req('/api/v1/auth/login',403,{'Content-Type':'application/json'},b'{}')
req('/admin/',403,{'X-Forwarded-User':'admin','X-Preview-Identity':'admin','Authorization':'Bearer forged'})
req('/admin/',403,{'Cookie':'ve_preview=invalid'})
req('/_preview_auth',404)
req('/admin',404)
req('/.env',404)
cookie={'Cookie':'ve_preview='+os.environ['VALUE_PREVIEW_GATE_COOKIE']}
req('/admin/',200,cookie)
req('/api/v1/admin/users',401,cookie)
req('/api/v1/admin/users/v2',401,cookie)
req('/api/v1/admin/users/v2/profile?public_id=ci-admin',401,cookie)
req('/api/v1/admin/users/v2/business?public_id=ci-admin',401,cookie)
req('/api/v1/admin/users/v2/unknown',404,cookie)
req('/api/v1/admin/products/v2/expanded',401,cookie)
req('/api/v1/admin/products/v2/expanded/detail?record_id=101',401,cookie)
req('/api/v1/admin/products/v2/expanded/image?record_id=101&kind=cover',401,cookie)
req('/api/v1/admin/products/v2/expanded/image/extra',404,cookie)
req('/api/v1/admin/products/v2/expanded/detail/extra',404,cookie)
req('/api/v1/admin/products/v2/expanded/extra',404,cookie)
req('/api/v1/merchant/stores',404,cookie)
req('/api/v1/provider/teams',404,cookie)
print(f'Outer preview gate negative and independent app auth checks passed: {checks}')
PY
# Reuse existing 17 real browser and HTTP assertions, through the outer gate.
node deploy/admin-preview/browser.mjs
kill "$authpid"; wait "$authpid" || true; authpid=
python3 - <<'PY'
import urllib.request, urllib.error, pathlib, os
base='http://127.0.0.1:18767'
for path in ['/admin/','/api/v1/health','/api/v1/admin/users','/api/v1/admin/users/v2','/api/v1/admin/users/v2/profile?public_id=ci-admin','/api/v1/admin/users/v2/business?public_id=ci-admin','/api/v1/admin/products/v2/expanded','/api/v1/admin/products/v2/expanded/detail?record_id=101','/api/v1/admin/products/v2/expanded/image?record_id=101&kind=cover']:
    try:
        with urllib.request.urlopen(urllib.request.Request(base+path,headers={'Cookie':'ve_preview='+os.environ['VALUE_PREVIEW_GATE_COOKIE']}),timeout=5) as r:
            raise AssertionError((path,r.status))
    except urllib.error.HTTPError as e:
        assert e.code==500,(path,e.code)
with urllib.request.urlopen(base+'/',timeout=5) as r:
    assert r.read()==pathlib.Path('site/index.html').read_bytes()
print('Outer gate fail-closed after verifier stop: 9 protected requests blocked; homepage unchanged')
PY
# Simulate rollback by closing only the preview route at the outer gateway.
# Existing homepage and inner service remain running. No origin configuration involved.
python3 - "$work" <<'PY'
import pathlib,sys,os
work=pathlib.Path(sys.argv[1])
config=work/'gate-nginx.conf'
old=config.read_text()
start=old.index('        location = /_preview_auth')
end=old.index('        location / { return 404; }')
closed=old[:start]+old[end:]
temp=work/'gate-nginx.closed'
temp.write_text(closed)
os.replace(temp,config)
PY
/usr/sbin/nginx -p "$work/" -c "$work/gate-nginx.conf" -t
kill -HUP "$gatepid"
python3 - <<'PY'
import urllib.request,urllib.error,pathlib,time,os
base='http://127.0.0.1:18767'
cookie={'Cookie':'ve_preview='+os.environ['VALUE_PREVIEW_GATE_COOKIE']}
def status(path):
    try:
        with urllib.request.urlopen(urllib.request.Request(base+path,headers=cookie),timeout=5) as r:
            return r.status
    except urllib.error.HTTPError as e:
        return e.code
paths=['/admin/','/admin/assets/unknown.js','/api/v1/health','/api/v1/auth/login','/api/v1/admin/users','/api/v1/admin/users/v2','/api/v1/admin/users/v2/profile?public_id=ci-admin','/api/v1/admin/users/v2/business?public_id=ci-admin','/api/v1/admin/products/v2/expanded','/api/v1/admin/products/v2/expanded/detail?record_id=101','/api/v1/admin/products/v2/expanded/image?record_id=101&kind=cover']
# Nginx HUP replaces workers asynchronously. A single 404 is not evidence
# that every worker has adopted the closed configuration. During transition
# only denied responses are allowed (the stopped verifier returns 500).
deadline=time.monotonic()+15
stable=0
while time.monotonic()<deadline:
    observed={path:status(path) for path in paths}
    assert all(code in (403,404,500) for code in observed.values()), ('rollback exposed protected route',observed)
    stable=stable+1 if all(code==404 for code in observed.values()) else 0
    if stable>=4:
        break
    time.sleep(.25)
assert stable>=4, ('rollback did not converge to closed routes',observed)
for path in paths:
    code=status(path)
    assert code==404,(path,code,404)
with urllib.request.urlopen(base+'/',timeout=5) as r:
    assert r.read()==pathlib.Path('site/index.html').read_bytes()
with urllib.request.urlopen('http://127.0.0.1:18765/api/v1/health',timeout=5) as r:
    assert r.status==200
print('Hosted route rollback proof: 11 routes closed; homepage bytes unchanged; inner service still healthy')
PY
echo 'Hosted gate proof finished; no public identity service or origin deployment'
