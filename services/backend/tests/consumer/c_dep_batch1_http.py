"""C-DEP batch1 HTTP: browsing history, store favorites, support tickets, notification preferences.
Requires gates ON and seed_auth batch1 rows (032 tables).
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
ORDER = "70000000000040008000000000000003"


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

# browsing history
expect("/api/app/v1/browsing-history", 401, "UNAUTHENTICATED")
list_bh = expect("/api/app/v1/browsing-history?page=1&page_size=20", 200, token=owner)["data"]
assert list_bh["total"] >= 1 and list_bh["items"][0]["history_id"]
hid = list_bh["items"][0]["history_id"]
record = expect(
    "/api/app/v1/browsing-history",
    200,
    method="POST",
    body={"merchant_id": "901", "product_id": "901"},
    token=owner,
)["data"]
assert record["history_id"]
remove = expect(
    "/api/app/v1/browsing-history/remove",
    200,
    method="POST",
    body={"history_ids": [hid]},
    token=owner,
)["data"]
assert hid in remove["deleted_ids"]

# store favorites
sf = expect("/api/app/v1/store-favorites", 200, token=owner)["data"]
assert sf["total"] >= 1
fav_id = sf["items"][0]["favorite_id"]
toggle = expect(
    "/api/app/v1/store-favorites/toggle",
    200,
    method="POST",
    body={"store_id": "901", "merchant_id": "901", "favorited": False},
    token=owner,
)["data"]
assert toggle["confirmed"] is True and toggle["favorited"] is False
expect(
    "/api/app/v1/store-favorites/toggle",
    200,
    method="POST",
    body={"store_id": "901", "merchant_id": "901", "favorited": True},
    token=owner,
)
expect(
    "/api/app/v1/store-favorites/remove",
    200,
    method="POST",
    body={"favorite_ids": [fav_id]},
    token=owner,
)

# support tickets
expect("/api/app/v1/support/tickets", 200, token=owner)
created = expect(
    "/api/app/v1/support/tickets",
    200,
    method="POST",
    body={
        "order_public_id": ORDER,
        "ticket_key": "ci-batch1-ticket",
        "category_code": "after_sales",
        "subject": "CI batch1 support",
    },
    token=owner,
)["data"]
public_id = created["public_id"]
detail = expect(f"/api/app/v1/support/tickets/{public_id}", 200, token=owner)["data"]
assert detail["public_id"] == public_id
posts = expect(f"/api/app/v1/support/tickets/{public_id}/posts", 200, token=owner)["data"]
assert "items" in posts
expect(f"/api/app/v1/support/tickets/{public_id}", 404, "NOT_FOUND", token=other)

# notification preferences
prefs = expect("/api/app/v1/account/notification-preferences", 200, token=owner)["data"]
assert any(p.get("topic_code") == "order" for p in prefs.get("items", []))
updated = expect(
    "/api/app/v1/account/notification-preferences",
    200,
    method="PATCH",
    body={"channel_kind": "in_app", "topic_code": "promo", "enabled": False},
    token=owner,
)["data"]
assert updated["topic_code"] == "promo" and updated["enabled"] is False

print(f"C-DEP batch1 HTTP assertions passed ({http_requests} requests)")