"""Buyer after-sales application HTTP checks. Requires CONSUMER_AFTER_SALES_APPLY_ENABLED=1."""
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

# JSON may decode numeric ids; the API requires decimal strings.
apply_item_id = str(fixture["apply_item_id"])
no_ship_item_id = str(fixture["no_ship_item_id"])
no_currency_item_id = str(fixture["no_currency_item_id"])

login = "/api/app/v1/auth/login"
token_a = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": password})["data"]["access_token"]
token_b = expect(login, 200, method="POST", body={"login": "ci-consumer-b", "password": password})["data"]["access_token"]

apply_order = "/api/app/v1/orders/" + fixture["apply_order"] + "/refund-requests"
no_ship = "/api/app/v1/orders/" + fixture["no_ship_order"] + "/refund-requests"
no_currency = "/api/app/v1/orders/" + fixture["no_currency_order"] + "/refund-requests"
foreign = "/api/app/v1/orders/" + "b" * 32 + "/refund-requests"
body = {
    "idempotency_key": "ci-apply-1",
    "reason_code": "quality",
    "buyer_explanation": "CI after-sales application",
    "items": [{"order_item_id": apply_item_id}],
}

expect(apply_order, 401, "UNAUTHENTICATED", method="POST", body=body)
expect(apply_order + "?buyer_id=1", 422, "INVALID_REQUEST", method="POST", body=body, token=token_a)
expect(apply_order, 422, "INVALID_REQUEST", method="POST", body={**body, "user_id": "1"}, token=token_a)
expect(apply_order, 422, "INVALID_REQUEST", method="POST", body={**body, "items": [{"order_item_id": fixture["apply_item_id"], "quantity": 1}]}, token=token_a)
expect(apply_order, 404, "NOT_FOUND", method="POST", body=body, token=token_b)
expect(foreign, 404, "NOT_FOUND", method="POST", body=body, token=token_a)
expect(no_ship, 409, "INVALID_STATE", method="POST", body={**body, "idempotency_key": "ci-noship", "items": [{"order_item_id": no_ship_item_id}]}, token=token_a)
expect(no_currency, 422, "INVALID_REQUEST", method="POST", body={**body, "idempotency_key": "ci-nocurrency", "items": [{"order_item_id": no_currency_item_id}]}, token=token_a)

created = expect(apply_order, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert created["order_id"] == fixture["apply_order"]
assert created["request_kind"] == "refund"
assert created["reason_code"] == "quality"
assert created["buyer_explanation"] == "CI after-sales application"
assert created["requested_amount"] == "12.34"
assert created["currency_code"] == "CNY"
assert created["state"] == "submitted"
assert created["submitted_at"]
assert set(created) == {
    "id", "order_id", "request_kind", "reason_code", "buyer_explanation",
    "requested_amount", "currency_code", "state", "submitted_at", "created_at", "updated_at",
}
assert "review_note" not in created
created_items = expect(
    "/api/app/v1/orders/" + fixture["apply_order"] + "/after-sales/" + created["id"] + "/items",
    200,
    token=token_a,
)["data"]
assert created_items["total"] == 1
assert created_items["items"][0]["order_item_id"] == apply_item_id

replay = expect(apply_order, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert replay == created

conflict = {**body, "reason_code": "other"}
expect(apply_order, 409, "IDEMPOTENCY_CONFLICT", method="POST", body=conflict, token=token_a)

# Same merchandise line already claimed by the first application.
expect(apply_order, 409, "INVALID_STATE", method="POST", body={**body, "idempotency_key": "ci-apply-2"}, token=token_a)

detail = expect("/api/app/v1/orders/" + fixture["apply_order"] + "/after-sales/" + created["id"], 200, token=token_a)["data"]["record"]
assert detail == created
listed = expect("/api/app/v1/orders/" + fixture["apply_order"] + "/after-sales", 200, token=token_a)["data"]
assert any(item["id"] == created["id"] for item in listed["items"])
events = expect("/api/app/v1/orders/" + fixture["apply_order"] + "/after-sales/" + created["id"] + "/events", 200, token=token_a)["data"]
assert events["total"] >= 1
assert events["items"][0]["event_kind"] == "submit"
assert events["items"][0]["to_state"] == "submitted"

print(f"C-05 after-sales apply HTTP assertions passed ({http_requests} requests)")
