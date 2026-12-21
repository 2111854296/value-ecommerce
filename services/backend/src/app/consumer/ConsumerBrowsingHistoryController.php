<?php
declare(strict_types=1);

namespace app\consumer;

use app\BrowsingHistoryService;
use DomainException;
use think\Request;
use think\Response;

final class ConsumerBrowsingHistoryController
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

    private static function gateEnabled(): bool
    {
        return getenv('CONSUMER_BROWSING_HISTORY_ENABLED') === '1';
    }

    /** @return callable(\PDO): ?string */
    private static function authenticateCallback(Request $request, string $userId): callable
    {
        return static function (\PDO $pdo) use ($request, $userId): ?string {
            return ConsumerAuthService::recheckConsumerSession($pdo, $request, $userId) ? $userId : null;
        };
    }

    /** @return callable(array): bool */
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
            'BROWSE_DISABLED' => self::error('SERVICE_UNAVAILABLE', 503),
            default => self::error('SERVICE_UNAVAILABLE', 503),
        };
    }

    /** @param list<array<string,mixed>> $items */
    private static function buildGroups(array $items): array
    {
        $map = [];
        $order = [];
        foreach ($items as $item) {
            $at = (string) ($item['browsed_at'] ?? $item['viewed_at'] ?? '');
            $key = preg_match('/^(\d{4}-\d{2}-\d{2})/', $at, $m) ? $m[1] : 'unknown';
            if (!isset($map[$key])) {
                $map[$key] = ['group_key' => $key, 'label' => $key, 'items' => []];
                $order[] = $key;
            }
            $map[$key]['items'][] = $item;
        }
        foreach ($map as &$group) {
            $group['count'] = count($group['items']);
            $group['count_label'] = $group['count'] . '件';
        }
        unset($group);
        return array_map(static fn (string $k) => $map[$k], $order);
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
            $result = BrowsingHistoryService::list($ctx['db'], (int) $userId, $page, $size);
            $items = [];
            foreach ($result['items'] as $row) {
                $items[] = [
                    'history_id' => (string) $row['id'],
                    'merchant_id' => (string) $row['merchant_id'],
                    'product_id' => (string) $row['product_id'],
                    'name' => (string) ($row['product_name'] ?? ''),
                    'browsed_at' => (string) $row['viewed_at'],
                    'viewed_at' => (string) $row['viewed_at'],
                ];
            }
            $total = (int) $result['total'];
            $data = [
                'items' => $items,
                'groups' => self::buildGroups($items),
                'page' => $result['page'],
                'page_size' => $result['page_size'],
                'total' => $total,
                'has_more' => $page * $size < $total,
                'manage_supported' => true,
                'batch_delete_supported' => true,
                'summary_label' => '最近浏览',
            ];
            return self::reply(['data' => $data]);
        } catch (DomainException $e) {
            return self::mapDomain($e);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function record(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== []) {
            return self::error('INVALID_REQUEST', 422);
        }
        if (strlen((string) $request->getContent()) > 2048) {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $body = json_decode((string) $request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return self::error('INVALID_REQUEST', 422);
        }
        if (!is_array($body) || array_diff(array_keys($body), ['merchant_id', 'product_id']) !== []
            || !isset($body['merchant_id'], $body['product_id'])) {
            return self::error('INVALID_REQUEST', 422);
        }
        $merchant = (string) $body['merchant_id'];
        $product = (string) $body['product_id'];
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $userId = (string) $ctx['session']['user_id'];
        try {
            $row = BrowsingHistoryService::record(
                $ctx['db'],
                (int) $userId,
                $merchant,
                $product,
                self::authenticateCallback($request, $userId),
                self::authorizeSelf($userId, 'browsing_history_record'),
            );
            return self::reply(['data' => [
                'history_id' => (string) $row['id'],
                'merchant_id' => (string) $row['merchant_id'],
                'product_id' => (string) $row['product_id'],
                'viewed_at' => (string) $row['viewed_at'],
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
        if ($request->get(false) !== []) {
            return self::error('INVALID_REQUEST', 422);
        }
        if (strlen((string) $request->getContent()) > 8192) {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $body = json_decode((string) $request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ids = [];
        if (is_array($body) && isset($body['history_id']) && is_string($body['history_id'])) {
            $ids = [$body['history_id']];
        } elseif (is_array($body) && isset($body['history_ids']) && is_array($body['history_ids'])) {
            $ids = array_values(array_filter(array_map(static fn ($v) => is_string($v) || is_int($v) ? (string) $v : '', $body['history_ids'])));
        }
        if ($ids === [] || count($ids) > 50) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $userId = (string) $ctx['session']['user_id'];
        $auth = self::authenticateCallback($request, $userId);
        $authz = self::authorizeSelf($userId, 'browsing_history_remove');
        $removed = [];
        $failed = [];
        try {
            foreach ($ids as $id) {
                try {
                    BrowsingHistoryService::remove($ctx['db'], (int) $userId, $id, $auth, $authz);
                    $removed[] = $id;
                } catch (DomainException $e) {
                    if ($e->getMessage() === 'NOT_FOUND') {
                        $failed[] = $id;
                    } else {
                        throw $e;
                    }
                }
            }
            return self::reply(['data' => [
                'confirmed' => $removed !== [] && $failed === [],
                'deleted_ids' => $removed,
                'failed_ids' => $failed,
                'message' => $failed === [] && $removed !== []
                    ? '已删除记录'
                    : ($removed === [] ? '删除记录未完成' : '部分删除失败'),
            ]]);
        } catch (DomainException $e) {
            return self::mapDomain($e);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}