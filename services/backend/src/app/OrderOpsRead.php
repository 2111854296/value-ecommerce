<?php
declare(strict_types=1);

namespace app;

use PDO;

/** Order detail enrichment for admin/merchant consoles: logistics projection without carrier verification. */
final class OrderOpsRead
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    public static function shipmentsAvailable(PDO $db): bool
    {
        return (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='order_shipments'")->fetchColumn() === 1;
    }

    /** @return list<array<string,mixed>> */
    public static function shipmentsForOrder(PDO $db, int $merchantId, int $orderId): array
    {
        $rows = self::q($db, "SELECT CAST(s.id AS CHAR) AS id,s.shipment_key,s.delivery_method,s.carrier_code,s.tracking_number,s.state,s.shipped_at,s.delivered_at FROM order_shipments s WHERE s.merchant_id=? AND s.order_id=? ORDER BY s.id LIMIT 101", [$merchantId, $orderId])->fetchAll();
        $out = [];
        foreach (array_slice($rows, 0, 100) as $row) {
            $events = self::q($db, "SELECT CAST(e.id AS CHAR) AS id,e.event_kind,e.event_source,e.occurred_at,e.verified_at FROM shipment_tracking_events e WHERE e.merchant_id=? AND e.order_id=? AND e.shipment_id=CAST(? AS UNSIGNED) ORDER BY e.id LIMIT 101", [$merchantId, $orderId, $row['id']])->fetchAll();
            $row['events'] = array_slice($events, 0, 100);
            $out[] = $row;
        }
        return $out;
    }
}
