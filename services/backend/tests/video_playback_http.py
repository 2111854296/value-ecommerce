import hashlib
import json
import os
import pathlib
import urllib.request
import urllib.error
base = 'http://127.0.0.1:18762/api/v1/'
path = 'admin/video-playback/content?video_id=997401'
fixture = pathlib.Path(os.environ['VALUE_CI_VIDEO_FIXTURE'])
original = fixture.read_bytes()
assert len(original) > 5 * 1024 * 1024, 'Media fixture must exceed 5 MiB'
count = 0
def check(condition, label):
    global count
    if not condition:
        raise AssertionError(label)
    count += 1
def request(route, expected, token=None, range_value=None, data=None):
    headers = {}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    if range_value is not None:
        headers['Range'] = range_value
    if data is not None:
        headers['Content-Type'] = 'application/json'
    req = urllib.request.Request(
        base + route,
        headers=headers,
        data=None if data is None else json.dumps(data).encode()
    )
    try:
        response = urllib.request.urlopen(req, timeout=30)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        check(response.status == expected,
              (route, response.status, expected))
        return response.headers, response.read()
def login(user, portal, merchant=None):
    data = {
        'login': user,
        'portal': portal,
        'password': os.environ['VALUE_CI_PASSWORD']
    }
    if merchant is not None:
        data['merchant'] = merchant
    _, body = request('auth/login', 200, data=data)
    return json.loads(body)['data']['access_token']
admin = login('admin', 'admin')
if os.environ.get('VIDEO_EXPECT_UNPUBLISHED') == '1':
    request(path, 404, token=admin)
    print('Video unpublished HTTP: passed')
    raise SystemExit(0)
if os.environ.get('VIDEO_EXPECT_RESTORED') == '1':
    _, body = request(path, 200, token=admin)
    check(body == original, 'Republished media bytes')
    print('Video republished HTTP: passed')
    raise SystemExit(0)
merchant = login('merchant-a', 'merchant', 'ci-shop-a')
request(path, 401)
request(path, 403, token=merchant)
headers, body = request(path, 200, token=admin)
check(body == original, 'Full media bytes')
check(headers.get('Content-Type') == 'video/mp4', 'Media MIME')
check(int(headers['Content-Length']) == len(original), 'Length')
check(headers.get('Accept-Ranges') == 'bytes', 'Range support')
check('no-store' in headers.get('Cache-Control', ''), 'Private cache')
check(headers.get('X-Content-Type-Options') == 'nosniff', 'No sniff')
check(hashlib.sha256(body).digest() ==
      hashlib.sha256(original).digest(), 'SHA256')
headers, body = request(
    path, 206, token=admin, range_value='bytes=0-1023'
)
check(body == original[:1024], 'Initial range bytes')
check(headers.get('Content-Range') ==
      f'bytes 0-1023/{len(original)}', 'Initial range header')
headers, body = request(
    path, 206, token=admin, range_value='bytes=-128'
)
check(body == original[-128:], 'Suffix range')
headers, body = request(
    path, 206, token=admin, range_value='bytes=1024-'
)
check(body == original[1024:], 'Open-ended range')
headers, body = request(
    path, 416, token=admin,
    range_value=f'bytes={len(original)}-'
)
check(body == b'', 'Empty 416 response')
check(headers.get('Content-Range') ==
      f'bytes */{len(original)}', 'Unsatisfied range header')
request(path, 416, token=admin, range_value='bytes=0-1,4-5')
request('admin/video-playback/content?video_id=999999',
        404, token=admin)
try:
    fixture.write_bytes(original + b'tampered')
    request(path, 503, token=admin)
finally:
    fixture.write_bytes(original)
_, body = request(path, 200, token=admin)
check(body == original, 'Restored media')
request('auth/logout', 200, token=admin, data={})
request(path, 401, token=admin)
print(f'Video playback real HTTP: {count} checks passed')
