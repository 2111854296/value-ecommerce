<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Published metadata only. Draft content hashes are never playable media URLs. */
final class ConsumerVideoRead
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $q=$db->prepare($sql);$q->execute($args);return $q;
    }
    private static function number(mixed $v,int $max):int
    {
        if (!is_string($v)||!preg_match('/^[1-9][0-9]{0,6}$/D',$v)||(int)$v>$max) throw new InvalidArgumentException('INVALID_REQUEST');
        return (int)$v;
    }
    public static function read(PDO $db,string $action,array $query):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        $allowed=$action==='list'?['page','page_size']:['id'];
        if (array_diff(array_keys($query),$allowed)!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        // Require both publication states and an approved review. The latest approved
        // published version wins, even when a newer draft exists.
        $scope=" FROM video_content c JOIN merchants m ON m.id=c.merchant_id
            JOIN video_versions v ON v.merchant_id=c.merchant_id AND v.video_id=c.id
            WHERE BINARY c.state='published' AND BINARY v.state='published'
            AND m.status=1 AND BINARY m.review_status='approved' AND m.approved_at IS NOT NULL
            AND m.approved_at<=UTC_TIMESTAMP() AND m.closed_at IS NULL
            AND EXISTS (SELECT 1 FROM video_review_requests r WHERE r.merchant_id=v.merchant_id AND r.version_id=v.id AND BINARY r.state='approved')
            AND NOT EXISTS (SELECT 1 FROM video_versions n WHERE n.merchant_id=v.merchant_id AND n.video_id=v.video_id
                AND n.id>v.id AND BINARY n.state='published' AND EXISTS
                (SELECT 1 FROM video_review_requests r WHERE r.merchant_id=n.merchant_id AND r.version_id=n.id AND BINARY r.state='approved'))";
        $fields='SELECT CAST(c.id AS CHAR) AS id,CAST(v.id AS CHAR) AS version_id,v.title';
        $duration=static function(PDO $db,string $versionId):?int {
            $ready=(int)self::q($db,"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='video_playback_assets'")->fetchColumn()===1;
            if (!$ready) return null;
            $value=self::q($db,'SELECT duration_ms FROM video_playback_assets WHERE version_id=CAST(? AS UNSIGNED) LIMIT 1',[$versionId])->fetchColumn();
            return $value===false?null:(int)$value;
        };
        if ($action!=='list') {
            $id=$query['id']??null;
            if (!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)
                ||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0)) throw new InvalidArgumentException('INVALID_REQUEST');
            $row=self::q($db,$fields.$scope.' AND c.id=CAST(? AS UNSIGNED)',[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('NOT_FOUND');
            if ($action==='detail') {
                $row['duration_ms']=$duration($db,$row['version_id']);
                return $row;
            }
            if ($action!=='products') throw new InvalidArgumentException('INVALID_REQUEST');
            $links=self::q($db,'SELECT CAST(product_id AS CHAR) FROM video_version_products WHERE merchant_id=(SELECT merchant_id FROM video_content WHERE id=CAST(? AS UNSIGNED)) AND version_id=CAST(? AS UNSIGNED) ORDER BY product_id LIMIT 101',[$id,$row['version_id']])->fetchAll(PDO::FETCH_COLUMN);
            if (count($links)>100) throw new DomainException('LIMIT_EXCEEDED');
            $items=[];
            foreach ($links as $product) {
                try {
                    $p=ConsumerCatalogRead::read($db,['id'=>(string)$product],true);
                    $items[]=['id'=>$p['id'],'name'=>$p['name']];
                } catch (DomainException $e) {
                    if ($e->getMessage()!=='NOT_FOUND') throw $e;
                }
            }
            return ['video_id'=>$row['id'],'items'=>$items];
        }
        $page=self::number($query['page']??'1',10000);
        $size=self::number($query['page_size']??'20',50);
        $total=(string)self::q($db,'SELECT COUNT(*)'.$scope)->fetchColumn();
        $items=self::q($db,$fields.$scope.' ORDER BY c.id DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size))->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$item) {
            $item['duration_ms']=$duration($db,$item['version_id']);
        }
        unset($item);
        return ['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size];
    }
}
