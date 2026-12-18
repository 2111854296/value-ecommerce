import json
import os
import sys
import urllib.error
import urllib.request

base = os.environ.get("CONSUMER_API_BASE_URL", "http://127.0.0.1:18763")
work = sys.argv[1]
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


expect("/api/app/v1/auth/register", 503, "CAPABILITY_DISABLED", method="POST", body={"login": "disabled", "password": "StrongPass!42"})
expect("/api/app/v1/auth/login", 503, "CAPABILITY_DISABLED", method="POST", body={"login": "disabled", "password": "StrongPass!42"})
expect("/api/app/v1/auth/me", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/addresses", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/after-sales-records", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/logistics", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/profile", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/favorites", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/reviews", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/reviews", 503, "CAPABILITY_DISABLED", method="POST", body={"order_item_id": "1", "product_rating": 5, "service_rating": None, "review_text": None, "anonymous_flag": False})
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/reviews/1/archive", 503, "CAPABILITY_DISABLED", method="POST")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/after-sales/901", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/refund-requests", 503, "CAPABILITY_DISABLED", method="POST", body={"idempotency_key": "ci-off", "reason_code": None, "buyer_explanation": None, "items": [{"order_item_id": "1"}]})
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/after-sales/1/withdraw", 503, "CAPABILITY_DISABLED", method="POST", body={"idempotency_key": "ci-off"})
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/invoice-requests", 503, "CAPABILITY_DISABLED", method="POST", body={"idempotency_key": "ci-off", "invoice_kind": "electronic", "header_kind": "personal", "header_name": "CI"})
expect("/api/app/v1/invoices/1/cancel", 503, "CAPABILITY_DISABLED", method="POST")
expect("/api/app/v1/tasks/1/submissions", 503, "CAPABILITY_DISABLED", method="POST", body={"idempotency_key": "ci-off", "evidence_hash": "a" * 64})
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/confirm-receipt", 503, "CAPABILITY_DISABLED", method="POST")
expect("/api/app/v1/chat/sessions/x/messages", 503, "CAPABILITY_DISABLED", method="POST", body={"idempotency_key": "ci-off", "body_text": "x"})
expect("/api/app/v1/vouchers/account", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/videos/1/playback", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/browsing-history", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/store-favorites", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/account/sessions", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/messages", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/chat/sessions", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/contribution/account", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/contribution/entries", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/account/security-events", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/status-events", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/logistics/901/items", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/orders/70000000-0000-4000-8000-000000000001/after-sales/901/items", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/merchant-onboarding/me", 503, "CAPABILITY_DISABLED")
print(f"C-01B default-off auth gate passed ({http_requests} requests)")
