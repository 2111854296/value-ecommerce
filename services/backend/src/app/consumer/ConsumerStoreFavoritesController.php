<?php
declare(strict_types=1);

namespace app\consumer;

use app\StoreFavoriteService;
use DomainException;
use think\Request;
use think\Response;

final class ConsumerStoreFavoritesController
{
    private static function reply(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::reply(['code' => $code, 'message' => $code], $status);
    }

    private static function positive(mixed $value, int $max): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $raw = (string) $value;
        return preg_match('/^[1-9][0-9]{0,6}$/D', $raw) && (int) $raw <= $max ? (int) $raw : null;
    }

    private static function favoriteKey(string $merchantId, string $storeId): string
    {
        return $merchantId . ':' . $storeId;
    }

    private static function gateEnabled(): bool
    {
        return getenv('CONSUMER_STORE_FAVORITES_ENABLED') === '1';
    }

    private static function authenticateCallback(Request $request, string $userId): callable
    {
        return static function (\PDO $pdo) use ($request, $userId): ?string {
            return ConsumerAuthService::recheckConsumerSession($pdo, $request, $userId) ? $userId : null;
        };
    }

    private static function authorizeSelf(string $userId, string $action): callable
    {
        return static function (array $scope) use ($userId, $action): bool {
            return ($scope['action'] ?? null) === $action && ($scope['user_id'] ?? null) === $userId;
        };
    }

    private static function mapDomain(DomainException $e): Response
    {
        $code = $e->getMessage();
        return match ($code) {
            'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
            'FORBIDDEN' => self::error('FORBIDDEN', 403),
            'NOT_FOUND' => self::error('NOT_FOUND', 404),
            'STORE_FAVORITE_DISABLED' => self::error('SERVICE_UNAVAILABLE', 503),
            default => self::error('SERVICE_UNAVAILABLE', 503),
        };
    }

    private static function mapListItem(array $row): array
    {
        $merchantId = (string) $row['merchant_id'];
        $storeId = (string) $row['store_id'];
        return [
            'favorite_id' => self::favoriteKey($merchantId, $storeId),
            'merchant_id' => $merchantId,
            'store_id' => $storeId,
            'merchant_public_id' => (string) ($row['merchant_public_id'] ?? ''),
            'name' => (string) ($row['store_name'] ?? ''),
            'store_name' => (string) ($row['store_name'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'favorited' => true,
            'accessible' => true,
            'visit' => [
                'available' => true,
                'path' => '/pages/store-home/index?store_id=' . rawurlencode($storeId),
            ],
        ];
    }

    private static function resolveStore(\PDO $db, string $storeId, ?string $merchantId): ?array
    {
        if ($merchantId !== null && preg_match('/\A[1-9][0-9]{0,19}\z/D', $merchantId)) {
            $q = $db->prepare('SELECT CAST(merchant_id AS CHAR) AS merchant_id,CAST(id AS CHAR) AS store_id FROM stores WHERE merchant_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED)');
            $q->execute([$merchantId, $storeId]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            return $row === false ? null : $row;
        }
        if (!preg_match('/\A[1-9][0-9]{0,19}\z/D', $storeId)) {
            return null;
        }
        $q = $db->prepare('SELECT CAST(merchant_id AS CHAR) AS merchant_id,CAST(id AS CHAR) AS store_id FROM stores WHERE id=CAST(? AS UNSIGNED)');
        $q->execute([$storeId]);
        $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            return null;
        }
        return $rows[0];
    }

    public static function listing(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $params = $request->get(false);
        if (array_diff(array_keys($params), ['page', 'page_size']) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = self::positive($params['page'] ?? '1', 1000000);
        $size = self::positive($params['page_size'] ?? '20', 100);
        if ($page === null || $size === null) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $userId = (string) $ctx['session']['user_id'];
        try {
            $result = StoreFavoriteService::list($ctx['db'], (int) $userId, $page, $size);
            $items = array_map(static fn (array $row) => self::mapListItem($row), $result['items']);
            $total = (int) $result['total'];
            return self::reply(['data' => [
                'items' => $items,
                'page' => $result['page'],
                'page_size' => $result['page_size'],
                'total' => $total,
                'has_more' => $page * $size < $total,
                'manage_supported' => true,
                'batch_remove_supported' => true,
                'summary_label' => '共 ' . $total . ' 家店铺',
            ]]);
        } catch (DomainException $e) {
            return self::mapDomain($e);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function toggle(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || strlen((string) $request->getContent()) > 4096) {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $body = json_decode((string) $request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return self::error('INVALID_REQUEST', 422);
        }
        if (!is_array($body) || !isset($body['store_id']) || !is_string($body['store_id']) && !is_int($body['store_id'])) {
            return self::error('INVALID_REQUEST', 422);
        }
        $storeId = (string) $body['store_id'];
        $merchantHint = isset($body['merchant_id']) ? (string) $body['merchant_id'] : null;
        $want = array_key_exists('favorited', $body) ? (bool) $body['favorited'] : null;
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $userId = (string) $ctx['session']['user_id'];
        $db = $ctx['db'];
        try {
            $store = self::resolveStore($db, $storeId, $merchantHint);
            if ($store === null) {
                return self::error('NOT_FOUND', 404);
            }
            $merchantId = (string) $store['merchant_id'];
            $auth = self::authenticateCallback($request, $userId);
            $authToggle = self::authorizeSelf($userId, 'store_favorite_toggle');
            $authRemove = self::authorizeSelf($userId, 'store_favorite_remove');
            $exists = $db->prepare('SELECT 1 FROM store_favorites WHERE user_id=CAST(? AS UNSIGNED) AND merchant_id=CAST(? AS UNSIGNED) AND store_id=CAST(? AS UNSIGNED)');
            $exists->execute([$userId, $merchantId, $storeId]);
            $favorited = $exists->fetchColumn() !== false;
            if ($want === null) {
                $row = StoreFavoriteService::toggle($db, (int) $userId, $merchantId, $storeId, $auth, $authToggle);
                $favorited = $row['favorited'] === true;
            } elseif ($want && !$favorited) {
                StoreFavoriteService::toggle($db, (int) $userId, $merchantId, $storeId, $auth, $authToggle);
                $favorited = true;
            } elseif (!$want && $favorited) {
                StoreFavoriteService::remove($db, (int) $userId, $merchantId, $storeId, $auth, $authRemove);
                $favorited = false;
            }
            $favId = $favorited ? self::favoriteKey($merchantId, $storeId) : null;
            return self::reply(['data' => [
                'confirmed' => true,
                'favorited' => $favorited,
                'merchant_id' => $merchantId,
                'store_id' => $storeId,
                'favorite_id' => $favId,
                'message' => $favorited ? '已收藏' : '已取消收藏',
            ]]);
        } catch (DomainException $e) {
            return self::mapDomain($e);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function remove(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || strlen((string) $request->getContent()) > 8192) {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $body = json_decode((string) $request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return self::error('INVALID_REQUEST', 422);
        }
        $pairs = [];
        if (is_array($body) && isset($body['merchant_id'], $body['store_id'])) {
            $pairs[] = [(string) $body['merchant_id'], (string) $body['store_id']];
        } elseif (is_array($body) && isset($body['favorite_ids']) && is_array($body['favorite_ids'])) {
            foreach ($body['favorite_ids'] as $fid) {
                if (!is_string($fid) && !is_int($fid)) {
                    continue;
                }
                $parts = explode(':', (string) $fid, 2);
                if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                    $pairs[] = [$parts[0], $parts[1]];
                }
            }
        }
        if ($pairs === [] || count($pairs) > 50) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $userId = (string) $ctx['session']['user_id'];
        $auth = self::authenticateCallback($request, $userId);
        $authz = self::authorizeSelf($userId, 'store_favorite_remove');
        $removed = [];
        $failed = [];
        try {
            foreach ($pairs as [$merchantId, $storeId]) {
                try {
                    StoreFavoriteService::remove($ctx['db'], (int) $userId, $merchantId, $storeId, $auth, $authz);
                    $removed[] = self::favoriteKey($merchantId, $storeId);
                } catch (DomainException $e) {
                    if (in_array($e->getMessage(), ['NOT_FOUND', 'INVALID_REQUEST'], true)) {
                        $failed[] = self::favoriteKey($merchantId, $storeId);
                    } else {
                        throw $e;
                    }
                }
            }
            return self::reply(['data' => [
                'confirmed' => $removed !== [] && $failed === [],
                'removed_ids' => $removed,
                'failed_ids' => $failed,
                'message' => $failed === [] && $removed !== [] ? '已取消收藏' : '部分取消失败',
            ]]);
        } catch (DomainException $e) {
            return self::mapDomain($e);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}