<?php
declare(strict_types=1);
namespace app;

use PDO;
use InvalidArgumentException;

final class AdminCatalogRead
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function number(mixed $v,int $min,int $max): int
    {
        if ((!is_string($v)&&!is_int($v))||!preg_match('/\A(?:0|[1-9][0-9]{0,4})\z/D',(string)$v)||(int)$v<$min||(int)$v>$max) throw new InvalidArgumentException('INVALID_REQUEST');
        return (int)$v;
    }
    private static function identifier(mixed $v): string
    {
        if (!is_string($v)||!preg_match('/\A[1-9][0-9]{0,19}\z/D',$v)||(strlen($v)===20&&strcmp($v,'18446744073709551615')>0)) throw new InvalidArgumentException('INVALID_REQUEST');
        return $v;
    }
    private static function literal(mixed $v,int $max): string
    {
        if (!is_string($v)||!preg_match('/\A[^\p{C}]{1,'.$max.'}\z/uD',$v)||trim($v)!==$v||trim($v)==='') throw new InvalidArgumentException('INVALID_REQUEST');
        return $v;
    }
    public static function read(PDO $db,array $query): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (array_diff(array_keys($query),['page','page_size','keyword','merchant_public_id','category_id','platform_category_id','brand_id','review_status','status'])!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $page=self::number($query['page']??'1',1,10000);
        $size=self::number($query['page_size']??'20',1,100);
        $where=' WHERE 1=1';$args=[];
        if (array_key_exists('keyword',$query)) {
            $k=self::literal($query['keyword'],200);
            // Literal name substring or exact record ID/SPU, no wildcard expansion.
            $where.=" AND (CAST(p.id AS CHAR)=? OR p.spu_code=? OR LOCATE(?,p.name)>0)";
            array_push($args,$k,$k,$k);
        }
        if (array_key_exists('merchant_public_id',$query)) {
            $id=$query['merchant_public_id'];
            if(!is_string($id)||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$id)) throw new InvalidArgumentException('INVALID_REQUEST');
            $where.=' AND m.public_id=?';$args[]=$id;
        }
        foreach(['category_id'=>'c.id','platform_category_id'=>'pc.id','brand_id'=>'b.id'] as $key=>$column) {
            if(array_key_exists($key,$query)) {$where.=" AND $column=CAST(? AS UNSIGNED)";$args[]=self::identifier($query[$key]);}
        }
        if (array_key_exists('status',$query)) {$where.=' AND p.status=?';$args[]=self::number($query['status'],0,255);}
        if (array_key_exists('review_status',$query)) {$where.=' AND p.review_status=?';$args[]=self::literal($query['review_status'],24);}
        $from=" FROM products p JOIN merchants m ON m.id=p.merchant_id JOIN product_categories c ON c.merchant_id=p.merchant_id AND c.id=p.category_id LEFT JOIN product_catalog_links l ON l.merchant_id=p.merchant_id AND l.product_id=p.id LEFT JOIN platform_catalog_categories pc ON pc.id=l.platform_category_id LEFT JOIN platform_catalog_categories parent ON parent.id=pc.parent_id LEFT JOIN platform_catalog_categories root ON root.id=parent.parent_id LEFT JOIN catalog_brands b ON b.merchant_id=p.merchant_id AND b.id=l.brand_id";
        $total=(int)self::q($db,'SELECT COUNT(*)'.$from.$where,$args)->fetchColumn();
        $sku=' FROM product_skus k WHERE k.merchant_id=p.merchant_id AND k.product_id=p.id';
        $inventory=' FROM inventory i JOIN product_skus k ON k.merchant_id=i.merchant_id AND k.id=i.sku_id WHERE k.merchant_id=p.merchant_id AND k.product_id=p.id';
        // All catalog SKU records; not a promise of purchasability or sale price.
        // SUM of recorded rows only: NULL means no inventory rows, zero is a recorded zero.
        $select="SELECT CAST(p.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,p.name,p.status,p.spu_code,p.subtitle,p.product_kind,p.unit_name,p.review_status,p.created_at,p.updated_at,p.published_at,p.archived_at,
          CAST(c.id AS CHAR) AS category_id,c.name AS category_name,CAST(pc.id AS CHAR) AS platform_category_id,pc.category_name AS platform_category_name,parent.category_name AS platform_parent_name,root.category_name AS platform_root_name,CAST(b.id AS CHAR) AS brand_id,b.brand_name AS catalog_brand_name,
          CASE WHEN p.cover_key IS NULL OR p.cover_key='' THEN 0 ELSE 1 END AS has_cover,
          CAST((SELECT COUNT(*)".$sku.") AS CHAR) AS sku_count,
          CAST((SELECT MIN(k.price)".$sku.") AS CHAR) AS catalog_price_min,
          CAST((SELECT MAX(k.price)".$sku.") AS CHAR) AS catalog_price_max,
          CAST((SELECT COUNT(*)".$inventory.") AS CHAR) AS inventory_row_count,
          CAST((SELECT COUNT(DISTINCT i.sku_id)".$inventory.") AS CHAR) AS inventory_sku_count,
          CAST((SELECT SUM(i.quantity)".$inventory.") AS CHAR) AS recorded_stock_quantity,
          CAST((SELECT SUM(i.reserved_quantity)".$inventory.") AS CHAR) AS recorded_reserved_quantity";
        $rows=self::q($db,$select.$from.$where.' ORDER BY p.id LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args)->fetchAll();
        return ['items'=>$rows,'total'=>$total,'page'=>$page,'page_size'=>$size,'limit'=>$size];
    }
}
