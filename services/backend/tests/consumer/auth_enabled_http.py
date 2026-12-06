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

# C-issued credentials must not authenticate to the A portal.
status, _, result = request("/api/v1/auth/me", token=token_a)
assert status == 403, (status, result)

token_b = expect(login, 200, method="POST", body={"login": "ci-consumer-b", "password": password})["data"]["access_token"]
identity_b = expect(me, 200, token=token_b)["data"]
assert identity_a["public_id"] != identity_b["public_id"], (identity_a, identity_b)

expect(me, 401, "UNAUTHENTICATED", token="d" * 64)
expect(me, 401, "UNAUTHENTICATED", token="e" * 64)
expect(logout, 422, "INVALID_REQUEST", method="POST", body={"role": "admin"}, token=token_a)
expect(logout, 200, method="POST", token=token_a)
expect(me, 401, "UNAUTHENTICATED", token=token_a)
expect(me, 200, token=token_a_concurrent)
expect(logout, 200, method="POST", token=token_a_concurrent)
expect(logout, 401, "UNAUTHENTICATED", method="POST", token=token_a)

for _ in range(5):
    expect(login, 401, "INVALID_CREDENTIALS", method="POST", body={"login": "ci-auth-admin", "password": "WrongPassword!42"})
expect(login, 401, "INVALID_CREDENTIALS", method="POST", body={"login": "ci-auth-admin", "password": "KnownPassword!42"})
expect(login, 429, "RATE_LIMITED", method="POST", body={"login": "no-such-ci-account", "password": password})
expect(register, 429, "RATE_LIMITED", method="POST", body={"login": "ci-register-rate", "password": password})

with open(os.path.join(work, "consumer-token.txt"), "w", encoding="ascii") as token_file:
    token_file.write(token_a)
print(f"C-01B real HTTP assertions passed ({http_requests} requests): self-registration, input/role validation, two users, concurrent sessions, cross-portal rejection, disabled/expired/revoked sessions, lockout, logout and IP throttles")
