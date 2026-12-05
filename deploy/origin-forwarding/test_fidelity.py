import unittest
from fidelity import digest, fidelity

HOME = b'<!doctype html><html><body>sample<script src="/admin/assets/index.js"></script></body></html>\n'
BEACON = b'<script defer src="https://static.cloudflareinsights.com/beacon.min.js/v123" integrity="sha512-abc123==" data-cf-beacon=\'{"fixture":true}\' crossorigin="anonymous"></script>'
def injected(script=BEACON):
    return HOME.replace(b'</body>',script+b'</body>')

class Fidelity(unittest.TestCase):
    def test_exact(self):
        self.assertEqual(fidelity('/',HOME,digest(HOME)), 'exact')
    def test_only_beacon(self):
        self.assertEqual(fidelity('/admin/',injected(),digest(HOME)), 'recognized-beacon-only')
    def test_single_newline(self):
        self.assertEqual(fidelity('/',injected(BEACON+b'\n'),digest(HOME)), 'recognized-beacon-only')
    def test_changed_text(self):
        self.assertEqual(fidelity('/',injected().replace(b'sample',b'changed'),digest(HOME)), 'mismatch')
    def test_other_script(self):
        self.assertEqual(fidelity('/',injected(BEACON+b'<script>alert(1)</script>'),digest(HOME)), 'mismatch')
    def test_bad_host(self):
        self.assertEqual(fidelity('/',injected(BEACON.replace(b'static.cloudflareinsights.com',b'static.cloudflareinsights.com.example')),digest(HOME)), 'mismatch')
    def test_event_handler(self):
        self.assertEqual(fidelity('/',injected(BEACON.replace(b' defer',b' defer onload="alert(1)"')),digest(HOME)), 'mismatch')
    def test_non_html(self):
        self.assertEqual(fidelity('/api/v1/health',injected(),digest(HOME)), 'mismatch')
    def test_two_beacons(self):
        self.assertEqual(fidelity('/',injected(BEACON+BEACON),digest(HOME)), 'mismatch')
    def test_other_attrs(self):
        self.assertEqual(fidelity('/',injected(BEACON.replace(b' crossorigin=',b' type="module" crossorigin=')),digest(HOME)), 'mismatch')

if __name__ == '__main__':
    unittest.main(verbosity=2)
