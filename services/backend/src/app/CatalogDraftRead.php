<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;

final class CatalogDraftRead
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $stmt=$db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    private static function invalid(): never { throw new InvalidArgumentException('INVALID_REQUEST'); }
    private static function missing(): never { throw new DomainException('NOT_FOUND'); }

    private static function id(mixed $id): string
    {
        if (!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0)) self::invalid();
        return $id;
    }

    private static function merchant(PDO $db,mixed $public): string
    {
        if (!is_string($public)||!preg_match('/^[A-Za-z0-9_-]{1,36}$/D',$public)) self::invalid();
        $id=self::q($db,'SELECT CAST(id AS CHAR) FROM merchants WHERE public_id=? AND status=1',[$public])->fetchColumn();
        if ($id===false) self::missing();
        return $id;
    }

    private static function fields(array $query,array $allowed): void
    {
        if (array_diff(array_keys($query),$allowed)!==[]) self::invalid();
    }

    private static function page(array $query): array
    {
        $p=$query['page']??'1';
        $s=$query['page_size']??'20';
        foreach ([$p,$s] as $n) if ((!is_string($n)&&!is_int($n))||!preg_match('/^[1-9][0-9]{0,4}$/D',(string)$n)) self::invalid();
        $p=(int)$p; $s=(int)$s;
        if ($p>10000||$s>100) self::invalid();
        return [$p,$s];
    }

    private static function paged(PDO $db,string $sql,array $args,string $order,array $query): array
    {
        [$page,$size]=self::page($query);
        $total=(int)self::q($db,'SELECT COUNT(*) FROM ('.$sql.') AS scoped_rows',$args)->fetchColumn();
        $items=self::q($db,$sql.' ORDER BY '.$order.' LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args)->fetchAll();
        return ['items'=>$items,'page'=>$page,'page_size'=>$size,'total'=>$total];
    }

    private static function projection(array $payload): array
    {
        // Never return stored audit metadata, internal IDs or unrestricted payload keys.
        $out=[];
        foreach (['merchant_public_id','product_id','category_id','platform_category_id','brand_id','name','subtitle','summary','unit_name'] as $key) {
            $v=$payload[$key]??null;
            if ($v!==null&&!is_string($v)) throw new \RuntimeException('Invalid stored draft');
            $out[$key]=$v;
        }
        if (!isset($payload['skus'])||!is_array($payload['skus'])||count($payload['skus'])>100) throw new \RuntimeException('Invalid stored draft');
        $out['skus']=[];
        foreach ($payload['skus'] as $sku) {
            if (!is_array($sku)) throw new \RuntimeException('Invalid stored draft');
            $row=[];
            foreach (['id','sku_code','spec_label','price','list_price'] as $key) {
                $v=$sku[$key]??null;
                if ($v!==null&&!is_string($v)) throw new \RuntimeException('Invalid stored draft');
                $row[$key]=$v;
            }
            $out['skus'][]=$row;
        }
        if (array_key_exists('attributes',$payload)) {
            try {
                // Revalidate stored metadata; do not expose unexpected keys or malformed data.
                $out['attributes']=CatalogDraftInput::attributes(json_decode(json_encode($payload['attributes'],JSON_THROW_ON_ERROR),false,16,JSON_THROW_ON_ERROR));
            } catch (InvalidArgumentException|\JsonException $e) {
                throw new \RuntimeException('Invalid stored draft attributes',0,$e);
            }
        }
        if (array_key_exists('specifications',$payload)) {
            try {
                $out['specifications']=CatalogDraftInput::specifications(json_decode(json_encode($payload['specifications'],JSON_THROW_ON_ERROR),false,16,JSON_THROW_ON_ERROR),$out['skus']);
            } catch (InvalidArgumentException|\JsonException $e) {
                throw new \RuntimeException('Invalid stored draft specifications',0,$e);
            }
        }
        if (array_key_exists('media',$payload)) {
            try {
                $out['media']=CatalogDraftInput::media(json_decode(json_encode($payload['media'],JSON_THROW_ON_ERROR),false,16,JSON_THROW_ON_ERROR),$out['skus']);
            } catch (InvalidArgumentException|\JsonException $e) {
                throw new \RuntimeException('Invalid stored draft media',0,$e);
            }
        }
        return $out;
    }

    private const CURRENT_JOIN=' FROM catalog_product_drafts d JOIN catalog_product_draft_revisions r ON r.merchant_id=d.merchant_id AND r.draft_id=d.id AND r.revision=d.revision JOIN merchants m ON m.id=d.merchant_id AND m.status=1';

    private static function detail(PDO $db,string $merchant,string $field,string $id,bool $proposal=false): ?array
    {
        // $field is selected by this class, never by the caller.
        if (!in_array($field,['d.id','d.product_id'],true)) throw new \LogicException('Invalid selector');
        $join=self::CURRENT_JOIN;
        if ($proposal) $join=strtr($join,['catalog_product_draft_revisions'=>'merchant_catalog_draft_revisions','catalog_product_drafts'=>'merchant_catalog_drafts']);
        $row=self::q($db,'SELECT CAST(d.id AS CHAR) AS draft_id,CAST(d.revision AS CHAR) AS revision,CAST(d.product_id AS CHAR) AS product_id,m.public_id AS merchant_public_id,r.payload'.$join.' WHERE d.merchant_id=? AND '.$field.'=?',[$merchant,$id])->fetch();
        if (!$row) return null;
        $payload=json_decode($row['payload'],true,16,JSON_THROW_ON_ERROR);
        if (!is_array($payload)||($payload['product_id']??null)!==$row['product_id']) throw new \RuntimeException('Invalid stored draft');
        $payload['merchant_public_id']=$row['merchant_public_id'];
        if ($row['product_id']!==null&&!array_key_exists('media',$payload)) {
            $media=self::legacyDraftMedia($db,$merchant,$row['product_id'],$payload['skus']??[]);
            if ($media!==null) $payload['media']=$media;
            if (strlen(json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))>60000) throw new DomainException('PREFILL_INCOMPLETE');
        }
        return ['draft_id'=>$row['draft_id'],'revision'=>$row['revision'],'payload'=>self::projection($payload),'truncated'=>false];
    }

    // Read-only fallback for pre-media draft revisions. Explicit empty media
    // is intentional and never replaced. Do not mutate the stored revision.
    public static function legacyDraftMedia(PDO $db,string $merchant,string $product,array $draftSkus): ?array
    {
        $source=self::prepareProduct($db,$merchant,$product);
        if ($source['truncated']) throw new DomainException('PREFILL_INCOMPLETE');
        $live=$source['payload'];
        if (!array_key_exists('media',$live)) return null;
        $media=$live['media'];
        $liveIds=[];
        foreach ($live['skus'] as $sku) $liveIds['s:'.$sku['sku_code']]=$sku['id'];
        $draftCodes=[];
        foreach ($draftSkus as $sku) {
            if (!is_array($sku)) throw new DomainException('PREFILL_INCOMPLETE');
            if (($sku['id']??null)===null) continue;
            $id='i:'.$sku['id'];
            if (isset($draftCodes[$id])) throw new DomainException('PREFILL_INCOMPLETE');
            $draftCodes[$id]=$sku['sku_code'];
        }
        foreach ($media['sku_images'] as &$image) {
            $id='i:'.($liveIds['s:'.$image['sku_code']]??'');
            if (!isset($draftCodes[$id])) throw new DomainException('PREFILL_INCOMPLETE');
            $image['sku_code']=$draftCodes[$id];
        }
        unset($image);
        try {
            return CatalogDraftInput::media(json_decode(json_encode($media,JSON_THROW_ON_ERROR),false,16,JSON_THROW_ON_ERROR),$draftSkus);
        } catch (\InvalidArgumentException|\JsonException $e) {
            throw new DomainException('PREFILL_INCOMPLETE',0,$e);
        }
    }

    /**
     * Scoped snapshot of supported live catalog fields, not a publication payload.
     * Never discard oversized or inconsistent extended data and then offer a writable form.
     */
    public static function prepareProduct(PDO $db,string $merchant,string $id): array
    {
        $args=[$merchant,$id];
        $record=self::q($db,'SELECT m.public_id AS merchant_public_id,CAST(p.id AS CHAR) AS product_id,CAST(p.category_id AS CHAR) AS category_id,CAST(l.platform_category_id AS CHAR) AS platform_category_id,CAST(l.brand_id AS CHAR) AS brand_id,p.name,p.subtitle,p.summary,p.unit_name,p.cover_key,p.spu_code,p.barcode,p.search_keywords,p.manufacturer_name,p.origin_country_code,p.warranty_summary FROM products p JOIN merchants m ON m.id=p.merchant_id LEFT JOIN product_catalog_links l ON l.merchant_id=p.merchant_id AND l.product_id=p.id WHERE p.merchant_id=? AND p.id=?',$args)->fetch();
        if (!$record) self::missing();
        $skus=self::q($db,'SELECT CAST(id AS CHAR) AS id,sku_code,spec_label,CAST(price AS CHAR) AS price,CAST(list_price AS CHAR) AS list_price,image_key,barcode,CAST(weight_grams AS CHAR) AS weight_grams,CAST(length_mm AS CHAR) AS length_mm,CAST(width_mm AS CHAR) AS width_mm,CAST(height_mm AS CHAR) AS height_mm FROM product_skus WHERE merchant_id=? AND product_id=? ORDER BY id LIMIT 101',$args)->fetchAll();
        $record['skus']=array_slice($skus,0,100);
        if (count($skus)>100) return ['draft_id'=>null,'revision'=>null,'payload'=>self::projection($record),'truncated'=>true];
        $attributes=[];
        foreach (['spu_code','barcode','search_keywords','manufacturer_name','origin_country_code','warranty_summary'] as $field) $attributes[$field]=$record[$field];
        $attributes['parameters']=self::q($db,'SELECT parameter_name,parameter_value FROM product_parameters WHERE merchant_id=? AND product_id=? ORDER BY sort_order,id LIMIT 51',$args)->fetchAll();
        if (array_filter($attributes,static fn($v)=>$v!==null&&$v!==[])!==[]) $record['attributes']=$attributes;
        $groups=self::q($db,'SELECT CAST(id AS CHAR) AS id,option_name FROM product_options WHERE merchant_id=? AND product_id=? ORDER BY sort_order,id LIMIT 9',$args)->fetchAll();
        if (count($groups)>8||count($attributes['parameters'])>50) throw new DomainException('PREFILL_INCOMPLETE');
        $options=[];$valueIndex=[];
        foreach ($groups as $g) {
            $rows=self::q($db,'SELECT CAST(id AS CHAR) AS id,value_label FROM product_option_values WHERE merchant_id=? AND product_id=? AND option_id=? ORDER BY sort_order,id LIMIT 51',[$merchant,$id,$g['id']])->fetchAll();
            if (count($rows)<1||count($rows)>50) throw new DomainException('PREFILL_INCOMPLETE');
            $labels=[];
            foreach ($rows as $row) {
                $labels[]=$row['value_label'];
                $valueIndex['v:'.$row['id']]=['group'=>$g['id'],'option_name'=>$g['option_name'],'value_label'=>$row['value_label']];
            }
            $options[]=['option_name'=>$g['option_name'],'values'=>$labels];
        }
        if ($options!==[]&&$skus===[]) throw new DomainException('PREFILL_INCOMPLETE');
        $links=self::q($db,'SELECT CAST(sku_id AS CHAR) AS sku_id,CAST(option_id AS CHAR) AS option_id,CAST(option_value_id AS CHAR) AS option_value_id FROM product_sku_option_values WHERE merchant_id=? AND product_id=? ORDER BY sku_id,option_id LIMIT 801',$args)->fetchAll();
        if (count($links)>800) throw new DomainException('PREFILL_INCOMPLETE');
        $selected=[];
        foreach ($links as $link) {
            $v=$valueIndex['v:'.$link['option_value_id']]??null;
            if ($v===null||$v['group']!==$link['option_id']) throw new DomainException('PREFILL_INCOMPLETE');
            $selected['s:'.$link['sku_id']][]=['option_name'=>$v['option_name'],'value_label'=>$v['value_label']];
        }
        $details=[];$hasPhysical=false;
        foreach ($skus as $sku) {
            $detail=['sku_code'=>$sku['sku_code']];
            foreach (['barcode','weight_grams','length_mm','width_mm','height_mm'] as $field) {
                $detail[$field]=$sku[$field];
                if ($sku[$field]!==null) $hasPhysical=true;
            }
            $detail['selections']=$selected['s:'.$sku['id']]??[];
            $details[]=$detail;
        }
        if ($options!==[]||$hasPhysical||$links!==[]) $record['specifications']=['options'=>$options,'sku_details'=>$details];
        // Optional 022 candidate: NULL means unclassified, not an inferred detail image.
        // Keep the historical gallery projection when the candidate is not installed.
        $classified=(int)self::q($db,"SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='product_media' AND COLUMN_NAME='image_role'")->fetchColumn()===1;
        $galleryFilter=$classified?" AND (image_role IS NULL OR image_role='gallery')":"";
        $rows=self::q($db,"SELECT object_key,alt_text FROM product_media WHERE merchant_id=? AND product_id=? AND media_kind='image'".$galleryFilter." ORDER BY sort_order,id LIMIT 21",$args)->fetchAll();
        $detailRows=$classified?self::q($db,"SELECT object_key,alt_text FROM product_media WHERE merchant_id=? AND product_id=? AND media_kind='image' AND image_role='detail' ORDER BY sort_order,id LIMIT 51",$args)->fetchAll():[];
        if ($classified&&self::q($db,"SELECT id FROM product_media WHERE merchant_id=? AND product_id=? AND media_kind='image' AND image_role IS NOT NULL AND image_role NOT IN ('gallery','detail') LIMIT 1",$args)->fetchColumn()!==false) throw new DomainException('PREFILL_INCOMPLETE');
        $media=['cover_key'=>$record['cover_key'],'gallery'=>$rows,'detail'=>$detailRows,'sku_images'=>[]];
        foreach ($skus as $sku) {
            if ($sku['image_key']!==null) $media['sku_images'][]=['sku_code'=>$sku['sku_code'],'object_key'=>$sku['image_key']];
        }
        if ($media['cover_key']!==null||$rows!==[]||$detailRows!==[]||$media['sku_images']!==[]) {
            try {
                $media=CatalogDraftInput::media(json_decode(json_encode($media,JSON_THROW_ON_ERROR),false,16,JSON_THROW_ON_ERROR),$record['skus']);
                $keys=array_merge($media['cover_key']===null?[]:[$media['cover_key']],array_column($media['gallery'],'object_key'),array_column($media['detail'],'object_key'),array_column($media['sku_images'],'object_key'));
                foreach (array_unique($keys) as $key) {
                    // Demo references are only associations, never proof of bytes.
                    if (str_starts_with($key,'catalog-images/')) {
                        CatalogImageUpload::checkedBytes(CatalogImageUpload::registered($db,$merchant,$key));
                    }
                }
            } catch (\InvalidArgumentException|\DomainException|\RuntimeException|\JsonException $e) {
                throw new DomainException('PREFILL_INCOMPLETE',0,$e);
            }
            $record['media']=$media;
        }
        try {
            $payload=self::projection($record);
        } catch (\RuntimeException $e) {
            throw new DomainException('PREFILL_INCOMPLETE',0,$e);
        }
        // Leave room for request metadata under the existing 64 KiB input limit.
        if (strlen(json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))>60000) throw new DomainException('PREFILL_INCOMPLETE');
        return ['draft_id'=>null,'revision'=>null,'payload'=>$payload,'truncated'=>false];
    }

    public static function read(PDO $db,string $action,array $query,?string $merchantScope=null): array
    {
        // Require 020 in addition to V2; never offer a write form on an old database.
        self::q($db,$merchantScope===null?'SELECT id FROM catalog_product_drafts LIMIT 0':'SELECT id FROM merchant_catalog_drafts LIMIT 0');
        if ($merchantScope!==null) {
            $public=self::q($db,'SELECT public_id FROM merchants WHERE id=? AND status=1',[$merchantScope])->fetchColumn();
            if ($public===false) self::missing();
            if (array_key_exists('merchant_public_id',$query)&&$query['merchant_public_id']!==$public) self::missing();
            if ($action!=='options'||in_array($query['kind']??null,['merchant_category','brand'],true)) $query['merchant_public_id']=$public;
            // Global category dictionary is allowed; the merchant picker is
            // not a cross-tenant directory for this portal.
            if ($action==='options'&&($query['kind']??null)==='merchant') {
                self::fields($query,['kind','page','page_size']);
                return self::paged($db,'SELECT public_id AS value,name AS label FROM merchants WHERE id=? AND status=1',[$merchantScope],'label,value',$query);
            }
        }

        if ($action==='list') {
            self::fields($query,['merchant_public_id','page','page_size']);
            $sql="SELECT CAST(d.id AS CHAR) AS draft_id,CAST(d.revision AS CHAR) AS revision,CAST(d.product_id AS CHAR) AS product_id,m.public_id AS merchant_public_id,m.name AS merchant_name,JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.name')) AS name,d.updated_at".self::CURRENT_JOIN;
            if ($merchantScope!==null) $sql=strtr($sql,['catalog_product_draft_revisions'=>'merchant_catalog_draft_revisions','catalog_product_drafts'=>'merchant_catalog_drafts']);
            $args=[];
            if (array_key_exists('merchant_public_id',$query)) {
                $sql.=' WHERE d.merchant_id=?';
                $args[]=self::merchant($db,$query['merchant_public_id']);
            }
            return self::paged($db,$sql,$args,'draft_id+0 DESC',$query);
        }
        if ($action==='detail'||$action==='prepare') {
            $key=$action==='detail'?'draft_id':'product_id';
            self::fields($query,['merchant_public_id',$key]);
            $id=self::id($query[$key]??null);
            $merchant=self::merchant($db,$query['merchant_public_id']??null);
            $saved=self::detail($db,$merchant,$action==='detail'?'d.id':'d.product_id',$id,$merchantScope!==null);
            if ($saved!==null) return $saved;
            if ($action==='detail') self::missing();
            return self::prepareProduct($db,$merchant,$id);
        }
        if ($action==='options') {
            $kind=$query['kind']??null;
            if (!in_array($kind,['merchant','merchant_category','brand','platform_category'],true)) self::invalid();
            $tenant=in_array($kind,['merchant_category','brand'],true);
            self::fields($query,$tenant?['kind','merchant_public_id','page','page_size']:['kind','page','page_size']);
            $merchant=$tenant?self::merchant($db,$query['merchant_public_id']??null):null;
            [$sql,$args,$order]=match($kind) {
                'merchant'=>['SELECT public_id AS value,name AS label FROM merchants WHERE status=1',[],'label,value'],
                'merchant_category'=>['SELECT CAST(id AS CHAR) AS value,name AS label,CAST(parent_id AS CHAR) AS parent_id FROM product_categories WHERE merchant_id=?',[$merchant],'label,value+0'],
                'brand'=>['SELECT CAST(id AS CHAR) AS value,brand_name AS label FROM catalog_brands WHERE merchant_id=?',[$merchant],'label,value+0'],
                'platform_category'=>["SELECT CAST(leaf.id AS CHAR) AS value,CONCAT(root.category_name,' / ',parent.category_name,' / ',leaf.category_name) AS label FROM platform_catalog_categories leaf JOIN platform_catalog_categories parent ON parent.id=leaf.parent_id JOIN platform_catalog_categories root ON root.id=parent.parent_id AND root.parent_id IS NULL WHERE NOT EXISTS (SELECT 1 FROM platform_catalog_categories child WHERE child.parent_id=leaf.id)",[],'label,value+0'],
            };
            return self::paged($db,$sql,$args,$order,$query);
        }
        self::invalid();
    }
}
