#!/usr/bin/env python3
"""Verify and publish the uni-app H5 preview under /h5/."""
from __future__ import annotations

import hashlib
import html.parser
import json
import os
import pathlib
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

H5_BASE = "/h5/"
CF_BEACON_TAG = re.compile(rb"<script\b[^>]*>\s*</script\s*>", re.IGNORECASE)
CF_BEACON_SRC = re.compile(r"https://static\.cloudflareinsights\.com/beacon\.min\.js(?:/v[a-zA-Z0-9._-]+)?")
CF_BEACON_INTEGRITY = re.compile(r"sha(?:256|384|512)-[A-Za-z0-9+/]+={0,2}")
H5_MIME_BEGIN = "# BEGIN value-ecommerce H5 MIME route"
H5_MIME_END = "# END value-ecommerce H5 MIME route"
ROOT_MIME_BEGIN = "# BEGIN value-ecommerce consumer homepage MIME route"
ROOT_MIME_END = "# END value-ecommerce consumer homepage MIME route"
H5_MIME_LOCATION = """        # BEGIN value-ecommerce H5 MIME route
        location ^~ /h5/ {
            types {
                text/html html htm;
                text/css css;
                application/javascript js;
                image/svg+xml svg;
                image/jpeg jpg jpeg;
                image/png png;
                image/webp webp;
                image/gif gif;
                image/avif avif;
                image/x-icon ico;
            }
            try_files $uri $uri/ =404;
        }
        # END value-ecommerce H5 MIME route
"""
ROOT_MIME_LOCATION = """        # BEGIN value-ecommerce consumer homepage MIME route
        location ^~ /consumer-app/ {
            types {
                text/html html htm;
                text/css css;
                application/javascript js;
                image/svg+xml svg;
                image/jpeg jpg jpeg;
                image/png png;
                image/webp webp;
                image/gif gif;
                image/avif avif;
                image/x-icon ico;
            }
            try_files $uri $uri/ =404;
        }
        # END value-ecommerce consumer homepage MIME route
"""
ROOT_ASSET_PREFIX = "consumer-app/"
ROOT_ASSETS_DIR = "consumer-app/assets/"
ROOT_STATIC_DIR = "consumer-app/static/"
MIME_TYPES = {
    ".html": "text/html", ".htm": "text/html", ".css": "text/css",
    ".js": "application/javascript", ".svg": "image/svg+xml",
    ".jpg": "image/jpeg", ".jpeg": "image/jpeg", ".png": "image/png",
    ".webp": "image/webp", ".gif": "image/gif", ".avif": "image/avif",
    ".ico": "image/x-icon",
}


def fail(message: str) -> None:
    raise RuntimeError(message)


def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def is_cloudflare_beacon(tag: bytes) -> bool:
    class BeaconParser(html.parser.HTMLParser):
        def __init__(self) -> None:
            super().__init__(convert_charrefs=True)
            self.events: list[tuple[str, list[tuple[str, str | None]] | None]] = []

        def handle_starttag(self, name: str, attrs: list[tuple[str, str | None]]) -> None:
            self.events.append((name, attrs))

        def handle_endtag(self, name: str) -> None:
            self.events.append((name, None))

    try:
        parser = BeaconParser()
        parser.feed(tag.decode("utf-8"))
        parser.close()
        if len(parser.events) != 2 or parser.events[0][0] != "script" or parser.events[1] != ("script", None):
            return False
        attrs = parser.events[0][1]
        if attrs is None:
            return False
        values = dict(attrs)
        if len(values) != len(attrs) or values.get("crossorigin") != "anonymous":
            return False
        common = {"src", "integrity", "data-cf-beacon", "crossorigin"}
        if set(values) not in (common | {"type"}, common | {"defer"}):
            return False
        if values.get("type") not in (None, "module") or values.get("defer") not in (None, "", "defer"):
            return False
        if not CF_BEACON_SRC.fullmatch(values.get("src") or ""):
            return False
        if not CF_BEACON_INTEGRITY.fullmatch(values.get("integrity") or ""):
            return False
        return isinstance(json.loads(values.get("data-cf-beacon") or ""), dict)
    except (ValueError, TypeError, UnicodeError):
        return False


def strip_cloudflare_beacon(actual: bytes, expected_sha: str) -> bytes | None:
    matches = [match for match in CF_BEACON_TAG.finditer(actual) if is_cloudflare_beacon(match.group())]
    if len(matches) != 1:
        return None
    match = matches[0]
    candidates = [actual[:match.start()] + actual[match.end():]]
    for separator in (b"\r\n", b"\n"):
        if actual[:match.start()].endswith(separator):
            candidates.append(actual[:match.start() - len(separator)] + actual[match.end():])
        if actual[match.end():].startswith(separator):
            candidates.append(actual[:match.start()] + actual[match.end() + len(separator):])
    for candidate in candidates:
        if sha(candidate) == expected_sha:
            return candidate
    return None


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


def stage_root(root: pathlib.Path) -> None:
    if root.is_symlink():
        fail("root build directory is a symlink")
    root = root.resolve(strict=True)
    static = root / "static"
    app = root / "consumer-app"
    if static.is_symlink() or not static.is_dir() or app.is_symlink() or not app.is_dir():
        fail("root build is missing its static or namespaced asset directory")
    destination = app / "static"
    if destination.exists() or destination.is_symlink():
        fail("root build already contains consumer-app/static")
    static.rename(destination)
    print("Root build static assets staged under consumer-app/static")


def collect_root(root: pathlib.Path) -> dict[str, bytes]:
    if root.is_symlink():
        fail("root build directory is a symlink")
    root = root.resolve(strict=True)
    if not root.is_dir():
        fail("root build directory missing")
    files: dict[str, bytes] = {}
    for path in sorted(root.rglob("*")):
        if path.is_symlink():
            fail("symlink in root consumer build")
        if path.is_dir():
            continue
        rel = path.relative_to(root).as_posix()
        pure = pathlib.PurePosixPath(rel)
        if pure.is_absolute() or ".." in pure.parts or rel == "admin" or rel.startswith("admin/"):
            fail("unsafe or reserved root build path")
        if not path.is_file():
            fail("non-regular root build entry")
        files[rel] = path.read_bytes()
    if "index.html" not in files or not files["index.html"]:
        fail("root consumer entrypoint missing")
    if not any(name.startswith(ROOT_ASSETS_DIR) and name.endswith(".js") for name in files):
        fail("root consumer JavaScript bundle missing")
    if not any("pages-home-home" in name for name in files):
        fail("root consumer home route chunk missing")
    if not any("pages-account-account" in name for name in files):
        fail("root B8 account route chunk missing")
    if not any(name.startswith(ROOT_STATIC_DIR + "demo/") for name in files):
        fail("root consumer demo media missing")

    class References(html.parser.HTMLParser):
        def __init__(self) -> None:
            super().__init__()
            self.paths: list[str] = []

        def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
            for key, value in attrs:
                if key in ("src", "href") and value and value.startswith("/"):
                    url_path = urllib.parse.urlsplit(value).path
                    if not url_path.startswith("/" + ROOT_ASSET_PREFIX):
                        fail("root entrypoint resource is outside /consumer-app/")
                    self.paths.append(url_path.lstrip("/"))

    parser = References()
    parser.feed(files["index.html"].decode("utf-8"))
    if not parser.paths or any(path not in files for path in parser.paths):
        fail("root entrypoint references a missing local resource")
    return files


def verify_root(root: pathlib.Path) -> dict[str, bytes]:
    files = collect_root(root)
    print(f"Root consumer package verified: {len(files)} files; index SHA256 {sha(files['index.html'])}")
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


def _matching_brace(text: str, opening: int) -> int:
    depth = 0
    quote: str | None = None
    escaped = False
    comment = False
    for index in range(opening, len(text)):
        char = text[index]
        if comment:
            if char in "\r\n":
                comment = False
            continue
        if quote:
            if escaped:
                escaped = False
            elif char == "\\":
                escaped = True
            elif char == quote:
                quote = None
            continue
        if char == "#":
            comment = True
        elif char in ("'", '"'):
            quote = char
        elif char == "{":
            depth += 1
        elif char == "}":
            depth -= 1
            if depth == 0:
                return index
    fail("unbalanced Nginx configuration block")


def h5_server_bounds(config: str) -> tuple[int, int]:
    matches: list[tuple[int, int]] = []
    for match in re.finditer(r"(?m)^\s*server\s*\{", config):
        opening = config.find("{", match.start(), match.end())
        closing = _matching_brace(config, opening)
        body = config[opening + 1:closing]
        names = re.findall(r"(?m)^\s*server_name\s+([^;]+);", body)
        listens = re.findall(r"(?m)^\s*listen\s+([^;]+);", body)
        if any(re.search(r"(?:^|\s)b\.aikissgo\.com(?:\s|$)", names_line) for names_line in names) and any(
            re.search(r"(?:^|:|\s)8080(?:\s|$)", listen) for listen in listens
        ):
            matches.append((opening, closing))
    if len(matches) != 1:
        fail("could not identify one existing b.aikissgo.com:8080 Nginx server")
    return matches[0]


def ensure_mime_route(base: pathlib.Path, uid: int, begin_marker: str, end_marker: str, block_text: str, route: str) -> None:
    config_path = base / "conf" / "nginx.conf"
    original = owned_regular(config_path, uid)
    try:
        config = original.decode("utf-8")
    except UnicodeError:
        fail("Nginx configuration is not UTF-8")
    opening, closing = h5_server_bounds(config)
    server_body = config[opening + 1:closing]
    begin_count = config.count(begin_marker)
    end_count = config.count(end_marker)
    if begin_count or end_count:
        if begin_count != 1 or end_count != 1 or begin_marker not in server_body or end_marker not in server_body:
            fail("existing managed MIME configuration marker is malformed")
        start = config.index(begin_marker)
        finish = config.index(end_marker, start) + len(end_marker)
        existing_lines = config[start:finish].splitlines()
        expected_lines = block_text.strip("\r\n").splitlines()
        existing_lines[0] = existing_lines[0].lstrip()
        expected_lines[0] = expected_lines[0].lstrip()
        if existing_lines != expected_lines:
            fail("existing managed MIME configuration block differs from the expected route")
        updated = config
    else:
        escaped_route = re.escape(route)
        if re.search(r"(?m)^\s*location\s+(?:\^~\s+|=\s+)?['\"]?" + escaped_route + r"(?:['\"\s])", server_body):
            fail("an unmanaged Nginx " + route + " location already exists")
        newline = "\r\n" if "\r\n" in config else "\n"
        block = block_text.replace("\n", newline)
        updated = config[:closing] + block + config[closing:]
        mode = stat.S_IMODE(config_path.lstat().st_mode)
        atomic_write(config_path, updated.encode("utf-8"), mode)

    nginx = base / "nginx-1.30.8" / "sbin" / "nginx"
    prefix = str(base) + "/"
    check = subprocess.run([str(nginx), "-p", prefix, "-c", "conf/nginx.conf", "-t"], capture_output=True, text=True)
    if check.returncode:
        if updated != config:
            atomic_write(config_path, original, stat.S_IMODE(config_path.lstat().st_mode))
        fail("Nginx rejected the managed MIME route")
    if updated == config:
        print(f"Nginx MIME route already configured for {route}; no reload needed")
        return
    reload_result = subprocess.run([str(nginx), "-p", prefix, "-c", "conf/nginx.conf", "-s", "reload"], capture_output=True, text=True)
    if reload_result.returncode:
        if updated != config:
            atomic_write(config_path, original, stat.S_IMODE(config_path.lstat().st_mode))
            subprocess.run([str(nginx), "-p", prefix, "-c", "conf/nginx.conf", "-s", "reload"], capture_output=True, text=True)
        fail("Nginx could not reload the managed MIME route")
    time.sleep(0.25)
    print(f"Nginx image MIME route active for {route}; other routes and server configuration preserved")


def ensure_h5_mime_route(base: pathlib.Path, uid: int) -> None:
    ensure_mime_route(base, uid, H5_MIME_BEGIN, H5_MIME_END, H5_MIME_LOCATION, "/h5/")


def ensure_root_mime_route(base: pathlib.Path, uid: int) -> None:
    ensure_mime_route(base, uid, ROOT_MIME_BEGIN, ROOT_MIME_END, ROOT_MIME_LOCATION, "/consumer-app/")


def expected_mime(path: str) -> str | None:
    return MIME_TYPES.get(pathlib.PurePosixPath(path).suffix.lower())


def request(url: str, host: str = "b.aikissgo.com") -> tuple[int, bytes, str]:
    req = urllib.request.Request(url, headers={"Host": host, "User-Agent": "value-ecommerce-release-check/1", "Cache-Control": "no-cache", "Pragma": "no-cache", "Accept-Encoding": "identity"})
    try:
        with urllib.request.urlopen(req, timeout=15) as response:
            return response.status, response.read(), response.headers.get_content_type()
    except urllib.error.HTTPError as error:
        return error.code, error.read(), error.headers.get_content_type()


def request_until_match(url: str, expected: bytes, mime: str | None, attempts: int = 6) -> tuple[int, bytes, str]:
    status, actual, content_type = 0, b"", ""
    for attempt in range(attempts):
        status, actual, content_type = request(url)
        if status == 200 and actual == expected and (not mime or content_type == mime):
            break
        if attempt + 1 < attempts:
            time.sleep(0.25)
    return status, actual, content_type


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
        ensure_h5_mime_route(base, uid)
        atomic_write(old_index, files["index.html"])
        for rel, expected in files.items():
            local_path = H5_BASE + ("" if rel == "index.html" else urllib.parse.quote(rel, safe="/._-"))
            mime = expected_mime(rel)
            status, actual, content_type = request_until_match("http://127.0.0.1:8080" + local_path, expected, mime)
            if status != 200 or actual != expected or (mime and content_type != mime):
                print(f"Origin mismatch {rel}: HTTP {status}; content_type={content_type}; expected_mime={mime}; expected_sha256={sha(expected)}; actual_sha256={sha(actual)}; bytes={len(actual)}")
                fail("origin content check failed for " + rel)
        status, actual, content_type = request("http://127.0.0.1:8080" + H5_BASE)
        if status != 200 or actual != files["index.html"] or content_type != "text/html":
            fail("origin /h5/ directory entry check failed")
        status, actual, _ = request("http://127.0.0.1:8080/")
        if status != 200 or actual != old_home:
            fail("existing root homepage changed")
    except BaseException:
        if had_previous:
            atomic_write(old_index, old_bytes)
        else:
            old_index.unlink(missing_ok=True)
        raise
    print(f"Origin /h5/ preview installed from {revision}; {len(files)} files verified; root homepage, /admin/ and Nginx configuration untouched")


def install_root(root: pathlib.Path, revision: str, base: pathlib.Path) -> None:
    files = verify_root(root)
    uid = os.getuid()
    if base.is_symlink():
        fail("managed site directory is a symlink")
    base = base.resolve(strict=True)
    site = base / "site"
    destination = site / "consumer-app"
    if not base.is_dir() or base.stat().st_uid != uid:
        fail("managed site directory owner/type mismatch")
    owned_regular(base / ".value-ecommerce-managed", uid)
    if site.is_symlink() or not site.is_dir() or site.stat().st_uid != uid:
        fail("site root owner/type mismatch")
    if destination.is_symlink():
        fail("consumer asset namespace is a symlink")
    marker = base / ".consumer-app-homepage-managed"
    if destination.exists():
        if not destination.is_dir() or destination.stat().st_uid != uid or not marker.exists():
            fail("/consumer-app/ already exists without this project's ownership marker")
    elif marker.exists():
        if marker.is_symlink():
            fail("unsafe consumer asset ownership marker")
        owned_regular(marker, uid)
        destination.mkdir(mode=0o755)
    else:
        destination.mkdir(mode=0o755)
        atomic_write(marker, b"Value Ecommerce consumer homepage assets\n")
    if marker.is_symlink():
        fail("unsafe consumer asset ownership marker")
    owned_regular(marker, uid)

    old_index = site / "index.html"
    if old_index.is_symlink():
        fail("existing root homepage is a symlink")
    old_bytes = owned_regular(old_index, uid)
    private = base / "private"
    if private.exists() and (private.is_symlink() or not private.is_dir() or private.stat().st_uid != uid):
        fail("private root homepage backup directory unsafe")
    private.mkdir(mode=0o700, exist_ok=True)
    os.chmod(private, 0o700)
    backup = private / f"consumer-root-before-{revision[:12]}.html"
    present_record = private / f"consumer-root-before-{revision[:12]}.present"
    if backup.exists():
        owned_regular(backup, uid)
        if owned_regular(present_record, uid) != b"yes\n":
            fail("invalid root homepage backup record")
    else:
        atomic_write(backup, old_bytes, 0o600)
        atomic_write(present_record, b"yes\n", 0o600)

    # Install only beneath our unique asset namespace; leave existing root paths untouched.
    for rel, data in files.items():
        if rel == "index.html":
            continue
        target = site / pathlib.PurePosixPath(rel)
        cursor = site
        for part in pathlib.PurePosixPath(rel).parts[:-1]:
            cursor = cursor / part
            if cursor.exists() or cursor.is_symlink():
                if cursor.is_symlink() or not cursor.is_dir() or cursor.stat().st_uid != uid:
                    fail("unsafe consumer homepage asset directory")
            else:
                cursor.mkdir(mode=0o755)
        if target.exists() or target.is_symlink():
            if target.is_symlink():
                fail("root asset path is a symlink")
            existing = owned_regular(target, uid)
            if existing != data:
                if rel.startswith(ROOT_STATIC_DIR):
                    atomic_write(target, data)
                else:
                    fail("root hashed asset path collision; no root files overwritten")
        else:
            atomic_write(target, data)

    admin_status, admin_before, _ = request("http://127.0.0.1:8080/admin/")
    if admin_status != 200:
        fail("existing /admin/ local route is unavailable before homepage switch")
    try:
        ensure_root_mime_route(base, uid)
        atomic_write(old_index, files["index.html"])
        for rel, expected in files.items():
            local_path = "/" if rel == "index.html" else "/" + urllib.parse.quote(rel, safe="/._-")
            mime = expected_mime(rel)
            status, actual, content_type = request_until_match("http://127.0.0.1:8080" + local_path, expected, mime)
            if status != 200 or actual != expected or (mime and content_type != mime):
                print(f"Origin mismatch {rel}: HTTP {status}; content_type={content_type}; expected_mime={mime}; expected_sha256={sha(expected)}; actual_sha256={sha(actual)}; bytes={len(actual)}")
                fail("root consumer origin content check failed for " + rel)
        admin_status, admin_after, _ = request("http://127.0.0.1:8080/admin/")
        if admin_status != 200 or admin_after != admin_before:
            fail("existing /admin/ route changed during homepage switch")
    except BaseException:
        atomic_write(old_index, old_bytes)
        raise
    print(f"Consumer app installed at / from {revision}; {len(files)} files verified; prior homepage backed up; /h5/ and /admin/ preserved")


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
    status, actual, _ = request("http://127.0.0.1:8080" + H5_BASE)
    if (expected_status == 200 and (status != 200 or actual != previous)) or (expected_status is None and status not in (403, 404)):
        atomic_write(old_index, current)
        fail("/h5/ rollback verification failed; restored attempted release index")
    print(f"Previous /h5/ state restored after failed public verification; backup {backup.name}")


def rollback_root(revision: str, deployed_index_sha: str, base: pathlib.Path) -> None:
    uid = os.getuid()
    if base.is_symlink():
        fail("managed site directory is a symlink")
    base = base.resolve(strict=True)
    site = base / "site"
    old_index = site / "index.html"
    if site.is_symlink() or not site.is_dir() or site.stat().st_uid != uid or old_index.is_symlink():
        fail("root homepage path missing or unsafe")
    current = owned_regular(old_index, uid)
    if sha(current) != deployed_index_sha:
        fail("current root entry differs from failed release; refusing rollback")
    private = base / "private"
    backup = private / f"consumer-root-before-{revision[:12]}.html"
    previous = owned_regular(backup, uid)
    present_record = owned_regular(private / f"consumer-root-before-{revision[:12]}.present", uid)
    if present_record != b"yes\n":
        fail("invalid root homepage backup record")
    atomic_write(old_index, previous)
    status, actual, _ = request("http://127.0.0.1:8080/")
    if status != 200 or actual != previous:
        atomic_write(old_index, current)
        fail("root homepage rollback verification failed; restored attempted app entry")
    admin_status, _, _ = request("http://127.0.0.1:8080/admin/")
    if admin_status != 200:
        atomic_write(old_index, current)
        fail("/admin/ route failed after root homepage rollback")
    print(f"Previous root homepage restored after failed public verification; backup {backup.name}")


def public_root(root: pathlib.Path, index_sha: str, asset_version: str) -> None:
    files = verify_root(root)
    if sha(files["index.html"]) != index_sha:
        fail("expected root index SHA does not match build artifact")
    for rel, expected in files.items():
        path = "" if rel == "index.html" else urllib.parse.quote(rel, safe="/._-")
        url = "https://b.aikissgo.com/" + path
        if rel == "index.html":
            url += "?__consumer_home_release=" + index_sha[:16]
        elif rel.startswith(ROOT_STATIC_DIR):
            url += "?v=" + urllib.parse.quote(asset_version, safe="")
        status, actual, content_type = 0, b"", ""
        for attempt in range(6):
            status, actual, content_type = request(url)
            mime = expected_mime(rel)
            same_content = actual == expected or (rel == "index.html" and strip_cloudflare_beacon(actual, index_sha) is not None)
            if status == 200 and same_content and (not mime or content_type == mime):
                break
            if attempt < 5:
                time.sleep(5)
        mime = expected_mime(rel)
        same_content = actual == expected or (rel == "index.html" and strip_cloudflare_beacon(actual, index_sha) is not None)
        if status != 200 or not same_content or (mime and content_type != mime):
            print(f"Public mismatch {rel}: HTTP {status}; content_type={content_type}; expected_mime={mime}; expected_sha256={sha(expected)}; actual_sha256={sha(actual)}; bytes={len(actual)}")
            fail("public HTTPS root consumer content check failed for " + rel)
    print(f"Public HTTPS root homepage and {len(files) - 1} consumer resources match artifact; index SHA256 {index_sha}")
    status, _, _ = request("https://b.aikissgo.com/admin/")
    if status != 200:
        fail("public /admin/ route failed after consumer homepage switch")


def public(root: pathlib.Path, index_sha: str, asset_version: str) -> None:
    files = verify(root)
    if sha(files["index.html"]) != index_sha:
        fail("expected index SHA does not match build artifact")
    for rel, expected in files.items():
        path = "" if rel == "index.html" else urllib.parse.quote(rel, safe="/._-")
        url = "https://b.aikissgo.com" + H5_BASE + path
        if rel == "index.html":
            url += "?__consumer_h5_release=" + index_sha[:16]
        elif rel.startswith("static/"):
            url += "?v=" + urllib.parse.quote(asset_version, safe="")
        status, actual = 0, b""
        content_type = ""
        for attempt in range(6):
            status, actual, content_type = request(url)
            mime = expected_mime(rel)
            if status == 200 and (actual == expected or (rel == "index.html" and strip_cloudflare_beacon(actual, index_sha) is not None)) and (not mime or content_type == mime):
                break
            if attempt < 5:
                time.sleep(5)
        mime = expected_mime(rel)
        if status != 200 or (actual != expected and not (rel == "index.html" and strip_cloudflare_beacon(actual, index_sha) is not None)) or (mime and content_type != mime):
            if rel == "index.html" and status == 200 and content_type == "text/html" and strip_cloudflare_beacon(actual, index_sha) is not None:
                print(f"Public index.html includes only a recognized Cloudflare beacon; underlying H5 index SHA256 {index_sha}")
            else:
                print(f"Public mismatch {rel}: HTTP {status}; content_type={content_type}; expected_mime={mime}; expected_sha256={sha(expected)}; actual_sha256={sha(actual)}; bytes={len(actual)}")
                fail("public HTTPS content check failed for " + rel)
    print(f"Public HTTPS /h5/ and {len(files) - 1} built resources match artifact; index SHA256 {index_sha}")


if __name__ == "__main__":
    try:
        mode = sys.argv[1]
        if mode == "verify":
            verify(pathlib.Path(sys.argv[2]))
        elif mode == "stage-root":
            stage_root(pathlib.Path(sys.argv[2]))
        elif mode == "verify-root":
            verify_root(pathlib.Path(sys.argv[2]))
        elif mode == "install":
            install(pathlib.Path(sys.argv[2]), sys.argv[3], pathlib.Path(sys.argv[4]))
        elif mode == "install-root":
            install_root(pathlib.Path(sys.argv[2]), sys.argv[3], pathlib.Path(sys.argv[4]))
        elif mode == "public":
            public(pathlib.Path(sys.argv[2]), sys.argv[3], sys.argv[4])
        elif mode == "public-root":
            public_root(pathlib.Path(sys.argv[2]), sys.argv[3], sys.argv[4])
        elif mode == "rollback":
            rollback(sys.argv[2], sys.argv[3], pathlib.Path(sys.argv[4]))
        elif mode == "rollback-root":
            rollback_root(sys.argv[2], sys.argv[3], pathlib.Path(sys.argv[4]))
        else:
            fail("unknown mode")
    except (OSError, RuntimeError, ValueError, IndexError) as error:
        print(f"Consumer homepage release blocked: {error}", file=sys.stderr)
        sys.exit(1)
