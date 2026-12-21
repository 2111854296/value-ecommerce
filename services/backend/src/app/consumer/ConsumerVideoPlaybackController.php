<?php
declare(strict_types=1);

namespace app\consumer;

use app\VideoPlaybackService;
use DomainException;
use think\Request;
use think\Response;

/**
 * Consumer playback descriptor for published+approved video versions.
 * signed_url stays null; never claims media channel or reward success.
 */
final class ConsumerVideoPlaybackController
{
    private static function reply(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::reply(['code' => $code, 'message' => $code], $status);
    }

    private static function gateEnabled(): bool
    {
        return getenv('CONSUMER_VIDEO_PLAYBACK_ENABLED') === '1';
    }

    public static function playback(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $videoId = $request->route('id');
        if (!is_string($videoId) || !preg_match('/^[1-9][0-9]{0,19}$/D', $videoId)) {
            return self::error('NOT_FOUND', 404);
        }
        try {
            $host = getenv('VALUE_DB_HOST');
            $name = getenv('VALUE_DB_NAME');
            $user = getenv('VALUE_DB_USER');
            $password = getenv('VALUE_DB_PASSWORD');
            $port = getenv('VALUE_DB_PORT') ?: '3306';
            if (!$host || !$name || !$user || $password === false) {
                throw new \RuntimeException('Database unavailable');
            }
            $db = new \PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                $user,
                $password,
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_EMULATE_PREPARES => false,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                    \PDO::ATTR_TIMEOUT => 3,
                ]
            );
            $data = VideoPlaybackService::resolve($db, $videoId);
            return self::reply(['data' => $data]);
        } catch (DomainException $e) {
            $code = $e->getMessage();
            return match ($code) {
                'NOT_FOUND' => self::error('NOT_FOUND', 404),
                'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
                'PLAYBACK_UNAVAILABLE' => self::error('PLAYBACK_UNAVAILABLE', 409),
                'PLAYBACK_DISABLED' => self::error('CAPABILITY_DISABLED', 503),
                default => self::error('SERVICE_UNAVAILABLE', 503),
            };
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}
