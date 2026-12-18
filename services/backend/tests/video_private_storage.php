<?php
declare(strict_types=1);
require_once dirname(__DIR__)
    . '/src/app/VideoPrivateStorage.php';
use app\VideoPrivateStorage;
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
    } catch (DomainException $e) {
        check($e->getMessage() === $expected, $expected);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $expected);
}
check(
    VideoPrivateStorage::range(100, null) === [
        'status' => 200,
        'start' => 0,
        'end' => 99,
        'length' => 100,
    ],
    'full response'
);
check(
    VideoPrivateStorage::range(100, 'bytes=0-9') === [
        'status' => 206,
        'start' => 0,
        'end' => 9,
        'length' => 10,
    ],
    'partial response'
);
check(
    VideoPrivateStorage::range(100, 'bytes=90-')['length'] === 10,
    'open ended range'
);
check(
    VideoPrivateStorage::range(100, 'bytes=-10')['start'] === 90,
    'suffix range'
);
check(
    VideoPrivateStorage::range(100, 'bytes=90-200')['end'] === 99,
    'clamped range'
);
check(
    VideoPrivateStorage::range(100, 'bytes=-200')['length'] === 100,
    'oversized suffix'
);
foreach ([
    'bytes=100-',
    'bytes=20-10',
    'bytes=-0',
    'bytes=-',
    'bytes=0-1,5-9',
    'items=0-9',
    'bytes=abc-def',
    'bytes=999999999999999999999-',
] as $header) {
    reject(
        fn() => VideoPrivateStorage::range(100, $header),
        'RANGE_NOT_SATISFIABLE'
    );
}
$root = sys_get_temp_dir()
    . DIRECTORY_SEPARATOR
    . 'value-video-' . bin2hex(random_bytes(8));
$previous = getenv('VALUE_VIDEO_STORAGE_ROOT');
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot create fixture directory');
}
$file = $root . DIRECTORY_SEPARATOR . 'fixture.mp4';
try {
    // Byte fixture only, not a playable video.
    $bytes = random_bytes(256);
    if (file_put_contents($file, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Cannot write fixture');
    }
    putenv('VALUE_VIDEO_STORAGE_ROOT=' . $root);
    $asset = [
        'object_key' => 'fixture.mp4',
        'content_sha256' => hash('sha256', $bytes),
        'mime_type' => 'video/mp4',
    ];
    $opened = VideoPrivateStorage::open($asset);
    try {
        check($opened['size'] === 256, 'file size');
        check(
            stream_get_contents($opened['handle']) === $bytes,
            'original bytes'
        );
        check(fseek($opened['handle'], 10) === 0, 'seek');
        check(
            fread($opened['handle'], 20) === substr($bytes, 10, 20),
            'partial bytes'
        );
    } finally {
        fclose($opened['handle']);
    }
    reject(
        fn() => VideoPrivateStorage::open(
            array_replace($asset, ['object_key' => '../fixture.mp4'])
        ),
        'INVALID_MEDIA'
    );
    reject(
        fn() => VideoPrivateStorage::open(
            array_replace($asset, ['object_key' => '/fixture.mp4'])
        ),
        'INVALID_MEDIA'
    );
    reject(
        fn() => VideoPrivateStorage::open(
            array_replace($asset, ['mime_type' => 'text/html'])
        ),
        'INVALID_MEDIA'
    );
    reject(
        fn() => VideoPrivateStorage::open(
            array_replace($asset, ['object_key' => 'missing.mp4'])
        ),
        'MEDIA_UNAVAILABLE'
    );
    reject(
        fn() => VideoPrivateStorage::open(
            array_replace($asset, [
                'content_sha256' => str_repeat('0', 64),
            ])
        ),
        'MEDIA_INTEGRITY_FAILED'
    );
    file_put_contents($file, random_bytes(256));
    reject(
        fn() => VideoPrivateStorage::open($asset),
        'MEDIA_INTEGRITY_FAILED'
    );
    putenv('VALUE_VIDEO_STORAGE_ROOT');
    reject(
        fn() => VideoPrivateStorage::open($asset),
        'MEDIA_STORAGE_DISABLED'
    );
} finally {
    if ($previous === false) {
        putenv('VALUE_VIDEO_STORAGE_ROOT');
    } else {
        putenv('VALUE_VIDEO_STORAGE_ROOT=' . $previous);
    }
    if (is_file($file)) {
        unlink($file);
    }
    rmdir($root);
}
echo "Video private storage: $n checks passed\n";
