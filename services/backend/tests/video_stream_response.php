<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/vendor/autoload.php';
require_once dirname(__DIR__) . '/src/app/VideoStreamResponse.php';
use app\VideoStreamResponse;
$n = 0;
function check(bool $ok, string $label): void
{
    global $n;
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $n++;
}
function verifyStream(
    string $bytes,
    int $start,
    int $length,
    int $status
): void {
    $file = tmpfile();
    if ($file === false) {
        throw new RuntimeException('Cannot create fixture');
    }
    fwrite($file, $bytes);
    $response = new VideoStreamResponse(
        $file,
        $status,
        $start,
        $length,
        [
            'Content-Type' => 'video/mp4',
            'Content-Length' => (string)$length,
            'Cache-Control' => 'private, no-store',
        ]
    );
    check($response->getCode() === $status, 'HTTP status');
    check($response->getContent() === '', 'No eager buffering');
    $method = new ReflectionMethod(
        VideoStreamResponse::class,
        'sendData'
    );
    ob_start();
    try {
        $method->invoke($response, '');
        $actual = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    check(
        $actual === substr($bytes, $start, $length),
        'Exact streamed bytes'
    );
    check(!is_resource($file), 'File handle closed');
}
$bytes = random_bytes(5 * 1024 * 1024 + 123);
verifyStream($bytes, 0, strlen($bytes), 200);
verifyStream($bytes, 100, 200000, 206);
verifyStream($bytes, strlen($bytes) - 100, 100, 206);
echo "Video stream response: $n checks passed\n";
