"""Check the consumer route contract without requiring a database."""
import json
import pathlib
import re

root = pathlib.Path(__file__).resolve().parents[4]
route = (root / "services/backend/src/route/consumer.php").read_text(encoding="utf-8")
spec = json.loads((root / "services/backend/contracts/consumer-app.openapi.json").read_text(encoding="utf-8"))
methods = {"get", "post", "patch", "delete", "put"}
routes = set()
for method, path in re.findall(r"Route::(get|post|patch|delete|put)\('([^']+)'", route):
    path = "/" + re.sub(r":([a-z_]+)", r"{\1}", path)
    if path.startswith("/api/app/v1/"):
        routes.add((method, path))

def resolve(value):
    seen = set()
    while isinstance(value, dict) and "$ref" in value:
        ref = value["$ref"]
        if not ref.startswith("#/") or ref in seen:
            raise AssertionError("Invalid reference: " + ref)
        seen.add(ref)
        value = spec
        for key in ref[2:].split("/"):
            value = value[key.replace("~1", "/").replace("~0", "~")]
    return value

operations = {(method, path): op for path, item in spec["paths"].items()
              for method, op in item.items() if method in methods}
assert routes == set(operations), (
    "Undocumented routes", sorted(routes - set(operations)),
    "Unimplemented operations", sorted(set(operations) - routes))
ids = set()
schemes = set(spec.get("components", {}).get("securitySchemes", {}))
protected = re.compile(
    r"^/api/app/v1/(addresses|orders|account|contribution|chat|messages|profile|tasks|favorites|cart|invoices|membership|after-sales-records|payment-observations|browsing-history|store-favorites|support)(/|$)"
)
for (method, path), op in operations.items():
    operation_id = op.get("operationId")
    assert operation_id and operation_id not in ids, ("Duplicate or missing operationId", method, path)
    ids.add(operation_id)
    params = [resolve(p) for p in spec["paths"][path].get("parameters", []) + op.get("parameters", [])]
    for name in re.findall(r"\{([^}]+)\}", path):
        assert any(p.get("in") == "path" and p.get("name") == name and p.get("required") for p in params), (path, name)
    security = op.get("security", spec.get("security", []))
    for requirement in security:
        assert set(requirement) <= schemes, ("Unknown security scheme", path, requirement)
    if protected.match(path):
        assert any("consumerBearer" in requirement for requirement in security), ("Missing consumer authentication", path)
print(f"Consumer contract audit: {len(operations)} routes, unique IDs, path parameters and security passed")
