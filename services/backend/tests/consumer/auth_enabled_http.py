import json
import os
import subprocess
import sys
from concurrent.futures import ThreadPoolExecutor
from threading import Lock
import urllib.error
import urllib.request

base = os.environ.get("CONSUMER_API_BASE_URL", "http://127.0.0.1:18763")
work = sys.argv[1]
http_requests = 0
request_lock = Lock()


def request(path, method="GET", body=None, token=None, request_base=None):
    global http_requests
    with request_lock:
        http_requests += 1
    headers = {"Accept": "application/json"}
    data = None
    if body is not None:
        headers["Content-Type"] = "application/json"
        data = json.dumps(body).encode()
    if token is not None:
        headers["Authorization"] = "Bearer " + token
    req = urllib.request.Request((request_base or base) + path, data=data, headers=headers, method=method)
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


register = "/api/app/v1/auth/register"
login = "/api/app/v1/auth/login"
me = "/api/app/v1/auth/me"
logout = "/api/app/v1/auth/logout"
password = "StrongPass!42"

expect(register, 422, "INVALID_REQUEST", method="POST", body={"login": "ci-weak", "password": "short"})
expect(register, 422, "INVALID_REQUEST", method="POST", body={"login": "ci-role-inject", "password": password, "role": "admin"})
expect(login, 422, "INVALID_REQUEST", method="POST", body={"login": "ci-consumer-a", "password": ""})
created = expect(register, 201, method="POST", body={"login": "ci-consumer-a", "password": password})
assert created == {"data": {"registered": True}}, created
expect(register, 409, "ACCOUNT_UNAVAILABLE", method="POST", body={"login": "ci-consumer-a", "password": password})
expect(register, 201, method="POST", body={"login": "ci-consumer-b", "password": password})

expect(me, 401, "UNAUTHENTICATED")
expect(me + "?user_id=1", 422, "INVALID_REQUEST")
for portal_token in ("a" * 64, "b" * 64, "c" * 64, "d" * 64, "e" * 64, "f" * 64, "not-a-token"):
    expect(me, 401, "UNAUTHENTICATED", token=portal_token)

token_a = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": password})["data"]["access_token"]
assert len(token_a) == 64 and all(char in "0123456789abcdef" for char in token_a)
identity_a = expect(me, 200, token=token_a)["data"]
assert identity_a["portal"] == "consumer" and identity_a["public_id"]
token_a_concurrent = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": password})["data"]["access_token"]
assert token_a_concurrent != token_a
expect(me, 200, token=token_a_concurrent)

orders = "/api/app/v1/orders"
expect(orders, 401, "UNAUTHENTICATED")
owner_token = "1" * 64
other_token = "2" * 64
hex_order="/api/app/v1/orders/0123456789abcdef0123456789abcdef"
assert expect(hex_order,200,token=other_token)["data"]["record"]["public_id"] == "0123456789abcdef0123456789abcdef"
expect(hex_order,404,"NOT_FOUND",token=owner_token)
expect(hex_order+"/logistics",200,token=other_token)
expect(hex_order+"/status-events",200,token=other_token)
expect(hex_order+"/status-events",404,"NOT_FOUND",token=owner_token)
expect(hex_order+"/delivery-snapshot",404,"NOT_FOUND",token=other_token)

delivery = "/api/app/v1/orders/70000000-0000-4000-8000-000000000001/delivery-snapshot"
expect(delivery,401,"UNAUTHENTICATED")
expect(delivery+"?buyer_id=1",422,"INVALID_REQUEST",token=owner_token)
expect(delivery,404,"NOT_FOUND",token=other_token)
expect(delivery,404,"NOT_FOUND",token=token_a)
d=expect(delivery,200,token=owner_token)["data"]["record"]
assert d["order_id"] == "70000000-0000-4000-8000-000000000001"
assert d["country_code"] == "CN" and d["city_name"] == "CI City"
assert set(d) == {"order_id","country_code","province_name","city_name","district_name","created_at"}
expect("/api/app/v1/orders/0123456789abcdef0123456789abcdef/delivery-snapshot",404,"NOT_FOUND",token=other_token)

membership = "/api/app/v1/membership"
expect(membership, 401, "UNAUTHENTICATED")
expect(membership+"?user_id=1",422,"INVALID_REQUEST",token=owner_token)
expect(membership+"?page_size=101",422,"INVALID_REQUEST",token=owner_token)
own_membership=expect(membership,200,token=owner_token)["data"]
assert own_membership["total"] == 1 and len(own_membership["items"]) == 1
m=own_membership["items"][0]
assert m["tier_code"] == "ci-tier" and m["record_status"] == "reviewed" and m["reviewed_at"]
assert set(m) == {"id","tier_code","tier_name","record_status","tier_status","starts_at","ends_at","reviewed_at","created_at"}
other_membership=expect(membership,200,token=other_token)["data"]
assert other_membership["total"] == 1 and other_membership["items"][0]["id"] != m["id"]
assert expect(membership+"?page=2&page_size=1",200,token=owner_token)["data"]["items"] == []
assert expect(membership,200,token=token_a)["data"]["total"] == 0

observations = "/api/app/v1/payment-observations"
expect(observations, 401, "UNAUTHENTICATED")
expect(observations+"?payer_user_id=1", 422, "INVALID_REQUEST", token=owner_token)
expect(observations+"?page_size=101", 422, "INVALID_REQUEST", token=owner_token)
own_obs = expect(observations, 200, token=owner_token)["data"]
assert own_obs["total"] == 1 and len(own_obs["items"]) == 1
obs = own_obs["items"][0]
assert obs["order_id"] == "70000000-0000-4000-8000-000000000001"
assert obs["reported_state"] == "pending" and obs["reported_amount"] == "25.00" and obs["verified_at"]
assert set(obs) == {"id","order_id","reported_state","reported_amount","currency_code","observed_at","verified_at","created_at"}
other_obs = expect(observations, 200, token=other_token)["data"]
assert other_obs["total"] == 1 and other_obs["items"][0]["reported_amount"] == "12.50"
assert expect(observations+"?page=2&page_size=1",200,token=owner_token)["data"]["items"] == []
assert expect(observations+"?date_to=2000-01-01",200,token=owner_token)["data"]["total"] == 0

invoices = "/api/app/v1/invoices"
expect(invoices, 401, "UNAUTHENTICATED")
expect(invoices+"?buyer_id=1", 422, "INVALID_REQUEST", token=owner_token)
expect(invoices+"?page_size=101", 422, "INVALID_REQUEST", token=owner_token)
own_invoice = expect(invoices, 200, token=owner_token)["data"]
assert own_invoice["total"] == 1 and len(own_invoice["items"]) == 1
inv = own_invoice["items"][0]
assert inv["order_id"] == "70000000-0000-4000-8000-000000000001"
assert inv["state"] == "draft" and inv["requested_amount"] == "25.00"
assert set(inv) == {"id","order_id","invoice_kind","header_kind","header_name","requested_amount","currency_code","state","created_at","updated_at"}
other_invoice = expect(invoices, 200, token=other_token)["data"]
assert other_invoice["total"] == 1 and other_invoice["items"][0]["header_name"] == "CI Other"
assert other_invoice["items"][0]["requested_amount"] is None
assert expect(invoices+"?page=2&page_size=1",200,token=owner_token)["data"]["items"] == []
assert expect(invoices+"?date_to=2000-01-01",200,token=owner_token)["data"]["total"] == 0

owner_orders = expect(orders, 200, token=owner_token)["data"]
# Owner has reserved UUID …0001 plus shipped confirm-receipt hex fixture (default sort newest-first).
shipped_public = "70000000000040008000000000000003"
reserved_public = "70000000-0000-4000-8000-000000000001"
assert owner_orders["total"] == 2 and len(owner_orders["items"]) == 2 and owner_orders["page"] == 1 and owner_orders["page_size"] == 100, owner_orders
assert owner_orders["items"][0]["public_id"] == shipped_public, owner_orders
assert owner_orders["items"][0]["status"] == "shipped" and owner_orders["items"][0]["total_amount"] == "12.50" and owner_orders["items"][0]["item_count"] == "1", owner_orders
assert owner_orders["items"][1]["public_id"] == reserved_public, owner_orders
assert owner_orders["items"][1]["status"] == "reserved" and owner_orders["items"][1]["total_amount"] == "25.00" and owner_orders["items"][1]["item_count"] == "1", owner_orders
expect(orders + "?user_id=2", 422, "INVALID_REQUEST", token=owner_token)
first_page = expect(orders + "?page=1&page_size=1", 200, token=owner_token)["data"]
assert first_page["total"] == 2 and len(first_page["items"]) == 1 and first_page["truncated"] and first_page["items"][0]["public_id"] == shipped_public, first_page
second_page = expect(orders + "?page=2&page_size=1", 200, token=owner_token)["data"]
assert second_page["total"] == 2 and second_page["page"] == 2 and len(second_page["items"]) == 1 and second_page["items"][0]["public_id"] == reserved_public, second_page
for invalid in ("page=0", "page=-1", "page=1000001", "page_size=101", "page_size=0", "page%5B%5D=1", "page=1.5"):
    expect(orders + "?" + invalid, 422, "INVALID_REQUEST", token=owner_token)
assert expect(orders + "?page=1&page_size=1", 200, token=other_token)["data"]["total"] == 1
assert expect(orders + "?status=reserved", 200, token=owner_token)["data"]["total"] == 1
assert expect(orders + "?status=shipped", 200, token=owner_token)["data"]["total"] == 1
assert expect(orders + "?status=draft", 200, token=owner_token)["data"]["total"] == 0
assert expect(orders + "?status=reserved", 200, token=other_token)["data"]["total"] == 0
assert expect(orders + "?status=draft", 200, token=other_token)["data"]["total"] == 1
order_day = owner_orders["items"][0]["created_at"][:10]
assert expect(orders + "?date_from=" + order_day + "&date_to=" + order_day, 200, token=owner_token)["data"]["total"] == 2
assert expect(orders + "?date_to=2000-01-01", 200, token=owner_token)["data"]["total"] == 0
oldest_orders = expect(orders + "?sort=oldest", 200, token=owner_token)["data"]["items"]
assert [i["public_id"] for i in oldest_orders] == [reserved_public, shipped_public], oldest_orders
for invalid in ("sort=random", "status=reserved%27", "status%5B%5D=draft", "date_from=2026-02-30", "date_from=2026-12-02&date_to=2026-12-01", "date_to%5B%5D=2026-12-10"):
    expect(orders + "?" + invalid, 422, "INVALID_REQUEST", token=owner_token)


assert expect(orders, 200, token=other_token)["data"]["items"][0]["public_id"] == "0123456789abcdef0123456789abcdef"
owned_detail = expect(orders + "/70000000-0000-4000-8000-000000000001", 200, token=owner_token)["data"]["record"]
assert owned_detail["items"] == [{"sku_name_snapshot": "CI Snapshot Item", "quantity": "2", "unit_price": "12.50"}], owned_detail
assert owned_detail["items_total"] == 1 and owned_detail["items_page"] == 1 and owned_detail["items_page_size"] == 100 and owned_detail["items_truncated"] is False
order_detail_path = orders + "/70000000-0000-4000-8000-000000000001"
assert expect(order_detail_path+"?page=1&page_size=1", 200, token=owner_token)["data"]["record"]["items"] == owned_detail["items"]
empty_order_page = expect(order_detail_path+"?page=2&page_size=1", 200, token=owner_token)["data"]["record"]
assert empty_order_page["items_total"] == 1 and empty_order_page["items"] == [] and empty_order_page["items_truncated"] is False
expect(order_detail_path+"?page=1&page_size=1", 404, "NOT_FOUND", token=other_token)
for bad in ("page=0","page_size=101","page_size%5B%5D=1","buyer_id=1"):
    expect(order_detail_path+"?"+bad, 422, "INVALID_REQUEST", token=owner_token)

expect(orders + "/70000000-0000-4000-8000-000000000001", 404, "NOT_FOUND", token=other_token)
invalid_order_status, _, _ = request(orders + "/not-a-uuid", token=owner_token)
assert invalid_order_status == 404, invalid_order_status


# Read-only logistics and after-sales; drafts and unverified tracking remain hidden.
logistics = orders + "/70000000-0000-4000-8000-000000000001/logistics"
refunds = "/api/app/v1/after-sales-records"
events = orders + "/70000000-0000-4000-8000-000000000001/after-sales/901/events"
expect(logistics, 401, "UNAUTHENTICATED")
expect(logistics, 404, "NOT_FOUND", token=other_token)
shipments = expect(logistics + "?page_size=1", 200, token=owner_token)["data"]
assert shipments["total"] == 1 and shipments["items"][0]["id"] == "901", shipments
assert expect(logistics + "?page=2&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(logistics + "?state=draft", 200, token=owner_token)["data"]["total"] == 0
tracking = logistics + "/901/events"
track = expect(tracking, 200, token=owner_token)["data"]
assert track["total"] == 1 and track["items"][0]["message"] == "CI verified event", track
expect(tracking, 404, "NOT_FOUND", token=other_token)
expect(logistics + "/902/events", 404, "NOT_FOUND", token=owner_token)
expect(logistics + "/999/events", 404, "NOT_FOUND", token=owner_token)
expect(refunds, 401, "UNAUTHENTICATED")
records = expect(refunds + "?state=submitted&page_size=1", 200, token=owner_token)["data"]
assert records["total"] == 1 and records["items"][0]["requested_amount"] == "12.50", records
assert expect(refunds, 200, token=other_token)["data"]["total"] == 0
assert expect(refunds + "?page=2&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(events, 200, token=owner_token)["data"]["total"] == 1
expect(events, 404, "NOT_FOUND", token=other_token)
expect(events.replace("/901/events", "/902/events"), 404, "NOT_FOUND", token=owner_token)
for bad in ("page=0", "sort=bad", "date_from=2026-02-30", "buyer_id=2", "state%5B%5D=draft"):
    expect(refunds + "?" + bad, 422, "INVALID_REQUEST", token=owner_token)

profile = "/api/app/v1/profile"
favorites = "/api/app/v1/favorites"
expect(profile, 401, "UNAUTHENTICATED")
assert expect(profile, 200, token=owner_token)["data"]["nickname"] is None
updated = expect(profile, 200, method="PATCH", body={"nickname":"CI 用户"}, token=owner_token)["data"]
assert updated["nickname"] == "CI 用户" and updated["public_id"] == "ci-order-owner", updated
assert expect(profile, 200, token=other_token)["data"]["nickname"] is None
for bad in ({"nickname":""},{"nickname":"x"*81},{"nickname":"test","user_id":2},{"avatar_key":"private"},{"nickname":123}):
    expect(profile, 422, "INVALID_REQUEST", method="PATCH", body=bad, token=owner_token)
expect(profile+"?user_id=2", 422, "INVALID_REQUEST", token=owner_token)
expect(favorites, 401, "UNAUTHENTICATED")
fav = expect(favorites+"?page_size=1", 200, token=owner_token)["data"]
assert fav["total"] == 1 and fav["items"][0]["product_id"] == "901", fav
assert set(fav["items"][0]) == {"merchant_id","product_id","created_at"}
assert expect(favorites+"?page=2&page_size=1", 200, token=owner_token)["data"]["items"] == []
expect(favorites+"?user_id=2", 422, "INVALID_REQUEST", token=owner_token)
expect(favorites+"?page_size=101", 422, "INVALID_REQUEST", token=owner_token)
expect(favorites+"/901/901", 200, method="DELETE", token=owner_token)
expect(favorites+"/901/901", 200, method="DELETE", token=owner_token)
assert expect(favorites, 200, token=owner_token)["data"]["total"] == 0
assert expect(favorites, 200, token=other_token)["data"]["total"] == 1
expect(favorites+"/901/18446744073709551616", 404, "NOT_FOUND", method="DELETE", token=owner_token)
reviews = orders + "/70000000-0000-4000-8000-000000000001/reviews"
expect(reviews, 401, "UNAUTHENTICATED")
expect(reviews, 503, "CAPABILITY_DISABLED", method="POST", body={"order_item_id": "1", "product_rating": 5, "service_rating": None, "review_text": None, "anonymous_flag": False}, token=owner_token)
expect(reviews, 404, "NOT_FOUND", token=other_token)
own_reviews = expect(reviews+"?page_size=1", 200, token=owner_token)["data"]
assert own_reviews["total"] == 1 and own_reviews["items"][0]["review_text"] == "CI own review", own_reviews
assert own_reviews["items"][0]["moderation_status"] == "pending"
assert "buyer_id" not in own_reviews["items"][0] and "object_key" not in own_reviews["items"][0]
assert expect(reviews+"?page=2&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(orders+"/0123456789abcdef0123456789abcdef/reviews", 200, token=other_token)["data"]["total"] == 0
for bad in ("page=0","page_size=101","buyer_id=1","date_from=2026-02-30","state=pending"):
    expect(reviews+"?"+bad, 422, "INVALID_REQUEST", token=owner_token)
refund_detail = events.removesuffix("/events")
expect(refund_detail, 401, "UNAUTHENTICATED")
expect(refund_detail, 404, "NOT_FOUND", token=other_token)
detail = expect(refund_detail, 200, token=owner_token)["data"]["record"]
assert detail["buyer_explanation"] == "CI buyer explanation" and detail["requested_amount"] == "12.50", detail
assert "review_note" not in detail and "reviewer_user_id" not in detail
expect(refund_detail.removesuffix("901")+"902", 404, "NOT_FOUND", token=owner_token)
expect(refund_detail.removesuffix("901")+"999", 404, "NOT_FOUND", token=owner_token)
expect(refund_detail+"?buyer_id=1", 422, "INVALID_REQUEST", token=owner_token)
sessions = "/api/app/v1/account/sessions"
expect(sessions, 401, "UNAUTHENTICATED")
expect(sessions, 401, "UNAUTHENTICATED", token="a"*64)
session_rows = expect(sessions+"?page_size=1", 200, token=owner_token)["data"]
assert session_rows["total"] == 1 and session_rows["items"][0]["state"] == "active", session_rows
assert set(session_rows["items"][0]) == {"created_at","expires_at","revoked_at","state"}
assert session_rows["items"][0]["expires_at"] > session_rows["items"][0]["created_at"], session_rows
assert expect(sessions+"?page=2&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(sessions, 200, token=other_token)["data"]["total"] == 1
for bad in ("page=0","page_size=101","user_id=2","portal=admin"):
    expect(sessions+"?"+bad, 422, "INVALID_REQUEST", token=owner_token)
notice = "/api/app/v1/messages"
chat = "/api/app/v1/chat/sessions"
expect(notice, 401, "UNAUTHENTICATED")
assert expect(notice, 200, token=owner_token)["data"]["total"] == "1"
assert expect(notice, 200, token=other_token)["data"]["total"] == "1"
assert expect(notice+"?page=2&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(notice+"/unread-count", 200, token=owner_token)["data"] == {"notifications":"1","private_messages":"1"}
expect(notice+"/ci-notice-owner", 404, "NOT_FOUND", token=other_token)
assert expect(notice+"/ci-notice-owner", 200, token=owner_token)["data"]["body_text"] == "CI private notice"
read1 = expect(notice+"/ci-notice-owner/read", 200, method="PATCH", token=owner_token)["data"]["read_at"]
assert read1.endswith("Z")
assert expect(notice+"/ci-notice-owner/read", 200, method="PATCH", token=owner_token)["data"]["read_at"] == read1
assert expect(notice+"?unread_only=1", 200, token=owner_token)["data"]["total"] == "0"
assert expect(chat, 200, token=owner_token)["data"]["items"][0]["unread_count"] == "1"
hist = chat+"/ci-chat-owner/messages"
p1 = expect(hist+"?page_size=1", 200, token=owner_token)["data"]
assert p1["items"][0]["public_id"] == "ci-msg-2" and p1["next_before"] == "ci-msg-2"
p2 = expect(hist+"?page_size=1&before=ci-msg-2", 200, token=owner_token)["data"]
assert p2["items"][0]["public_id"] == "ci-msg-1" and p2["next_before"] is None
expect(hist+"?before=unknown", 404, "NOT_FOUND", token=owner_token)
expect(hist+"/ci-msg-2/read", 422, "INVALID_REQUEST", method="PATCH", token=owner_token)
mr = expect(hist+"/ci-msg-1/read", 200, method="PATCH", token=owner_token)["data"]
assert expect(hist+"/ci-msg-1/read", 200, method="PATCH", token=owner_token)["data"] == mr
assert expect(notice+"/unread-count", 200, token=owner_token)["data"] == {"notifications":"0","private_messages":"0"}
assert expect(chat, 200, token=other_token)["data"]["items"][0]["unread_count"] == "1"
expect(hist, 503, "CAPABILITY_DISABLED", method="POST", token=owner_token, body={"idempotency_key":"ci-send-off","body_text":"CI disabled"})
expect("/api/app/v1/vouchers/account", 503, "CAPABILITY_DISABLED", token=owner_token)
expect("/api/app/v1/vouchers/intents", 503, "CAPABILITY_DISABLED", token=owner_token)
expect("/api/app/v1/chat/sessions/ci-chat-owner/messages", 503, "CAPABILITY_DISABLED", method="POST", body={"idempotency_key": "ci-off", "body_text": "x"}, token=owner_token)
expect("/api/app/v1/videos/1/playback", 503, "CAPABILITY_DISABLED")
expect("/api/app/v1/browsing-history", 503, "CAPABILITY_DISABLED", token=owner_token)
expect("/api/app/v1/store-favorites", 503, "CAPABILITY_DISABLED", token=owner_token)
expect(chat+"/unknown/messages", 404, "NOT_FOUND", token=owner_token)
expect(hist, 404, "NOT_FOUND", token=token_a)
expect(notice+"/ci-notice-owner/read", 404, "NOT_FOUND", method="PATCH", token=other_token)
for bad in ("page=0","page_size=101","user_id=1","unread_only=true"):
    expect(notice+"?"+bad, 422, "INVALID_REQUEST", token=owner_token)
# Batch read is scoped to the authenticated recipient and current membership.
expect(notice+"/read-all", 401, "UNAUTHENTICATED", method="PATCH")
assert expect(notice+"/read-all", 200, method="PATCH", token=owner_token)["data"]["updated"] == "0"
assert expect(notice+"/unread-count", 200, token=other_token)["data"] == {"notifications":"1","private_messages":"1"}
assert expect(notice+"/read-all", 200, method="PATCH", token=other_token)["data"]["updated"] == "1"
assert expect(notice+"/read-all", 200, method="PATCH", token=other_token)["data"]["updated"] == "0"
assert expect(notice+"/ci-notice-owner", 200, token=owner_token)["data"]["read_at"] == read1
batch_chat = chat+"/ci-chat-owner/read-all"
expect(batch_chat, 404, "NOT_FOUND", method="PATCH", token=token_a)
assert expect(batch_chat, 200, method="PATCH", token=owner_token)["data"]["updated"] == "0"
assert expect(batch_chat, 200, method="PATCH", token=other_token)["data"]["updated"] == "1"
assert expect(batch_chat, 200, method="PATCH", token=other_token)["data"]["updated"] == "0"
assert expect(notice+"/unread-count", 200, token=other_token)["data"] == {"notifications":"0","private_messages":"0"}
assert expect(hist+"/ci-msg-1/read", 200, method="PATCH", token=owner_token)["data"] == mr
expect(batch_chat+"?user_id=1", 422, "INVALID_REQUEST", method="PATCH", token=owner_token)
expect(notice+"/read-all", 422, "INVALID_REQUEST", method="PATCH", body={"user_id":1}, token=owner_token)
contrib = "/api/app/v1/contribution"
expect(contrib+"/account", 401, "UNAUTHENTICATED")
acct = expect(contrib+"/account", 200, token=owner_token)["data"]
assert set(acct) == {"balance_units","revision","created_at"} and acct["balance_units"] == "90" and acct["revision"] == "2"
assert expect(contrib+"/account", 200, token=other_token)["data"]["balance_units"] == "7"
expect(contrib+"/account", 404, "NOT_FOUND", token=token_a)
expect(contrib+"/entries", 404, "NOT_FOUND", token=token_a)
e1 = expect(contrib+"/entries?page_size=1", 200, token=owner_token)["data"]
assert e1["total"] == "2" and e1["items"][0]["delta_units"] == "-10"
assert set(e1["items"][0]) == {"revision","delta_units","before_units","after_units","created_at"}
assert expect(contrib+"/entries?page=2&page_size=1", 200, token=owner_token)["data"]["items"][0]["delta_units"] == "100"
assert expect(contrib+"/entries?page=3&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(contrib+"/entries?sort=oldest", 200, token=owner_token)["data"]["items"][0]["revision"] == "1"
assert expect(contrib+"/entries?date_from=2026-01-02&date_to=2026-01-02", 200, token=owner_token)["data"]["total"] == "1"
assert expect(contrib+"/entries", 200, token=other_token)["data"]["total"] == "1"
expect(contrib+"/rules", 503, "CAPABILITY_DISABLED", token=owner_token)
expect(contrib+"/account?user_id=1", 422, "INVALID_REQUEST", token=owner_token)
for bad in ("page=0","page_size=101","sort=bad","date_from=2026-02-30","date_from=2026-02-01&date_to=2026-01-01","account_id=901"):
    expect(contrib+"/entries?"+bad, 422, "INVALID_REQUEST", token=owner_token)
security_events = "/api/app/v1/account/security-events"
expect(security_events, 401, "UNAUTHENTICATED")
se1 = expect(security_events+"?page_size=1", 200, token=owner_token)["data"]
assert se1["total"] == "2" and se1["items"][0]["event_kind"] == "session_revoke"
assert set(se1["items"][0]) == {"event_kind","outcome","channel","created_at"} and se1["items"][0]["channel"] is None
assert expect(security_events+"?page=2&page_size=1", 200, token=owner_token)["data"]["items"][0]["event_kind"] == "password_change"
assert expect(security_events+"?page=3&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(security_events+"?sort=oldest", 200, token=owner_token)["data"]["items"][0]["event_kind"] == "password_change"
assert expect(security_events+"?date_from=2026-01-02&date_to=2026-01-02", 200, token=owner_token)["data"]["total"] == "1"
se2 = expect(security_events, 200, token=other_token)["data"]
assert se2["total"] == "1" and se2["items"][0]["outcome"] == "failure"
assert expect(security_events, 200, token=token_a)["data"]["total"] == "0"
for bad in ("page=0","page_size=101","sort=bad","date_from=2026-02-30","date_from=2026-02-01&date_to=2026-01-01","user_id=901"):
    expect(security_events+"?"+bad, 422, "INVALID_REQUEST", token=owner_token)
events_path = "/api/app/v1/orders/70000000-0000-4000-8000-000000000001/status-events"
expect(events_path, 401, "UNAUTHENTICATED")
expect(events_path, 404, "NOT_FOUND", token=other_token)
ev = expect(events_path+"?page_size=1", 200, token=owner_token)["data"]
assert ev["total"] == 2 and ev["items"][0]["to_status"] == "reserved"
assert set(ev["items"][0]) == {"from_status","to_status","created_at"}
assert expect(events_path+"?page=2&page_size=1", 200, token=owner_token)["data"]["items"][0]["from_status"] is None
assert expect(events_path+"?page=3&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(events_path+"?sort=oldest", 200, token=owner_token)["data"]["items"][0]["to_status"] == "draft"
assert expect(events_path+"?date_from=2026-01-02&date_to=2026-01-02", 200, token=owner_token)["data"]["total"] == 1
assert expect("/api/app/v1/orders/0123456789abcdef0123456789abcdef/status-events", 200, token=other_token)["data"]["total"] == 0
for bad in ("page=0","page_size=101","sort=bad","date_from=2026-02-30","buyer_id=1"):
    expect(events_path+"?"+bad, 422, "INVALID_REQUEST", token=owner_token)
line_base = "/api/app/v1/orders/70000000-0000-4000-8000-000000000001"
for part, fields in (("logistics", {"quantity":"1"}), ("after-sales", {"requested_quantity":"1","requested_amount":"12.50"})):
    line_path = line_base+"/"+part+"/901/items"
    expect(line_path, 401, "UNAUTHENTICATED")
    expect(line_path, 404, "NOT_FOUND", token=other_token)
    expect(line_base+"/"+part+"/902/items", 404, "NOT_FOUND", token=owner_token)
    expect(line_base+"/"+part+"/999/items", 404, "NOT_FOUND", token=owner_token)
    lines = expect(line_path+"?page_size=1", 200, token=owner_token)["data"]
    assert lines["total"] == 1 and lines["items"][0]["sku_name_snapshot"] == "CI Snapshot Item"
    assert set(lines["items"][0]) == {"order_item_id","sku_name_snapshot","created_at"} | set(fields)
    assert all(lines["items"][0][k] == v for k,v in fields.items())
    assert expect(line_path+"?page=2&page_size=1", 200, token=owner_token)["data"]["items"] == []
    expect(line_path+"?page=0", 422, "INVALID_REQUEST", token=owner_token)
    expect(line_path+"?buyer_id=1", 422, "INVALID_REQUEST", token=owner_token)
onboard = "/api/app/v1/merchant-onboarding/me"
expect(onboard, 401, "UNAUTHENTICATED")
ob = expect(onboard+"?page_size=1", 200, token=owner_token)["data"]
assert ob["total"] == "2" and ob["items"][0]["legal_name"] == "CI Applicant A2"
assert set(ob["items"][0]) == {"id","legal_name","merchant_kind","review_status","submitted_at","reviewed_at"}
assert ob["items"][0]["review_status"] == "approved"
assert expect(onboard+"?page=2&page_size=1", 200, token=owner_token)["data"]["items"][0]["legal_name"] == "CI Applicant A"
assert expect(onboard+"?page=3&page_size=1", 200, token=owner_token)["data"]["items"] == []
assert expect(onboard+"?sort=oldest", 200, token=owner_token)["data"]["items"][0]["legal_name"] == "CI Applicant A"
assert expect(onboard+"?date_from=2026-01-02&date_to=2026-01-02", 200, token=owner_token)["data"]["total"] == "1"
ob2=expect(onboard, 200, token=other_token)["data"]
assert ob2["total"] == "1" and ob2["items"][0]["legal_name"] == "CI Applicant B"
assert expect(onboard, 200, token=token_a)["data"]["total"] == "0"
for bad in ("page=0","page_size=101","sort=bad","date_from=2026-02-30","date_from=2026-02-01&date_to=2026-01-01","applicant_user_id=901","merchant_id=901"):
    expect(onboard+"?"+bad, 422, "INVALID_REQUEST", token=owner_token)
# C-issued credentials must not authenticate to the A portal.
status, _, result = request("/api/v1/auth/me", token=token_a)
assert status == 403, (status, result)

token_b = expect(login, 200, method="POST", body={"login": "ci-consumer-b", "password": password})["data"]["access_token"]

seed_out = subprocess.check_output(["php", os.path.join(os.path.dirname(__file__), "seed_order_history_http.php")], text=True).strip().splitlines()[-1]
apply_fixture = json.loads(seed_out)
with open(os.path.join(work, "after-sales-apply-fixture.json"), "w", encoding="ascii") as fixture_file:
    json.dump(apply_fixture, fixture_file)
apply_path = "/api/app/v1/orders/" + apply_fixture["apply_order"] + "/refund-requests"
apply_body = {
    "idempotency_key": "ci-apply-off",
    "reason_code": "quality",
    "buyer_explanation": "CI disabled gate",
    "items": [{"order_item_id": apply_fixture["apply_item_id"]}],
}
expect(apply_path, 503, "CAPABILITY_DISABLED", method="POST", body=apply_body, token=token_a)
expect(
    "/api/app/v1/orders/" + apply_fixture["apply_order"] + "/after-sales/1/withdraw",
    503,
    "CAPABILITY_DISABLED",
    method="POST",
    body={"idempotency_key": "ci-withdraw-off"},
    token=token_a,
)
expect(
    "/api/app/v1/orders/" + apply_fixture["apply_order"] + "/reviews/1/archive",
    503,
    "CAPABILITY_DISABLED",
    method="POST",
    token=token_a,
)
expect("/api/app/v1/invoices/1/cancel", 503, "CAPABILITY_DISABLED", method="POST", token=token_a)
expect(
    "/api/app/v1/tasks/1/submissions",
    503,
    "CAPABILITY_DISABLED",
    method="POST",
    body={"idempotency_key": "ci-task-off", "evidence_hash": "a" * 64},
    token=token_a,
)
expect(
    "/api/app/v1/orders/" + apply_fixture["apply_order"] + "/confirm-receipt",
    503,
    "CAPABILITY_DISABLED",
    method="POST",
    token=token_a,
)
invoice_apply_path = "/api/app/v1/orders/" + apply_fixture["apply_order"] + "/invoice-requests"
expect(
    invoice_apply_path,
    503,
    "CAPABILITY_DISABLED",
    method="POST",
    body={"idempotency_key": "ci-invoice-off", "invoice_kind": "electronic", "header_kind": "personal", "header_name": "CI"},
    token=token_a,
)
invoice_a = expect("/api/app/v1/invoices", 200, token=token_a)["data"]["items"][0]
invoice_b = expect("/api/app/v1/invoices", 200, token=token_b)["data"]["items"][0]
invoice_path_a = "/api/app/v1/invoices/" + invoice_a["id"]
invoice_path_b = "/api/app/v1/invoices/" + invoice_b["id"]
assert expect(invoice_path_a, 200, token=token_a)["data"]["record"] == invoice_a
assert expect(invoice_path_b, 200, token=token_b)["data"]["record"] == invoice_b
expect(invoice_path_a, 404, "NOT_FOUND", token=token_b)
expect(invoice_path_b, 404, "NOT_FOUND", token=token_a)
expect(invoice_path_a, 401, "UNAUTHENTICATED")
expect(invoice_path_a + "?buyer_id=1", 422, "INVALID_REQUEST", token=token_a)
order_a = "/api/app/v1/orders/" + "a" * 32
order_b = "/api/app/v1/orders/" + "b" * 32
for suffix in ("/after-sales", "/shipments"):
    own = expect(order_a + suffix, 200, token=token_a)["data"]
    assert own["total"] == 1 and len(own["items"]) == 1, (suffix, own)
    other = expect(order_b + suffix, 200, token=token_b)["data"]
    assert other["total"] == 1 and len(other["items"]) == 1, (suffix, other)
    expect(order_a + suffix, 404, "NOT_FOUND", token=token_b)
    expect(order_b + suffix, 404, "NOT_FOUND", token=token_a)
    assert expect(order_a + suffix + "?page=2&page_size=1", 200, token=token_a)["data"]["items"] == []
    assert expect(order_a + suffix + "?state=nonexistent", 200, token=token_a)["data"]["items"] == []

identity_b = expect(me, 200, token=token_b)["data"]
assert identity_a["public_id"] != identity_b["public_id"], (identity_a, identity_b)

addresses = "/api/app/v1/addresses"
assert expect(addresses, 200, token=token_a)["data"] == {"items": [], "truncated": False, "page": 1, "page_size": 100, "total": 0}
expect(addresses + "?user_id=1", 422, "INVALID_REQUEST", token=token_a)
address_body = {
    "recipient_name": "Consumer A",
    "recipient_phone": "+8613800000000",
    "country_code": "cn",
    "province_name": "Beijing",
    "city_name": "Beijing",
    "district_name": "Haidian",
    "street_address": "1 Test Road",
    "postal_code": "100000",
    "address_label": "home",
    "is_default": True,
}
expect(addresses, 422, "INVALID_REQUEST", method="POST", body={**address_body, "user_id": "2"}, token=token_a)
expect(addresses, 422, "INVALID_REQUEST", method="POST", body={**address_body, "recipient_phone": "bad phone!"}, token=token_a)
created_address = expect(addresses, 201, method="POST", body=address_body, token=token_a)["data"]["record"]
address_id = created_address["id"]
assert isinstance(address_id, str) and created_address["is_default"] is True
second_address = {**address_body, "street_address": "2 Test Road", "is_default": False}
second_id = expect(addresses, 201, method="POST", body=second_address, token=token_a)["data"]["record"]["id"]
listed = expect(addresses, 200, token=token_a)["data"]["items"]
assert len(listed) == 2 and sum(item["is_default"] for item in listed) == 1
address_page1 = expect(addresses+"?page=1&page_size=1", 200, token=token_a)["data"]
address_page2 = expect(addresses+"?page=2&page_size=1", 200, token=token_a)["data"]
assert address_page1["total"] == address_page2["total"] == 2
assert address_page1["truncated"] is True and address_page2["truncated"] is False
assert address_page1["items"][0]["id"] == second_id and address_page2["items"][0]["id"] == address_id
assert expect(addresses+"?page=3&page_size=1", 200, token=token_a)["data"]["items"] == []
assert expect(addresses+"?page_size=1", 200, token=token_b)["data"]["total"] == 0
for bad in ("page=0","page=1000001","page_size=101","page_size%5B%5D=1","sort=bad"):
    expect(addresses+"?"+bad, 422, "INVALID_REQUEST", token=token_a)

assert expect(addresses, 200, token=token_b)["data"]["items"] == []
expect(f"{addresses}/{address_id}", 404, "NOT_FOUND", method="PATCH", body={"street_address": "Intrusion"}, token=token_b)
expect(f"{addresses}/{address_id}", 404, "NOT_FOUND", method="DELETE", token=token_b)
updated = expect(f"{addresses}/{address_id}", 200, method="PATCH", body={"address_label": None, "street_address": "3 Updated Road"}, token=token_a)["data"]["record"]
assert updated["street_address"] == "3 Updated Road" and updated["address_label"] is None
expect(f"{addresses}/{second_id}/default", 200, method="POST", token=token_a)
listed = expect(addresses, 200, token=token_a)["data"]["items"]
assert sum(item["is_default"] for item in listed) == 1
with ThreadPoolExecutor(max_workers=2) as pool:
    concurrent_defaults = [
        pool.submit(request, f"{addresses}/{address_id}/default", "POST", None, token_a, "http://127.0.0.1:18763"),
        pool.submit(request, f"{addresses}/{second_id}/default", "POST", None, token_a, "http://127.0.0.1:18764"),
    ]
for result in (future.result(timeout=10) for future in concurrent_defaults):
    assert result[0] == 200 and result[1].get("Cache-Control") == "no-store", result
listed = expect(addresses, 200, token=token_a)["data"]["items"]
assert sum(item["is_default"] for item in listed) == 1
first_was_default = next(item["is_default"] for item in listed if item["id"] == address_id)
expect(f"{addresses}/{second_id}", 200, method="DELETE", token=token_a)
listed = expect(addresses, 200, token=token_a)["data"]["items"]
assert len(listed) == 1 and listed[0]["is_default"] is first_was_default
expect(f"{addresses}/{address_id}", 200, method="DELETE", token=token_a)
assert expect(addresses, 200, token=token_a)["data"]["items"] == []

expect(me, 401, "UNAUTHENTICATED", token="d" * 64)
expect(me, 401, "UNAUTHENTICATED", token="e" * 64)
expect(logout, 422, "INVALID_REQUEST", method="POST", body={"role": "admin"}, token=token_a)
revoke = "/api/app/v1/account/sessions/revoke-others"
expect(revoke, 401, "UNAUTHENTICATED", method="POST")
expect(revoke, 422, "INVALID_REQUEST", method="POST", body={"user_id": "1"}, token=token_a)
assert expect(revoke, 200, method="POST", token=token_a)["data"]["revoked_count"] >= 1
expect(me, 401, "UNAUTHENTICATED", token=token_a_concurrent)
expect(me, 200, token=token_a)
expect(me, 200, token=token_b)
assert expect(revoke, 200, method="POST", token=token_a)["data"]["revoked_count"] == 0
expect(logout, 200, method="POST", token=token_a)
expect(me, 401, "UNAUTHENTICATED", token=token_a)
expect(me, 401, "UNAUTHENTICATED", token=token_a_concurrent)
expect(logout, 401, "UNAUTHENTICATED", method="POST", token=token_a_concurrent)
expect(logout, 401, "UNAUTHENTICATED", method="POST", token=token_a)

for _ in range(5):
    expect(login, 401, "INVALID_CREDENTIALS", method="POST", body={"login": "ci-auth-admin", "password": "WrongPassword!42"})
expect(login, 401, "INVALID_CREDENTIALS", method="POST", body={"login": "ci-auth-admin", "password": "KnownPassword!42"})
expect(login, 429, "RATE_LIMITED", method="POST", body={"login": "no-such-ci-account", "password": password})
expect(register, 429, "RATE_LIMITED", method="POST", body={"login": "ci-register-rate", "password": password})

with open(os.path.join(work, "consumer-token.txt"), "w", encoding="ascii") as token_file:
    token_file.write(token_a)
print(f"C-03 address + C-01B real HTTP assertions passed ({http_requests} requests): user-scoped address CRUD/defaults, two users, role/ID injection rejection, account auth, concurrent sessions, cross-portal rejection, disabled/expired/revoked sessions, lockout and IP throttles")
