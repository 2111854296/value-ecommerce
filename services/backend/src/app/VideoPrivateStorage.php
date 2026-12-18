<?php
declare(strict_types=1);
namespace app;
use DomainException;
final class VideoPrivateStorage
{
    public static function open(array $asset): array
    {
        $configured = getenv('VALUE_VIDEO_STORAGE_ROOT');
        if (!is_string($configured) || $configured === '') {
            throw new DomainException('MEDIA_STORAGE_DISABLED');
        }
        $root = realpath($configured);
        $public = realpath(dirname(__DIR__) . '/public');
        if ($root === false || !is_dir($root) || $public === false) {
            throw new DomainException('MEDIA_STORAGE_DISABLED');
        }
        $normalize = static function (string $path): string {
            $path = rtrim(str_replace('\\', '/', $path), '/');
            return DIRECTORY_SEPARATOR === '\\'
                ? strtolower($path) : $path;
        };
        $base = $normalize($root);
        $web = $normalize($public);
        if ($base === $web
            || str_starts_with($base, $web . '/')
            || str_starts_with($web, $base . '/')) {
            throw new DomainException('MEDIA_STORAGE_DISABLED');
        }
        $key = $asset['object_key'] ?? null;
        $sha = $asset['content_sha256'] ?? null;
        $mime = $asset['mime_type'] ?? null;
        if (!is_string($key)
            || !preg_match(
                '~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*/?[A-Za-z0-9_-]*\.(mp4|webm)\z~D',
                $key
            )
            || !is_string($sha)
            || !preg_match('/\A[a-f0-9]{64}\z/D', $sha)
            || !in_array($mime, ['video/mp4', 'video/webm'], true)) {
            throw new DomainException('INVALID_MEDIA');
        }
        $extension = pathinfo($key, PATHINFO_EXTENSION);
        if (($extension === 'mp4' && $mime !== 'video/mp4')
            || ($extension === 'webm' && $mime !== 'video/webm')) {
            throw new DomainException('INVALID_MEDIA');
        }
        $candidate = $root;
        foreach (explode('/', $key) as $segment) {
            $candidate .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($candidate)) {
                throw new DomainException('MEDIA_UNAVAILABLE');
            }
        }
        $path = realpath($candidate);
        if ($path === false
            || !str_starts_with($normalize($path), $base . '/')
            || !is_file($path)
            || !is_readable($path)) {
            throw new DomainException('MEDIA_UNAVAILABLE');
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new DomainException('MEDIA_UNAVAILABLE');
        }
        try {
            $stat = fstat($handle);
            if ($stat === false || $stat['size'] < 1) {
                throw new DomainException('MEDIA_UNAVAILABLE');
            }
            $context = hash_init('sha256');
            $read = hash_update_stream($context, $handle);
            if ($read !== $stat['size']
                || !hash_equals($sha, hash_final($context))
                || !rewind($handle)) {
                throw new DomainException('MEDIA_INTEGRITY_FAILED');
            }
            return [
                'handle' => $handle,
                'size' => $stat['size'],
                'mime_type' => $mime,
                'content_sha256' => $sha,
            ];
        } catch (\Throwable $e) {
            fclose($handle);
            throw $e;
        }
    }
    public static function range(
        int $size,
        ?string $header
    ): array {
        if ($size < 1) {
            throw new DomainException('MEDIA_UNAVAILABLE');
        }
        if ($header === null || $header === '') {
            return [
                'status' => 200,
                'start' => 0,
                'end' => $size - 1,
                'length' => $size,
            ];
        }
        if (!preg_match(
            '/\Abytes=([0-9]{0,18})-([0-9]{0,18})\z/D',
            $header,
            $match
        ) || ($match[1] === '' && $match[2] === '')) {
            throw new DomainException('RANGE_NOT_SATISFIABLE');
        }
        if ($match[1] === '') {
            $suffix = (int)$match[2];
            if ($suffix < 1) {
                throw new DomainException('RANGE_NOT_SATISFIABLE');
            }
            $start = max(0, $size - $suffix);
            $end = $size - 1;
        } else {
            $start = (int)$match[1];
            $end = $match[2] === ''
                ? $size - 1
                : min((int)$match[2], $size - 1);
        }
        if ($start >= $size || $end < $start) {
            throw new DomainException('RANGE_NOT_SATISFIABLE');
        }
        return [
            'status' => 206,
            'start' => $start,
            'end' => $end,
            'length' => $end - $start + 1,
        ];
    }
}
