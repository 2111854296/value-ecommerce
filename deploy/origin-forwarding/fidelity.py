"""Strict HTML fidelity comparison: no general HTML normalization."""
import hashlib
import json
import re
from html.parser import HTMLParser

SCRIPT = re.compile(rb'<script\b[^>]*>\s*</script\s*>', re.I)
SOURCE = re.compile(r'https://static\.cloudflareinsights\.com/beacon\.min\.js(?:/v[a-zA-Z0-9._-]+)?')
INTEGRITY = re.compile(r'sha(?:256|384|512)-[A-Za-z0-9+/]+={0,2}')
ALLOWED = {'defer', 'src', 'integrity', 'data-cf-beacon', 'crossorigin'}

class Beacon(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.tags = []
    def handle_starttag(self, tag, attrs):
        self.tags.append((tag, attrs))
    def handle_endtag(self, tag):
        self.tags.append((tag, None))

def recognized_beacon(raw):
    try:
        p = Beacon()
        p.feed(raw.decode('utf-8'))
        p.close()
        if len(p.tags) != 2 or p.tags[0][0] != 'script' or p.tags[1] != ('script', None):
            return False
        attrs = p.tags[0][1]
        d = dict(attrs)
        if len(d) != len(attrs) or set(d) != ALLOWED:
            return False
        if d['defer'] not in (None, '', 'defer') or d['crossorigin'] != 'anonymous':
            return False
        if not SOURCE.fullmatch(d['src'] or '') or not INTEGRITY.fullmatch(d['integrity'] or ''):
            return False
        return isinstance(json.loads(d['data-cf-beacon'] or ''), dict)
    except (ValueError, TypeError, UnicodeError):
        return False

def digest(body):
    return hashlib.sha256(body).hexdigest()

def fidelity(path, body, expected):
    if digest(body) == expected:
        return 'exact'
    if path not in ('/', '/admin/'):
        return 'mismatch'
    matches = [m for m in SCRIPT.finditer(body) if recognized_beacon(m.group())]
    if len(matches) != 1:
        return 'mismatch'
    m = matches[0]
    before, after = body[:m.start()], body[m.end():]
    candidates = [before + after]
    for sep in (b'\r\n', b'\n'):
        if before.endswith(sep):
            candidates.append(before[:-len(sep)] + after)
        if after.startswith(sep):
            candidates.append(before + after[len(sep):])
    if any(digest(x) == expected for x in candidates):
        return 'recognized-beacon-only'
    return 'mismatch'

def indicators(body):
    lower = body.lower()
    return {
        'cloudflare_analytics_marker': b'static.cloudflareinsights.com/beacon.min.js' in lower,
        'rocket_loader_marker': b'rocket-loader.min.js' in lower or b'cfasync' in lower,
        'email_obfuscation_marker': b'email-decode.min.js' in lower,
        'challenge_marker': b'/cdn-cgi/challenge-platform/' in lower,
    }
