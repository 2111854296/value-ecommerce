<?php
declare(strict_types=1);

namespace app\consumer;

/**
 * Host-local fallback limiter. Production activation also requires an approved
 * shared edge limiter when the API runs on more than one host.
 */
final class ConsumerAuthRateLimiter
{
    public static function allow(string $bucket, int $limit, int $windowSeconds): bool
    {
        $directory = getenv('CONSUMER_AUTH_RATE_DIR') ?: sys_get_temp_dir() . '/value-ecommerce-consumer-auth-rate';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            return false;
        }
        @chmod($directory, 0700);

        $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . hash('sha256', $bucket) . '.json';
        $handle = @fopen($path, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            return false;
        }

        try {
            $now = time();
            $raw = stream_get_contents($handle);
            $events = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($events)) {
                $events = [];
            }
            $events = array_values(array_filter($events, static fn ($at): bool =>
                is_int($at) && $at > $now - $windowSeconds
            ));
            if (count($events) >= $limit) {
                return false;
            }
            $events[] = $now;
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, json_encode($events, JSON_THROW_ON_ERROR));
            fflush($handle);
            @chmod($path, 0600);
            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
