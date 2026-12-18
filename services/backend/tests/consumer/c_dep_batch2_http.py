"""C-DEP batch2 HTTP: local-life read, video playback resolve, invoice cancel vs issued mutex.
Requires CONSUMER_LOCAL_LIFE_ENABLED / CONSUMER_VIDEO_PLAYBACK_ENABLED / CONSUMER_INVOICE_CANCEL_ENABLED and seed fixtures.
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


login = "/api/app/v1/auth/login"
owner = expect(login, 200, method="POST", body={"login": "ci-order-owner", "password": known})["data"]["access_token"]

# local-life
cats = expect("/api/app/v1/local-life/categories", 200)["data"]
assert cats["distance_policy_confirmed"] is False
assert any(item.get("id") == "ci-life" for item in cats["items"])
services = expect("/api/app/v1/local-life/services?page=1&page_size=20", 200)["data"]
assert services["total"] >= 1
assert services["items"][0]["distance_m"] is None
assert services["items"][0]["action"]["available"] is False
public_id = services["items"][0]["public_id"]
detail = expect("/api/app/v1/local-life/services/" + public_id, 200)["data"]
assert detail["public_id"] == public_id
assert detail["distance_m"] is None
expect("/api/app/v1/local-life/services/not-a-real-service-id", 404, "NOT_FOUND")
expect("/api/app/v1/local-life/services?page=0", 422, "INVALID_REQUEST")

# video playback
play = expect("/api/app/v1/videos/901/playback", 200)["data"]
assert play["available"] is True
assert play["signed_url"] is None
assert play["media_channel_verified"] is False
assert play["reward_eligible"] is False
assert play["object_key"] == "ci/videos/901.mp4"
expect("/api/app/v1/videos/902/playback", 409, "PLAYBACK_UNAVAILABLE")
expect("/api/app/v1/videos/999999/playback", 404, "NOT_FOUND")
expect("/api/app/v1/videos/901/playback?x=1", 422, "INVALID_REQUEST")

# invoice cancel mutex with issued invoice (separate seed row) + draft cancel via OrderInvoiceService
listed = expect("/api/app/v1/invoices?page=1&page_size=50", 200, token=owner)["data"]
issued = [item for item in listed["items"] if item.get("state") == "issued"]
assert issued, listed
issued_id = issued[0]["id"]
expect("/api/app/v1/invoices/" + issued_id + "/cancel", 409, "INVALID_STATE", method="POST", token=owner)

drafts = [item for item in listed["items"] if item.get("state") == "draft"]
assert drafts, listed
draft_id = drafts[0]["id"]
cancelled = expect("/api/app/v1/invoices/" + draft_id + "/cancel", 200, method="POST", token=owner)["data"]["record"]
assert cancelled["state"] == "cancelled"
replay = expect("/api/app/v1/invoices/" + draft_id + "/cancel", 200, method="POST", token=owner)["data"]["record"]
assert replay["state"] == "cancelled"

print(f"C-DEP batch2 HTTP assertions passed ({http_requests} requests)")
