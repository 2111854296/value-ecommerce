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

    public static function detail(PDO $db,array $query): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (array_diff(array_keys($query),['record_id'])!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $id=self::identifier($query['record_id']??null);
        $record=self::q($db,"SELECT CAST(p.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,p.name,p.status,p.spu_code,p.subtitle,p.summary,p.product_kind,p.unit_name,p.review_status,p.barcode,p.spec_mode,p.origin_country_code,p.manufacturer_name,p.warranty_summary,p.shipping_mode,p.free_shipping,p.created_at,p.updated_at,p.published_at,p.archived_at,CAST(c.id AS CHAR) AS category_id,c.name AS category_name,CAST(pc.id AS CHAR) AS platform_category_id,pc.category_name AS platform_category_name,parent.category_name AS platform_parent_name,root.category_name AS platform_root_name,CAST(b.id AS CHAR) AS brand_id,b.brand_name AS catalog_brand_name,CASE WHEN p.cover_key IS NULL OR p.cover_key='' THEN 0 ELSE 1 END AS has_cover FROM products p JOIN merchants m ON m.id=p.merchant_id JOIN product_categories c ON c.merchant_id=p.merchant_id AND c.id=p.category_id LEFT JOIN product_catalog_links l ON l.merchant_id=p.merchant_id AND l.product_id=p.id LEFT JOIN platform_catalog_categories pc ON pc.id=l.platform_category_id LEFT JOIN platform_catalog_categories parent ON parent.id=pc.parent_id LEFT JOIN platform_catalog_categories root ON root.id=parent.parent_id LEFT JOIN catalog_brands b ON b.merchant_id=p.merchant_id AND b.id=l.brand_id WHERE p.id=CAST(? AS UNSIGNED)",[$id])->fetch();
        if (!$record) throw new \DomainException('NOT_FOUND');
        $owner=self::q($db,'SELECT CAST(merchant_id AS CHAR) FROM products WHERE id=CAST(? AS UNSIGNED)',[$id])->fetchColumn();
        $args=[$owner,$id];
        $queries=[
            'parameters'=>['SELECT CAST(id AS CHAR) AS id,parameter_name,parameter_value,sort_order FROM product_parameters WHERE merchant_id=? AND product_id=? ORDER BY sort_order,id',100],
            'options'=>['SELECT CAST(id AS CHAR) AS id,option_name,sort_order FROM product_options WHERE merchant_id=? AND product_id=? ORDER BY sort_order,id',100],
            'option_values'=>['SELECT CAST(id AS CHAR) AS id,CAST(option_id AS CHAR) AS option_id,value_label,sort_order FROM product_option_values WHERE merchant_id=? AND product_id=? ORDER BY option_id,sort_order,id',400],
            'skus'=>["SELECT CAST(id AS CHAR) AS id,sku_code,spec_label,barcode,CAST(price AS CHAR) AS price,CAST(list_price AS CHAR) AS list_price,CAST(weight_grams AS CHAR) AS weight_grams,CAST(length_mm AS CHAR) AS length_mm,CAST(width_mm AS CHAR) AS width_mm,CAST(height_mm AS CHAR) AS height_mm,sale_status,CASE WHEN image_key IS NULL OR image_key='' THEN 0 ELSE 1 END AS has_image FROM product_skus WHERE merchant_id=? AND product_id=? ORDER BY id",100],
            'sku_options'=>['SELECT CAST(sku_id AS CHAR) AS sku_id,CAST(option_id AS CHAR) AS option_id,CAST(option_value_id AS CHAR) AS option_value_id FROM product_sku_option_values WHERE merchant_id=? AND product_id=? ORDER BY sku_id,option_id',800],
            'inventory'=>['SELECT CAST(i.store_id AS CHAR) AS store_id,s.name AS store_name,CAST(i.sku_id AS CHAR) AS sku_id,k.sku_code,CAST(i.quantity AS CHAR) AS quantity,CAST(i.reserved_quantity AS CHAR) AS reserved_quantity,CAST(i.safety_stock AS CHAR) AS safety_stock,i.last_counted_at,i.updated_at FROM inventory i JOIN product_skus k ON k.merchant_id=i.merchant_id AND k.id=i.sku_id JOIN stores s ON s.merchant_id=i.merchant_id AND s.id=i.store_id WHERE k.merchant_id=? AND k.product_id=? ORDER BY i.store_id,i.sku_id',100],
            'media'=>["SELECT CAST(id AS CHAR) AS id,media_kind,alt_text,sort_order,CASE WHEN object_key='' THEN 0 ELSE 1 END AS has_resource FROM product_media WHERE merchant_id=? AND product_id=? ORDER BY sort_order,id",100],
        ];
        $result=['record'=>$record];$truncated=[];
        foreach($queries as $key=>[$sql,$limit]){
            $rows=self::q($db,$sql.' LIMIT '.($limit+1),$args)->fetchAll();
            $result[$key]=array_slice($rows,0,$limit);
            $truncated[$key]=count($rows)>$limit;
        }
        // An inventory row belongs to a store, not necessarily a particular warehouse.
        // A template link is a stored association, not a calculated shipping quote.
        $template=self::q($db,'SELECT CAST(t.id AS CHAR) AS id,t.template_code,t.template_name,CAST(t.revision AS CHAR) AS revision,t.charge_basis,t.currency_code,t.status FROM product_shipping_templates l JOIN shipping_templates t ON t.merchant_id=l.merchant_id AND t.id=l.template_id WHERE l.merchant_id=? AND l.product_id=?',$args)->fetch();
        $result['shipping_template']=$template?:null;
        $result['truncated']=$truncated;
        return $result;
    }
}
