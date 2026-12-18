<?php
declare(strict_types=1);
namespace app;
use DomainException;
require_once __DIR__ . '/VideoPrivateStorage.php';
/**
 * Internal private media writer.
 * Caller must authorize upload before invoking this service.
 * No public URL, publication or reward side effects.
 */
final class VideoPrivateWriter
{
    public static function store($source, string $expectedSha): array
    {
        if (!is_resource($source)
            || !preg_match('/\A[a-f0-9]{64}\z/D', $expectedSha)) {
            throw new DomainException('INVALID_MEDIA');
        }
        $configured = getenv('VALUE_VIDEO_STORAGE_ROOT');
        $limit = getenv('VALUE_VIDEO_MAX_UPLOAD_BYTES');
        if (!is_string($configured)
            || $configured === ''
            || !is_string($limit)
            || !preg_match('/\A[1-9][0-9]{0,9}\z/D', $limit)) {
            throw new DomainException('MEDIA_UPLOAD_DISABLED');
        }
        $root = realpath($configured);
        $public = realpath(dirname(__DIR__) . '/public');
        if ($root === false || $public === false
            || !is_dir($root) || !is_writable($root)) {
            throw new DomainException('MEDIA_UPLOAD_DISABLED');
        }
        $normalize = static function (string $p): string {
            $p = rtrim(str_replace('\\', '/', $p), '/');
            return DIRECTORY_SEPARATOR === '\\'
                ? strtolower($p) : $p;
        };
        $base = $normalize($root);
        $web = $normalize($public);
        if ($base === $web
            || str_starts_with($base, $web . '/')
            || str_starts_with($web, $base . '/')) {
            throw new DomainException('MEDIA_UPLOAD_DISABLED');
        }
        $dir = $root . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($dir)
            && !@mkdir($dir, 0700)
            && !is_dir($dir)) {
            throw new DomainException('MEDIA_WRITE_FAILED');
        }
        if (is_link($dir)
            || realpath($dir) === false
            || $normalize(realpath($dir)) !== $base . '/uploads') {
            throw new DomainException('MEDIA_WRITE_FAILED');
        }
        $temp = $dir . DIRECTORY_SEPARATOR
            . bin2hex(random_bytes(24)) . '.part';
        $output = @fopen($temp, 'xb');
        if ($output === false) {
            throw new DomainException('MEDIA_WRITE_FAILED');
        }
        $size = 0;
        $context = hash_init('sha256');
        try {
            if (!@chmod($temp, 0600)) {
                throw new DomainException('MEDIA_WRITE_FAILED');
            }
            while (!feof($source)) {
                $chunk = fread($source, 65536);
                if ($chunk === false
                    || ($chunk === '' && !feof($source))) {
                    throw new DomainException('MEDIA_READ_FAILED');
                }
                if ($chunk === '') {
                    break;
                }
                $size += strlen($chunk);
                if ($size > (int)$limit) {
                    throw new DomainException('MEDIA_TOO_LARGE');
                }
                hash_update($context, $chunk);
                if (fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new DomainException('MEDIA_WRITE_FAILED');
                }
            }
            if ($size < 1) {
                throw new DomainException('INVALID_MEDIA');
            }
            $sha = hash_final($context);
            if (!hash_equals($expectedSha, $sha)) {
                throw new DomainException('MEDIA_INTEGRITY_FAILED');
            }
            if (!fflush($output)) {
                throw new DomainException('MEDIA_WRITE_FAILED');
            }
            fclose($output);
            $output = null;
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($temp);
            $extension = match ($mime) {
                'video/mp4' => 'mp4',
                'video/webm' => 'webm',
                default => throw new DomainException('INVALID_MEDIA'),
            };
            $key = 'uploads/' . $sha . '.' . $extension;
            $target = $root . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $key);
            $asset = [
                'object_key' => $key,
                'content_sha256' => $sha,
                'mime_type' => $mime,
            ];
            // Atomic publication without overwriting existing bytes.
            if (!@link($temp, $target)
                && !is_file($target)) {
                throw new DomainException('MEDIA_WRITE_FAILED');
            }
            $verified = VideoPrivateStorage::open($asset);
            try {
                if ($verified['size'] !== $size) {
                    throw new DomainException('MEDIA_INTEGRITY_FAILED');
                }
            } finally {
                fclose($verified['handle']);
            }
            return $asset + [
                'size' => $size,
                'published' => false,
                'reward_eligible' => false,
            ];
        } finally {
            if (is_resource($output)) {
                fclose($output);
            }
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
