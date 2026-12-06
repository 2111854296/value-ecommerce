<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

final class CatalogDraftService
{
    private static function q(PDO $db, string $sql, array $args=[]): \PDOStatement
    {
        $stmt=$db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }
    private static function fail(string $code): never { throw new DomainException($code); }

    private static function validateMedia(PDO $db,string $merchant,?string $product,array $media): void
    {
        $keys=array_merge($media['cover_key']===null?[]:[$media['cover_key']],array_column($media['gallery'],'object_key'),array_column($media['detail'],'object_key'),array_column($media['sku_images'],'object_key'));
        // A key with safe syntax alone is NOT proof of ownership or file existence.
        // Uploaded assets must belong to the same merchant and have intact bytes.
        // Legacy demo keys remain scoped to existing associations of this product.
        foreach (array_unique($keys) as $key) {
            if (str_starts_with($key,'catalog-images/')) {
                try {
                    $asset=CatalogImageUpload::registered($db,$merchant,$key,true);
                    CatalogImageUpload::checkedBytes($asset);
                } catch (DomainException $e) {
                    self::fail('MEDIA_NOT_AVAILABLE');
                }
                continue;
            }
            if ($product===null) self::fail('MEDIA_NOT_AVAILABLE');
            $args=[$merchant,$product,$key];
            $found=self::q($db,'SELECT id FROM products WHERE merchant_id=? AND id=? AND BINARY cover_key=? FOR UPDATE',$args)->fetchColumn()!==false
                ||self::q($db,"SELECT id FROM product_media WHERE merchant_id=? AND product_id=? AND media_kind='image' AND BINARY object_key=? LIMIT 1 FOR UPDATE",$args)->fetchColumn()!==false
                ||self::q($db,'SELECT id FROM product_skus WHERE merchant_id=? AND product_id=? AND BINARY image_key=? LIMIT 1 FOR UPDATE',$args)->fetchColumn()!==false;
            if (!$found) self::fail('MEDIA_NOT_AVAILABLE');
            // Verify the original legacy bytes as well as the locked association.
            // An unavailable private directory or corrupt file must not create a new revision.
            CatalogImageUpload::legacyContent($db,$merchant,$product,$key);
        }
    }

    // AuthApi owns the transaction and locks the active platform actor/session.
    public static function save(PDO $db, string $actor, array $input, ?string $merchantScope=null): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        // The namespace is selected only by the trusted transport. No user
        // input becomes a SQL identifier. Merchant proposals cannot become
        // platform approval/execution drafts merely by sharing a numeric ID.
        $q=static function(string $sql,array $args=[]) use ($db,$merchantScope): \PDOStatement {
            if ($merchantScope!==null) $sql=strtr($sql,['catalog_product_draft_revisions'=>'merchant_catalog_draft_revisions','catalog_product_drafts'=>'merchant_catalog_drafts']);
            return self::q($db,$sql,$args);
        };
        $key=$input['idempotency_key'];
        $hash=hash('sha256',json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $merchant=$merchantScope===null
            ?$q('SELECT CAST(id AS CHAR) FROM merchants WHERE public_id=? AND status=1 FOR UPDATE',[$input['merchant_public_id']])->fetchColumn()
            :$q('SELECT CAST(id AS CHAR) FROM merchants WHERE id=? AND public_id=? AND BINARY public_id=? AND status=1 FOR UPDATE',[$merchantScope,$input['merchant_public_id'],$input['merchant_public_id']])->fetchColumn();
        if ($merchant===false||($merchantScope!==null&&$merchant!==$merchantScope)) self::fail('NOT_FOUND');
        $prior=$q('SELECT CAST(merchant_id AS CHAR) AS merchant_id,CAST(draft_id AS CHAR) AS draft_id,CAST(revision AS CHAR) AS revision,request_hash FROM catalog_product_draft_revisions WHERE actor_user_id=? AND request_key=? FOR UPDATE',[$actor,$key])->fetch();
        if ($prior) {
            if ($prior['merchant_id']!==$merchant || !hash_equals($prior['request_hash'],$hash)) self::fail('IDEMPOTENCY_CONFLICT');
            return ['draft_id'=>$prior['draft_id'],'revision'=>$prior['revision'],'replayed'=>true];
        }
        $product=$input['product_id'];
        $draft=$input['draft_id'];
        if ($draft!==null) {
            $current=$q('SELECT CAST(product_id AS CHAR) AS product_id,CAST(revision AS CHAR) AS revision FROM catalog_product_drafts WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$draft])->fetch();
            if (!$current || $current['product_id']!==$product) self::fail('NOT_FOUND');
            // Preserve historical exact idempotent replay above, but never
            // append another revision to a successfully consumed creation draft.
            // The optional candidate is absent on older supported schemas.
            if ($merchantScope===null&&$product===null&&(int)$q("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='catalog_product_creation_links'")->fetchColumn()===1
                &&$q('SELECT product_id FROM catalog_product_creation_links WHERE merchant_id=? AND draft_id=? FOR UPDATE',[$merchant,$draft])->fetchColumn()!==false) self::fail('CATALOG_ALREADY_CREATED');

            if ($current['revision']!==$input['expected_version']) self::fail('VERSION_CONFLICT');
            // A legacy editor must not silently overwrite extension fields with an older shape.
            $old=$q('SELECT payload FROM catalog_product_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$current['revision']])->fetchColumn();
            if ($old===false) throw new \RuntimeException('Missing draft revision');
            $previous=json_decode($old,true,16,JSON_THROW_ON_ERROR);
            if (!is_array($previous)) throw new \RuntimeException('Invalid draft revision');
            if (array_key_exists('attributes',$previous)&&!array_key_exists('attributes',$input)) self::fail('ATTRIBUTES_REQUIRED');
            if (array_key_exists('specifications',$previous)&&!array_key_exists('specifications',$input)) self::fail('SPECIFICATIONS_REQUIRED');
            if (array_key_exists('media',$previous)&&!array_key_exists('media',$input)) self::fail('MEDIA_REQUIRED');
        }
        if ($product!==null) {
            if ($q('SELECT id FROM products WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$product])->fetchColumn()===false) self::fail('NOT_FOUND');
            if ($draft===null && $q('SELECT id FROM catalog_product_drafts WHERE merchant_id=? AND product_id=? FOR UPDATE',[$merchant,$product])->fetchColumn()!==false) self::fail('DRAFT_EXISTS');
        }
        if ($q('SELECT id FROM product_categories WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$input['category_id']])->fetchColumn()===false) self::fail('NOT_FOUND');
        if ($q('SELECT leaf.id FROM platform_catalog_categories leaf JOIN platform_catalog_categories parent ON parent.id=leaf.parent_id JOIN platform_catalog_categories root ON root.id=parent.parent_id AND root.parent_id IS NULL WHERE leaf.id=? AND NOT EXISTS (SELECT 1 FROM platform_catalog_categories child WHERE child.parent_id=leaf.id) FOR UPDATE',[$input['platform_category_id']])->fetchColumn()===false) self::fail('INVALID_CATEGORY');
        if ($input['brand_id']!==null && $q('SELECT id FROM catalog_brands WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$input['brand_id']])->fetchColumn()===false) self::fail('NOT_FOUND');
        if (isset($input['attributes']['spu_code'])) {
            $existing=$q('SELECT CAST(id AS CHAR) FROM products WHERE merchant_id=? AND spu_code=? FOR UPDATE',[$merchant,$input['attributes']['spu_code']])->fetchColumn();
            if ($existing!==false && $existing!==$product) self::fail('SPU_CODE_CONFLICT');
        }
        foreach ($input['skus'] as $sku) {
            if ($sku['id']!==null && $q('SELECT id FROM product_skus WHERE merchant_id=? AND product_id=? AND id=? FOR UPDATE',[$merchant,$product,$sku['id']])->fetchColumn()===false) self::fail('NOT_FOUND');
            $existing=$q('SELECT CAST(id AS CHAR) FROM product_skus WHERE merchant_id=? AND sku_code=? FOR UPDATE',[$merchant,$sku['sku_code']])->fetchColumn();
            if ($existing!==false && $existing!==$sku['id']) self::fail('SKU_CODE_CONFLICT');
        }
        if ($draft!==null&&$product!==null&&!array_key_exists('media',$previous)) {
            // Recheck against the locked current draft, not client-supplied SKU IDs.
            $legacy=CatalogDraftRead::legacyDraftMedia($db,$merchant,$product,$previous['skus']??[]);
            if ($legacy!==null&&!array_key_exists('media',$input)) self::fail('MEDIA_REQUIRED');
        }
        if ($draft===null&&$product!==null) {
            $source=CatalogDraftRead::prepareProduct($db,$merchant,$product);
            if ($source['truncated']) self::fail('PREFILL_INCOMPLETE');
            $live=$source['payload'];
            foreach (['attributes'=>'ATTRIBUTES_REQUIRED','specifications'=>'SPECIFICATIONS_REQUIRED'] as $field=>$error) {
                if (array_key_exists($field,$live)&&!array_key_exists($field,$input)) self::fail($error);
            }
            if (isset($live['attributes'])||isset($live['specifications'])) {
                $ids=array_column($input['skus'],'id');
                foreach ($live['skus'] as $sku) if (!in_array($sku['id'],$ids,true)) self::fail('PREFILL_INCOMPLETE');
            }
            if (array_key_exists('media',$live)&&!array_key_exists('media',$input)) self::fail('MEDIA_REQUIRED');
        }
        // Explicit image removal remains allowed, but a formal SKU carrying
        // an image cannot be silently omitted before SKU deletion is approved.
        if ($product!==null) {
            $ids=array_column($input['skus'],'id');
            $imageSkuIds=$q('SELECT CAST(id AS CHAR) FROM product_skus WHERE merchant_id=? AND product_id=? AND image_key IS NOT NULL ORDER BY id FOR UPDATE',[$merchant,$product])->fetchAll(PDO::FETCH_COLUMN);
            foreach ($imageSkuIds as $id) if (!in_array($id,$ids,true)) self::fail('PREFILL_INCOMPLETE');
        }
        if (array_key_exists('media',$input)) self::validateMedia($db,$merchant,$product,$input['media']);
        if ($draft===null) {
            $q('INSERT INTO catalog_product_drafts(merchant_id,product_id,created_by) VALUES (?,?,?)',[$merchant,$product,$actor]);
            $draft=$db->lastInsertId();
            $revision='1';
        } else {
            $changed=$q('UPDATE catalog_product_drafts SET revision=revision+1,updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND id=? AND revision=?',[$merchant,$draft,$input['expected_version']]);
            if ($changed->rowCount()!==1) self::fail('VERSION_CONFLICT');
            $revision=$q('SELECT CAST(revision AS CHAR) FROM catalog_product_drafts WHERE merchant_id=? AND id=?',[$merchant,$draft])->fetchColumn();
        }
        $payload=$input;
        unset($payload['idempotency_key'],$payload['expected_version'],$payload['draft_id']);
        $q('INSERT INTO catalog_product_draft_revisions(merchant_id,draft_id,revision,actor_user_id,request_key,request_hash,payload) VALUES (?,?,?,?,?,?,?)',[$merchant,$draft,$revision,$actor,$key,$hash,json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        $q("INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?, ?, ?, 'save_draft','success',?,?)",[$actor,hash('sha256',($merchantScope===null?'catalog-draft:':'merchant-catalog-draft:').$actor.':'.$key),$merchantScope===null?'catalog_product_draft':'merchant_catalog_draft',$draft.':'.$revision,$hash,$key]);
        return ['draft_id'=>$draft,'revision'=>$revision,'replayed'=>false];
    }
}
