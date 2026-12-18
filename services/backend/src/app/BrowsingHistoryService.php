<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Consumer browsing history. Delete removes history rows only, never products. */
final class BrowsingHistoryService
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    public static function available(PDO $db): bool
    {
        return (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='browsing_history'")->fetchColumn() === 1;
    }

    public static function record(PDO $db, int $user, string $merchantId, string $productId, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('BROWSE_DISABLED');
        }
        if ($user < 1 || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $merchantId) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $productId)) {
            throw new DomainException('INVALID_REQUEST');
        }
        if (!self::available($db)) {
            throw new DomainException('BROWSE_DISABLED');
        }
        $db->beginTransaction();
        try {
            if ($authenticate($db) !== (string)$user) {
                throw new DomainException('FORBIDDEN');
            }
            $product = self::q($db, 'SELECT id FROM products WHERE merchant_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED) FOR UPDATE', [$merchantId, $productId])->fetchColumn();
            if ($product === false) {
                throw new DomainException('NOT_FOUND');
            }
            $scope = ['action' => 'browsing_history_record', 'user_id' => (string)$user, 'merchant_id' => $merchantId, 'product_id' => $productId];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            self::q($db, 'INSERT INTO browsing_history(user_id,merchant_id,product_id,viewed_at) VALUES(?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE viewed_at=UTC_TIMESTAMP()', [$user, $merchantId, $productId]);
            $row = self::q($db, 'SELECT CAST(id AS CHAR) AS id,CAST(merchant_id AS CHAR) AS merchant_id,CAST(product_id AS CHAR) AS product_id,viewed_at FROM browsing_history WHERE user_id=? AND merchant_id=CAST(? AS UNSIGNED) AND product_id=CAST(? AS UNSIGNED)', [$user, $merchantId, $productId])->fetch(PDO::FETCH_ASSOC);
            $db->commit();
            return $row;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function list(PDO $db, int $user, int $page, int $size): array
    {
        if (!self::available($db)) {
            throw new DomainException('BROWSE_DISABLED');
        }
        if ($user < 1 || $page < 1 || $size < 1 || $size > 100) {
            throw new DomainException('INVALID_REQUEST');
        }
        $total = (int)self::q($db, 'SELECT COUNT(*) FROM browsing_history WHERE user_id=?', [$user])->fetchColumn();
        $offset = ($page - 1) * $size;
        $items = self::q($db, 'SELECT CAST(h.id AS CHAR) AS id,CAST(h.merchant_id AS CHAR) AS merchant_id,CAST(h.product_id AS CHAR) AS product_id,p.name AS product_name,h.viewed_at FROM browsing_history h JOIN products p ON p.merchant_id=h.merchant_id AND p.id=h.product_id WHERE h.user_id=? ORDER BY h.viewed_at DESC,h.id DESC LIMIT '.$size.' OFFSET '.$offset, [$user])->fetchAll(PDO::FETCH_ASSOC);
        return ['items' => $items, 'page' => $page, 'page_size' => $size, 'total' => $total];
    }

    public static function remove(PDO $db, int $user, string $historyId, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('BROWSE_DISABLED');
        }
        if ($user < 1 || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $historyId)) {
            throw new DomainException('INVALID_REQUEST');
        }
        if (!self::available($db)) {
            throw new DomainException('BROWSE_DISABLED');
        }
        $db->beginTransaction();
        try {
            if ($authenticate($db) !== (string)$user) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q($db, 'SELECT CAST(id AS CHAR) AS id,CAST(merchant_id AS CHAR) AS merchant_id,CAST(product_id AS CHAR) AS product_id FROM browsing_history WHERE user_id=? AND id=CAST(? AS UNSIGNED) FOR UPDATE', [$user, $historyId])->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('NOT_FOUND');
            }
            $scope = ['action' => 'browsing_history_remove', 'user_id' => (string)$user, 'history_id' => $historyId, 'product_id' => $row['product_id']];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $productBefore = (int)self::q($db, 'SELECT COUNT(*) FROM products WHERE merchant_id=? AND id=?', [$row['merchant_id'], $row['product_id']])->fetchColumn();
            self::q($db, 'DELETE FROM browsing_history WHERE user_id=? AND id=CAST(? AS UNSIGNED)', [$user, $historyId]);
            $productAfter = (int)self::q($db, 'SELECT COUNT(*) FROM products WHERE merchant_id=? AND id=?', [$row['merchant_id'], $row['product_id']])->fetchColumn();
            if ($productBefore !== 1 || $productAfter !== 1) {
                throw new DomainException('PRODUCT_INTEGRITY');
            }
            $db->commit();
            return ['removed' => true, 'history_id' => $historyId, 'product_preserved' => true];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
