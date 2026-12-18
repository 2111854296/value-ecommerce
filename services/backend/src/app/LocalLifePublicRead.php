<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;

/**
 * Read-only local-life public projection.
 * Distance remains null until location policy is confirmed.
 */
final class LocalLifePublicRead
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    public static function available(PDO $db): bool
    {
        $tables = ['local_life_categories', 'local_life_services'];
        foreach ($tables as $table) {
            if ((int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?", [$table])->fetchColumn() !== 1) {
                return false;
            }
        }
        return true;
    }

    private static function pageSize(mixed $page, mixed $size): array
    {
        if (!is_int($page) && !(is_string($page) && preg_match('/\A[1-9][0-9]{0,6}\z/D', $page))) {
            throw new InvalidArgumentException('INVALID_REQUEST');
        }
        if (!is_int($size) && !(is_string($size) && preg_match('/\A[1-9][0-9]{0,2}\z/D', $size))) {
            throw new InvalidArgumentException('INVALID_REQUEST');
        }
        $p = (int)$page;
        $s = (int)$size;
        if ($p < 1 || $p > 10000 || $s < 1 || $s > 50) {
            throw new InvalidArgumentException('INVALID_REQUEST');
        }
        return [$p, $s];
    }

    public static function categories(PDO $db): array
    {
        if (!self::available($db)) {
            throw new DomainException('LOCAL_LIFE_DISABLED');
        }
        $items = self::q(
            $db,
            "SELECT category_code AS id,label,icon_code AS icon,sort_order
             FROM local_life_categories WHERE visibility=1 ORDER BY sort_order ASC,id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        return [
            'items' => $items,
            'distance_policy_confirmed' => false,
            'source' => 'local_life_public',
        ];
    }

    public static function list(PDO $db, int $page, int $size, string $category = '', string $keyword = ''): array
    {
        if (!self::available($db)) {
            throw new DomainException('LOCAL_LIFE_DISABLED');
        }
        [$page, $size] = self::pageSize($page, $size);
        if (strlen($category) > 64 || strlen($keyword) > 80 || preg_match('/[\x00-\x1f\x7f]/', $category.$keyword)) {
            throw new InvalidArgumentException('INVALID_REQUEST');
        }
        $where = " WHERE BINARY s.state='published' AND s.published_at IS NOT NULL AND s.published_at<=UTC_TIMESTAMP()";
        $args = [];
        if ($category !== '') {
            $where .= ' AND c.category_code=?';
            $args[] = $category;
        }
        if ($keyword !== '') {
            $where .= ' AND (s.title LIKE ? OR s.description LIKE ?)';
            $like = '%'.addcslashes($keyword, '%_\\').'%';
            $args[] = $like;
            $args[] = $like;
        }
        $total = (int)self::q(
            $db,
            'SELECT COUNT(*) FROM local_life_services s JOIN local_life_categories c ON c.id=s.category_id'.$where,
            $args
        )->fetchColumn();
        $offset = ($page - 1) * $size;
        $items = self::q(
            $db,
            'SELECT s.public_id,c.category_code AS category_id,s.title,s.description,s.cover_object_key,
                    CAST(s.merchant_id AS CHAR) AS merchant_id,CAST(s.store_id AS CHAR) AS store_id,
                    st.latitude,st.longitude,s.published_at
             FROM local_life_services s
             JOIN local_life_categories c ON c.id=s.category_id
             LEFT JOIN stores st ON st.merchant_id=s.merchant_id AND st.id=s.store_id
             '.$where.' ORDER BY s.published_at DESC,s.id DESC LIMIT '.$size.' OFFSET '.$offset,
            $args
        )->fetchAll(PDO::FETCH_ASSOC);
        $projected = [];
        foreach ($items as $row) {
            $projected[] = self::project($row);
        }
        return [
            'items' => $projected,
            'page' => $page,
            'page_size' => $size,
            'total' => $total,
            'category' => $category,
            'keyword' => $keyword,
            'location' => [
                'authorized' => false,
                'distance_policy_confirmed' => false,
                'note' => '定位规则未确认；不计算距离、不伪造公里数。',
            ],
            'distance_policy_confirmed' => false,
            'source' => 'local_life_public',
        ];
    }

    public static function detail(PDO $db, string $publicId): array
    {
        if (!self::available($db)) {
            throw new DomainException('LOCAL_LIFE_DISABLED');
        }
        if (!preg_match('/\A[a-zA-Z0-9_-]{8,32}\z/D', $publicId)) {
            throw new InvalidArgumentException('INVALID_REQUEST');
        }
        $row = self::q(
            $db,
            "SELECT s.public_id,c.category_code AS category_id,s.title,s.description,s.cover_object_key,
                    CAST(s.merchant_id AS CHAR) AS merchant_id,CAST(s.store_id AS CHAR) AS store_id,
                    st.latitude,st.longitude,s.published_at
             FROM local_life_services s
             JOIN local_life_categories c ON c.id=s.category_id
             LEFT JOIN stores st ON st.merchant_id=s.merchant_id AND st.id=s.store_id
             WHERE s.public_id=? AND BINARY s.state='published' AND s.published_at IS NOT NULL AND s.published_at<=UTC_TIMESTAMP()",
            [$publicId]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DomainException('NOT_FOUND');
        }
        $out = self::project($row);
        $out['distance_policy_confirmed'] = false;
        $out['source'] = 'local_life_public';
        return $out;
    }

    private static function project(array $row): array
    {
        return [
            'public_id' => $row['public_id'],
            'category_id' => $row['category_id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'cover_object_key' => $row['cover_object_key'],
            'merchant_id' => $row['merchant_id'],
            'store_id' => $row['store_id'],
            'published_at' => $row['published_at'],
            'has_coordinates' => $row['latitude'] !== null && $row['longitude'] !== null,
            'distance_m' => null,
            'action' => [
                'available' => false,
                'label' => '查看服务',
                'blocked_reason' => '本地生活仅公开投影；交易未授权。',
            ],
        ];
    }
}
