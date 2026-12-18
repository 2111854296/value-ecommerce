import json, os, urllib.request, urllib.error
base = 'http://127.0.0.1:18761/api/v1/'
password = os.environ['VALUE_CI_PASSWORD']
count = 0

def request(path, expected, data=None, token=None):
    global count
    headers = {'Accept': 'application/json'}
    if token:
        headers['Authorization'] = 'Bearer ' + token
    if data is not None:
        headers['Content-Type'] = 'application/json'
    req = urllib.request.Request(base + path, data=None if data is None else json.dumps(data).encode(), headers=headers)
    try:
        response = urllib.request.urlopen(req, timeout=15)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        status = response.status
        body = json.load(response)
        assert status == expected, (path, status, expected, body.get('code'))
        assert response.headers.get('Cache-Control') == 'no-store', path
    count += 1
    return body.get('data', body), body

def login(user, portal, merchant=None):
    data = {'login': user, 'password': password, 'portal': portal}
    if merchant is not None:
        data['merchant'] = merchant
    return request('auth/login', 200, data)[0]['access_token']

assert os.environ.get('VALUE_CI_USE_V2') == '1'
public_id = os.environ['VALUE_CI_PUBLIC_PRODUCT']
hidden_id = os.environ['VALUE_CI_HIDDEN_PRODUCT']
admin = login('admin', 'admin')
# merchant-a may remain lockout from earlier auth_http.py; use the dedicated catalog merchant.
merchant = login('provider-test-merchant', 'merchant', 'ci-shop-a')

request('admin/products/status?product_id=' + public_id, 401)
request('admin/products/status?product_id=' + public_id, 403, token=merchant)
request('admin/products/status?product_id=0', 422, token=admin)
request('admin/products/status?product_id=999999999', 404, token=admin)
request('admin/products/status?product_id=' + public_id + '&merchant_id=101', 422, token=admin)

on, _ = request('admin/products/status?product_id=' + public_id, 200, token=admin)
assert on['product_id'] == public_id and on['merchant_id'] == '101'
assert on['status'] == 1 and on['review_status'] == 'approved' and on['stock_available'] is True
assert on['allowed_actions'] == ['unpublish'] and on['publication_execute_required'] is False
assert isinstance(on['fingerprint'], str) and len(on['fingerprint']) == 64

off_probe, _ = request('admin/products/status?product_id=' + hidden_id, 200, token=admin)
assert off_probe['status'] == 0 and off_probe['review_status'] == 'approved'
assert off_probe['stock_available'] is False
assert 'publish' not in off_probe['allowed_actions']

body = {
    'product_id': public_id,
    'action': 'unpublish',
    'expected_fingerprint': on['fingerprint'],
    'request_key': 'a' * 32,
}
request('admin/products/status', 401, data=body)
request('admin/products/status', 403, token=merchant, data=body)
request('admin/products/status', 422, token=admin, data={**body, 'action': 'delete'})
request('admin/products/status', 409, token=admin, data={**body, 'expected_fingerprint': '0' * 64})

unpub, _ = request('admin/products/status', 200, token=admin, data=body)
assert unpub['action'] == 'unpublish' and unpub['after']['status'] == 0 and unpub['after']['review_status'] == 'approved'
assert unpub['after']['allowed_actions'] == ['publish']
request('admin/products/status', 409, token=admin, data=body)

ready, _ = request('admin/products/status?product_id=' + public_id, 200, token=admin)
assert ready['status'] == 0 and ready['allowed_actions'] == ['publish'] and ready['stock_available'] is True
pub, _ = request('admin/products/status', 200, token=admin, data={
    'product_id': public_id,
    'action': 'publish',
    'expected_fingerprint': ready['fingerprint'],
    'request_key': 'b' * 32,
})
assert pub['after']['status'] == 1 and pub['after']['allowed_actions'] == ['unpublish']

hidden_fp, _ = request('admin/products/status?product_id=' + hidden_id, 200, token=admin)
_, err = request('admin/products/status', 422, token=admin, data={
    'product_id': hidden_id,
    'action': 'publish',
    'expected_fingerprint': hidden_fp['fingerprint'],
    'request_key': 'c' * 32,
})
assert err.get('code') == 'SALE_NOT_READY', err

print(f'Catalog product status HTTP: {count} checks passed')
