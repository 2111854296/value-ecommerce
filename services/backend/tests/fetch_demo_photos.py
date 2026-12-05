"""Stage only local AI-generated JPEGs; no network access or external sources."""
import hashlib, json, pathlib, sys, os, shutil
assert os.environ.get('RUNNER_ENVIRONMENT') == 'github-hosted'
source = pathlib.Path(__file__).parent / 'fixtures/ai-demo-products'
manifest = json.loads((pathlib.Path(__file__).parent / 'fixtures/demo_catalog_v2.json').read_text())['photos']
assert len(manifest) == 10
assert len({a['file'] for a in manifest}) == 10
assert len({a['product_id'] for a in manifest}) == 10
assert json.loads((source/'SOURCES.json').read_text()) == manifest
out = pathlib.Path(sys.argv[1])
out.mkdir(parents=True, exist_ok=False)
for item in manifest:
    name = item['file']
    assert name in ["apple.jpg","orange.jpg","banana.jpg","phone-case.jpg","mouse.jpg","rice-cooker.jpg","shirt.jpg","backpack.jpg","pillow.jpg","yoga-mat.jpg"]
    assert item['source'] == 'AI-generated' and item['object_key'] == 'demo-products/'+name
    file = source/name
    assert file.is_file() and not file.is_symlink()
    raw = file.read_bytes()
    assert raw[:2] == bytes([255,216]) and raw[-2:] == bytes([255,217])
    assert len(raw) == item['bytes'] and hashlib.sha256(raw).hexdigest() == item['sha256']
    assert hashlib.sha1(b'blob '+str(len(raw)).encode()+b'\0'+raw).hexdigest() == item['git_blob_sha']
    shutil.copyfile(file,out/name)
    print('Verified local AI photo:',name,len(raw),item['sha256'])
(out/'SOURCES.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n')
(out/'REVISION').write_text(os.environ['GITHUB_SHA']+'\n')
print('Ten generated photos verified from repository; no external download')
