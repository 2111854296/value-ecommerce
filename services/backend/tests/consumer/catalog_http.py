"""Real C02 HTTP assertions against isolated MySQL 5.7, never log image bytes."""
import hashlib
import json
import os
import pathlib
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = "http://127.0.0.1:18765/api/app/v1/"
count = 0

def req(path, expected=200, **query):
    global count
    url = BASE + path + ("?" + urllib.parse.urlencode(query) if query else "")
    try:
        response = urllib.request.urlopen(url, timeout=10)
    except urllib.error.HTTPError as exc:
        response = exc
    with response as r:
        assert r.status == expected, (path, r.status, expected)
        assert r.headers.get("Cache-Control") == "no-store", path
        raw = r.read()
        count += 1
        if expected == 200 and path.endswith("/cover"):
            assert r.headers.get("Content-Type") == "image/png"
            assert r.headers.get("X-Content-Type-Options") == "nosniff"
            assert r.headers.get("Cross-Origin-Resource-Policy") == "same-origin"
            assert int(r.headers.get("Content-Length")) == len(raw)
            return hashlib.sha256(raw).hexdigest()
        body = json.loads(raw)
        if expected == 200:
            return body["data"]
        assert body["code"] == {404:"NOT_FOUND",422:"INVALID_REQUEST",503:"CAPABILITY_DISABLED"}[expected], path
        return body

merchant = "catalog-ci-merchant"
product = "994001"
if sys.argv[1] == "enabled":
    reviews = req("products/" + product + "/reviews")
    assert reviews["items"] == [] and reviews["total"] == 0
    assert req("products/" + product + "/reviews", page=2, page_size=1)["items"] == []
    req("products/" + product + "/reviews", 422, page_size=101)
    req("products/" + product + "/reviews", 422, buyer_id=1)
    req("products/994002/reviews", 404)
    assert req("search", keyword="%_!")["items"][0]["id"] == product
    assert req("search", keyword="CI", page=2, page_size=1)["page"] == 2
    req("search", 422)
    req("search", 422, keyword=" ")
    req("search", 422, keyword="CI", merchant_id=994001)
    listing = req("products", merchant_public_id=merchant)
    assert listing["total"] == "2"
    assert [row["id"] for row in listing["items"]] == ["994010", product]
    assert req("products", merchant_public_id=merchant, page=2, page_size=1)["items"][0]["id"] == product
    assert req("products", merchant_public_id=merchant, page=3, page_size=1)["items"] == []
    assert req("products", keyword="%_!")["items"][0]["id"] == product
    detail = req("products/" + product)
    assert detail["min_price"] == "12.34"
    assert detail["max_price"] == "999999999999.99"
    assert [sku["id"] for sku in detail["skus"]] == [product, "994013"]
    assert not {"cost_price","merchant_id","cover_key"} & set(detail)
    assert detail["cover_url"] == "/api/app/v1/products/994001/cover"
    fixture = pathlib.Path(os.environ["VALUE_CATALOG_IMAGE_ROOT"]) / ("a"*32 + ".png")
    assert req("products/994001/cover") == hashlib.sha256(fixture.read_bytes()).hexdigest()
    for hidden in ["994002","994003","994004","994005","994006","994007","994008","994009","994011","994012","994014"]:
        req("products/" + hidden, 404)
    req("products/994009/cover", 404)
    req("products/994010/cover", 404)
    req("products/18446744073709551616", 422)
    for invalid in [{"page":0},{"page_size":101},{"merchant_id":994001},{"object_key":"private"},{"category_id":"18446744073709551616"}]:
        req("products",422,**invalid)
    req("products/994001/cover",422,object_key="private")
    categories = req("categories",merchant_public_id=merchant)
    assert categories["total"] == "1" and categories["items"][0]["product_count"] == "2"
    assert req("merchants",merchant_public_id=merchant)["total"] == "1"
    assert req("merchants/"+merchant)["product_count"] == "2"
    assert req("stores",merchant_public_id=merchant)["total"] == "1"
    assert req("stores/994001")["merchant_public_id"] == merchant
    assert req("products",store_id="994001",category_id="994001",merchant_public_id=merchant)["total"] == "2"
    req("stores/994002",404)
    req("merchants/catalog-ci-draft",404)
elif sys.argv[1] == "revoked":
    req("products/994001",404)
    req("products/994001/cover",404)
    assert req("products",merchant_public_id=merchant)["total"] == "0"
    assert req("categories",merchant_public_id=merchant)["total"] == "0"
    req("merchants/"+merchant,404)
    req("stores/994001",404)
else:
    raise ValueError("Unknown mode")
print(f"C02 {sys.argv[1]}: {count} real HTTP requests passed")
