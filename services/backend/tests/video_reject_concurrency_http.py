import hashlib
import json
import os
import pathlib
import threading
import urllib.error
import urllib.request
import uuid

base = 'http://127.0.0.1:18763/api/v1/'
fixture = pathlib.Path(os.environ['VALUE_CI_VIDEO_FIXTURE'])
video = fixture.read_bytes()
sha = hashlib.sha256(video).hexdigest()
reject_version = os.environ['VALUE_CI_VIDEO_REJECT_VERSION']
resubmit_version = os.environ['VALUE_CI_VIDEO_RESUBMIT_VERSION']
lifecycle_review = os.environ['VALUE_CI_VIDEO_LIFECYCLE_REVIEW']
count = 0
lock = threading.Lock()


def check(condition, label):
    global count
    if not condition:
        raise AssertionError(label)
    with lock:
        count += 1


def request(path, expected, token=None, fields=None, body=None, headers=None):
    hdrs = dict(headers or {})
    if token:
        hdrs['Authorization'] = 'Bearer ' + token
    payload = body
    if fields is not None:
        payload = json.dumps(fields).encode()
        hdrs['Content-Type'] = 'application/json'
    req = urllib.request.Request(base + path, data=payload, headers=hdrs)
    try:
        response = urllib.request.urlopen(req, timeout=90)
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
    return request('auth/login', 200, fields=fields)['access_token']


def upload(expected, token, version_id):
    boundary = 'value-ci-' + uuid.uuid4().hex
    parts = []
    for name, value in {
        'version_id': version_id,
        'content_sha256': sha
    }.items():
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
    parts.append(video)
    parts.append(f'\r\n--{boundary}--\r\n'.encode())
    return request(
        'merchant/video-assets/upload',
        expected,
        token,
        body=b''.join(parts),
        headers={'Content-Type': f'multipart/form-data; boundary={boundary}'}
    )


def playback(video_id, token, expected):
    req = urllib.request.Request(
        base + 'admin/video-playback/content?video_id=' + video_id,
        headers={'Authorization': 'Bearer ' + token}
    )
    try:
        response = urllib.request.urlopen(req, timeout=90)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        check(
            response.status == expected,
            ('Playback', response.status, expected)
        )


merchant = login('merchant-b', 'merchant', 'ci-shop-b')
admin = login('admin', 'admin')
staff = login('staff', 'merchant', 'ci-shop-a')

upload(200, merchant, reject_version)
rejected_submit = request(
    'merchant/video-reviews/submit',
    200,
    merchant,
    {
        'version_id': reject_version,
        'request_key': 'ci-reject-http-review'
    }
)
check(rejected_submit['state'] == 'pending_review', 'Reject candidate pending')
reject_review_id = rejected_submit['review_id']
reject_video_id = rejected_submit['video_id']
request(
    'admin/video-reviews/decide',
    403,
    merchant,
    {
        'review_id': reject_review_id,
        'decision': 'rejected',
        'reason': 'CI merchant cannot decide'
    }
)
rejected = request(
    'admin/video-reviews/decide',
    200,
    admin,
    {
        'review_id': reject_review_id,
        'decision': 'rejected',
        'reason': 'CI lifecycle rejection'
    }
)
check(rejected['state'] == 'rejected', 'Rejected')
check(rejected['publication_executed'] is False, 'Reject does not publish')
check(rejected['reward_executed'] is False, 'Reject no reward')
check(
    request(
        'admin/video-reviews/decide',
        200,
        admin,
        {
            'review_id': reject_review_id,
            'decision': 'rejected',
            'reason': 'CI lifecycle rejection'
        }
    ) == rejected,
    'Rejection replay'
)
request(
    'admin/video-reviews/decide',
    409,
    admin,
    {
        'review_id': reject_review_id,
        'decision': 'approved',
        'reason': 'CI cannot flip rejection'
    }
)
request(
    'admin/video-publication/publish',
    409,
    admin,
    {'review_id': reject_review_id}
)
playback(reject_video_id, admin, 404)
request(
    'merchant/video-reviews/submit',
    409,
    merchant,
    {
        'version_id': reject_version,
        'request_key': 'ci-reject-http-resubmit-same'
    }
)
request(
    'merchant/video-reviews/submit',
    409,
    merchant,
    {
        'version_id': reject_version,
        'request_key': 'ci-reject-http-review'
    }
)

upload(200, merchant, resubmit_version)
resubmit = request(
    'merchant/video-reviews/submit',
    200,
    merchant,
    {
        'version_id': resubmit_version,
        'request_key': 'ci-reject-http-resubmit-v2'
    }
)
check(resubmit['state'] == 'pending_review', 'New version resubmitted')
check(resubmit['published'] is False, 'Resubmit unpublished')
check(resubmit['video_id'] == reject_video_id, 'Same content new version')
request(
    'admin/video-publication/publish',
    409,
    admin,
    {'review_id': resubmit['review_id']}
)
playback(reject_video_id, admin, 404)
request('merchant/video-reviews/submit', 403, staff, {
    'version_id': resubmit_version,
    'request_key': 'ci-staff-cannot-submit'
})

# Concurrent emergency withdrawal of the previously published lifecycle video.
published = request(
    'admin/video-publication/publish',
    200,
    admin,
    {'review_id': lifecycle_review}
)
check(published['state'] == 'published', 'Lifecycle republished')
lifecycle_video_id = published['video_id']
playback(lifecycle_video_id, admin, 200)

results = [None, None]
errors = [None, None]


def withdraw(index):
    try:
        results[index] = request(
            'admin/video-publication/unpublish',
            200,
            admin,
            {'review_id': lifecycle_review}
        )
    except Exception as exc:
        errors[index] = exc


workers = [
    threading.Thread(target=withdraw, args=(0,)),
    threading.Thread(target=withdraw, args=(1,)),
]
for worker in workers:
    worker.start()
for worker in workers:
    worker.join()
check(errors == [None, None], ('Concurrent unpublish errors', errors))
check(
    all(item and item['state'] == 'unpublished' for item in results),
    'Concurrent unpublish both unpublished'
)
check(
    results[0]['review_id'] == results[1]['review_id'] == lifecycle_review,
    'Concurrent unpublish same review'
)
playback(lifecycle_video_id, admin, 404)
replay = request(
    'admin/video-publication/unpublish',
    200,
    admin,
    {'review_id': lifecycle_review}
)
check(replay['state'] == 'unpublished', 'Unpublish remains idempotent')

print(f'Video reject/concurrency real HTTP: {count} checks passed')
