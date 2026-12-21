"""Buyer after-sales withdraw HTTP checks. Requires CONSUMER_AFTER_SALES_APPLY_ENABLED=1 and CONSUMER_AFTER_SALES_WITHDRAW_ENABLED=1.
Runs after after_sales_apply_http.py so apply_order already has a submitted application on apply_item_id.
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

apply_item_id = str(fixture["apply_item_id"])
login = "/api/app/v1/auth/login"
token_a = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": password})["data"]["access_token"]
token_b = expect(login, 200, method="POST", body={"login": "ci-consumer-b", "password": password})["data"]["access_token"]

listed = expect("/api/app/v1/orders/" + fixture["apply_order"] + "/after-sales", 200, token=token_a)["data"]
submitted = [item for item in listed["items"] if item["state"] == "submitted"]
assert submitted, listed
created = submitted[0]

withdraw_path = "/api/app/v1/orders/" + fixture["apply_order"] + "/after-sales/" + created["id"] + "/withdraw"
foreign = "/api/app/v1/orders/" + "b" * 32 + "/after-sales/" + created["id"] + "/withdraw"
body = {"idempotency_key": "ci-withdraw-1"}

expect(withdraw_path, 401, "UNAUTHENTICATED", method="POST", body=body)
expect(withdraw_path + "?buyer_id=1", 422, "INVALID_REQUEST", method="POST", body=body, token=token_a)
expect(withdraw_path, 422, "INVALID_REQUEST", method="POST", body={"idempotency_key": "ci-withdraw-1", "note": "x"}, token=token_a)
expect(withdraw_path, 404, "NOT_FOUND", method="POST", body=body, token=token_b)
expect(foreign, 404, "NOT_FOUND", method="POST", body=body, token=token_a)

withdrawn = expect(withdraw_path, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert withdrawn["id"] == created["id"]
assert withdrawn["state"] == "withdrawn"
assert withdrawn["submitted_at"] == created["submitted_at"]
assert set(withdrawn) == {
    "id", "order_id", "request_kind", "reason_code", "buyer_explanation",
    "requested_amount", "currency_code", "state", "submitted_at", "created_at", "updated_at",
}
assert "review_note" not in withdrawn

replay = expect(withdraw_path, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert replay == withdrawn
expect(withdraw_path, 409, "INVALID_STATE", method="POST", body={"idempotency_key": "ci-withdraw-2"}, token=token_a)

detail = expect("/api/app/v1/orders/" + fixture["apply_order"] + "/after-sales/" + created["id"], 200, token=token_a)["data"]["record"]
assert detail["state"] == "withdrawn"
events = expect(
    "/api/app/v1/orders/" + fixture["apply_order"] + "/after-sales/" + created["id"] + "/events",
    200,
    token=token_a,
)["data"]
assert any(item["event_kind"] == "withdraw" and item["to_state"] == "withdrawn" for item in events["items"])

# Line freed for a later application after withdraw.
apply_path = "/api/app/v1/orders/" + fixture["apply_order"] + "/refund-requests"
reapply = expect(
    apply_path,
    200,
    method="POST",
    body={
        "idempotency_key": "ci-withdraw-reapply",
        "reason_code": "quality",
        "buyer_explanation": "CI reapply after withdraw",
        "items": [{"order_item_id": apply_item_id}],
    },
    token=token_a,
)["data"]["record"]
assert reapply["state"] == "submitted"
assert reapply["id"] != created["id"]

# Merchant/platform already reviewed — withdraw stays closed (mutex).
reviewed_path = (
    "/api/app/v1/orders/"
    + fixture["reviewed_order"]
    + "/after-sales/"
    + str(fixture["reviewed_refund_id"])
    + "/withdraw"
)
expect(reviewed_path, 409, "INVALID_STATE", method="POST", body={"idempotency_key": "ci-withdraw-reviewed"}, token=token_a)

# Confirm-receipt gate is ON in this suite: non-shipped apply order must not receive (state guard, not CAPABILITY_DISABLED).
expect(
    "/api/app/v1/orders/" + fixture["apply_order"] + "/confirm-receipt",
    422,
    "INVALID_REQUEST",
    method="POST",
    token=token_a,
)

print(f"C-05 after-sales withdraw HTTP assertions passed ({http_requests} requests)")
