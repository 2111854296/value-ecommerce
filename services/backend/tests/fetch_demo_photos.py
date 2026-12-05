"""Fetch three reviewed, checksum-pinned product photos; never hotlink at runtime."""
import hashlib, json, pathlib, sys, urllib.request, os, time
assert os.environ.get('RUNNER_ENVIRONMENT') == 'github-hosted'
manifest = json.loads((pathlib.Path(__file__).parent / 'fixtures/demo_catalog_v2.json').read_text())['photos']
out = pathlib.Path(sys.argv[1])
out.mkdir(parents=True, exist_ok=False)
for item in manifest:
    assert item['file'] in ('apple.jpg','orange.jpg','banana.jpg')
    assert item['source'].startswith('https://upload.wikimedia.org/wikipedia/commons/')
    for attempt in range(3):
        try:
            req = urllib.request.Request(item['source'], headers={'User-Agent':'ValueEcommerceDemo/1.0 (https://github.com/2111854296/value-ecommerce; synthetic fixture)'})
            with urllib.request.urlopen(req, timeout=30) as res:
                assert res.geturl().startswith('https://upload.wikimedia.org/')
                assert res.headers.get_content_type() == 'image/jpeg'
                raw = res.read(8*1024*1024+1)
            assert 1000 < len(raw) <= 8*1024*1024
            assert raw[:2] == bytes([255,216])
            assert hashlib.sha1(raw).hexdigest() == item['sha1'], 'Reviewed source checksum mismatch'
            break
        except Exception:
            if attempt == 2: raise
            time.sleep(2**attempt)
    (out/item['file']).write_bytes(raw)
    item['sha256']=hashlib.sha256(raw).hexdigest()
    item['bytes']=len(raw)
    print('Verified photo:',item['file'],item['bytes'],item['sha256'])
(out/'SOURCES.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
