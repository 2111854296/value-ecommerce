"""Buyer draft invoice cancel HTTP checks. Requires CONSUMER_INVOICE_APPLY_ENABLED=1 and CONSUMER_INVOICE_CANCEL_ENABLED=1."""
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

# Fresh draft on apply_order (invoice_apply suite already created one; cancel that then re-apply).
listed = expect("/api/app/v1/invoices", 200, token=token_a)["data"]
drafts = [item for item in listed["items"] if item["order_id"] == fixture["apply_order"] and item["state"] == "draft"]
assert drafts, listed
created = drafts[0]

cancel_path = "/api/app/v1/invoices/" + created["id"] + "/cancel"
expect(cancel_path, 401, "UNAUTHENTICATED", method="POST")
expect(cancel_path + "?buyer_id=1", 422, "INVALID_REQUEST", method="POST", token=token_a)
expect(cancel_path, 422, "INVALID_REQUEST", method="POST", body={"note": "x"}, token=token_a)
expect(cancel_path, 404, "NOT_FOUND", method="POST", token=token_b)

cancelled = expect(cancel_path, 200, method="POST", token=token_a)["data"]["record"]
assert cancelled["id"] == created["id"]
assert cancelled["state"] == "cancelled"
assert "tax_identifier" not in cancelled and "private_document_key" not in cancelled

replay = expect(cancel_path, 200, method="POST", token=token_a)["data"]["record"]
assert replay["state"] == "cancelled"

# Cancelled draft frees the order for a new application.
reapply = expect(
    "/api/app/v1/orders/" + fixture["apply_order"] + "/invoice-requests",
    200,
    method="POST",
    body={
        "idempotency_key": "ci-invoice-after-cancel",
        "invoice_kind": "electronic",
        "header_kind": "personal",
        "header_name": "CI After Cancel",
    },
    token=token_a,
)["data"]["record"]
assert reapply["state"] == "draft"
assert reapply["id"] != created["id"]

print(f"C-05 invoice cancel HTTP assertions passed ({http_requests} requests)")
