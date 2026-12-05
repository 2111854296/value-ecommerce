"""Pinned, static-only test preview release; no credentials in artifacts or logs."""
import hashlib
import os
import pathlib
import stat
import subprocess
import sys
import tempfile
import urllib.error
import urllib.request

REVISION='8afae4d4edab49c370d0e764f5978c1fc670ca2b'
BASE_REVISION='2f8c532b2d8d82d502b2d9cb8e78329d250c81a8'
OLD_INDEX='f62b8f33986b2a2c8167995d1f4ca37db29cddbc8c87d3320e7f933c18099f5c'
FILES={
    'REVISION':'1e0ff5b0c72de930544b995364ccdf987363a868a95c9345df049ed57ad3bef3',
    'admin/assets/index-Ca0l1Cy6.js':'36a83ad8b8b6bd83bea26855f8339a6bd47899a06342ec527a1abb7a569ef3c9',
    'admin/assets/index-BM97k8Hw.css':'cf9c7381d843a520f3a48db0d0c94a53a14b46af17f9106d812bc939bcae4e76',
    'admin/assets/login-scene-Yfv8p5aB.svg':'f7adc74c1ae6a2c7c0db303755376a26001477292c45443a54dfab60cea6919c',
    'admin/index.html':'206bab2d25e8cb8063fc79f6f76df86e3109d585eff845afdbe86408f2b72193',
    'composer.lock':'204f6dfc285b01dd40b3c520bc3676621bc5e2081bb26d9053038615a68e21ad',
    'package-lock.json':'e6c690bb7b9f5dd5c7801638ca434941d9bf0b43126d196de4fd22c4f9c166c7',
}
INDEX='admin/index.html'
ASSETS=[p for p in FILES if p.startswith('admin/assets/')]
def digest(data):
    return hashlib.sha256(data).hexdigest()
def owned(p, directory=False):
    st=p.lstat()
    assert st.st_uid==os.getuid() and not st.st_mode&0o022
    assert (stat.S_ISDIR(st.st_mode) if directory else stat.S_ISREG(st.st_mode))
def verify(package):
    owned(package,True)
    files=set()
    for p in package.rglob('*'):
        assert not p.is_symlink()
        if p.is_dir():
            owned(p,True)
            continue
        owned(p)
        files.add(p.relative_to(package).as_posix())
    assert files==set(FILES)|{'SHA256SUMS'},'unexpected artifact files'
    for p,h in FILES.items():
        assert digest((package/p).read_bytes())==h,('artifact digest mismatch',p)
    manifest={}
    for line in (package/'SHA256SUMS').read_text().splitlines():
        h,p=line.split('  ./',1)
        assert p not in manifest
        manifest[p]=h
    assert manifest==FILES
    assert (package/'REVISION').read_text().strip()==REVISION
    print('Pinned tested artifact revision and all 7 file digests verified')
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):
        return None
opener=urllib.request.build_opener(NoRedirect())
def request(base,path,status=200):
    req=urllib.request.Request(base+path,headers={'Host':'b.aikissgo.com','Accept-Encoding':'identity','Cache-Control':'no-cache','User-Agent':'ValueEcommerce-Static-Check/1.0'})
    try:
        with opener.open(req,timeout=15) as response:
            code=response.status; body=response.read(2_000_001); mime=response.headers.get_content_type()
    except urllib.error.HTTPError as error:
        code=error.code; body=error.read(2_000_001); mime=error.headers.get_content_type()
    assert code==status,(path,code,status)
    assert len(body)<=2_000_000
    return body,mime
def assert_asset(base,p):
    body,mime=request(base,'/'+p)
    assert digest(body)==FILES[p],('asset digest mismatch',p)
    suffix=pathlib.Path(p).suffix
    assert mime in {'.js':{'application/javascript','text/javascript'},'.css':{'text/css'},'.svg':{'image/svg+xml'}}[suffix],('asset MIME mismatch',p,mime)
def atomic(dest, data, mode=0o644):
    fd,tmp=tempfile.mkstemp(prefix='.static-update-',dir=dest.parent)
    try:
        with os.fdopen(fd,'wb') as f:
            f.write(data); f.flush(); os.fsync(f.fileno())
        os.chmod(tmp,mode)
        os.replace(tmp,dest)
    finally:
        if os.path.exists(tmp): os.unlink(tmp)
def origin(package):
    assert os.environ.get('RUNNER_NAME')=='value-ecommerce-linux' and os.getuid()!=0
    base=pathlib.Path.home()/'.local/share/value-ecommerce-admin-preview'
    outer=pathlib.Path.home()/'.local/share/value-ecommerce-nginx'
    release=base/'release'; site=release/'site'; admin=site/'admin'
    for p in (base,release,site,admin,admin/'assets',base/'private',outer,outer/'conf',outer/'site'):
        owned(p,True)
    for p in (base/'.value-ecommerce-managed',outer/'.value-ecommerce-managed',release/'REVISION',outer/'conf/nginx.conf',outer/'site/index.html',admin/'index.html'):
        owned(p)
    assert (release/'REVISION').read_text().strip()==BASE_REVISION,'existing backend revision not expected; no write'
    old=(admin/'index.html').read_bytes()
    old_digest=digest(old)
    assert old_digest in (OLD_INDEX,FILES[INDEX]),'unknown active frontend; no write'
    original=outer/'conf/nginx.conf'
    home=(outer/'site/index.html').read_bytes(); config=original.read_bytes()
    endpoints=('http://127.0.0.1:18765','http://127.0.0.1:8080')
    def services():
        for service in ('value-ecommerce-nginx.service','value-ecommerce-admin-preview.service'):
            subprocess.run(['systemctl','--user','is-active','--quiet',service],check=True)
    def checks(expect):
        services()
        assert request(endpoints[1],'/')[0]==home
        assert original.read_bytes()==config and (outer/'site/index.html').read_bytes()==home
        for url in endpoints:
            assert digest(request(url,'/admin/')[0])==expect
            request(url,'/api/v1/health')
            request(url,'/api/v1/admin/users',401)
    checks(old_digest)
    backup=base/'private'/('admin-index-before-'+REVISION[:12]+'.html')
    if old_digest==OLD_INDEX:
        if os.path.lexists(backup):
            owned(backup)
            assert backup.read_bytes()==old
        else:
            atomic(backup,old,0o600)
    else:
        owned(backup)
        assert digest(backup.read_bytes())==OLD_INDEX
    for p in ASSETS:
        dest=site/p
        if os.path.lexists(dest):
            owned(dest)
            assert digest(dest.read_bytes())==FILES[p],('asset collision',p)
        else:
            atomic(dest,(package/p).read_bytes())
        for url in endpoints: assert_asset(url,p)
    try:
        if old_digest!=FILES[INDEX]:
            atomic(admin/'index.html',(package/INDEX).read_bytes())
        checks(FILES[INDEX])
        subprocess.run([sys.executable,str(release/'check.py'),endpoints[1],str(base/'private/admin-password')],check=True)
        checks(FILES[INDEX])
    except BaseException:
        atomic(admin/'index.html',backup.read_bytes())
        checks(OLD_INDEX)
        print('Restored previous frontend index; original homepage and services verified')
        raise
    print('New admin frontend verified on 18765 and 8080; old hashed assets retained; homepage and config unchanged')
def public():
    base='https://b.aikissgo.com'
    for p in ASSETS: assert_asset(base,p)
    print('New public JS, CSS, SVG match tested artifact and MIME')
    request(base,'/api/v1/admin/users',401)
    body,mime=request(base,'/admin/')
    assert mime=='text/html'
    assert all(('/'+p).encode() in body for p in ASSETS if not p.endswith('.svg')),'new entrypoint not served'
    print('Public new entrypoint references verified; anonymous API 401')
    assert digest(body)==FILES[INDEX],'Public HTML changed by intermediary; strict acceptance blocked; no credentials submitted'
    print('Public HTML byte-exact')
if __name__=='__main__':
    mode=sys.argv[1]
    if mode=='public': public()
    else:
        package=pathlib.Path(sys.argv[2])
        verify(package)
        if mode=='origin': origin(package)
        else: assert mode=='verify'
