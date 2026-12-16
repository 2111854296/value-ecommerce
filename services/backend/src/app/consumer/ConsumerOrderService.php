<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

final class ConsumerOrderService
{
    private static function response(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::response(['code' => $code, 'message' => $code], $status);
    }

    private static function context(Request $request): array|Response
    {
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        return ConsumerAuthService::consumerContext($request);
    }

    private static function publicId(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $value)
            ? strtolower($value)
            : null;
    }

    public static function listing(Request $request): Response
    {
        $params = $request->get(false);
        if (trim((string) $request->getContent()) !== '' || array_diff(array_keys($params), ['page', 'page_size', 'status', 'date_from', 'date_to', 'sort']) !== []) {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = self::positiveInt($params['page'] ?? '1', 1000000);
        $size = self::positiveInt($params['page_size'] ?? '100', 100);
        if ($page === null || $size === null) {
            return self::error('INVALID_REQUEST', 422);
        }
        $status = $params['status'] ?? null;
        $from = $params['date_from'] ?? null;
        $to = $params['date_to'] ?? null;
        $sort = $params['sort'] ?? 'newest';
        if (($status !== null && (!is_string($status) || !preg_match('/^[a-z][a-z0-9_]{0,23}$/D', $status)))
            || ($from !== null && !self::validDate($from))
            || ($to !== null && !self::validDate($to))
            || ($from !== null && $to !== null && $from > $to)
            || !in_array($sort, ['newest', 'oldest'], true)) {
            return self::error('INVALID_REQUEST', 422);
        }
        $context = ConsumerAuthService::consumerContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        try {
            $db = $context['db'];
            $userId = $context['session']['user_id'];
            $offset = ($page - 1) * $size;
            $scope = ' FROM orders o JOIN merchants m ON m.id=o.merchant_id JOIN stores st ON st.merchant_id=o.merchant_id AND st.id=o.store_id WHERE o.buyer_id=CAST(? AS UNSIGNED)';
            $bindings = [$userId];
            if ($status !== null) {
                $scope .= ' AND o.status = ?';
                $bindings[] = $status;
            }
            if ($from !== null) {
                $scope .= ' AND o.created_at >= ?';
                $bindings[] = $from . ' 00:00:00';
            }
            if ($to !== null) {
                $scope .= ' AND o.created_at <= ?';
                $bindings[] = $to . ' 23:59:59';
            }
            $direction = $sort === 'oldest' ? 'ASC' : 'DESC';
            $count = $db->prepare('SELECT COUNT(*)' . $scope);
            $count->execute($bindings);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare('SELECT CAST(o.public_id AS CHAR) AS public_id,o.status,CAST(o.total_amount AS CHAR) AS total_amount,o.created_at,m.name AS merchant_name,st.name AS store_name,CAST((SELECT COUNT(*) FROM order_items oi WHERE oi.merchant_id=o.merchant_id AND oi.order_id=o.id) AS CHAR) AS item_count' . $scope . ' ORDER BY o.created_at ' . $direction . ',o.id ' . $direction . ' LIMIT ' . $size . ' OFFSET ' . $offset);
            $query->execute($bindings);
            return self::response(['data' => [
                'items' => $query->fetchAll(),
                'page' => $page,
                'page_size' => $size,
                'total' => $total,
                'truncated' => $total > $offset + $size,
            ]]);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    private static function validDate(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) {
            return false;
        }
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function positiveInt(mixed $value, int $max): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $raw = (string) $value;
        if (!preg_match('/^[1-9][0-9]{0,6}$/D', $raw)) {
            return null;
        }
        $number = (int) $raw;
        return $number <= $max ? $number : null;
    }

    public static function detail(Request $request): Response
    {
        $params = $request->get(false);
        if (array_diff(array_keys($params), ['page','page_size']) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = self::positiveInt($params['page'] ?? '1', 1000000);
        $size = self::positiveInt($params['page_size'] ?? '100', 100);
        if ($page === null || $size === null) { return self::error('INVALID_REQUEST',422); }
        $context = ConsumerAuthService::consumerContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $publicId = self::publicId($request->route('id'));
        if ($publicId === null) {
            return self::error('NOT_FOUND', 404);
        }

        try {
            $db = $context['db'];
            $db->beginTransaction();
            $query = $db->prepare(
                'SELECT o.id,o.merchant_id,CAST(o.public_id AS CHAR) AS public_id,o.status,CAST(o.total_amount AS CHAR) AS total_amount,o.created_at,m.name AS merchant_name,st.name AS store_name FROM orders o JOIN merchants m ON m.id=o.merchant_id JOIN stores st ON st.merchant_id=o.merchant_id AND st.id=o.store_id WHERE o.public_id=? AND o.buyer_id=CAST(? AS UNSIGNED) LIMIT 1'
            );
            $query->execute([$publicId, $context['session']['user_id']]);
            $order = $query->fetch();
            if (!$order) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            $count = $db->prepare('SELECT COUNT(*) FROM order_items WHERE merchant_id=? AND order_id=?');
            $count->execute([$order['merchant_id'], $order['id']]);
            $total = (int) $count->fetchColumn();
            $items = $db->prepare(
                'SELECT sku_name_snapshot,CAST(quantity AS CHAR) AS quantity,CAST(unit_price AS CHAR) AS unit_price FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY id LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size)
            );
            $items->execute([$order['merchant_id'], $order['id']]);
            $order['items'] = $items->fetchAll();
            $order['items_page'] = $page;
            $order['items_page_size'] = $size;
            $order['items_total'] = $total;
            $order['items_truncated'] = $total > ($page - 1) * $size + count($order['items']);
            $db->commit();
            unset($order['id'], $order['merchant_id']);
            return self::response(['data' => ['record' => $order]]);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) { $db->rollBack(); }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}
