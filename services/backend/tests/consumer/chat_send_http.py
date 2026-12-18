"""Member chat send HTTP checks. Requires CONSUMER_CHAT_SEND_ENABLED=1.
Uses seed_auth conversation ci-chat-owner between owner and other.
"""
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
outsider = expect(login, 200, method="POST", body={"login": "ci-consumer-a", "password": registered})["data"]["access_token"]

path = "/api/app/v1/chat/sessions/ci-chat-owner/messages"
unknown = "/api/app/v1/chat/sessions/unknown-chat/messages"
body = {"idempotency_key": "ci-chat-send-1", "body_text": "CI member send"}

expect(path, 401, "UNAUTHENTICATED", method="POST", body=body)
expect(path + "?user_id=1", 422, "INVALID_REQUEST", method="POST", body=body, token=owner)
expect(path, 422, "INVALID_REQUEST", method="POST", body={"idempotency_key": "ci-chat-send-1"}, token=owner)
expect(path, 422, "INVALID_REQUEST", method="POST", body={**body, "note": "x"}, token=owner)
expect(unknown, 404, "NOT_FOUND", method="POST", body=body, token=owner)
expect(path, 404, "NOT_FOUND", method="POST", body=body, token=outsider)

created = expect(path, 200, method="POST", body=body, token=owner)["data"]
assert set(created) == {"public_id", "created_at"}
assert created["created_at"].endswith("Z")
assert len(created["public_id"]) == 36

replay = expect(path, 200, method="POST", body=body, token=owner)["data"]
assert replay == created
expect(path, 409, "IDEMPOTENCY_CONFLICT", method="POST", body={**body, "body_text": "changed"}, token=owner)
expect(path, 422, "INVALID_REQUEST", method="POST", body={"idempotency_key": "ci-chat-long", "body_text": "x" * 4001}, token=owner)

# Peer unread increases; sender unread for private messages stays scoped.
unread_other = expect("/api/app/v1/messages/unread-count", 200, token=other)["data"]
assert int(unread_other["private_messages"]) >= 1

hist = expect(path + "?page_size=5", 200, token=other)["data"]
assert any(item["public_id"] == created["public_id"] and item["body_text"] == "CI member send" for item in hist["items"])

print(f"C-08 chat send HTTP assertions passed ({http_requests} requests)")
