"""Buyer task evidence submit HTTP checks. Requires CONSUMER_TASK_SUBMIT_ENABLED=1."""
import json
import os
import subprocess
import sys
import urllib.error
import urllib.request

base = os.environ.get("CONSUMER_API_BASE_URL", "http://127.0.0.1:18763")
work = sys.argv[1]
password = "StrongPass!42"
http_requests = 0
evidence = "a" * 64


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


seed_out = subprocess.check_output(
    ["php", os.path.join(os.path.dirname(__file__), "seed_task_submit_http.php")],
    text=True,
).strip().splitlines()[-1]
fixture = json.loads(seed_out)
published = str(fixture["published_task_id"])
draft = str(fixture["draft_task_id"])

login = "/api/app/v1/auth/login"
token_a = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": password})["data"]["access_token"]

path = "/api/app/v1/tasks/" + published + "/submissions"
draft_path = "/api/app/v1/tasks/" + draft + "/submissions"
body = {"idempotency_key": "ci-task-1", "evidence_hash": evidence}

expect(path, 401, "UNAUTHENTICATED", method="POST", body=body)
expect(path + "?buyer_id=1", 422, "INVALID_REQUEST", method="POST", body=body, token=token_a)
expect(path, 422, "INVALID_REQUEST", method="POST", body={**body, "evidence_hash": "zz"}, token=token_a)
expect(draft_path, 404, "NOT_FOUND", method="POST", body=body, token=token_a)

created = expect(path, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert created["task_id"] == published
assert created["state"] == "unverified"
assert set(created) == {"id", "task_id", "state", "created_at"}
assert "evidence_hash" not in created

replay = expect(path, 200, method="POST", body=body, token=token_a)["data"]["record"]
assert replay == created
expect(path, 409, "IDEMPOTENCY_CONFLICT", method="POST", body={**body, "evidence_hash": "b" * 64}, token=token_a)

listed = expect("/api/app/v1/tasks/submissions", 200, token=token_a)["data"]
assert any(item["id"] == created["id"] for item in listed["items"])

detail = expect("/api/app/v1/tasks/" + published, 200, token=token_a)["data"]
assert detail["own_submission"]["id"] == created["id"]
assert detail["own_submission"]["state"] == "unverified"
assert "evidence_hash" not in detail["own_submission"]

print(f"C-07 task submit HTTP assertions passed ({http_requests} requests)")
