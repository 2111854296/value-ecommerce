#!/usr/bin/env python3
"""Read-only guard shared by homepage publishing and isolated CI."""
import hashlib
import os
import pathlib
import re
import stat
import sys

def require(ok, message):
    if not ok:
        raise ValueError(message)

def regular(path, private=False):
    st = path.lstat()
    require(stat.S_ISREG(st.st_mode) and st.st_uid == os.getuid(), 'unsafe file ownership/type')
    require(st.st_mode & 0o022 == 0, 'group/other writable file')
    if private:
        require(stat.S_IMODE(st.st_mode) == 0o600, 'approval must be 0600')
    return path.read_bytes()

def present(path):
    return os.path.lexists(path)

def check(base, unit, expected_conf, expected_unit):
    require(base.is_dir() and not base.is_symlink() and base.stat().st_uid == os.getuid(), 'unsafe base')
    regular(base/'.value-ecommerce-managed')
    conf_dir = base/'conf'
    require(conf_dir.is_dir() and not conf_dir.is_symlink() and conf_dir.stat().st_uid == os.getuid(), 'unsafe config directory')
    require(not (conf_dir.stat().st_mode & 0o022), 'unsafe config directory permissions')
    conf = conf_dir/'nginx.conf'
    approval = conf_dir/'.admin-preview-approved.sha256'
    exists = present(conf)
    require(exists == present(unit), 'partial existing configuration; review required')
    if not exists:
        require(not present(approval), 'stale approval without configuration')
        return 'fresh'
    actual = regular(conf)
    require(regular(unit) == expected_unit.read_bytes(), 'unknown service unit; refusing overwrite')
    if actual == expected_conf.read_bytes() and not present(approval):
        return 'baseline'
    require(present(approval), 'configuration differs; explicit approval required')
    digest = regular(approval, private=True)
    require(re.fullmatch(rb'[0-9a-f]{64}\n', digest) is not None, 'malformed approval')
    require(digest == hashlib.sha256(actual).hexdigest().encode()+b'\n', 'configuration approval mismatch')
    return 'approved'

if __name__ == '__main__':
    try:
        print(check(*(pathlib.Path(s) for s in sys.argv[1:])))
    except (OSError, ValueError) as error:
        print('Homepage configuration guard refused: '+str(error), file=sys.stderr)
        sys.exit(1)
