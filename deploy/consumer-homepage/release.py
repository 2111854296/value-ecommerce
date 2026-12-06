#!/usr/bin/env python3
"""Verify and publish the uni-app H5 preview under /h5/."""
from __future__ import annotations

import hashlib
import html.parser
import os
import pathlib
import re
import shutil
import stat
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

H5_BASE = "/h5/"


def fail(message: str) -> None:
    raise RuntimeError(message)


def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def collect(root: pathlib.Path) -> dict[str, bytes]:
    if root.is_symlink():
        fail("build directory is a symlink")
    root = root.resolve(strict=True)
    if not root.is_dir():
        fail("build directory missing")
    files: dict[str, bytes] = {}
    for path in sorted(root.rglob("*")):
        if path.is_symlink():
            fail("symlink in H5 build")
        if path.is_dir():
            continue
        rel = path.relative_to(root).as_posix()
        pure = pathlib.PurePosixPath(rel)
        if pure.is_absolute() or ".." in pure.parts or rel == "admin" or rel.startswith("admin/"):
            fail("unsafe or reserved build path")
        if not path.is_file():
            fail("non-regular build entry")
        files[rel] = path.read_bytes()
    if "index.html" not in files or not files["index.html"]:
        fail("H5 entrypoint missing")
    if not any(name.startswith("assets/") and name.endswith(".js") for name in files):
        fail("H5 JavaScript bundle missing")
    if not any("pages-home-home" in name for name in files):
        fail("consumer home route chunk missing")
    if not any("pages-account-account" in name for name in files):
        fail("B8 account route chunk missing")
    if not any(name.startswith("static/demo/") for name in files):
        fail("demo media missing")

    class References(html.parser.HTMLParser):
        def __init__(self) -> None:
            super().__init__()
            self.paths: list[str] = []

        def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
            for key, value in attrs:
                if key in ("src", "href") and value and value.startswith("/"):
                    url_path = urllib.parse.urlsplit(value).path
                    if not url_path.startswith(H5_BASE):
                        fail("H5 entrypoint resource is outside /h5/")
                    path = url_path[len(H5_BASE):]
                    if path:
                        self.paths.append(path)

    parser = References()
    parser.feed(files["index.html"].decode("utf-8"))
    if not parser.paths or any(path not in files for path in parser.paths):
        fail("H5 entrypoint references a missing local resource")
    return files


def verify(root: pathlib.Path) -> dict[str, bytes]:
    files = collect(root)
    print(f"H5 package verified: {len(files)} files; index SHA256 {sha(files['index.html'])}")
    return files


def owned_regular(path: pathlib.Path, uid: int) -> bytes:
    st = path.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid != uid or st.st_mode & 0o022:
        fail("unsafe file ownership or permissions")
    return path.read_bytes()


def atomic_write(path: pathlib.Path, data: bytes, mode: int = 0o644) -> None:
    fd, temporary = tempfile.mkstemp(prefix=".consumer-h5-", dir=path.parent)
    try:
        with os.fdopen(fd, "wb") as stream:
            stream.write(data)
            stream.flush()
            os.fsync(stream.fileno())
        os.chmod(temporary, mode)
        os.replace(temporary, path)
    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)


def request(url: str, host: str = "b.aikissgo.com") -> tuple[int, bytes]:
    req = urllib.request.Request(url, headers={"Host": host, "User-Agent": "value-ecommerce-release-check/1"})
    try:
        with urllib.request.urlopen(req, timeout=15) as response:
            return response.status, response.read()
    except urllib.error.HTTPError as error:
        return error.code, error.read()


def install(root: pathlib.Path, revision: str, base: pathlib.Path) -> None:
    files = verify(root)
    uid = os.getuid()
    if base.is_symlink():
        fail("managed site directory is a symlink")
    base = base.resolve(strict=True)
    site = base / "site"
    destination = site / "h5"
    if base.is_symlink() or not base.is_dir() or base.stat().st_uid != uid:
        fail("managed site directory owner/type mismatch")
    owned_regular(base / ".value-ecommerce-managed", uid)
    if site.is_symlink() or not site.is_dir() or site.stat().st_uid != uid:
        fail("site root owner/type mismatch")
    if destination.is_symlink():
        fail("/h5/ deployment path is a symlink")
    marker = base / ".consumer-h5-managed"
    if destination.exists():
        if not destination.is_dir() or destination.stat().st_uid != uid or not marker.exists():
            fail("/h5/ already exists without this project's ownership marker")
    elif marker.exists():
        if marker.is_symlink():
            fail("unsafe /h5/ ownership marker")
        owned_regular(marker, uid)
        destination.mkdir(mode=0o755)
    else:
        destination.mkdir(mode=0o755)
        atomic_write(marker, b"Value Ecommerce consumer H5 preview\n")
    if marker.is_symlink():
        fail("unsafe /h5/ ownership marker")
    owned_regular(marker, uid)

    old_index = destination / "index.html"
    had_previous = old_index.exists()
    if old_index.is_symlink():
        fail("existing /h5/index.html is a symlink")
    old_bytes = owned_regular(old_index, uid) if had_previous else b""
    old_home = owned_regular(site / "index.html", uid)
    private = base / "private"
    if private.exists() and (private.is_symlink() or not private.is_dir() or private.stat().st_uid != uid):
        fail("private backup directory unsafe")
    private.mkdir(mode=0o700, exist_ok=True)
    os.chmod(private, 0o700)
    backup = private / f"consumer-h5-before-{revision[:12]}.html"
    present_record = private / f"consumer-h5-before-{revision[:12]}.present"
    if backup.exists():
        owned_regular(backup, uid)
        if owned_regular(present_record, uid) not in (b"yes\n", b"no\n"):
            fail("invalid /h5/ backup record")
    else:
        atomic_write(backup, old_bytes, 0o600)
        atomic_write(present_record, b"yes\n" if had_previous else b"no\n", 0o600)

    # Install new hashed assets first. Never overwrite a different existing path.
    for rel, data in files.items():
        if rel == "index.html":
            continue
        target = destination / pathlib.PurePosixPath(rel)
        parent = target.parent
        cursor = destination
        for part in pathlib.PurePosixPath(rel).parts[:-1]:
            cursor = cursor / part
            if cursor.exists() or cursor.is_symlink():
                if cursor.is_symlink() or not cursor.is_dir() or cursor.stat().st_uid != uid:
                    fail("unsafe asset directory")
            else:
                cursor.mkdir(mode=0o755)
        if target.exists() or target.is_symlink():
            if target.is_symlink() or owned_regular(target, uid) != data:
                fail("asset path collision; no site files changed")
        else:
            atomic_write(target, data)

    try:
        atomic_write(old_index, files["index.html"])
        for rel, expected in files.items():
            local_path = H5_BASE + ("" if rel == "index.html" else urllib.parse.quote(rel, safe="/._-"))
            status, actual = request("http://127.0.0.1:8080" + local_path)
            if status != 200 or actual != expected:
                fail("origin content check failed for " + rel)
        status, actual = request("http://127.0.0.1:8080" + H5_BASE)
        if status != 200 or actual != files["index.html"]:
            fail("origin /h5/ directory entry check failed")
        status, actual = request("http://127.0.0.1:8080/")
        if status != 200 or actual != old_home:
            fail("existing root homepage changed")
    except BaseException:
        if had_previous:
            atomic_write(old_index, old_bytes)
        else:
            old_index.unlink(missing_ok=True)
        raise
    print(f"Origin /h5/ preview installed from {revision}; {len(files)} files verified; root homepage, /admin/ and Nginx configuration untouched")


def rollback(revision: str, deployed_index_sha: str, base: pathlib.Path) -> None:
    uid = os.getuid()
    if base.is_symlink():
        fail("managed site directory is a symlink")
    base = base.resolve(strict=True)
    site = base / "site"
    destination = site / "h5"
    if site.is_symlink() or not site.is_dir() or site.stat().st_uid != uid:
        fail("site root owner/type mismatch")
    if destination.is_symlink() or not destination.is_dir():
        fail("/h5/ deployment directory missing or unsafe")
    marker = base / ".consumer-h5-managed"
    if marker.is_symlink():
        fail("unsafe /h5/ ownership marker")
    owned_regular(marker, uid)
    old_index = destination / "index.html"
    current = owned_regular(old_index, uid)
    if sha(current) != deployed_index_sha:
        fail("current /h5/ entry differs from failed release; refusing rollback")
    private = base / "private"
    backup = private / f"consumer-h5-before-{revision[:12]}.html"
    previous = owned_regular(backup, uid)
    present_record = owned_regular(private / f"consumer-h5-before-{revision[:12]}.present", uid)
    if present_record == b"yes\n":
        atomic_write(old_index, previous)
        expected_status = 200
    elif present_record == b"no\n":
        old_index.unlink()
        expected_status = None
    else:
        fail("invalid /h5/ backup record")
    status, actual = request("http://127.0.0.1:8080" + H5_BASE)
    if (expected_status == 200 and (status != 200 or actual != previous)) or (expected_status is None and status not in (403, 404)):
        atomic_write(old_index, current)
        fail("/h5/ rollback verification failed; restored attempted release index")
    print(f"Previous /h5/ state restored after failed public verification; backup {backup.name}")


def public(root: pathlib.Path, index_sha: str) -> None:
    files = verify(root)
    if sha(files["index.html"]) != index_sha:
        fail("expected index SHA does not match build artifact")
    for rel, expected in files.items():
        path = "" if rel == "index.html" else urllib.parse.quote(rel, safe="/._-")
        url = "https://b.aikissgo.com" + H5_BASE + path
        status, actual = 0, b""
        for attempt in range(6):
            status, actual = request(url)
            if status == 200 and actual == expected:
                break
            if attempt < 5:
                time.sleep(5)
        if status != 200 or actual != expected:
            print(f"Public mismatch {rel}: HTTP {status}; expected_sha256={sha(expected)}; actual_sha256={sha(actual)}; bytes={len(actual)}")
            fail("public HTTPS content check failed for " + rel)
    print(f"Public HTTPS /h5/ and {len(files) - 1} built resources match artifact; index SHA256 {index_sha}")


if __name__ == "__main__":
    try:
        mode = sys.argv[1]
        if mode == "verify":
            verify(pathlib.Path(sys.argv[2]))
        elif mode == "install":
            install(pathlib.Path(sys.argv[2]), sys.argv[3], pathlib.Path(sys.argv[4]))
        elif mode == "public":
            public(pathlib.Path(sys.argv[2]), sys.argv[3])
        elif mode == "rollback":
            rollback(sys.argv[2], sys.argv[3], pathlib.Path(sys.argv[4]))
        else:
            fail("unknown mode")
    except (OSError, RuntimeError, ValueError, IndexError) as error:
        print(f"Consumer homepage release blocked: {error}", file=sys.stderr)
        sys.exit(1)
