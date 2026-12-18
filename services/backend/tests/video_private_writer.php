<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/app/VideoPrivateWriter.php';
use app\VideoPrivateWriter;
use app\VideoPrivateStorage;
if (PHP_SAPI !== 'cli'
    || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted'
    || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci'
    || getenv('VALUE_CI_USE_V2') !== '1') {
    exit(1);
}
$n = 0;
function check(bool $ok, string $label): void
{
    global $n;
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $n++;
}
function reject(callable $fn, string $expected): void
{
    try {
        $fn();
        throw new RuntimeException('Expected ' . $expected);
    } catch (DomainException $e) {
        check($e->getMessage() === $expected, $expected);
    }
}
function storeFile(string $path, string $sha): array
{
    $source = fopen($path, 'rb');
    if ($source === false) {
        throw new RuntimeException('Fixture open failed');
    }
    try {
        return VideoPrivateWriter::store($source, $sha);
    } finally {
        fclose($source);
    }
}
$fixture = getenv('VALUE_CI_VIDEO_FIXTURE');
$root = getenv('VALUE_VIDEO_STORAGE_ROOT');
check(is_string($fixture) && is_file($fixture), 'Fixture');
check(is_string($root) && is_dir($root), 'Private root');
$size = filesize($fixture);
$sha = hash_file('sha256', $fixture);
check($size > 5 * 1024 * 1024, 'Large fixture');
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES');
reject(
    fn() => storeFile($fixture, $sha),
    'MEDIA_UPLOAD_DISABLED'
);
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES=' . ($size + 1024));
$asset = storeFile($fixture, $sha);
check($asset['size'] === $size, 'Stored size');
check($asset['content_sha256'] === $sha, 'Stored SHA');
check($asset['mime_type'] === 'video/mp4', 'Detected MIME');
check($asset['published'] === false, 'Not published');
check($asset['reward_eligible'] === false, 'No reward');
check(
    $asset['object_key'] === 'uploads/' . $sha . '.mp4',
    'Content-addressed object'
);
$target = $root . '/' . $asset['object_key'];
check(is_file($target), 'Object exists');
check(hash_file('sha256', $target) === $sha, 'Exact bytes');
$before = stat($target);
$replay = storeFile($fixture, $sha);
clearstatcache(true, $target);
$after = stat($target);
check($asset === $replay, 'Replay result');
check($before['ino'] === $after['ino'], 'No overwrite');
$opened = VideoPrivateStorage::open($asset);
try {
    check($opened['size'] === $size, 'Playback compatible');
} finally {
    fclose($opened['handle']);
}
reject(
    fn() => storeFile($fixture, str_repeat('0', 64)),
    'MEDIA_INTEGRITY_FAILED'
);
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES=1024');
reject(
    fn() => storeFile($fixture, $sha),
    'MEDIA_TOO_LARGE'
);
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES=' . ($size + 1024));
$invalid = tmpfile();
try {
    $text = 'This is not a video.';
    fwrite($invalid, $text);
    rewind($invalid);
    reject(
        fn() => VideoPrivateWriter::store(
            $invalid,
            hash('sha256', $text)
        ),
        'INVALID_MEDIA'
    );
} finally {
    fclose($invalid);
}
$empty = tmpfile();
try {
    reject(
        fn() => VideoPrivateWriter::store(
            $empty,
            hash('sha256', '')
        ),
        'INVALID_MEDIA'
    );
} finally {
    fclose($empty);
}
check(
    glob($root . '/uploads/*.part') === [],
    'Temporary files cleaned'
);
$public = realpath(__DIR__ . '/../src/public');
putenv('VALUE_VIDEO_STORAGE_ROOT=' . $public);
try {
    reject(
        fn() => storeFile($fixture, $sha),
        'MEDIA_UPLOAD_DISABLED'
    );
} finally {
    putenv('VALUE_VIDEO_STORAGE_ROOT=' . $root);
}
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES');
echo "Video private writer: $n checks passed\n";
