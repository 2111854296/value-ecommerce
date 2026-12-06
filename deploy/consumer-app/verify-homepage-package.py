#!/usr/bin/env python3
"""Validate a built uni-app release before publishing it at the site root."""
import pathlib
import re
import sys

root = pathlib.Path(sys.argv[1])
revision = sys.argv[2]
prefix = f"/consumer-app/releases/{revision}/"
index = root / "index.html"
assert index.is_file() and not index.is_symlink(), "built index.html missing or unsafe"
html = index.read_text(encoding="utf-8")
assert "价值电商" in html, "expected app title marker is missing"
refs = re.findall(r'(?:src|href)="([^"]+)"', html)
assets = [ref for ref in refs if ref.endswith((".js", ".css"))]
assert assets and all(ref.startswith(prefix) for ref in assets), "index assets must use the unique release path"
for ref in assets:
    relative = ref[len(prefix):].split("?", 1)[0]
    path = root / relative
    assert path.is_file() and not path.is_symlink(), f"missing or unsafe referenced asset: {relative}"
icons = list((root / "static/icons").glob("*.svg"))
assert icons and all(p.is_file() and not p.is_symlink() for p in icons), "built SVG icon assets missing or unsafe"
all_files = list(root.rglob("*"))
assert not any(p.is_symlink() for p in all_files), "release must not contain symlinks"
assert (root / "static/demo/apple.jpg").is_file(), "built bundled image assets missing"
print(f"H5 package valid: {len(all_files)} entries, {len(assets)} indexed assets, {len(icons)} SVG icons, release path isolated")
