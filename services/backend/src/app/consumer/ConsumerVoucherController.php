<?php
declare(strict_types=1);
namespace app\consumer;

use think\Request;
use think\Response;

/**
 * Own voucher technical account / draft intents only.
 * balance_units is opaque ledger units, not a redeemable coupon promise.
 * Draft intents are not issued, transferred, or redeemed.
 */
final class ConsumerVoucherController
{
    private static function reply(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::reply(['code' => $code, 'message' => $code], $status);
    }

    private static function number(mixed $v, int $max): ?int
    {
        return (is_string($v) || is_int($v)) && preg_match('/^[1-9][0-9]{0,6}$/D', (string) $v) && (int) $v <= $max
            ? (int) $v
            : null;
    }

    public static function handle(Request $request, string $action): Response
    {
        if (getenv('CONSUMER_VOUCHERS_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $p = $request->get(false);
        $allowed = $action === 'intents' ? ['page', 'page_size', 'sort'] : [];
        if (array_diff(array_keys($p), $allowed) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = self::number($p['page'] ?? '1', 1000000);
        $size = self::number($p['page_size'] ?? '20', 100);
        $sort = $p['sort'] ?? 'newest';
        if ($page === null || $size === null || !in_array($sort, ['newest', 'oldest'], true)) {
            return self::error('INVALID_REQUEST', 422);
        }
        $db = $ctx['db'];
        $actor = (string) $ctx['session']['user_id'];
        try {
            $db->beginTransaction();
            $q = $db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(balance_units AS CHAR) AS balance_units,created_at FROM voucher_accounts WHERE user_id=CAST(? AS UNSIGNED) AND merchant_id IS NULL FOR UPDATE');
            $q->execute([$actor]);
            $account = $q->fetch(\PDO::FETCH_ASSOC);
            if (!$account) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            if ($action === 'account') {
                unset($account['id']);
                $db->commit();
                return self::reply(['data' => $account]);
            }
            $scope = ' FROM voucher_lifecycle_intents WHERE account_id=CAST(? AS UNSIGNED) AND state="draft"';
            $args = [$account['id']];
            $count = $db->prepare('SELECT COUNT(*)' . $scope);
            $count->execute($args);
            $total = (string) $count->fetchColumn();
            $dir = $sort === 'oldest' ? 'ASC' : 'DESC';
            $list = $db->prepare('SELECT CAST(id AS CHAR) AS id,event_kind,CAST(planned_units AS CHAR) AS planned_units,state,created_at' . $scope . ' ORDER BY id ' . $dir . ' LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size));
            $list->execute($args);
            $db->commit();
            return self::reply(['data' => [
                'items' => $list->fetchAll(\PDO::FETCH_ASSOC),
                'total' => $total,
                'page' => $page,
                'page_size' => $size,
            ]]);
        } catch (\Throwable) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}
