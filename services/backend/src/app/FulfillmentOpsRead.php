<?php
declare(strict_types=1);

namespace app;

use PDO;

/** Authenticated shipment read projections for admin/merchant consoles. */
final class FulfillmentOpsRead
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    public static function listSql(?int $merchant, ?string $state = null): array
    {
        $sql = "SELECT CAST(s.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,o.status AS order_status,s.shipment_key,s.delivery_method,s.carrier_code,s.tracking_number,s.state,s.shipped_at,s.delivered_at,s.created_at FROM order_shipments s JOIN merchants m ON m.id=s.merchant_id JOIN orders o ON o.merchant_id=s.merchant_id AND o.id=s.order_id";
        $args = [];
        $where = [];
        if ($merchant !== null) {
            $where[] = 's.merchant_id=?';
            $args[] = $merchant;
        }
        if ($state !== null) {
            $where[] = 's.state=?';
            $args[] = $state;
        }
        if ($where) {
            $sql .= ' WHERE '.implode(' AND ', $where);
        }
        $sql .= ' ORDER BY s.id';
        return [$sql, $args];
    }

    public static function eventsSql(?int $merchant): array
    {
        $sql = "SELECT CAST(e.id AS CHAR) AS id,CAST(s.id AS CHAR) AS shipment_id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,e.event_kind,e.event_source,e.occurred_at,e.verified_at,e.created_at FROM shipment_tracking_events e JOIN order_shipments s ON s.merchant_id=e.merchant_id AND s.order_id=e.order_id AND s.id=e.shipment_id JOIN merchants m ON m.id=s.merchant_id JOIN orders o ON o.merchant_id=s.merchant_id AND o.id=s.order_id";
        $args = [];
        if ($merchant !== null) {
            $sql .= ' WHERE e.merchant_id=?';
            $args[] = $merchant;
        }
        $sql .= ' ORDER BY e.id';
        return [$sql, $args];
    }

    public static function detail(PDO $db, string $shipmentId, ?int $merchant): ?array
    {
        $sql = "SELECT CAST(s.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,o.status AS order_status,s.shipment_key,s.delivery_method,s.carrier_code,s.carrier_name,s.tracking_number,s.state,s.shipped_at,s.delivered_at,u.public_id AS actor_public_id,s.created_at FROM order_shipments s JOIN merchants m ON m.id=s.merchant_id JOIN orders o ON o.merchant_id=s.merchant_id AND o.id=s.order_id JOIN users u ON u.id=s.actor_user_id WHERE s.id=CAST(? AS UNSIGNED)";
        $args = [$shipmentId];
        if ($merchant !== null) {
            $sql .= ' AND s.merchant_id=?';
            $args[] = $merchant;
        }
        $shipment = self::q($db, $sql, $args)->fetch();
        if (!$shipment) {
            return null;
        }
        $scope = self::q($db, 'SELECT merchant_id,order_id FROM order_shipments WHERE id=CAST(? AS UNSIGNED)', [$shipmentId])->fetch(PDO::FETCH_ASSOC);
        $items = self::q($db, "SELECT CAST(i.order_item_id AS CHAR) AS order_item_id,oi.sku_name_snapshot,CAST(i.quantity AS CHAR) AS quantity FROM order_shipment_items i JOIN order_items oi ON oi.merchant_id=i.merchant_id AND oi.order_id=i.order_id AND oi.id=i.order_item_id WHERE i.merchant_id=? AND i.order_id=? AND i.shipment_id=? ORDER BY i.order_item_id LIMIT 101", [$scope['merchant_id'], $scope['order_id'], $shipmentId])->fetchAll();
        $events = self::q($db, "SELECT CAST(e.id AS CHAR) AS id,CAST(e.shipment_id AS CHAR) AS shipment_id,e.event_kind,e.event_source,e.occurred_at,e.verified_at,e.created_at FROM shipment_tracking_events e WHERE e.merchant_id=? AND e.order_id=? AND e.shipment_id=? ORDER BY e.id LIMIT 101", [$scope['merchant_id'], $scope['order_id'], $shipmentId])->fetchAll();
        return [
            'shipment' => $shipment,
            'items' => array_slice($items, 0, 100),
            'events' => array_slice($events, 0, 100),
            'carrier_verified' => false,
            'funds_moved' => false,
            'inventory_changed' => false,
            'truncated' => count($items) > 100 || count($events) > 100,
        ];
    }
}
