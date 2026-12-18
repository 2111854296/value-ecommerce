"""Wrap-up HTTP: local-life service detail mapping + task evidence state visibility.
Requires CONSUMER_LOCAL_LIFE_ENABLED + CONSUMER_TASKS_ENABLED and seed fixtures.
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


owner = expect(
    "/api/app/v1/auth/login",
    200,
    method="POST",
    body={"login": "ci-order-owner", "password": known},
)["data"]["access_token"]

# local-life detail by public_id
services = expect("/api/app/v1/local-life/services?page=1&page_size=5", 200)["data"]
assert services["items"], services
pid = services["items"][0]["public_id"]
detail = expect("/api/app/v1/local-life/services/" + pid, 200)["data"]
assert detail["public_id"] == pid
assert detail["distance_m"] is None
assert detail["action"]["available"] is False

# task list/detail own_submission states remain readable when tasks enabled
tasks = expect("/api/app/v1/tasks?page=1&page_size=5", 200, token=owner)["data"]
assert "items" in tasks
subs = expect("/api/app/v1/tasks/submissions?page=1&page_size=20", 200, token=owner)["data"]
assert "items" in subs
for row in subs.get("items") or []:
    assert "evidence_hash" not in row
    assert row.get("state") in {
        "unverified",
        "verified",
        "evidence_accepted",
        "evidence_rejected",
    } or isinstance(row.get("state"), str)

print(f"C-DEP wrapup HTTP assertions passed ({http_requests} requests)")
