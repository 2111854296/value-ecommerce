<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/app/VideoMediaInspection.php';
use app\VideoMediaInspection as Inspection;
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
        check(
            $e->getMessage() === $expected,
            'Expected ' . $expected . ', got ' . $e->getMessage()
        );
    }
}
$root = getenv('VALUE_VIDEO_STORAGE_ROOT');
$fixture = getenv('VALUE_CI_VIDEO_FIXTURE');
$binary = getenv('VALUE_VIDEO_FFPROBE_BIN');
$asset = [
    'object_key' => 'videos/ci-cdep2.mp4',
    'content_sha256' => hash_file('sha256', $fixture),
    'mime_type' => 'video/mp4',
    'size_bytes' => filesize($fixture),
];
putenv('VALUE_VIDEO_FFPROBE_BIN');
reject(
    fn() => Inspection::inspect($asset),
    'MEDIA_INSPECTION_DISABLED'
);
putenv('VALUE_VIDEO_FFPROBE_BIN=/nonexistent/ffprobe');
reject(
    fn() => Inspection::inspect($asset),
    'MEDIA_INSPECTION_DISABLED'
);
putenv('VALUE_VIDEO_FFPROBE_BIN=' . $binary);
$result = Inspection::inspect($asset);
check(
    $result['inspection_verified'] === true,
    'Inspection verified'
);
check(
    $result['full_decode_verified'] === false,
    'No false full decode claim'
);
check(
    $result['content_sha256'] === $asset['content_sha256'],
    'SHA binding'
);
check(
    $result['size_bytes'] === $asset['size_bytes'],
    'Size binding'
);
check(
    $result['mime_type'] === 'video/mp4',
    'MP4 format'
);
check(
    $result['duration_ms'] === 30000,
    'Measured fixture duration'
);
check(
    count($result['video_streams']) >= 1,
    'Video stream detected'
);
check(
    $result['video_streams'][0]['width'] === 640,
    'Measured width'
);
check(
    $result['video_streams'][0]['height'] === 360,
    'Measured height'
);
check(
    $result['video_streams'][0]['codec'] === 'mpeg4',
    'Measured codec'
);
$wrongSize = $asset;
$wrongSize['size_bytes']++;
reject(
    fn() => Inspection::inspect($wrongSize),
    'MEDIA_INTEGRITY_FAILED'
);
$wrongSha = $asset;
$wrongSha['content_sha256'] = str_repeat('0', 64);
reject(
    fn() => Inspection::inspect($wrongSha),
    'MEDIA_INTEGRITY_FAILED'
);
$invalid = $root . '/videos/invalid-inspection.mp4';
try {
    file_put_contents($invalid, 'not a video');
    $invalidAsset = [
        'object_key' => 'videos/invalid-inspection.mp4',
        'content_sha256' => hash_file('sha256', $invalid),
        'mime_type' => 'video/mp4',
        'size_bytes' => filesize($invalid),
    ];
    reject(
        fn() => Inspection::inspect($invalidAsset),
        'INVALID_VIDEO'
    );
} finally {
    if (is_file($invalid)) {
        unlink($invalid);
    }
}
check(
    Inspection::inspect($asset) === $result,
    'Repeatable inspection'
);
echo "Video media inspection: $n checks passed\n";
