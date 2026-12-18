"""Buyer invoice application HTTP checks. Requires CONSUMER_INVOICE_APPLY_ENABLED=1."""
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

# Order c has currency/total and no prior invoice row.
apply_path = "/api/app/v1/orders/" + fixture["apply_order"] + "/invoice-requests"
no_currency = "/api/app/v1/orders/" + fixture["no_currency_order"] + "/invoice-requests"
existing = "/api/app/v1/orders/" + "a" * 32 + "/invoice-requests"
foreign = "/api/app/v1/orders/" + "b" * 32 + "/invoice-requests"

body = {
    "idempotency_key": "ci-invoice-1",
    "invoice_kind": "electronic",
    "header_kind": "personal",
    "header_name": "CI Invoice Buyer",
}

expect(apply_path, 401, "UNAUTHENTICATED", method="POST", body=body)
expect(apply_path + "?buyer_id=1", 422, "INVALID_REQUEST", method="POST", body=body, token=token_a)
expect(apply_path, 422, "INVALID_REQUEST", method="POST", body={**body, "tax_identifier": "X"}, token=token_a)
expect(apply_path, 422, "INVALID_REQUEST", method="POST", body={**body, "header_kind": "company"}, token=token_a)
expect(apply_path, 404, "NOT_FOUND", method="POST", body=body, token=token_b)
expect(foreign, 404, "NOT_FOUND", method="POST", body=body, token=token_a)
expect(no_currency, 422, "INVALID_REQUEST", method="POST", body={**body, "idempotency_key": "ci-invoice-nocurrency"}, token=token_a)
expect(existing, 409, "INVALID_STATE", method="POST", body={**body, "idempotency_key": "ci-invoice-existing"}, token=token_a)

created = expect(apply_path, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert created["order_id"] == fixture["apply_order"]
assert created["invoice_kind"] == "electronic"
assert created["header_kind"] == "personal"
assert created["header_name"] == "CI Invoice Buyer"
assert created["requested_amount"] == "12.34"
assert created["currency_code"] == "CNY"
assert created["state"] == "draft"
assert set(created) == {
    "id", "order_id", "invoice_kind", "header_kind", "header_name",
    "requested_amount", "currency_code", "state", "created_at", "updated_at",
}
assert "tax_identifier" not in created and "delivery_email" not in created
assert "private_document_key" not in created and "invoice_number" not in created

replay = expect(apply_path, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert replay == created
expect(apply_path, 409, "IDEMPOTENCY_CONFLICT", method="POST", body={**body, "header_name": "Other"}, token=token_a)
expect(apply_path, 409, "INVALID_STATE", method="POST", body={**body, "idempotency_key": "ci-invoice-2"}, token=token_a)

detail = expect("/api/app/v1/invoices/" + created["id"], 200, token=token_a)["data"]["record"]
assert detail == created

print(f"C-05 invoice apply HTTP assertions passed ({http_requests} requests)")
