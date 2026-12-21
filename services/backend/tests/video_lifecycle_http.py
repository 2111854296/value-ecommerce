import hashlib
import json
import os
import pathlib
import urllib.request
import urllib.error
base = 'http://127.0.0.1:18763/api/v1/'
version = os.environ['VALUE_CI_VIDEO_UPLOAD_VERSION']
fixture = pathlib.Path(os.environ['VALUE_CI_VIDEO_FIXTURE'])
sha = hashlib.sha256(fixture.read_bytes()).hexdigest()
count = 0
def check(condition, label):
    global count
    if not condition:
        raise AssertionError(label)
    count += 1
def request(path, expected, token=None, fields=None):
    headers = {}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    body = None
    if fields is not None:
        body = json.dumps(fields).encode()
        headers['Content-Type'] = 'application/json'
    req = urllib.request.Request(
        base + path, data=body, headers=headers
    )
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
    return request(
        'auth/login', 200, fields=fields
    )['access_token']
def playback(video_id, token, expected, partial=False):
    headers = {'Authorization': 'Bearer ' + token}
    if partial:
        headers['Range'] = 'bytes=0-1023'
    req = urllib.request.Request(
        base + 'admin/video-playback/content?video_id=' + video_id,
        headers=headers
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
        data = response.read()
        if expected == 200:
            check(
                hashlib.sha256(data).hexdigest() == sha,
                'Published video SHA'
            )
        if expected == 206:
            check(len(data) == 1024, 'Partial video length')
            check(
                data == fixture.read_bytes()[:1024],
                'Partial video bytes'
            )
merchant = login('merchant-b', 'merchant', 'ci-shop-b')
admin = login('admin', 'admin')
staff = login('staff', 'merchant', 'ci-shop-a')
submit_path = 'merchant/video-reviews/submit'
decide_path = 'admin/video-reviews/decide'
publish_path = 'admin/video-publication/publish'
unpublish_path = 'admin/video-publication/unpublish'
submission = {
    'version_id': version,
    'request_key': 'ci-lifecycle-http-review'
}
request(submit_path, 401, fields=submission)
request(submit_path, 403, admin, submission)
request(submit_path, 403, staff, submission)
request(
    submit_path, 422, merchant,
    dict(submission, merchant_id='997401')
)
request(
    submit_path, 404, merchant,
    {
        'version_id': '999999',
        'request_key': 'ci-missing-version'
    }
)
review = request(submit_path, 200, merchant, submission)
check(review['state'] == 'pending_review', 'Pending review')
check(review['published'] is False, 'Not published')
check(review['reward_eligible'] is False, 'No reward')
check(
    request(submit_path, 200, merchant, submission) == review,
    'Submission replay'
)
review_id = review['review_id']
video_id = review['video_id']
playback(video_id, admin, 404)
decision = {
    'review_id': review_id,
    'decision': 'approved',
    'reason': 'CI lifecycle approval'
}
request(decide_path, 403, merchant, decision)
request(
    decide_path, 422, admin,
    dict(decision, reviewer_user_id='997402')
)
request(
    publish_path, 409, admin,
    {'review_id': review_id}
)
approved = request(decide_path, 200, admin, decision)
check(approved['state'] == 'approved', 'Approved')
check(
    approved['publication_executed'] is False,
    'Approval does not publish'
)
check(
    request(decide_path, 200, admin, decision) == approved,
    'Decision replay'
)
request(
    decide_path, 409, admin,
    dict(decision, decision='rejected')
)
playback(video_id, admin, 404)
publication = {'review_id': review_id}
request(publish_path, 403, merchant, publication)
request(
    publish_path, 422, admin,
    dict(publication, duration_ms='1000')
)
published = request(
    publish_path, 200, admin, publication
)
check(published['state'] == 'published', 'Published')
check(published['published'] is True, 'Published flag')
check(published['reward_executed'] is False, 'No reward')
playback(video_id, admin, 200)
playback(video_id, admin, 206, partial=True)
playback(video_id, merchant, 403)
check(
    request(publish_path, 200, admin, publication) == published,
    'Publication replay'
)
request(unpublish_path, 403, merchant, publication)
hidden = request(
    unpublish_path, 200, admin, publication
)
check(hidden['state'] == 'unpublished', 'Unpublished')
check(hidden['published'] is False, 'Hidden flag')
playback(video_id, admin, 404)
check(
    request(unpublish_path, 200, admin, publication) == hidden,
    'Unpublication replay'
)
check(
    request(publish_path, 200, admin, publication) == published,
    'Republication'
)
playback(video_id, admin, 200)
# Emergency withdrawal while the private object is unavailable.
private_object = (
    pathlib.Path(os.environ['VALUE_VIDEO_STORAGE_ROOT'])
    / 'uploads'
    / (sha + '.mp4')
)
temporary_object = private_object.with_suffix('.ci-hidden')
check(private_object.is_file(), 'Private video exists')
check(not temporary_object.exists(), 'Temporary path unused')
private_object.rename(temporary_object)
try:
    playback(video_id, admin, 503)
    emergency = request(
        unpublish_path, 200, admin, publication
    )
    check(
        emergency['state'] == 'unpublished',
        'Emergency unpublish'
    )
    playback(video_id, admin, 404)
    request(
        publish_path, 503, admin, publication
    )
finally:
    temporary_object.rename(private_object)
check(
    request(publish_path, 200, admin, publication) == published,
    'Republish after media recovery'
)
playback(video_id, admin, 200)
# Reject client-supplied identity and duration.
request(
    unpublish_path, 422, admin,
    dict(publication, actor_user_id='997402')
)
request(
    publish_path, 422, admin,
    dict(publication, duration_ms='30000')
)
request('auth/logout', 200, admin, {})
request(
    'auth/logout', 200, admin, {}
)
request(
    unpublish_path, 401, admin, publication
)
print(f'Video lifecycle real HTTP: {count} checks passed')
