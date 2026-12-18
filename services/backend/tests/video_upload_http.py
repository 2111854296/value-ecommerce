import hashlib
import json
import os
import pathlib
import urllib.request
import urllib.error
import uuid
base = 'http://127.0.0.1:18763/api/v1/'
fixture = pathlib.Path(os.environ['VALUE_CI_VIDEO_FIXTURE'])
version = os.environ['VALUE_CI_VIDEO_UPLOAD_VERSION']
video = fixture.read_bytes()
sha = hashlib.sha256(video).hexdigest()
count = 0
def check(condition, label):
    global count
    if not condition:
        raise AssertionError(label)
    count += 1
def request(path, expected, body=None, headers=None):
    req = urllib.request.Request(
        base + path, data=body, headers=headers or {}
    )
    try:
        response = urllib.request.urlopen(req, timeout=60)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        result = json.load(response)
        check(
            response.status == expected,
            (path, response.status, expected, result.get('code'))
        )
        check(
            response.headers.get('Cache-Control') == 'no-store',
            'Private API cache'
        )
        return result.get('data', result)
def login(user, portal, merchant=None):
    fields = {
        'login': user,
        'portal': portal,
        'password': os.environ['VALUE_CI_PASSWORD']
    }
    if merchant:
        fields['merchant'] = merchant
    result = request(
        'auth/login', 200,
        json.dumps(fields).encode(),
        {'Content-Type': 'application/json'}
    )
    return result['access_token']
def upload(expected, token=None, vid=version,
           digest=sha, content=video, extra=None):
    boundary = 'value-ci-' + uuid.uuid4().hex
    fields = {
        'version_id': vid,
        'content_sha256': digest
    }
    if extra:
        fields.update(extra)
    parts = []
    for name, value in fields.items():
        parts.append(
            f'--{boundary}\r\n'
            f'Content-Disposition: form-data; name="{name}"\r\n'
            f'\r\n{value}\r\n'.encode()
        )
    parts.append(
        f'--{boundary}\r\n'
        'Content-Disposition: form-data; name="video"; '
        'filename="fixture.mp4"\r\n'
        'Content-Type: video/mp4\r\n\r\n'.encode()
    )
    parts.append(content)
    parts.append(f'\r\n--{boundary}--\r\n'.encode())
    headers = {
        'Content-Type': f'multipart/form-data; boundary={boundary}'
    }
    if token:
        headers['Authorization'] = 'Bearer ' + token
    return request(
        'merchant/video-assets/upload',
        expected, b''.join(parts), headers
    )
merchant = login('merchant-b', 'merchant', 'ci-shop-b')
if os.environ.get('VIDEO_UPLOAD_TEST_DISABLED') == '1':
    upload(503, merchant)
    print(f'Video upload disabled HTTP: {count} checks passed')
    raise SystemExit(0)
admin = login('admin', 'admin')
staff = login('staff', 'merchant', 'ci-shop-a')
upload(401)
upload(403, admin)
upload(403, staff)
upload(422, merchant, extra={'merchant_id': '997401'})
upload(422, merchant, extra={'actor_user_id': '997402'})
upload(404, merchant, vid='999999')
upload(404, merchant, vid=os.environ['VALUE_CI_OTHER_VIDEO_VERSION'])
upload(409, merchant, digest='0' * 64)
upload(409, merchant, content=video + b'tampered')
result = upload(200, merchant)
check(result['version_id'] == version, 'Version binding')
check(result['content_sha256'] == sha, 'SHA binding')
check(result['size_bytes'] == len(video), 'File size')
check(result['published'] is False, 'Not published')
check(result['playback_available'] is False, 'No playback')
check(result['reward_eligible'] is False, 'No reward')
check('object_key' not in result, 'Private object hidden')
replay = upload(200, merchant)
check(replay == result, 'Idempotent HTTP upload')
request(
    'auth/logout', 200, b'{}',
    {
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ' + merchant
    }
)
upload(401, merchant)
print(f'Video upload real HTTP: {count} checks passed')
