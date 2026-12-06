<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

// Read-only, existing-product preflight. Hashes bind the entire supported
// catalog scope, not just the image associations. They are NOT approval tokens.
final class CatalogPublicationScope
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function fail(string $code): never {throw new DomainException($code);}
    private static function id(string $value): void
    {
        if (!preg_match('/\A[1-9][0-9]{0,19}\z/D',$value)||strlen($value)===20&&strcmp($value,'18446744073709551615')>0) self::fail('INVALID_REQUEST');
    }
    private static function hash(array $v): string
    {
        return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    private static function bounded(PDO $db,string $sql,array $args,int $limit): array
    {
        $rows=self::q($db,$sql.' LIMIT '.($limit+1).' FOR UPDATE',$args)->fetchAll();
        if (count($rows)>$limit) self::fail('PREFILL_INCOMPLETE');
        return $rows;
    }

    public static function inspect(PDO $db,string $merchant,string $product,string $draft,string $revision): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        foreach ([$merchant,$product,$draft,$revision] as $id) self::id($id);
        $m=self::q($db,'SELECT * FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetch();
        if (!$m) self::fail('NOT_FOUND');
        $head=self::q($db,'SELECT CAST(revision AS CHAR) FROM catalog_product_drafts WHERE merchant_id=? AND product_id=? AND id=? FOR UPDATE',[$merchant,$product,$draft])->fetchColumn();
        if ($head===false) self::fail('NOT_FOUND');
        if ($head!==$revision) self::fail('VERSION_CONFLICT');
        $r=self::q($db,'SELECT request_hash,payload FROM catalog_product_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$revision])->fetch();
        if (!$r) throw new \RuntimeException('Missing draft revision');
        $payload=json_decode($r['payload'],true,16,JSON_THROW_ON_ERROR);
        if (!is_array($payload)||($payload['product_id']??null)!==$product||($payload['merchant_public_id']??null)!==$m['public_id']) self::fail('PUBLICATION_DRAFT_INCOMPATIBLE');
        // Revalidate the saved request shape rather than trusting stored JSON.
        $input=$payload;
        if (!isset($input['skus'])||!is_array($input['skus'])) self::fail('PUBLICATION_DRAFT_INCOMPATIBLE');
        foreach ($input['skus'] as &$sku) {if (array_key_exists('id',$sku)&&$sku['id']===null) unset($sku['id']);}
        unset($sku);
        $input['idempotency_key']='scope-validation-only';
        $input['draft_id']=$draft;$input['expected_version']=$revision;
        $normalized=CatalogDraftInput::parse(json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $p=self::q($db,'SELECT * FROM products WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$product])->fetch();
        if (!$p) self::fail('NOT_FOUND');
        $args=[$merchant,$product];
        // Only fixed internal table and order expressions are used.
        $state=['product'=>$p];
        foreach ([
            'product_skus'=>['id',100],
            'product_catalog_links'=>['product_id',1],
            'product_parameters'=>['id',50],
            'product_options'=>['id',8],
            'product_option_values'=>['id',400],
            'product_sku_option_values'=>['sku_id,option_id',800],
            'product_media'=>['id',100]
        ] as $table=>[$order,$limit]) {
            $state[$table]=self::bounded($db,"SELECT * FROM $table WHERE merchant_id=? AND product_id=? ORDER BY $order",$args,$limit);
        }
        // Bind both current and requested references. A category/brand edit
        // or hierarchy change invalidates an earlier preflight.
        $categories=array_unique([(string)$p['category_id'],$normalized['category_id']]);
        sort($categories,SORT_STRING);
        foreach ($categories as $id) {
            $row=self::q($db,'SELECT * FROM product_categories WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$id])->fetch();
            if (!$row) self::fail('NOT_FOUND');
            $state['merchant_categories'][]=$row;
        }
        $link=$state['product_catalog_links'][0]??[];
        $brands=array_values(array_unique(array_filter([$link['brand_id']??null,$normalized['brand_id']],static fn($v)=>$v!==null)));
        sort($brands,SORT_STRING);
        foreach ($brands as $id) {
            $row=self::q($db,'SELECT * FROM catalog_brands WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$id])->fetch();
            if (!$row) self::fail('NOT_FOUND');
            $state['brands'][]=$row;
        }
        $platform=array_values(array_unique(array_filter([$link['platform_category_id']??null,$normalized['platform_category_id']],static fn($v)=>$v!==null)));
        sort($platform,SORT_STRING);
        foreach ($platform as $leaf) {
            $chain=[];$id=$leaf;
            for ($i=0;$id!==null&&$i<3;$i++) {
                $row=self::q($db,'SELECT * FROM platform_catalog_categories WHERE id=? FOR UPDATE',[$id])->fetch();
                if (!$row) self::fail('INVALID_CATEGORY');
                $chain[]=$row;$id=$row['parent_id'];
            }
            if ($id!==null||count($chain)!==3) self::fail('INVALID_CATEGORY');
            if (self::q($db,'SELECT id FROM platform_catalog_categories WHERE parent_id=? LIMIT 1 FOR UPDATE',[$leaf])->fetchColumn()!==false) self::fail('INVALID_CATEGORY');
            $state['platform_categories'][]=$chain;
        }
        // Recheck the full SKU identity set; no implicit creation/deletion.
        $ids=array_map(static fn($s)=>(string)$s['id'],$state['product_skus']);
        $draftIds=array_column($normalized['skus'],'id');
        sort($ids,SORT_STRING);sort($draftIds,SORT_STRING);
        if ($ids!==$draftIds) self::fail('PUBLICATION_SKU_SCOPE_UNSUPPORTED');
        $live=CatalogDraftRead::prepareProduct($db,$merchant,$product);
        if ($live['truncated']) self::fail('PREFILL_INCOMPLETE');
        foreach (['attributes','specifications','media'] as $section) {
            if (array_key_exists($section,$live['payload'])&&!array_key_exists($section,$normalized)) self::fail('PUBLICATION_DRAFT_INCOMPATIBLE');
        }
        // Check all explicit draft image references, not just the cover.
        $media=$normalized['media']??['cover_key'=>null,'gallery'=>[],'detail'=>[],'sku_images'=>[]];
        $keys=array_merge($media['cover_key']===null?[]:[$media['cover_key']],array_column($media['gallery'],'object_key'),array_column($media['detail'],'object_key'),array_column($media['sku_images'],'object_key'));
        $assetHashes=[];
        foreach (array_unique($keys) as $key) {
            if (str_starts_with($key,'catalog-images/')) {
                $asset=CatalogImageUpload::registered($db,$merchant,$key,true);
                $bytes=CatalogImageUpload::checkedBytes($asset);
            } elseif (str_starts_with($key,'demo-products/')) {
                $bytes=CatalogImageUpload::legacyContent($db,$merchant,$product,$key)['bytes'];
            } else self::fail('MEDIA_NOT_AVAILABLE');
            $assetHashes[$key]=hash('sha256',$bytes);
        }
        ksort($assetHashes,SORT_STRING);
        // No raw payload, cost prices, descriptions or image bytes returned.
        return ['draft_id'=>$draft,'revision'=>$revision,'catalog_fingerprint'=>self::hash($state),
            'draft_fingerprint'=>self::hash(['payload'=>$payload,'request_hash'=>$r['request_hash'],'assets'=>$assetHashes]),
            'execution_allowed'=>false];
    }
    public static function verify(PDO $db,string $merchant,string $product,string $draft,string $revision,string $catalog,string $payload): array
    {
        $current=self::inspect($db,$merchant,$product,$draft,$revision);
        if (!hash_equals($current['catalog_fingerprint'],$catalog)||!hash_equals($current['draft_fingerprint'],$payload)) self::fail('PUBLICATION_SCOPE_CONFLICT');
        return $current;
    }
}
