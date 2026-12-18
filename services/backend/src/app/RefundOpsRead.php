<?php
declare(strict_types=1);

namespace app;

use PDO;

/** Authenticated refund request read projections for admin/merchant consoles. */
final class RefundOpsRead
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    public static function listSql(?int $merchant, ?string $state = null): array
    {
        $sql = "SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,u.public_id AS buyer_public_id,r.request_kind,r.reason_code,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.submitted_at,r.reviewed_at,r.created_at FROM order_refund_requests r JOIN merchants m ON m.id=r.merchant_id JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id JOIN users u ON u.id=r.buyer_id";
        $args = [];
        $where = [];
        if ($merchant !== null) {
            $where[] = 'r.merchant_id=?';
            $args[] = $merchant;
        }
        if ($state !== null) {
            $where[] = 'r.state=?';
            $args[] = $state;
        }
        if ($where) {
            $sql .= ' WHERE '.implode(' AND ', $where);
        }
        $sql .= ' ORDER BY r.id';
        return [$sql, $args];
    }

    public static function eventsSql(?int $merchant): array
    {
        $sql = "SELECT CAST(e.id AS CHAR) AS id,CAST(r.id AS CHAR) AS refund_id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,u.public_id AS actor_public_id,e.event_kind,e.from_state,e.to_state,e.reason_code,e.created_at FROM refund_request_events e JOIN order_refund_requests r ON r.merchant_id=e.merchant_id AND r.order_id=e.order_id AND r.id=e.refund_request_id JOIN merchants m ON m.id=r.merchant_id JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id JOIN users u ON u.id=e.actor_user_id";
        $args = [];
        if ($merchant !== null) {
            $sql .= ' WHERE e.merchant_id=?';
            $args[] = $merchant;
        }
        $sql .= ' ORDER BY e.id';
        return [$sql, $args];
    }

    public static function detail(PDO $db, string $refundId, ?int $merchant): ?array
    {
        $sql = "SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,o.status AS order_status,u.public_id AS buyer_public_id,r.request_kind,r.reason_code,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,rv.public_id AS reviewer_public_id,r.submitted_at,r.reviewed_at,r.created_at FROM order_refund_requests r JOIN merchants m ON m.id=r.merchant_id JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id JOIN users u ON u.id=r.buyer_id LEFT JOIN users rv ON rv.id=r.reviewer_user_id WHERE r.id=CAST(? AS UNSIGNED)";
        $args = [$refundId];
        if ($merchant !== null) {
            $sql .= ' AND r.merchant_id=?';
            $args[] = $merchant;
        }
        $request = self::q($db, $sql, $args)->fetch();
        if (!$request) {
            return null;
        }
        $scope = self::q($db, 'SELECT merchant_id,order_id FROM order_refund_requests WHERE id=CAST(? AS UNSIGNED)', [$refundId])->fetch(PDO::FETCH_ASSOC);
        $events = self::q($db, "SELECT CAST(e.id AS CHAR) AS id,CAST(e.refund_request_id AS CHAR) AS refund_id,u.public_id AS actor_public_id,e.event_kind,e.from_state,e.to_state,e.reason_code,e.created_at FROM refund_request_events e JOIN users u ON u.id=e.actor_user_id WHERE e.merchant_id=? AND e.order_id=? AND e.refund_request_id=? ORDER BY e.id LIMIT 101", [$scope['merchant_id'], $scope['order_id'], $refundId])->fetchAll();
        $items = self::q($db, "SELECT CAST(i.order_item_id AS CHAR) AS order_item_id,oi.sku_name_snapshot,CAST(i.requested_quantity AS CHAR) AS requested_quantity,CAST(i.requested_amount AS CHAR) AS requested_amount FROM order_refund_items i JOIN order_items oi ON oi.merchant_id=i.merchant_id AND oi.order_id=i.order_id AND oi.id=i.order_item_id WHERE i.merchant_id=? AND i.order_id=? AND i.refund_request_id=? ORDER BY i.order_item_id LIMIT 101", [$scope['merchant_id'], $scope['order_id'], $refundId])->fetchAll();
        $shipments = [];
        if ((int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='return_shipment_drafts'")->fetchColumn() === 1) {
            $shipments = self::q($db, "SELECT CAST(s.id AS CHAR) AS id,s.carrier_code,s.tracking_number,s.state,s.shipped_at,s.received_at,s.created_at FROM return_shipment_drafts s WHERE s.merchant_id=? AND s.order_id=? AND s.refund_request_id=? ORDER BY s.id LIMIT 101", [$scope['merchant_id'], $scope['order_id'], $refundId])->fetchAll();
        }
        $eventKinds = array_column(array_slice($events, 0, 100), 'event_kind');
        $recovery = match ($request['state']) {
            'submitted' => 'awaiting_merchant_review',
            'approved' => 'awaiting_dispatch_claim',
            'rejected' => 'closed_rejected',
            'dispatch_pending' => in_array('wechat_refund_callback', $eventKinds, true) ? 'verified_observation_pending_application' : 'provider_query_required',
            'verified_refunded' => 'verified_refund_applied',
            default => 'manual_reconciliation',
        };
        return [
            'request' => $request,
            'items' => array_slice($items, 0, 100),
            'events' => array_slice($events, 0, 100),
            'return_shipments' => array_slice($shipments, 0, 100),
            'recovery_status' => $recovery,
            'may_resend' => false,
            'funds_moved' => false,
            'inventory_changed' => false,
            'order_status_changed' => false,
            'truncated' => count($events) > 100 || count($items) > 100 || count($shipments) > 100,
        ];
    }
}
