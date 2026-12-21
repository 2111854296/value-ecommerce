"""Buyer review submit HTTP checks. Requires CONSUMER_REVIEW_SUBMIT_ENABLED=1."""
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

# Order c was used for after-sales apply; reviews may still target its merchandise line.
item_id = str(fixture["apply_item_id"])
no_ship_item = str(fixture["no_ship_item_id"])
order = "/api/app/v1/orders/" + fixture["apply_order"] + "/reviews"
no_ship = "/api/app/v1/orders/" + fixture["no_ship_order"] + "/reviews"
foreign = "/api/app/v1/orders/" + "b" * 32 + "/reviews"

login = "/api/app/v1/auth/login"
token_a = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": password})["data"]["access_token"]
token_b = expect(login, 200, method="POST", body={"login": "ci-consumer-b", "password": password})["data"]["access_token"]

body = {
    "order_item_id": item_id,
    "product_rating": 5,
    "service_rating": 4,
    "review_text": "CI buyer review",
    "anonymous_flag": False,
}

expect(order, 401, "UNAUTHENTICATED", method="POST", body=body)
expect(order + "?buyer_id=1", 422, "INVALID_REQUEST", method="POST", body=body, token=token_a)
expect(order, 422, "INVALID_REQUEST", method="POST", body={**body, "product_rating": 6}, token=token_a)
expect(order, 404, "NOT_FOUND", method="POST", body=body, token=token_b)
expect(foreign, 404, "NOT_FOUND", method="POST", body=body, token=token_a)
expect(no_ship, 409, "INVALID_STATE", method="POST", body={**body, "order_item_id": no_ship_item}, token=token_a)

created = expect(order, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert created["order_item_id"] == item_id
assert created["product_rating"] == "5"
assert created["service_rating"] == "4"
assert created["review_text"] == "CI buyer review"
assert created["anonymous_flag"] == "0"
assert created["moderation_status"] == "pending"
assert created["published_at"] is None
assert "buyer_id" not in created

replay = expect(order, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert replay == created
expect(order, 409, "IDEMPOTENCY_CONFLICT", method="POST", body={**body, "product_rating": 4}, token=token_a)

listed = expect("/api/app/v1/orders/" + fixture["apply_order"] + "/reviews", 200, token=token_a)["data"]
assert any(item["id"] == created["id"] for item in listed["items"])

print(f"C-05 review submit HTTP assertions passed ({http_requests} requests)")
