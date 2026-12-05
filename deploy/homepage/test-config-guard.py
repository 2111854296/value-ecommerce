import hashlib
import pathlib
import re
import tempfile
import unittest
from config_guard import check

root = pathlib.Path(__file__).resolve().parents[2]
workflow = (root/'.github/workflows/homepage-ci.yml').read_text()
def template(name, delimiter):
    match = re.search(r'cat > "\$work/'+name+r'" <<\''+delimiter+r'\'\n(.*?)\n          '+delimiter+r'\n', workflow, re.S)
    assert match
    return '\n'.join(line[10:] for line in match.group(1).splitlines()).encode()+b'\n'

class Guard(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        p = pathlib.Path(self.temp.name)
        self.base = p/'base'; self.base.mkdir()
        self.marker = self.base/'.value-ecommerce-managed'; self.marker.touch()
        (self.base/'conf').mkdir()
        self.conf = self.base/'conf/nginx.conf'
        self.approval = self.base/'conf/.admin-preview-approved.sha256'
        self.unit = p/'unit'
        self.expected_conf = p/'expected-conf'
        self.expected_unit = p/'expected-unit'
        self.expected_conf.write_bytes(template('nginx.conf','CONF'))
        self.expected_unit.write_bytes(template('service','UNIT'))
    def guard(self):
        return check(self.base,self.unit,self.expected_conf,self.expected_unit)
    def baseline(self):
        self.conf.write_bytes(self.expected_conf.read_bytes())
        self.unit.write_bytes(self.expected_unit.read_bytes())
    def approve(self):
        self.approval.write_text(hashlib.sha256(self.conf.read_bytes()).hexdigest()+'\n')
        self.approval.chmod(0o600)
    def test_fresh(self):
        self.assertEqual(self.guard(),'fresh')
        self.assertFalse(self.conf.exists())
    def test_homepage_then_admin(self):
        self.baseline()
        self.assertEqual(self.guard(),'baseline')
        self.conf.write_bytes(self.conf.read_bytes()+b'# independently reviewed admin config\n')
        with self.assertRaises(ValueError): self.guard()
        self.approve()
        snapshot = (self.conf.read_bytes(),self.unit.read_bytes())
        self.assertEqual(self.guard(),'approved')
        self.assertEqual(snapshot,(self.conf.read_bytes(),self.unit.read_bytes()))
    def test_admin_then_homepage(self):
        self.baseline()
        self.conf.write_bytes(b'# reviewed alternative config\n')
        self.approve()
        before = self.conf.read_bytes()
        self.assertEqual(self.guard(),'approved')
        self.assertEqual(before,self.conf.read_bytes())
    def test_unknown_config(self):
        self.baseline(); self.conf.write_bytes(b'unknown')
        with self.assertRaises(ValueError): self.guard()
    def test_stale_approval(self):
        self.baseline(); self.approve(); self.conf.write_bytes(b'drift')
        with self.assertRaises(ValueError): self.guard()
    def test_unit_conflict(self):
        self.baseline(); self.unit.write_bytes(b'unknown unit')
        with self.assertRaises(ValueError): self.guard()
    def test_partial(self):
        self.baseline(); self.unit.unlink()
        with self.assertRaises(ValueError): self.guard()
    def test_marker_missing(self):
        self.marker.unlink()
        with self.assertRaises(OSError): self.guard()
    def test_symlink(self):
        self.baseline(); self.conf.unlink(); self.conf.symlink_to(self.expected_conf)
        with self.assertRaises(ValueError): self.guard()
    def test_approval_permissions(self):
        self.baseline(); self.approve(); self.approval.chmod(0o644)
        with self.assertRaises(ValueError): self.guard()
    def test_config_permissions(self):
        self.baseline(); self.conf.chmod(0o666)
        with self.assertRaises(ValueError): self.guard()

if __name__ == '__main__':
    unittest.main(verbosity=2)
