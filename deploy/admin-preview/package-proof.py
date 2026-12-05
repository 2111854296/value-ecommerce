#!/usr/bin/env python3
"""Hosted candidate integrity proof. A manifest is not a signature or install authorization."""
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import sys
import tempfile

def digest(path):
    with path.open('rb') as handle:
        return hashlib.file_digest(handle, 'sha256').hexdigest()

def inventory(root):
    if not root.is_dir() or root.is_symlink():
        raise ValueError('invalid package root')
    entries = {}
    for path in sorted(root.rglob('*')):
        if path.is_symlink() or not (path.is_dir() or path.is_file()):
            raise ValueError('nonregular package entry')
        rel = path.relative_to(root).as_posix()
        if any(part.startswith('.') and part not in ('.gitignore', '.gitkeep') for part in Path(rel).parts):
            raise ValueError('unexpected hidden entry')
        if path.is_dir():
            continue
        if rel == 'MANIFEST.json':
            continue
        if not (rel in ('REVISION', 'package-lock.json') or rel.startswith(('admin/', 'services/backend/src/', 'services/backend/database/migrations/'))):
            raise ValueError('unexpected package path')
        if any(part in ('vendor', 'runtime', 'node_modules', '.env') for part in Path(rel).parts):
            raise ValueError('unapproved runtime or credential path')
        entries[rel] = digest(path)
    required = {'REVISION','package-lock.json','admin/index.html','services/backend/src/composer.json','services/backend/src/composer.lock','services/backend/src/public/index.php'}
    if not required <= entries.keys() or not any(p.startswith('services/backend/database/migrations/') and p.endswith('.sql') for p in entries):
        raise ValueError('incomplete package')
    return entries

def snapshot(root, revision):
    if not re.fullmatch(r'[0-9a-f]{40}', revision):
        raise ValueError('invalid expected revision')
    if (root/'REVISION').read_text(encoding='utf-8') != revision+'\n':
        raise ValueError('revision mismatch')
    return {'revision':revision,'sha256':inventory(root)}

def verify(root, revision):
    manifest = root/'MANIFEST.json'
    if manifest.is_symlink() or not manifest.is_file():
        raise ValueError('invalid manifest')
    if json.loads(manifest.read_text(encoding='utf-8')) != snapshot(root, revision):
        raise ValueError('manifest mismatch')

def main():
    if os.environ.get('RUNNER_ENVIRONMENT') != 'github-hosted' or os.getuid() == 0:
        raise SystemExit('hosted test only')
    root = Path(sys.argv[1])
    revision = os.environ['GITHUB_SHA']
    manifest = root/'MANIFEST.json'
    with manifest.open('x', encoding='utf-8') as handle:
        json.dump(snapshot(root,revision),handle,indent=2,sort_keys=True)
        handle.write('\n')
    verify(root,revision)
    with tempfile.TemporaryDirectory() as tmp:
        copy = Path(tmp)/'candidate'
        def reject(change, expected=revision):
            shutil.copytree(root,copy)
            try:
                change(copy)
                try:
                    verify(copy,expected)
                except (ValueError, OSError):
                    return
                raise AssertionError('invalid candidate accepted')
            finally:
                shutil.rmtree(copy)
        reject(lambda p:(p/'admin/index.html').write_bytes(b'tampered'))
        reject(lambda p:(p/'admin/extra.txt').write_text('extra'))
        reject(lambda p:(p/'admin/index.html').unlink())
        reject(lambda p:(p/'admin/alias').symlink_to(p/'admin/index.html'))
        reject(lambda p:None, '0'*40 if revision!='0'*40 else '1'*40)
    verify(root,revision)
    print(f'Candidate package integrity passed: {len(inventory(root))} files; 5 negative checks rejected')

if __name__ == '__main__':
    main()
