"""Buyer confirm-receipt HTTP checks. Requires CONSUMER_CONFIRM_RECEIPT_ENABLED=1.
Uses seed order 70000000-0000-4000-8000-000000000003 (shipped, single shipment).
"""
import json
import os
import sys
import urllib.error
import urllib.request

base = os.environ.get("CONSUMER_API_BASE_URL", "http://127.0.0.1:18763")
work = sys.argv[1]
known = "KnownPassword!42"
http_requests = 0

ORDER = "70000000-0000-4000-8000-000000000003"
OTHER = "70000000-0000-4000-8000-000000000002"
PATH = f"/api/app/v1/orders/{ORDER}/confirm-receipt"


def request(path, method="GET", body=None, token=None):
    global http_requests
    http_requests += 1
    headers = {"Accept": "application/json"}
    data = None
    if body is not None:
        headers["Content-Type"] = "application/json"
        data = json.dumps(body).encode()
    if token is not None:
        headers["Authorization"] = "Bearer " + token
    req = urllib.request.Request(base + path, data=data, headers=headers, method=method)
    try:
        response = urllib.request.urlopen(req, timeout=10)
    except urllib.error.HTTPError as error:
        response = error
    raw = response.read()
    return response.status, response.headers, json.loads(raw) if raw else None


def expect(path, status, code=None, method="GET", body=None, token=None):
    actual, headers, result = request(path, method=method, body=body, token=token)
    assert actual == status, (path, actual, result)
    assert headers.get("Cache-Control") == "no-store", (path, headers)
    if code:
        assert result == {"code": code, "message": code}, (path, result)
    return result


login = "/api/app/v1/auth/login"
owner = expect(login, 200, method="POST", body={"login": "ci-order-owner", "password": known})["data"]["access_token"]
other = expect(login, 200, method="POST", body={"login": "ci-order-other", "password": known})["data"]["access_token"]

expect(PATH, 401, "UNAUTHENTICATED", method="POST")
expect(PATH + "?x=1", 422, "INVALID_REQUEST", method="POST", token=owner)
expect(PATH, 422, "INVALID_REQUEST", method="POST", body={}, token=owner)
expect(f"/api/app/v1/orders/{OTHER}/confirm-receipt", 404, "NOT_FOUND", method="POST", token=owner)
expect(PATH, 404, "NOT_FOUND", method="POST", token=other)

created = expect(PATH, 200, method="POST", token=owner)["data"]
assert created["order_id"] == ORDER
assert created["order_status"] == "received"
assert created["replayed"] is False

replay = expect(PATH, 200, method="POST", token=owner)["data"]
assert replay["order_status"] == "received"
assert replay["replayed"] is True

# Reserved multi-shipment order cannot receive.
reserved = "70000000-0000-4000-8000-000000000001"
expect(
    f"/api/app/v1/orders/{reserved}/confirm-receipt",
    422,
    "INVALID_REQUEST",
    method="POST",
    token=owner,
)

print(f"C-05 confirm-receipt HTTP assertions passed ({http_requests} requests)")
