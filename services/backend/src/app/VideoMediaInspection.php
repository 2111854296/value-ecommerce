<?php
declare(strict_types=1);
namespace app;
use DomainException;
require_once __DIR__ . '/VideoPrivateStorage.php';
final class VideoMediaInspection
{
    private const MAX_OUTPUT = 65536;
    private const TIMEOUT_SECONDS = 15;
    public static function inspect(array $asset): array
    {
        $binary = getenv('VALUE_VIDEO_FFPROBE_BIN');
        if (!is_string($binary)
            || $binary === ''
            || !str_starts_with($binary, '/')
            || !is_file($binary)
            || !is_executable($binary)
            || !function_exists('proc_open')) {
            throw new DomainException('MEDIA_INSPECTION_DISABLED');
        }
        $opened = VideoPrivateStorage::open($asset);
        $source = $opened['handle'];
        $process = null;
        $pipes = [];
        try {
            if (isset($asset['size_bytes'])
                && (string)$opened['size']
                    !== (string)$asset['size_bytes']) {
                throw new DomainException(
                    'MEDIA_INTEGRITY_FAILED'
                );
            }
            $command = [
                $binary,
                '-v', 'error',
                '-protocol_whitelist', 'pipe',
                '-probesize', '5000000',
                '-analyzeduration', '5000000',
                '-show_entries',
                'format=duration,format_name:stream=codec_type,codec_name,width,height',
                '-of', 'json',
                '-i', 'pipe:0',
            ];
            $process = @proc_open(
                $command,
                [
                    0 => $source,
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes,
                null,
                ['LANG' => 'C', 'LC_ALL' => 'C'],
                ['bypass_shell' => true]
            );
            if (!is_resource($process)) {
                throw new DomainException(
                    'MEDIA_INSPECTION_UNAVAILABLE'
                );
            }
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $stdout = '';
            $stderr = '';
            $deadline = hrtime(true)
                + self::TIMEOUT_SECONDS * 1000000000;
            $exitCode = null;
            while (true) {
                if (hrtime(true) >= $deadline) {
                    throw new DomainException(
                        'MEDIA_INSPECTION_TIMEOUT'
                    );
                }
                $stdout .= (string)fread($pipes[1], 8192);
                $stderr .= (string)fread($pipes[2], 8192);
                if (strlen($stdout) + strlen($stderr)
                    > self::MAX_OUTPUT) {
                    throw new DomainException(
                        'MEDIA_INSPECTION_FAILED'
                    );
                }
                $status = proc_get_status($process);
                if (!$status['running'] && $exitCode === null) {
                    $exitCode = $status['exitcode'];
                }
                if ($exitCode !== null
                    && feof($pipes[1])
                    && feof($pipes[2])) {
                    break;
                }
                usleep(10000);
            }
            if ($exitCode !== 0 || trim($stderr) !== '') {
                throw new DomainException('INVALID_VIDEO');
            }
            try {
                $data = json_decode(
                    $stdout, true, 32, JSON_THROW_ON_ERROR
                );
            } catch (\JsonException $e) {
                throw new DomainException(
                    'MEDIA_INSPECTION_FAILED'
                );
            }
            $duration = $data['format']['duration'] ?? null;
            $format = $data['format']['format_name'] ?? null;
            if (!is_string($duration)
                || !preg_match(
                    '/\A[0-9]+(?:\.[0-9]+)?\z/D',
                    $duration
                )
                || !is_string($format)) {
                throw new DomainException('INVALID_VIDEO');
            }
            $seconds = (float)$duration;
            if (!is_finite($seconds)
                || $seconds <= 0
                || $seconds > 86400) {
                throw new DomainException('INVALID_VIDEO');
            }
            $durationMs = (int)round($seconds * 1000);
            if ($durationMs < 1) {
                throw new DomainException('INVALID_VIDEO');
            }
            $formats = explode(',', $format);
            $formatMatches = match ($opened['mime_type']) {
                'video/mp4' => in_array('mp4', $formats, true),
                'video/webm' => in_array('webm', $formats, true),
                default => false,
            };
            if (!$formatMatches) {
                throw new DomainException('INVALID_VIDEO');
            }
            $videoStreams = [];
            foreach (($data['streams'] ?? []) as $stream) {
                if (($stream['codec_type'] ?? null) !== 'video') {
                    continue;
                }
                $width = $stream['width'] ?? null;
                $height = $stream['height'] ?? null;
                $codec = $stream['codec_name'] ?? null;
                if (!is_int($width)
                    || !is_int($height)
                    || $width < 1
                    || $height < 1
                    || !is_string($codec)
                    || !preg_match(
                        '/\A[a-zA-Z0-9_-]{1,64}\z/D',
                        $codec
                    )) {
                    throw new DomainException('INVALID_VIDEO');
                }
                $videoStreams[] = [
                    'codec' => $codec,
                    'width' => $width,
                    'height' => $height,
                ];
            }
            if ($videoStreams === []) {
                throw new DomainException('INVALID_VIDEO');
            }
            return [
                'content_sha256' => $opened['content_sha256'],
                'size_bytes' => $opened['size'],
                'mime_type' => $opened['mime_type'],
                'duration_ms' => $durationMs,
                'video_streams' => $videoStreams,
                'inspection_verified' => true,
                'full_decode_verified' => false,
            ];
        } finally {
            if (is_resource($process)) {
                $status = proc_get_status($process);
                if ($status['running']) {
                    @proc_terminate($process, 9);
                }
            }
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            if (is_resource($process)) {
                proc_close($process);
            }
            if (is_resource($source)) {
                fclose($source);
            }
        }
    }
}
