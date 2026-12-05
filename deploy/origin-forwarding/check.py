import hashlib
import json
import pathlib
import re
import sys
import urllib.request
import urllib.error
import urllib.parse

domain = 'b.aikissgo.com'
origin = 'http://127.0.0.1:8080'
inner = 'http://127.0.0.1:18765'
public = 'https://'+domain
mode = sys.argv[1]
paths = ['/', '/admin/', '/api/v1/health']
def request(base, path):
    request = urllib.request.Request(base+path, headers={'Host':domain, 'User-Agent':'ValueEcommerce-Forwarding-Check/1.0', 'Cache-Control':'no-cache', 'Accept-Encoding':'identity'})
    try:
        with urllib.request.urlopen(request,timeout=12) as r:
            status, headers, body = r.status,r.headers,r.read(2_000_000)
    except urllib.error.HTTPError as e:
        status,headers,body=e.code,e.headers,e.read(2_000_000)
    except (OSError,urllib.error.URLError) as e:
        print(f'{base} {path}: connection failed ({type(e).__name__})')
        return 0,b'',None
    server=headers.get('Server','').lower()
    family='cloudflare' if 'cloudflare' in server else 'nginx' if 'nginx' in server else 'other'
    digest=hashlib.sha256(body).hexdigest()
    print(f'{base} {path}: HTTP {status}; server={family}; cf_ray={bool(headers.get("CF-Ray"))}; sha256={digest}')
    return status,body,digest

def inspect_tunnel():
    home=pathlib.Path.home()
    # Only known configuration paths; do not read credential JSON, process tokens, or other domains' values.
    files=[home/'.cloudflared/config.yml',home/'.cloudflared/config.yaml',pathlib.Path('/etc/cloudflared/config.yml'),pathlib.Path('/etc/cloudflared/config.yaml'),pathlib.Path('/usr/local/etc/cloudflared/config.yml'),pathlib.Path('/usr/local/etc/cloudflared/config.yaml')]
    readable=0
    matching=[]
    for p in files:
        try: raw=p.read_text()
        except (OSError,UnicodeError): continue
        readable+=1
        # Recognize simple conventional ingress entries; do not infer effective remote-managed rules.
        active=False
        for line in raw.splitlines():
            match=re.match(r'^\s*-\s*hostname:\s*["\']?([^"\'\s#]+)',line)
            if match: active=match.group(1).lower()==domain;continue
            if re.match(r'^\s*-\s',line): active=False
            if not active: continue
            svc=re.match(r'^\s*service:\s*["\']?([^"\'\s#]+)',line)
            if svc:
                url=urllib.parse.urlsplit(svc.group(1))
                try: port=url.port
                except ValueError: port=None
                local=url.hostname in ('localhost','127.0.0.1','::1')
                matching.append((url.scheme in ('http','https'),local,port))
                active=False
    if not matching:
        print(f'Tunnel mapping for {domain}: NOT CONFIRMED (readable conventional configs={readable}; remote-managed, custom path, or unreadable configuration possible)')
        return
    for http,local,port in matching:
        print(f'Readable domain ingress candidate: http_transport={http}, loopback_target={local}, explicit_port={port if port is not None else "unspecified"}')
    print('Local ingress candidate matches 8080: '+str(any(h and l and p==8080 for h,l,p in matching))+'; effective active route not inferred from file alone')

if mode=='origin':
    base=pathlib.Path.home()/'.local/share/value-ecommerce-nginx'
    conf=(base/'conf/nginx.conf').read_text()
    assert re.search(r'\blisten\s+8080\s*;',conf)
    assert 'server_name b.aikissgo.com;' in conf
    assert 'location = /admin/ { proxy_pass http://127.0.0.1:18765; }' in conf
    assert 'location ^~ /api/v1/ { proxy_pass http://127.0.0.1:18765; }' in conf
    print('Managed origin config: b.aikissgo.com listens on 8080, proxies admin/API to 127.0.0.1:18765')
    expected={}
    for path in paths:
        a=request(origin,path)
        assert a[0]==200,(path,a[0])
        expected[path]=a[2]
        if path!='/':
            b=request(inner,path)
            assert b[0]==200 and a[2]==b[2],('origin proxy mismatch',path)
        else: assert a[1]==(base/'site/index.html').read_bytes()
        if path=='/admin/':
            assets=re.findall(rb'(?:src|href)="(/admin/assets/[^"]+)"',a[1])
            assert assets
    for path in [x.decode() for x in assets]:
        a=request(origin,path);b=request(inner,path)
        assert a[0]==200 and b[0]==200 and a[2]==b[2],path
        expected[path]=a[2]
    assert request(origin,'/api/v1/admin/users')[0]==401
    print('8080 Host-specific HTTP and inner 18765 content match, anonymous API correctly returns 401')
    inspect_tunnel()
    pathlib.Path(sys.argv[2]).write_text(json.dumps(expected))
elif mode=='public':
    from fidelity import fidelity, indicators
    expected=json.loads(pathlib.Path(sys.argv[2]).read_text())
    matches=[]
    for path,digest in expected.items():
        status,body,actual=request(public,path)
        comparison = fidelity(path, body, digest) if status == 200 else 'http-failure'
        print(f'{path}: fidelity={comparison}')
        if comparison != 'exact' and path in ('/', '/admin/'):
            print(f'{path}: HTML transformation indicators={json.dumps(indicators(body), sort_keys=True)}')
        if path == '/admin/' and comparison == 'recognized-beacon-only':
            print('Admin third-party analytics script observed; requires separate security review or disablement before full acceptance')
        matches.append(status == 200 and comparison in ('exact', 'recognized-beacon-only'))
    anon=request(public,'/api/v1/admin/users')[0]
    assert all(matches) and anon==401,'Public forwarding not verified; preserve running origin'
    print('Public HTTPS content fidelity and anonymous API access rules passed; exact versus recognized beacon-only results reported separately; public authenticated login not tested here')
else:
    raise SystemExit('unexpected mode')
