"""Buyer pending review archive HTTP checks. Requires CONSUMER_REVIEW_SUBMIT_ENABLED=1 and CONSUMER_REVIEW_ARCHIVE_ENABLED=1.
Runs after review_submit_http.py so apply_order already has a pending review.
"""
import json
import os
import sys
import urllib.error
import urllib.request

base = os.environ.get("CONSUMER_API_BASE_URL", "http://127.0.0.1:18763")
work = sys.argv[1]
password = "StrongPass!42"
http_requests = 0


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


with open(os.path.join(work, "after-sales-apply-fixture.json"), encoding="ascii") as fixture_file:
    fixture = json.load(fixture_file)

login = "/api/app/v1/auth/login"
token_a = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": password})["data"]["access_token"]
token_b = expect(login, 200, method="POST", body={"login": "ci-consumer-b", "password": password})["data"]["access_token"]

listed = expect("/api/app/v1/orders/" + fixture["apply_order"] + "/reviews", 200, token=token_a)["data"]
pending = [item for item in listed["items"] if item["moderation_status"] == "pending" and item.get("published_at") in (None, "")]
assert pending, listed
created = pending[0]

archive_path = "/api/app/v1/orders/" + fixture["apply_order"] + "/reviews/" + created["id"] + "/archive"
foreign = "/api/app/v1/orders/" + "b" * 32 + "/reviews/" + created["id"] + "/archive"

expect(archive_path, 401, "UNAUTHENTICATED", method="POST")
expect(archive_path + "?buyer_id=1", 422, "INVALID_REQUEST", method="POST", token=token_a)
expect(archive_path, 422, "INVALID_REQUEST", method="POST", body={"note": "x"}, token=token_a)
expect(archive_path, 404, "NOT_FOUND", method="POST", token=token_b)
expect(foreign, 404, "NOT_FOUND", method="POST", token=token_a)

archived = expect(archive_path, 200, method="POST", token=token_a)["data"]
assert archived["archived"] is True
assert archived["record"]["id"] == created["id"]
assert archived["record"]["moderation_status"] == "pending"
assert archived["record"]["published_at"] is None
assert "archived_at" not in archived["record"]
assert "buyer_id" not in archived["record"]

replay = expect(archive_path, 200, method="POST", token=token_a)["data"]
assert replay["archived"] is True
assert replay["record"]["id"] == created["id"]

listed_after = expect("/api/app/v1/orders/" + fixture["apply_order"] + "/reviews", 200, token=token_a)["data"]
assert all(item["id"] != created["id"] for item in listed_after["items"])

# Unique line key still blocks a fresh insert after archive.
item_id = str(fixture["apply_item_id"])
expect(
    "/api/app/v1/orders/" + fixture["apply_order"] + "/reviews",
    409,
    "IDEMPOTENCY_CONFLICT",
    method="POST",
    body={
        "order_item_id": item_id,
        "product_rating": 5,
        "service_rating": 4,
        "review_text": "CI after archive",
        "anonymous_flag": False,
    },
    token=token_a,
)

print(f"C-05 review archive HTTP assertions passed ({http_requests} requests)")
