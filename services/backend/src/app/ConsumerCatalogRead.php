<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Public catalog candidate: read-only, positive eligibility, no implicit publication. */
final class ConsumerCatalogRead
{
    private const FROM_SQL=" FROM products p JOIN merchants m ON m.id=p.merchant_id JOIN product_categories c ON c.merchant_id=p.merchant_id AND c.id=p.category_id WHERE p.status=1 AND BINARY p.review_status='approved' AND p.published_at IS NOT NULL AND p.published_at<=UTC_TIMESTAMP() AND p.archived_at IS NULL AND p.presale_starts_at IS NULL AND p.presale_ends_at IS NULL AND m.status=1 AND BINARY m.review_status='approved' AND m.approved_at IS NOT NULL AND m.approved_at<=UTC_TIMESTAMP() AND m.closed_at IS NULL AND c.visibility=1";
    private const SKU_SQL=" FROM product_skus s WHERE s.merchant_id=p.merchant_id AND s.product_id=p.id AND s.sale_status=1 AND s.archived_at IS NULL AND EXISTS (SELECT 1 FROM inventory i JOIN stores st ON st.merchant_id=i.merchant_id AND st.id=i.store_id WHERE i.merchant_id=s.merchant_id AND i.sku_id=s.id AND st.status=1 AND st.closed_at IS NULL AND i.quantity>i.reserved_quantity)";
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function id(mixed $v): string
    {
        if(!is_string($v)||!preg_match('/\A[1-9][0-9]{0,19}\z/D',$v)||(strlen($v)===20&&strcmp($v,'18446744073709551615')>0))throw new InvalidArgumentException('INVALID_REQUEST');
        return $v;
    }
    private static function number(mixed $v,int $max): int
    {
        if(!is_string($v)||!preg_match('/\A[1-9][0-9]{0,4}\z/D',$v)||(int)$v>$max)throw new InvalidArgumentException('INVALID_REQUEST');
        return (int)$v;
    }
    public static function read(PDO $db,array $query,bool $detail=false): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        $allowed=$detail?['id']:['page','page_size','keyword','category_id','merchant_public_id','store_id'];
        if(array_diff(array_keys($query),$allowed)!==[])throw new InvalidArgumentException('INVALID_REQUEST');
        $from=self::FROM_SQL.' AND EXISTS (SELECT 1'.self::SKU_SQL.')';
        $fields="CAST(p.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,CAST(c.id AS CHAR) AS category_id,c.name AS category_name,p.name,p.subtitle,p.summary,p.unit_name,p.published_at,(SELECT CASE WHEN a.object_key IS NOT NULL THEN CONCAT('/api/v1/public/catalog/cover?id=',CAST(p.id AS CHAR)) END FROM catalog_image_assets a WHERE a.merchant_id=p.merchant_id AND BINARY a.object_key=p.cover_key LIMIT 1) AS cover_url,CAST((SELECT MIN(s.price)".self::SKU_SQL.") AS CHAR) AS min_price,CAST((SELECT MAX(s.price)".self::SKU_SQL.") AS CHAR) AS max_price";
        $args=[];
        if($detail){
            $id=self::id($query['id']??null);
            $row=self::q($db,'SELECT '.$fields.$from.' AND p.id=CAST(? AS UNSIGNED)',[$id])->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('NOT_FOUND');
            // Reuse the identical eligibility predicate, never sum stock across stores.
            $skus=self::q($db,"SELECT CAST(s.id AS CHAR) AS id,s.spec_label,CAST(s.price AS CHAR) AS price,CAST(st.id AS CHAR) AS store_id,st.name AS store_name FROM products p JOIN product_skus s ON s.merchant_id=p.merchant_id AND s.product_id=p.id JOIN inventory i ON i.merchant_id=s.merchant_id AND i.sku_id=s.id JOIN stores st ON st.merchant_id=i.merchant_id AND st.id=i.store_id WHERE p.id=CAST(? AS UNSIGNED) AND s.sale_status=1 AND s.archived_at IS NULL AND st.status=1 AND st.closed_at IS NULL AND i.quantity>i.reserved_quantity ORDER BY s.id,st.id LIMIT 101",[$id])->fetchAll(PDO::FETCH_ASSOC);
            if(count($skus)>100)throw new DomainException('CATALOG_DETAIL_LIMIT');
            $row['skus']=$skus;
            return $row;
        }
        $page=self::number($query['page']??'1',10000);$size=self::number($query['page_size']??'20',100);
        $keyword=$query['keyword']??'';
        if(!is_string($keyword)||!mb_check_encoding($keyword,'UTF-8')||mb_strlen($keyword,'UTF-8')>200||preg_match('/[\x00-\x1f\x7f]/',$keyword))throw new InvalidArgumentException('INVALID_REQUEST');
        if($keyword!==''){$from.=" AND p.name LIKE ? ESCAPE '!'";$args[]='%'.strtr($keyword,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';}
        if(array_key_exists('category_id',$query)){$from.=' AND c.id=CAST(? AS UNSIGNED)';$args[]=self::id($query['category_id']);}
        if(array_key_exists('merchant_public_id',$query)){
            $m=$query['merchant_public_id'];
            if(!is_string($m)||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$m))throw new InvalidArgumentException('INVALID_REQUEST');
            $from.=' AND BINARY m.public_id=?';$args[]=$m;
        }
        if(array_key_exists('store_id',$query)){
            $store=self::id($query['store_id']);
            // Scope price range and eligibility to the selected store, not another store.
            $skuSql=str_replace('AND st.status=1','AND st.id=CAST(? AS UNSIGNED) AND st.status=1',self::SKU_SQL);
            $from=str_replace(' AND EXISTS (SELECT 1'.self::SKU_SQL.')',' AND EXISTS (SELECT 1'.$skuSql.')',$from);
            // The eligibility placeholder precedes category/merchant/keyword filters.
            array_unshift($args,$store);
            $fields=str_replace(self::SKU_SQL,$skuSql,$fields);
            $fieldArgs=[$store,$store];
        }else $fieldArgs=[];
        $total=(string)self::q($db,'SELECT COUNT(*)'.$from,$args)->fetchColumn();
        $items=self::q($db,'SELECT '.$fields.$from.' ORDER BY p.published_at DESC,p.id DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size),[...$fieldArgs,...$args])->fetchAll(PDO::FETCH_ASSOC);
        return ['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size];
    }

    /** Only registered current formal covers; never accept an object key. */
    /** Public reviews exclude buyer identity and unpublished moderation records. */
    public static function reviews(PDO $db,array $query):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (array_diff(array_keys($query),['id','page','page_size'])!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $id=self::id($query['id']??null);
        $page=self::number($query['page']??'1',10000);
        $size=self::number($query['page_size']??'20',100);
        $product=self::q($db,'SELECT p.id,p.merchant_id'.self::FROM_SQL.' AND EXISTS (SELECT 1'.self::SKU_SQL.') AND p.id=CAST(? AS UNSIGNED)',[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$product) throw new DomainException('NOT_FOUND');
        $scope=" FROM product_reviews r WHERE r.merchant_id=? AND r.product_id=?
            AND BINARY r.moderation_status='approved' AND r.published_at IS NOT NULL
            AND r.published_at<=UTC_TIMESTAMP() AND r.archived_at IS NULL";
        $args=[$product['merchant_id'],$product['id']];
        $total=(int)self::q($db,'SELECT COUNT(*)'.$scope,$args)->fetchColumn();
        $items=self::q($db,'SELECT CAST(r.id AS CHAR) AS id,CAST(r.product_rating AS CHAR) AS product_rating,
            CAST(r.service_rating AS CHAR) AS service_rating,r.review_text,r.published_at'.$scope.
            ' ORDER BY r.published_at DESC,r.id DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args)->fetchAll(PDO::FETCH_ASSOC);
        return ['items'=>$items,'page'=>$page,'page_size'=>$size,'total'=>$total];
    }

    public static function cover(PDO $db,array $query): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        if(array_diff(array_keys($query),['id'])!==[])throw new InvalidArgumentException('INVALID_REQUEST');
        $id=self::id($query['id']??null);
        $row=self::q($db,'SELECT CAST(p.merchant_id AS CHAR) AS owner,p.cover_key'.self::FROM_SQL.' AND EXISTS (SELECT 1'.self::SKU_SQL.') AND p.id=CAST(? AS UNSIGNED)',[$id])->fetch(PDO::FETCH_ASSOC);
        if(!$row||!is_string($row['cover_key'])||!preg_match('/\Acatalog-images\/[0-9a-f]{32}\.(?:jpg|png)\z/D',$row['cover_key']))throw new DomainException('NOT_FOUND');
        $asset=CatalogImageUpload::registered($db,$row['owner'],$row['cover_key']);
        return ['mime_type'=>$asset['mime_type'],'bytes'=>CatalogImageUpload::checkedBytes($asset)];
    }

    /** Public directory projections use precisely the existing eligible product set. */
    public static function directory(PDO $db,array $query,string $action): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        $detail=in_array($action,['merchant-detail','store-detail'],true);
        $allowed=$detail?($action==='merchant-detail'?['merchant_public_id']:['id']):['page','page_size','merchant_public_id'];
        if(array_diff(array_keys($query),$allowed)!==[])throw new InvalidArgumentException('INVALID_REQUEST');
        $from=self::FROM_SQL.' AND EXISTS (SELECT 1'.self::SKU_SQL.')';
        $args=[];
        if(array_key_exists('merchant_public_id',$query)||$action==='merchant-detail'){
            $m=$query['merchant_public_id']??null;
            if(!is_string($m)||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$m))throw new InvalidArgumentException('INVALID_REQUEST');
            $from.=' AND BINARY m.public_id=?';$args[]=$m;
        }
        if($action==='categories'){
            // Only categories containing eligible goods. Parent trees need a separate hierarchy contract.
            $select="CAST(c.id AS CHAR) AS id,c.name,m.public_id AS merchant_public_id,CAST(COUNT(DISTINCT p.id) AS CHAR) AS product_count";
            $group=' GROUP BY c.id,c.name,m.public_id ORDER BY c.id';
        }elseif(in_array($action,['merchants','merchant-detail'],true)){
            $select="m.public_id AS id,m.name,CAST(COUNT(DISTINCT p.id) AS CHAR) AS product_count";
            $group=' GROUP BY m.id,m.public_id,m.name ORDER BY m.id';
        }elseif(in_array($action,['stores','store-detail'],true)){
            $from=str_replace(' WHERE p.status=1'," JOIN product_skus ds ON ds.merchant_id=p.merchant_id AND ds.product_id=p.id AND ds.sale_status=1 AND ds.archived_at IS NULL JOIN inventory di ON di.merchant_id=ds.merchant_id AND di.sku_id=ds.id AND di.quantity>di.reserved_quantity JOIN stores dt ON dt.merchant_id=di.merchant_id AND dt.id=di.store_id AND dt.status=1 AND dt.closed_at IS NULL WHERE p.status=1",$from);
            if($action==='store-detail'){$from.=' AND dt.id=CAST(? AS UNSIGNED)';$args[]=self::id($query['id']??null);}
            $select="CAST(dt.id AS CHAR) AS id,dt.name,m.public_id AS merchant_public_id,CAST(COUNT(DISTINCT p.id) AS CHAR) AS product_count";
            $group=' GROUP BY dt.id,dt.name,m.public_id ORDER BY dt.id';
        }else throw new InvalidArgumentException('INVALID_REQUEST');
        if($detail){
            $row=self::q($db,'SELECT '.$select.$from.$group,$args)->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('NOT_FOUND');
            return $row;
        }
        $page=self::number($query['page']??'1',10000);$size=self::number($query['page_size']??'20',100);
        $total=(string)self::q($db,'SELECT COUNT(*) FROM (SELECT '.$select.$from.$group.') directory_rows',$args)->fetchColumn();
        $items=self::q($db,'SELECT '.$select.$from.$group.' LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args)->fetchAll(PDO::FETCH_ASSOC);
        return ['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size];
    }

    /** Internal cart/checkout selector. Locks exact current eligible SKU/store rows. */
    public static function offer(PDO $db,string $sku,string $store): ?array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        self::id($sku);self::id($store);
        $from=str_replace(' WHERE p.status=1'," JOIN product_skus ds ON ds.merchant_id=p.merchant_id AND ds.product_id=p.id AND ds.sale_status=1 AND ds.archived_at IS NULL JOIN inventory di ON di.merchant_id=ds.merchant_id AND di.sku_id=ds.id AND di.quantity>di.reserved_quantity JOIN stores dt ON dt.merchant_id=di.merchant_id AND dt.id=di.store_id AND dt.status=1 AND dt.closed_at IS NULL WHERE p.status=1",self::FROM_SQL);
        $row=self::q($db,"SELECT CAST(p.merchant_id AS CHAR) AS merchant_id,m.public_id AS merchant_public_id,CAST(p.id AS CHAR) AS product_id,p.name,ds.spec_label,CAST(ds.price AS CHAR) AS price,CAST(di.quantity-di.reserved_quantity AS CHAR) AS available_quantity".$from.' AND ds.id=CAST(? AS UNSIGNED) AND dt.id=CAST(? AS UNSIGNED) FOR UPDATE',[$sku,$store])->fetch(PDO::FETCH_ASSOC);
        return $row?:null;
    }
}
