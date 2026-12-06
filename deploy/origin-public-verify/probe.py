#!/usr/bin/env python3
"""Read-only diagnostics; no credential, cookie, body or challenge token output."""
import sys,json,pathlib,urllib.request,urllib.error,urllib.parse,hashlib
from fidelity import fidelity, indicators
mode=sys.argv[1]
expected=json.loads(pathlib.Path(sys.argv[2]).read_text())
domain='b.aikissgo.com'
public='https://'+domain
routes={'/':200,**{p:200 for p in expected},'/api/v1/health':200,
        '/api/v1/admin/products/v2/expanded':401,
        '/api/v1/admin/products/v2/expanded/image?record_id=1&kind=cover':401}
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
opener=urllib.request.build_opener(NoRedirect)
def probe(base,paths):
    failures=[]
    for path,want in paths.items():
        req=urllib.request.Request(base+path,headers={'Host':domain,'User-Agent':'ValueEcommerce-Public-Verification/1.0','Accept-Encoding':'identity','Cache-Control':'no-cache'})
        try:
            try: r=opener.open(req,timeout=15)
            except urllib.error.HTTPError as e: r=e
            with r:
                code=r.status
                headers=r.headers
                body=r.read(8_000_001)
            server=headers.get('Server','').lower()
            family='cloudflare' if 'cloudflare' in server else 'nginx' if 'nginx' in server else 'other'
            marker=indicators(body)
            challenged=headers.get('cf-mitigated','').lower()=='challenge' or marker['challenge_marker']
            result='not-applicable'
            if path in expected and code==200:
                result=fidelity(path,body,expected[path])
            ok=code==want and len(body)<=8_000_000
            # Strict acceptance of admin HTML/asset bytes; recognized analytics is evidence, not a pass.
            if path in expected: ok=ok and result=='exact'
            if path=='/api/v1/health' and code==200:
                try: ok=ok and json.loads(body)['data']['service']=='value-ecommerce-api'
                except (ValueError,KeyError,TypeError): ok=False
            if want==401 and code==401:
                try: ok=ok and json.loads(body)['code']=='UNAUTHENTICATED'
                except (ValueError,KeyError,TypeError): ok=False
            print(f'{base} {path.split("?")[0]} HTTP={code} expected={want} server={family} cf_ray={bool(headers.get("CF-Ray"))} challenge={challenged} fidelity={result} pass={ok}',flush=True)
            if not ok: failures.append(path)
        except (OSError,ValueError) as e:
            print(f'{base} {path.split("?")[0]} transport={type(e).__name__}',flush=True)
            failures.append(path)
    return failures
assert mode in ('origin','public')
if mode=='origin':
    local=probe('http://127.0.0.1:18765', {p:v for p,v in routes.items() if p!='/'})
    outer=probe('http://127.0.0.1:8080',routes)
    outside=probe(public,routes)
    print(f'Origin inner failures={len(local)}, outer failures={len(outer)}, origin-to-public failures={len(outside)}')
    assert not local and not outer and not outside,'Route verification incomplete; preserve deployed database and release'
else:
    failures=probe(public,routes)
    print(f'External failed routes={len(failures)}')
    assert not failures,'External access incomplete; review network/CDN policy, no database change'
