"""Own voucher account / draft intent HTTP checks. Requires CONSUMER_VOUCHERS_ENABLED=1."""
import json
import os
import sys
import urllib.error
import urllib.request

base = os.environ.get("CONSUMER_API_BASE_URL", "http://127.0.0.1:18763")
work = sys.argv[1]
known = "KnownPassword!42"
registered = "StrongPass!42"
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


login = "/api/app/v1/auth/login"
owner = expect(login, 200, method="POST", body={"login": "ci-order-owner", "password": known})["data"]["access_token"]
other = expect(login, 200, method="POST", body={"login": "ci-order-other", "password": known})["data"]["access_token"]
missing = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": registered})["data"]["access_token"]

account = "/api/app/v1/vouchers/account"
intents = "/api/app/v1/vouchers/intents"

expect(account, 401, "UNAUTHENTICATED")
expect(account + "?user_id=1", 422, "INVALID_REQUEST", token=owner)
expect(account, 404, "NOT_FOUND", token=missing)

row = expect(account, 200, token=owner)["data"]
assert set(row) == {"balance_units", "created_at"}
assert row["balance_units"] == "0"

other_row = expect(account, 200, token=other)["data"]
assert other_row["balance_units"] == "0"

listed = expect(intents, 200, token=owner)["data"]
assert listed["total"] == "1"
assert listed["items"][0]["state"] == "draft"
assert listed["items"][0]["planned_units"] == "11"
assert set(listed["items"][0]) == {"id", "event_kind", "planned_units", "state", "created_at"}
assert expect(intents, 200, token=other)["data"]["total"] == "0"
expect(intents + "?page=0", 422, "INVALID_REQUEST", token=owner)

print(f"C-06 voucher account HTTP assertions passed ({http_requests} requests)")
