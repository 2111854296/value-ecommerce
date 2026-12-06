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

    // Bind to the latest saved draft, not a caller-provided classification plan.
    // Default mode remains classification-only. Additive mode can introduce
    // registered images and explicitly replace associations, but never deletes
    // rows, clears an existing association or edits existing row alt text.
    public static function applyDraft(PDO $db,string $merchant,string $product,string $draft,string $revision,string $expected,bool $additive=false): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()===false) self::fail('NOT_FOUND');
        $head=self::q($db,'SELECT CAST(revision AS CHAR) FROM catalog_product_drafts WHERE merchant_id=? AND product_id=? AND id=? FOR UPDATE',[$merchant,$product,$draft])->fetchColumn();
        if ($head===false) self::fail('NOT_FOUND');
        if ($head!==$revision) self::fail('VERSION_CONFLICT');
        $raw=self::q($db,'SELECT payload FROM catalog_product_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$revision])->fetchColumn();
        if ($raw===false) throw new \RuntimeException('Missing draft revision');
        $payload=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($payload)||($payload['product_id']??null)!==$product||!isset($payload['media'],$payload['skus'])) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
        $before=self::snapshot($db,$merchant,$product);
        if (!hash_equals($before['fingerprint'],$expected)) self::fail('MEDIA_VERSION_CONFLICT');
        $state=$before['state'];
        $skus=[];
        foreach ($payload['skus'] as $sku) {
            if (!isset($sku['id'],$sku['sku_code'])||isset($skus['s:'.$sku['id']])) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
            $skus['s:'.$sku['id']]=$sku['sku_code'];
        }
        if (count($skus)!==count($state['skus'])) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
        foreach ($state['skus'] as $sku) {
            if (($skus['s:'.$sku['id']]??null)!==$sku['sku_code']) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
        }
        $media=CatalogDraftInput::media(json_decode(json_encode($payload['media'],JSON_THROW_ON_ERROR),false,16,JSON_THROW_ON_ERROR),$payload['skus']);
        $newCover=$media['cover_key'];
        $oldCover=$state['product']['cover_key'];
        $keys=[];$skuUpdates=[];$insertions=[];
        if ($newCover!==$oldCover) {
            if (!$additive||$newCover===null||!str_starts_with($newCover,'catalog-images/')) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
            $keys[$newCover]=true;
        }
        $skuImages=[];
        foreach ($media['sku_images'] as $r) $skuImages['s:'.$r['sku_code']]=$r['object_key'];
        foreach ($state['skus'] as $sku) {
            $new=$skuImages['s:'.$sku['sku_code']]??null;
            if ($new!==$sku['image_key']) {
                if (!$additive||$new===null||!str_starts_with($new,'catalog-images/')) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
                $keys[$new]=true;$skuUpdates[]=[$new,$sku['id']];
            }
        }
        $remaining=$state['images'];
        $plan=['gallery'=>[],'detail'=>[]];
        foreach (['gallery','detail'] as $role) {
            foreach ($media[$role] as $item) {
                $matches=array_filter($remaining,static fn($r)=>$r['object_key']===$item['object_key']&&$r['alt_text']===$item['alt_text']);
                // Do not guess identity if multiple existing rows match.
                if (count($matches)===0&&$additive&&str_starts_with($item['object_key'],'catalog-images/')) {
                    // A new row may not masquerade as an existing row with changed alt text.
                    foreach ($remaining as $r) if ($r['object_key']===$item['object_key']) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
                    $keys[$item['object_key']]=true;
                    $insertions[]=['role'=>$role,'index'=>count($plan[$role]),'item'=>$item];
                    $plan[$role][]=null;
                    continue;
                }
                if (count($matches)!==1) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
                $i=array_key_first($matches);
                $plan[$role][]=$remaining[$i]['id'];
                unset($remaining[$i]);
            }
        }
        if ($remaining!==[]) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
        if (!$additive) return self::apply($db,$merchant,$product,$expected,$plan);
        // Validate all new registered references before any mutation. Validate
        // old associations before replacing them, so no corrupt legacy source
        // is silently discarded. Caller rolls back on every exception.
        foreach (array_keys($keys) as $key) {
            CatalogImageUpload::checkedBytes(CatalogImageUpload::registered($db,$merchant,$key,true));
        }
        $oldKeys=[];
        if ($oldCover!==null) $oldKeys[$oldCover]=true;
        foreach ($state['skus'] as $sku) if ($sku['image_key']!==null) $oldKeys[$sku['image_key']]=true;
        foreach ($state['images'] as $row) $oldKeys[$row['object_key']]=true;
        foreach (array_keys($oldKeys) as $key) {
            if (str_starts_with($key,'catalog-images/')) {
                CatalogImageUpload::checkedBytes(CatalogImageUpload::registered($db,$merchant,$key,true));
            } elseif (str_starts_with($key,'demo-products/')) {
                CatalogImageUpload::legacyContent($db,$merchant,$product,$key);
            } else self::fail('MEDIA_NOT_AVAILABLE');
        }
        foreach ($insertions as $r) {
            $item=$r['item'];
            self::q($db,"INSERT INTO product_media(merchant_id,product_id,media_kind,object_key,alt_text,image_role,sort_order) VALUES (?,?,'image',?,?,?,?)",[$merchant,$product,$item['object_key'],$item['alt_text'],$r['role'],$r['index']+1]);
            $plan[$r['role']][$r['index']]=$db->lastInsertId();
        }
        // Reuse classification validation on the enlarged locked set.
        $enlarged=self::snapshot($db,$merchant,$product);
        self::apply($db,$merchant,$product,$enlarged['fingerprint'],$plan);
        if ($newCover!==$oldCover) self::q($db,'UPDATE products SET cover_key=? WHERE merchant_id=? AND id=?',[$newCover,$merchant,$product]);
        foreach ($skuUpdates as [$key,$id]) self::q($db,'UPDATE product_skus SET image_key=? WHERE merchant_id=? AND product_id=? AND id=?',[$key,$merchant,$product,$id]);
        return self::snapshot($db,$merchant,$product);
    }

    // Read-only preflight for a removal-only draft. No deletion, file removal
    // or association update is performed. Explicit confirmation is not an
    // approval token; a future publication gate must revalidate in its transaction.
    public static function previewRemoval(PDO $db,string $merchant,string $product,string $draft,string $revision,string $expected,array $confirmation): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()===false) self::fail('NOT_FOUND');
        $head=self::q($db,'SELECT CAST(revision AS CHAR) FROM catalog_product_drafts WHERE merchant_id=? AND product_id=? AND id=? FOR UPDATE',[$merchant,$product,$draft])->fetchColumn();
        if ($head===false) self::fail('NOT_FOUND');
        if ($head!==$revision) self::fail('VERSION_CONFLICT');
        $raw=self::q($db,'SELECT payload FROM catalog_product_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$revision])->fetchColumn();
        if ($raw===false) throw new \RuntimeException('Missing draft revision');
        $payload=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($payload)||($payload['product_id']??null)!==$product||!isset($payload['media'],$payload['skus'])) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
        $snap=self::snapshot($db,$merchant,$product);
        if (!hash_equals($snap['fingerprint'],$expected)) self::fail('MEDIA_VERSION_CONFLICT');
        $state=$snap['state'];
        $ids=[];
        foreach ($payload['skus'] as $sku) {
            if (!isset($sku['id'],$sku['sku_code'])||isset($ids['s:'.$sku['id']])) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
            $ids['s:'.$sku['id']]=$sku['sku_code'];
        }
        if (count($ids)!==count($state['skus'])) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
        $media=CatalogDraftInput::media(json_decode(json_encode($payload['media'],JSON_THROW_ON_ERROR),false,16,JSON_THROW_ON_ERROR),$payload['skus']);
        $oldCover=$state['product']['cover_key'];
        if ($media['cover_key']!==null&&$media['cover_key']!==$oldCover) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
        $clearCover=$oldCover!==null&&$media['cover_key']===null;
        $skuImages=array_column($media['sku_images'],'object_key','sku_code');$clearSkus=[];
        foreach ($state['skus'] as $sku) {
            if (($ids['s:'.$sku['id']]??null)!==$sku['sku_code']) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
            $new=$skuImages[$sku['sku_code']]??null;
            if ($new!==null&&$new!==$sku['image_key']) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
            if ($new===null&&$sku['image_key']!==null) $clearSkus[]=$sku['id'];
        }
        $remaining=$state['images'];
        $retained=[];
        foreach (['gallery','detail'] as $role) {
            $previous=null;
            foreach ($media[$role] as $item) {
                $matches=array_filter($remaining,static fn($r)=>$r['object_key']===$item['object_key']&&$r['alt_text']===$item['alt_text']);
                if (count($matches)!==1) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
                $i=array_key_first($matches);$row=$remaining[$i];
                // No inferred classification or reorder in this removal-only preview.
                if ($row['image_role']!==$role) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
                if ($previous!==null&&((int)$row['sort_order']<(int)$previous['sort_order']||($row['sort_order']===$previous['sort_order']&&strcmp(str_pad($row['id'],20,'0',STR_PAD_LEFT),str_pad($previous['id'],20,'0',STR_PAD_LEFT))<=0))) self::fail('MEDIA_DRAFT_INCOMPATIBLE');
                $previous=$row;$retained[]=$row['id'];unset($remaining[$i]);
            }
        }
        $removed=array_values(array_column($remaining,'id'));
        if (!$clearCover&&$clearSkus===[]&&$removed===[]) self::fail('MEDIA_REMOVAL_EMPTY');
        // Canonical exact set comparison; reject duplicates, unknown IDs,
        // omitted fields and non-boolean cover confirmation.
        if (count($confirmation)!==3||!isset($confirmation['media_ids'],$confirmation['sku_ids'],$confirmation['clear_cover'])||!is_bool($confirmation['clear_cover'])) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
        foreach (['media_ids'=>$removed,'sku_ids'=>$clearSkus] as $field=>$actual) {
            $given=$confirmation[$field];
            if (!is_array($given)||!array_is_list($given)) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
            foreach ($given as $id) if (!is_string($id)) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
            sort($given,SORT_STRING);sort($actual,SORT_STRING);
            if ($given!==$actual) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
        }
        if ($confirmation['clear_cover']!==$clearCover) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
        return ['draft_id'=>$draft,'revision'=>$revision,'before_fingerprint'=>$expected,'remove_media_ids'=>$removed,'clear_cover'=>$clearCover,'clear_sku_ids'=>$clearSkus,'retain_media_ids'=>$retained,'execution_allowed'=>false];
    }
}
