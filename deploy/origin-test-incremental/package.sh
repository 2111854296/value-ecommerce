#!/usr/bin/env bash
set -euo pipefail
umask 077
test "$RUNNER_ENVIRONMENT" = github-hosted
a="$RUNNER_TEMP/accepted"
o="$RUNNER_TEMP/previous-release"
d="$RUNNER_TEMP/incremental-package"
mkdir "$o" "$d"
tar -xzf "$RUNNER_TEMP/old-package/existing-test-release.tar.gz" --no-same-owner -C "$o"
(cd "$o" && sha256sum -c SHA256SUMS >/dev/null)
test "$(cat "$o/REVISION")" = 73d8d1ce23a5e70fd429c74fc1f09f3127dde458
test "$(cat "$o/APP_REVISION")" = 8afb32c91815353134eaf11425e9f2140b1e18cb
test "$(cat "$o/EXPECTED_COUNTS")" = "$(printf '154\n1491\n305')"
python3 - "$a" "$o" "$d" <<'PY'
import importlib.util,pathlib,sys,hashlib,json,shutil
spec=importlib.util.spec_from_file_location('proof','deploy/admin-preview/package-proof.py')
mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
a,o,d=map(pathlib.Path,sys.argv[1:])
mod.verify(a,'b2f49c87a954f1aef3839c7adca1882ef022acf2')
new=a/'services/backend/src';old=o/'backend'
changed={'app/AdminUserRead.php','app/AuthApi.php','route/app.php'}
# Reuse the already deployed runtime and vendor only with exact locked dependencies.
for p in ['composer.json','composer.lock']:
    assert (new/p).read_bytes()==(old/p).read_bytes(), 'Dependency lock mismatch: '+p
# Compare every source file in the candidate against the earlier deployment.
actual=set()
for p in new.rglob('*'):
    if not p.is_file(): continue
    rel=p.relative_to(new).as_posix()
    assert (old/rel).is_file(), 'Unexpected new backend path'
    if p.read_bytes()!=(old/rel).read_bytes(): actual.add(rel)
assert actual==changed, ('unexpected backend changes',sorted(actual))
for rel in sorted(changed):
    dst=d/'backend'/rel;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(new/rel,dst)
shutil.copytree(a/'admin',d/'admin')
baseline={}
def digest(p): return hashlib.sha256(p.read_bytes()).hexdigest()
for p in new.rglob('*'):
    if p.is_file():
        rel=p.relative_to(new).as_posix()
        baseline['backend/'+rel]=digest(old/rel)
for p in (o/'admin').rglob('*'):
    if p.is_file(): baseline['site/admin/'+p.relative_to(o/'admin').as_posix()]=digest(p)
(d/'BASELINE.json').write_text(json.dumps(baseline,sort_keys=True))
print('Verified previous and new packages; 3 PHP files changed, unchanged locked dependencies and prior schema')
PY
cp -a "$o/mysqldump" "$o/mysql-lib" "$o/EXPECTED_COUNTS" "$o/EXPECTED_COLUMNS" "$o/EXPECTED_INDEXES" "$d/"
cp deploy/origin-test-incremental/update.sh "$d/"
cp deploy/origin-test-incremental/check.py "$d/"
bash -n "$d/update.sh"
python3 -m py_compile "$d/check.py"
rm -rf "$d/__pycache__"
printf '%s\n' "$GITHUB_SHA" > "$d/REVISION"
printf '%s\n' b2f49c87a954f1aef3839c7adca1882ef022acf2 > "$d/APP_REVISION"
(cd "$d" && find . -type f ! -name SHA256SUMS -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS)
tar -czf "$RUNNER_TEMP/existing-test-incremental-release.tar.gz" -C "$d" .
