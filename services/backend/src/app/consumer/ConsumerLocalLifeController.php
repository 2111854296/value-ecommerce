<?php
declare(strict_types=1);

namespace app\consumer;

use app\LocalLifePublicRead;
use DomainException;
use InvalidArgumentException;
use think\Request;
use think\Response;

/**
 * Local-life public read projection via A LocalLifePublicRead.
 * Distance stays null; no trade actions.
 */
final class ConsumerLocalLifeController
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
        return getenv('CONSUMER_LOCAL_LIFE_ENABLED') === '1';
    }

    private static function db(): \PDO
    {
        $host = getenv('VALUE_DB_HOST');
        $name = getenv('VALUE_DB_NAME');
        $user = getenv('VALUE_DB_USER');
        $password = getenv('VALUE_DB_PASSWORD');
        $port = getenv('VALUE_DB_PORT') ?: '3306';
        if (!$host || !$name || !$user || $password === false) {
            throw new \RuntimeException('Database unavailable');
        }
        return new \PDO(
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
    }

    private static function mapThrowable(\Throwable $e): Response
    {
        if ($e instanceof InvalidArgumentException) {
            return self::error('INVALID_REQUEST', 422);
        }
        if ($e instanceof DomainException) {
            return match ($e->getMessage()) {
                'NOT_FOUND' => self::error('NOT_FOUND', 404),
                'LOCAL_LIFE_DISABLED' => self::error('CAPABILITY_DISABLED', 503),
                default => self::error('SERVICE_UNAVAILABLE', 503),
            };
        }
        return self::error('SERVICE_UNAVAILABLE', 503);
    }

    public static function categories(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            return self::reply(['data' => LocalLifePublicRead::categories(self::db())]);
        } catch (\Throwable $e) {
            return self::mapThrowable($e);
        }
    }

    public static function services(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $query = $request->get(false);
        if (!is_array($query) || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $allowed = ['page', 'page_size', 'category', 'q'];
        if (array_diff(array_keys($query), $allowed) !== []) {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = $query['page'] ?? '1';
        $size = $query['page_size'] ?? '20';
        $category = isset($query['category']) ? trim((string) $query['category']) : '';
        $keyword = isset($query['q']) ? trim((string) $query['q']) : '';
        try {
            $db = self::db();
            $data = LocalLifePublicRead::list($db, is_numeric($page) ? (int) $page : $page, is_numeric($size) ? (int) $size : $size, $category, $keyword);
            if (!isset($data['truncated'])) {
                $data['truncated'] = ((int) $data['page'] * (int) $data['page_size']) < (int) $data['total'];
            }
            $cats = LocalLifePublicRead::categories($db);
            $data['categories'] = $cats['items'] ?? [];
            return self::reply(['data' => $data]);
        } catch (\Throwable $e) {
            return self::mapThrowable($e);
        }
    }

    public static function serviceDetail(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $publicId = $request->route('id');
        if (!is_string($publicId) || $publicId === '') {
            return self::error('NOT_FOUND', 404);
        }
        try {
            return self::reply(['data' => LocalLifePublicRead::detail(self::db(), $publicId)]);
        } catch (\Throwable $e) {
            return self::mapThrowable($e);
        }
    }
}
