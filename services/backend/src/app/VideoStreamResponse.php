<?php
declare(strict_types=1);
namespace app;
use think\Response;
/**
 * Private media response for ThinkPHP 8.1.4.
 * Owns the verified file handle until response completion.
 */
final class VideoStreamResponse extends Response
{
    private const CHUNK_BYTES = 65536;
    private $stream = null;
    private int $remaining = 0;
    public function __construct(
        $stream,
        int $status,
        int $start,
        int $length,
        array $headers
    ) {
        if (!is_resource($stream)
            || $start < 0
            || $length < 1
            || !in_array($status, [200, 206], true)) {
            throw new \InvalidArgumentException(
                'Invalid video stream'
            );
        }
        if (fseek($stream, $start) !== 0) {
            throw new \RuntimeException('MEDIA_SEEK_FAILED');
        }
        $this->init('', $status);
        $this->header($headers);
        $this->allowCache(false);
        $this->stream = $stream;
        $this->remaining = $length;
    }
    protected function sendData(string $data): void
    {
        try {
            if (!is_resource($this->stream)) {
                return;
            }
            while ($this->remaining > 0) {
                if (connection_aborted()) {
                    break;
                }
                $length = min(
                    self::CHUNK_BYTES,
                    $this->remaining
                );
                $chunk = fread($this->stream, $length);
                if ($chunk === false || $chunk === '') {
                    throw new \RuntimeException(
                        'MEDIA_STREAM_INCOMPLETE'
                    );
                }
                $this->remaining -= strlen($chunk);
                echo $chunk;
                flush();
            }
        } finally {
            $this->closeStream();
        }
    }
    private function closeStream(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
        $this->stream = null;
    }
    public function __destruct()
    {
        $this->closeStream();
    }
}
