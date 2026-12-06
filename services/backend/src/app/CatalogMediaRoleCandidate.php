<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

// Internal candidate only. No HTTP route, publication or permission grant.
// The trusted caller must own authorization and the surrounding transaction.
final class CatalogMediaRoleCandidate
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function fail(string $code): never { throw new DomainException($code); }

    // Lock order follows the draft service: merchant, product, SKU, media.
    public static function snapshot(PDO $db,string $merchant,string $product): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if ((int)self::q($db,"SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='product_media' AND COLUMN_NAME='image_role'")->fetchColumn()!==1) self::fail('MEDIA_ROLE_SCHEMA_REQUIRED');
        if (self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()===false) self::fail('NOT_FOUND');
        $args=[$merchant,$product];
        $p=self::q($db,'SELECT CAST(id AS CHAR) AS id,cover_key FROM products WHERE merchant_id=? AND id=? FOR UPDATE',$args)->fetch();
        if (!$p) self::fail('NOT_FOUND');
        $skus=self::q($db,'SELECT CAST(id AS CHAR) AS id,sku_code,image_key FROM product_skus WHERE merchant_id=? AND product_id=? ORDER BY id LIMIT 101 FOR UPDATE',$args)->fetchAll();
        $rows=self::q($db,"SELECT CAST(id AS CHAR) AS id,object_key,alt_text,image_role,CAST(sort_order AS CHAR) AS sort_order FROM product_media WHERE merchant_id=? AND product_id=? AND media_kind='image' ORDER BY id LIMIT 71 FOR UPDATE",$args)->fetchAll();
        if (count($skus)>100||count($rows)>70) self::fail('PREFILL_INCOMPLETE');
        $state=['merchant_id'=>$merchant,'product'=>$p,'skus'=>$skus,'images'=>$rows];
        return ['state'=>$state,'fingerprint'=>hash('sha256',json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))];
    }

    // The caller explicitly assigns EVERY existing image row to one role.
    // This deliberately does not infer NULL classifications or add/delete rows.
    public static function apply(PDO $db,string $merchant,string $product,string $expected,array $roles): array
    {
        $before=self::snapshot($db,$merchant,$product);
        if (!hash_equals($before['fingerprint'],$expected)) self::fail('MEDIA_VERSION_CONFLICT');
        if (count($roles)!==2||!isset($roles['gallery'],$roles['detail'])) self::fail('INVALID_MEDIA_PLAN');
        $rows=[];
        foreach ($before['state']['images'] as $r) $rows['i:'.$r['id']]=$r;
        $seen=[];$keys=[];$updates=[];
        foreach (['gallery'=>20,'detail'=>50] as $role=>$limit) {
            $ids=$roles[$role];
            if (!is_array($ids)||!array_is_list($ids)||count($ids)>$limit) self::fail('INVALID_MEDIA_PLAN');
            $roleKeys=[];
            foreach ($ids as $i=>$id) {
                if (!is_string($id)||!isset($rows['i:'.$id])||isset($seen['i:'.$id])) self::fail('INVALID_MEDIA_PLAN');
                $r=$rows['i:'.$id];$key=$r['object_key'];
                if (isset($roleKeys[$key])) self::fail('INVALID_MEDIA_PLAN');
                $roleKeys[$key]=true;$seen['i:'.$id]=true;$keys[$key]=true;
                $updates[]=[$role,$i+1,$id];
            }
        }
        if (count($seen)!==count($rows)) self::fail('INVALID_MEDIA_PLAN');
        // Cover and SKU image associations are not changed by this candidate.
        // Validate their bytes too, before making any media updates.
        if ($before['state']['product']['cover_key']!==null) $keys[$before['state']['product']['cover_key']]=true;
        foreach ($before['state']['skus'] as $sku) if ($sku['image_key']!==null) $keys[$sku['image_key']]=true;
        foreach (array_keys($keys) as $key) {
            if (str_starts_with($key,'catalog-images/')) {
                CatalogImageUpload::checkedBytes(CatalogImageUpload::registered($db,$merchant,$key,true));
            } elseif (str_starts_with($key,'demo-products/')) {
                CatalogImageUpload::legacyContent($db,$merchant,$product,$key);
            } else self::fail('MEDIA_NOT_AVAILABLE');
        }
        foreach ($updates as [$role,$sort,$id]) {
            self::q($db,"UPDATE product_media SET image_role=?,sort_order=? WHERE merchant_id=? AND product_id=? AND id=? AND media_kind='image'",[$role,$sort,$merchant,$product,$id]);
        }
        return self::snapshot($db,$merchant,$product);
    }
}
