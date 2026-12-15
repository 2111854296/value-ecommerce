<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

// Existing product edit only. No status transition, new SKU, deletion of SKU,
// cost/stock/order changes or approval issuance. Trusted authenticated caller
// and separately provisioned receipt required. No HTTP exposure.
final class CatalogPublicationOperation
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function fail(string $code): never {throw new DomainException($code);}
    public static function requestHash(string $actor,string $merchant,string $product,string $draft,string $revision,string $catalog,string $payload,string $key,string $receipt): string
    {
        foreach ([$actor,$merchant,$product,$draft,$revision] as $id) {
            if (!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)||strlen($id)===20&&strcmp($id,'18446744073709551615')>0) self::fail('INVALID_REQUEST');
        }
        foreach ([$catalog,$payload] as $hash) if (!preg_match('/\A[0-9a-f]{64}\z/D',$hash)) self::fail('INVALID_REQUEST');
        foreach ([$key,$receipt] as $v) if (!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$v)) self::fail('INVALID_REQUEST');
        return hash('sha256',json_encode(['catalog-edit-v1',$actor,$merchant,$product,$draft,$revision,$catalog,$payload,$key,$receipt],JSON_THROW_ON_ERROR));
    }
    public static function execute(PDO $db,string $actor,string $merchant,string $product,string $draft,string $revision,string $catalog,string $payload,string $key,string $receipt,?string $sessionHash=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Operation owns transaction');
        $hash=self::requestHash($actor,$merchant,$product,$draft,$revision,$catalog,$payload,$key,$receipt);
        $db->beginTransaction();
        try {
            if ($sessionHash===null||!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)) self::fail('UNAUTHENTICATED');
            {
                $sessionActor=self::q($db,"SELECT CAST(s.user_id AS CHAR) FROM auth_sessions s WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash])->fetchColumn();
                if ($sessionActor===false||$sessionActor!==$actor) self::fail('UNAUTHENTICATED');
            }
            if (self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()===false||
                self::q($db,"SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.scope='platform' AND r.code='platform-admin' FOR UPDATE",[$actor])->fetchColumn()===false) self::fail('FORBIDDEN');
            if (self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()===false) self::fail('NOT_FOUND');
            $prior=self::q($db,'SELECT CAST(id AS CHAR) AS operation_id,request_hash,after_fingerprint FROM catalog_media_role_operations WHERE actor_user_id=? AND request_key=? FOR UPDATE',[$actor,$key])->fetch();
            if ($prior&&!hash_equals($prior['request_hash'],$hash)) self::fail('IDEMPOTENCY_CONFLICT');
            $approval=self::q($db,'SELECT CAST(actor_user_id AS CHAR) AS actor,request_hash,CAST(operation_id AS CHAR) AS operation_id,revoked_at,(expires_at>UTC_TIMESTAMP()) AS unexpired FROM catalog_publication_receipts WHERE receipt_ref=? FOR UPDATE',[$receipt])->fetch();
            if (!$approval||$approval['actor']!==$actor||!hash_equals($approval['request_hash'],$hash)||$approval['revoked_at']!==null) self::fail('PUBLICATION_APPROVAL_REQUIRED');
            if ($prior) {
                if ($approval['operation_id']!==$prior['operation_id']) self::fail('PUBLICATION_APPROVAL_REQUIRED');
                $db->commit();
                return ['operation_id'=>$prior['operation_id'],'after_fingerprint'=>$prior['after_fingerprint'],'replayed'=>true];
            }
            if ($approval['operation_id']!==null||(int)$approval['unexpired']!==1) self::fail('PUBLICATION_APPROVAL_REQUIRED');
            CatalogPublicationScope::verify($db,$merchant,$product,$draft,$revision,$catalog,$payload);
            $raw=self::q($db,'SELECT payload FROM catalog_product_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$revision])->fetchColumn();
            $data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            $live=CatalogDraftRead::prepareProduct($db,$merchant,$product)['payload'];
            $args=[$merchant,$product];
            // Explicitly preserve existing SKU identities, codes and option
            // structure. Changing variant identity requires separate rules.
            $byId=array_column($live['skus'],null,'id');
            foreach ($data['skus'] as $sku) {
                if (!isset($byId[$sku['id']])||$byId[$sku['id']]['sku_code']!==$sku['sku_code']) self::fail('PUBLICATION_SKU_SCOPE_UNSUPPORTED');
            }
            if (isset($data['specifications'])) {
                if (self::canonical($live['specifications']['options']??[])!==self::canonical($data['specifications']['options'])) self::fail('PUBLICATION_OPTION_SCOPE_UNSUPPORTED');
                $details=array_column($live['specifications']['sku_details']??[],null,'sku_code');
                foreach ($data['specifications']['sku_details'] as $d) {
                    if (self::canonical($details[$d['sku_code']]['selections']??[])!==self::canonical($d['selections'])) self::fail('PUBLICATION_OPTION_SCOPE_UNSUPPORTED');
                }
            }
            // Use the existing media candidate for additive/classification
            // changes in this same transaction. Removal-only path remains the
            // separate receipt-bound candidate; reject mixed/destructive plans.
            if (isset($data['media'])) {
                $current=CatalogMediaRoleCandidate::snapshot($db,$merchant,$product);
                CatalogMediaRoleCandidate::applyDraft($db,$merchant,$product,$draft,$revision,$current['fingerprint'],true);
            }
            self::q($db,'UPDATE products SET category_id=?,name=?,subtitle=?,summary=?,unit_name=? WHERE merchant_id=? AND id=?',[$data['category_id'],$data['name'],$data['subtitle'],$data['summary'],$data['unit_name'],...$args]);
            self::q($db,'INSERT INTO product_catalog_links(merchant_id,product_id,brand_id,platform_category_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE brand_id=VALUES(brand_id),platform_category_id=VALUES(platform_category_id)',[$merchant,$product,$data['brand_id'],$data['platform_category_id']]);
            if (isset($data['attributes'])) {
                $a=$data['attributes'];
                if ($a['spu_code']!==null) {
                    $existing=self::q($db,'SELECT CAST(id AS CHAR) FROM products WHERE merchant_id=? AND spu_code=? FOR UPDATE',[$merchant,$a['spu_code']])->fetchColumn();
                    if ($existing!==false&&$existing!==$product) self::fail('SPU_CODE_CONFLICT');
                }
                self::q($db,'UPDATE products SET spu_code=?,barcode=?,search_keywords=?,manufacturer_name=?,origin_country_code=?,warranty_summary=? WHERE merchant_id=? AND id=?',[$a['spu_code'],$a['barcode'],$a['search_keywords'],$a['manufacturer_name'],$a['origin_country_code'],$a['warranty_summary'],...$args]);
                $existing=self::q($db,'SELECT CAST(id AS CHAR) AS id,parameter_name FROM product_parameters WHERE merchant_id=? AND product_id=? ORDER BY id FOR UPDATE',$args)->fetchAll();
                $remaining=array_column($existing,'id','parameter_name');
                foreach ($a['parameters'] as $i=>$param) {
                    $name=$param['parameter_name'];$value=$param['parameter_value'];
                    if (isset($remaining[$name])) {
                        self::q($db,'UPDATE product_parameters SET parameter_value=?,sort_order=? WHERE merchant_id=? AND product_id=? AND id=?',[$value,$i+1,...$args,$remaining[$name]]);
                        unset($remaining[$name]);
                    } else {
                        self::q($db,'INSERT INTO product_parameters(merchant_id,product_id,parameter_name,parameter_value,sort_order) VALUES (?,?,?,?,?)',[$merchant,$product,$name,$value,$i+1]);
                    }
                }
                // No implicit parameter deletion until separately supported.
                if ($remaining!==[]) self::fail('PUBLICATION_PARAMETER_REMOVAL_UNSUPPORTED');
            }
            foreach ($data['skus'] as $sku) {
                self::q($db,'UPDATE product_skus SET spec_label=?,price=?,list_price=? WHERE merchant_id=? AND product_id=? AND id=?',[$sku['spec_label'],$sku['price'],$sku['list_price'],...$args,$sku['id']]);
            }
            if (isset($data['specifications'])) {
                $ids=array_column($data['skus'],'id','sku_code');
                foreach ($data['specifications']['sku_details'] as $d) {
                    self::q($db,'UPDATE product_skus SET barcode=?,weight_grams=?,length_mm=?,width_mm=?,height_mm=? WHERE merchant_id=? AND product_id=? AND id=?',[$d['barcode'],$d['weight_grams'],$d['length_mm'],$d['width_mm'],$d['height_mm'],...$args,$ids[$d['sku_code']]]);
                }
            }
            $read=CatalogDraftRead::prepareProduct($db,$merchant,$product);
            if ($read['truncated']) self::fail('PREFILL_INCOMPLETE');
            $actual=$read['payload'];
            // Normalize object key order, but retain list order. SKU ordering
            // is by formal ID, while draft editor may reorder SKU entries.
            foreach (['category_id','platform_category_id','brand_id','name','subtitle','summary','unit_name'] as $f) if ($actual[$f]!==$data[$f]) self::fail('PUBLICATION_READBACK_MISMATCH');
            $actualSkus=array_column($actual['skus'],null,'id');
            foreach ($data['skus'] as $sku) if (self::canonical($actualSkus[$sku['id']])!==self::canonical($sku)) self::fail('PUBLICATION_READBACK_MISMATCH');
            foreach (['attributes','specifications','media'] as $section) {
                if (!isset($data[$section])) continue;
                // Stored MySQL JSON object key ordering is not semantically significant.
                $expected=$data[$section];
                $observed=$actual[$section]??null;
                if ($section==='specifications'&&is_array($observed)) {
                    $expected['sku_details']=array_column($expected['sku_details'],null,'sku_code');
                    $observed['sku_details']=array_column($observed['sku_details'],null,'sku_code');
                }
                if ($section==='media'&&is_array($observed)) {
                    $expected['sku_images']=array_column($expected['sku_images'],null,'sku_code');
                    $observed['sku_images']=array_column($observed['sku_images'],null,'sku_code');
                }
                if (self::canonical($expected)!==self::canonical($observed)) self::fail('PUBLICATION_READBACK_MISMATCH');
            }
            // A separately authorized content edit is not formal review.
            // Fail closed: an approved product must be reviewed again before sale.
            // Keep publication history; do not invent a new review enum.
            self::q($db,"UPDATE products SET status=0,review_status=NULL WHERE merchant_id=? AND id=? AND BINARY review_status='approved'",$args);
            $after=CatalogPublicationScope::inspect($db,$merchant,$product,$draft,$revision)['catalog_fingerprint'];
            self::q($db,'INSERT INTO catalog_media_role_operations(merchant_id,product_id,draft_id,revision,actor_user_id,request_key,request_hash,before_fingerprint,after_fingerprint) VALUES (?,?,?,?,?,?,?,?,?)',[$merchant,$product,$draft,$revision,$actor,$key,$hash,$catalog,$after]);
            $op=$db->lastInsertId();
            self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?,'catalog_media_role_operation',?,'apply_catalog_edit','success',?,?)",[$actor,hash('sha256','catalog-media-role:'.$actor.':'.$key),$op,$hash,$key]);
            if (self::q($db,'UPDATE catalog_publication_receipts SET operation_id=? WHERE receipt_ref=? AND operation_id IS NULL',[$op,$receipt])->rowCount()!==1) self::fail('PUBLICATION_APPROVAL_REQUIRED');
            $db->commit();
            return ['operation_id'=>$op,'after_fingerprint'=>$after,'replayed'=>false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
    private static function canonical(mixed $v): mixed
    {
        if (!is_array($v)) return $v;
        if (!array_is_list($v)) ksort($v,SORT_STRING);
        foreach ($v as &$x) $x=self::canonical($x);
        unset($x);
        return $v;
    }
}
