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
        return is_string($value) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value)
            ? strtolower($value)
            : null;
    }

    public static function listing(Request $request): Response
    {
        $context = self::context($request);
        if ($context instanceof Response) {
            return $context;
        }

        try {
            $userId = $context['session']['user_id'];
            $query = $context['db']->prepare(
                'SELECT o.id,CAST(o.public_id AS CHAR) AS public_id,o.status,CAST(o.total_amount AS CHAR) AS total_amount,o.created_at,m.name AS merchant_name,st.name AS store_name,CAST(COUNT(oi.id) AS CHAR) AS item_count FROM orders o JOIN merchants m ON m.id=o.merchant_id JOIN stores st ON st.merchant_id=o.merchant_id AND st.id=o.store_id LEFT JOIN order_items oi ON oi.merchant_id=o.merchant_id AND oi.order_id=o.id WHERE o.buyer_id=CAST(? AS UNSIGNED) GROUP BY o.id,o.public_id,o.status,o.total_amount,o.created_at,m.name,st.name ORDER BY o.created_at DESC,o.id DESC LIMIT 101'
            );
            $query->execute([$userId]);
            $rows = $query->fetchAll();
            foreach ($rows as &$row) {
                unset($row['id']);
            }
            unset($row);
            return self::response(['data' => [
                'items' => array_slice($rows, 0, 100),
                'truncated' => count($rows) > 100,
            ]]);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function detail(Request $request): Response
    {
        $context = self::context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $publicId = self::publicId($request->route('id'));
        if ($publicId === null) {
            return self::error('NOT_FOUND', 404);
        }

        try {
            $db = $context['db'];
            $query = $db->prepare(
                'SELECT o.id,o.merchant_id,CAST(o.public_id AS CHAR) AS public_id,o.status,CAST(o.total_amount AS CHAR) AS total_amount,o.created_at,m.name AS merchant_name,st.name AS store_name FROM orders o JOIN merchants m ON m.id=o.merchant_id JOIN stores st ON st.merchant_id=o.merchant_id AND st.id=o.store_id WHERE o.public_id=? AND o.buyer_id=CAST(? AS UNSIGNED) LIMIT 1'
            );
            $query->execute([$publicId, $context['session']['user_id']]);
            $order = $query->fetch();
            if (!$order) {
                return self::error('NOT_FOUND', 404);
            }
            $items = $db->prepare(
                'SELECT sku_name_snapshot,CAST(quantity AS CHAR) AS quantity,CAST(unit_price AS CHAR) AS unit_price FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY id LIMIT 100'
            );
            $items->execute([$order['merchant_id'], $order['id']]);
            $order['items'] = $items->fetchAll();
            unset($order['id'], $order['merchant_id']);
            return self::response(['data' => ['record' => $order]]);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}
