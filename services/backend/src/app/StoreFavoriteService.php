<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Store favorites separate from product_favorites. Toggle/list/remove with user isolation. */
final class StoreFavoriteService
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    public static function available(PDO $db): bool
    {
        return (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='store_favorites'")->fetchColumn() === 1;
    }

    public static function toggle(PDO $db, int $user, string $merchantId, string $storeId, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('STORE_FAVORITE_DISABLED');
        }
        if ($user < 1 || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $merchantId) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $storeId)) {
            throw new DomainException('INVALID_REQUEST');
        }
        if (!self::available($db)) {
            throw new DomainException('STORE_FAVORITE_DISABLED');
        }
        $db->beginTransaction();
        try {
            if ($authenticate($db) !== (string)$user) {
                throw new DomainException('FORBIDDEN');
            }
            $store = self::q($db, 'SELECT id FROM stores WHERE merchant_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED) FOR UPDATE', [$merchantId, $storeId])->fetchColumn();
            if ($store === false) {
                throw new DomainException('NOT_FOUND');
            }
            $scope = ['action' => 'store_favorite_toggle', 'user_id' => (string)$user, 'merchant_id' => $merchantId, 'store_id' => $storeId];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $existing = self::q($db, 'SELECT user_id FROM store_favorites WHERE user_id=? AND merchant_id=CAST(? AS UNSIGNED) AND store_id=CAST(? AS UNSIGNED) FOR UPDATE', [$user, $merchantId, $storeId])->fetchColumn();
            if ($existing !== false) {
                self::q($db, 'DELETE FROM store_favorites WHERE user_id=? AND merchant_id=CAST(? AS UNSIGNED) AND store_id=CAST(? AS UNSIGNED)', [$user, $merchantId, $storeId]);
                $db->commit();
                return ['merchant_id' => $merchantId, 'store_id' => $storeId, 'favorited' => false];
            }
            self::q($db, 'INSERT INTO store_favorites(user_id,merchant_id,store_id,created_at) VALUES(?,?,?,UTC_TIMESTAMP())', [$user, $merchantId, $storeId]);
            $db->commit();
            return ['merchant_id' => $merchantId, 'store_id' => $storeId, 'favorited' => true];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function remove(PDO $db, int $user, string $merchantId, string $storeId, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('STORE_FAVORITE_DISABLED');
        }
        if ($user < 1 || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $merchantId) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $storeId)) {
            throw new DomainException('INVALID_REQUEST');
        }
        if (!self::available($db)) {
            throw new DomainException('STORE_FAVORITE_DISABLED');
        }
        $db->beginTransaction();
        try {
            if ($authenticate($db) !== (string)$user) {
                throw new DomainException('FORBIDDEN');
            }
            $scope = ['action' => 'store_favorite_remove', 'user_id' => (string)$user, 'merchant_id' => $merchantId, 'store_id' => $storeId];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $existing = self::q($db, 'SELECT 1 FROM store_favorites WHERE user_id=? AND merchant_id=CAST(? AS UNSIGNED) AND store_id=CAST(? AS UNSIGNED) FOR UPDATE', [$user, $merchantId, $storeId])->fetchColumn();
            if ($existing === false) {
                $db->commit();
                return ['merchant_id' => $merchantId, 'store_id' => $storeId, 'favorited' => false, 'replayed' => true];
            }
            self::q($db, 'DELETE FROM store_favorites WHERE user_id=? AND merchant_id=CAST(? AS UNSIGNED) AND store_id=CAST(? AS UNSIGNED)', [$user, $merchantId, $storeId]);
            $db->commit();
            return ['merchant_id' => $merchantId, 'store_id' => $storeId, 'favorited' => false, 'replayed' => false];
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
            throw new DomainException('STORE_FAVORITE_DISABLED');
        }
        if ($user < 1 || $page < 1 || $size < 1 || $size > 100) {
            throw new DomainException('INVALID_REQUEST');
        }
        $total = (int)self::q($db, 'SELECT COUNT(*) FROM store_favorites WHERE user_id=?', [$user])->fetchColumn();
        $offset = ($page - 1) * $size;
        $items = self::q($db, 'SELECT CAST(f.merchant_id AS CHAR) AS merchant_id,CAST(f.store_id AS CHAR) AS store_id,s.name AS store_name,m.public_id AS merchant_public_id,f.created_at FROM store_favorites f JOIN stores s ON s.merchant_id=f.merchant_id AND s.id=f.store_id JOIN merchants m ON m.id=f.merchant_id WHERE f.user_id=? ORDER BY f.created_at DESC,f.store_id DESC LIMIT '.$size.' OFFSET '.$offset, [$user])->fetchAll(PDO::FETCH_ASSOC);
        return ['items' => $items, 'page' => $page, 'page_size' => $size, 'total' => $total];
    }
}
