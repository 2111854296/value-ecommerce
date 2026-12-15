<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

// Internal, unexposed removal candidate. No approval issuance API, no HTTP
// route, no file deletion. A trusted approval workflow must provision receipts
// separately and authenticate callers; possession of a reference is not auth.
final class CatalogMediaRemovalOperation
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
    // Canonical binding for a receipt provisioned by an external trusted flow.
    public static function requestHash(string $actor,string $merchant,string $product,string $draft,string $revision,string $expected,string $key,string $approval,array $confirmation): string
    {
        foreach ([$actor,$merchant,$product,$draft,$revision] as $id) self::id($id);
        if (!preg_match('/\A[0-9a-f]{64}\z/D',$expected)||!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$key)||!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$approval)) self::fail('INVALID_REQUEST');
        if (count($confirmation)!==3||!isset($confirmation['media_ids'],$confirmation['sku_ids'],$confirmation['clear_cover'])||!is_bool($confirmation['clear_cover'])) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
        $scope=[];
        foreach (['media_ids'=>70,'sku_ids'=>100] as $field=>$limit) {
            $ids=$confirmation[$field];
            if (!is_array($ids)||!array_is_list($ids)||count($ids)>$limit) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
            foreach ($ids as $id) {
                if (!is_string($id)) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
                self::id($id);
            }
            if (count(array_unique($ids,SORT_STRING))!==count($ids)) self::fail('MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
            sort($ids,SORT_STRING);$scope[$field]=$ids;
        }
        $scope['clear_cover']=$confirmation['clear_cover'];
        return hash('sha256',json_encode(['media-removal-v1',$actor,$merchant,$product,$draft,$revision,$expected,$key,$approval,$scope],JSON_THROW_ON_ERROR));
    }

    public static function execute(PDO $db,string $actor,string $merchant,string $product,string $draft,string $revision,string $expected,string $key,string $approval,array $confirmation,?callable $authorize=null,?string $sessionHash=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Operation owns transaction');
        $hash=self::requestHash($actor,$merchant,$product,$draft,$revision,$expected,$key,$approval,$confirmation);
        if ($authorize===null) self::fail('MEDIA_REMOVAL_DISABLED');
        $db->beginTransaction();
        try {
            if ($sessionHash===null||!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)) self::fail('UNAUTHENTICATED');
            $sessionActor=self::q($db,"SELECT CAST(user_id AS CHAR) FROM auth_sessions WHERE token_hash=? AND portal='admin' AND merchant_id IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash])->fetchColumn();
            if ($sessionActor===false||$sessionActor!==$actor) self::fail('UNAUTHENTICATED');
            if (self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()===false
                ||self::q($db,"SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.scope='platform' AND r.code='platform-admin' FOR UPDATE",[$actor])->fetchColumn()===false) self::fail('FORBIDDEN');
            if (self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()===false) self::fail('NOT_FOUND');
            if ($authorize(['actor_user_id'=>$actor,'merchant_id'=>$merchant,'product_id'=>$product,'draft_id'=>$draft,'revision'=>$revision,'fingerprint'=>$expected,'request_key'=>$key,'action'=>'apply_removal','request_hash'=>$hash])!==true) self::fail('FORBIDDEN');
            $prior=self::q($db,'SELECT CAST(id AS CHAR) AS operation_id,request_hash,after_fingerprint FROM catalog_media_role_operations WHERE actor_user_id=? AND request_key=? FOR UPDATE',[$actor,$key])->fetch();
            if ($prior&&!hash_equals($prior['request_hash'],$hash)) self::fail('IDEMPOTENCY_CONFLICT');
            $receipt=self::q($db,'SELECT CAST(actor_user_id AS CHAR) AS actor_user_id,request_hash,CAST(operation_id AS CHAR) AS operation_id,revoked_at,(expires_at>UTC_TIMESTAMP()) AS unexpired FROM catalog_media_removal_approvals WHERE approval_ref=? FOR UPDATE',[$approval])->fetch();
            if (!$receipt||$receipt['actor_user_id']!==$actor||!hash_equals($receipt['request_hash'],$hash)||$receipt['revoked_at']!==null) self::fail('MEDIA_REMOVAL_APPROVAL_REQUIRED');
            if ($prior) {
                if ($receipt['operation_id']!==$prior['operation_id']) self::fail('MEDIA_REMOVAL_APPROVAL_REQUIRED');
                $db->commit();
                return ['operation_id'=>$prior['operation_id'],'after_fingerprint'=>$prior['after_fingerprint'],'replayed'=>true];
            }
            if ($receipt['operation_id']!==null||(int)$receipt['unexpired']!==1) self::fail('MEDIA_REMOVAL_APPROVAL_REQUIRED');
            $plan=CatalogMediaRoleCandidate::previewRemoval($db,$merchant,$product,$draft,$revision,$expected,$confirmation);
            $state=CatalogMediaRoleCandidate::snapshot($db,$merchant,$product)['state'];
            // Conservatively validate every old reference before mutation, even
            // the removed ones. Broken-source cleanup needs a separate policy.
            $keys=[];
            if ($state['product']['cover_key']!==null) $keys[$state['product']['cover_key']]=true;
            foreach ($state['skus'] as $sku) if ($sku['image_key']!==null) $keys[$sku['image_key']]=true;
            foreach ($state['images'] as $row) $keys[$row['object_key']]=true;
            foreach (array_keys($keys) as $image) {
                if (str_starts_with($image,'catalog-images/')) CatalogImageUpload::checkedBytes(CatalogImageUpload::registered($db,$merchant,$image,true));
                elseif (str_starts_with($image,'demo-products/')) CatalogImageUpload::legacyContent($db,$merchant,$product,$image);
                else self::fail('MEDIA_NOT_AVAILABLE');
            }
            if ($plan['clear_cover']&&self::q($db,'UPDATE products SET cover_key=NULL WHERE merchant_id=? AND id=? AND cover_key IS NOT NULL',[$merchant,$product])->rowCount()!==1) self::fail('MEDIA_VERSION_CONFLICT');
            foreach ($plan['clear_sku_ids'] as $id) {
                if (self::q($db,'UPDATE product_skus SET image_key=NULL WHERE merchant_id=? AND product_id=? AND id=? AND image_key IS NOT NULL',[$merchant,$product,$id])->rowCount()!==1) self::fail('MEDIA_VERSION_CONFLICT');
            }
            foreach ($plan['remove_media_ids'] as $id) {
                if (self::q($db,"DELETE FROM product_media WHERE merchant_id=? AND product_id=? AND id=? AND media_kind='image'",[$merchant,$product,$id])->rowCount()!==1) self::fail('MEDIA_VERSION_CONFLICT');
            }
            // Media changes invalidate formal approval in the same transaction.
            self::q($db,"UPDATE products SET status=0,review_status=NULL WHERE merchant_id=? AND id=? AND BINARY review_status='approved'",[$merchant,$product]);
            // Do not renumber retained rows; never remove registry rows or files.
            $after=CatalogMediaRoleCandidate::snapshot($db,$merchant,$product)['fingerprint'];
            self::q($db,'INSERT INTO catalog_media_role_operations(merchant_id,product_id,draft_id,revision,actor_user_id,request_key,request_hash,before_fingerprint,after_fingerprint) VALUES (?,?,?,?,?,?,?,?,?)',[$merchant,$product,$draft,$revision,$actor,$key,$hash,$expected,$after]);
            $operation=$db->lastInsertId();
            self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?,'catalog_media_role_operation',?,'apply_removal','success',?,?)",[$actor,hash('sha256','catalog-media-role:'.$actor.':'.$key),$operation,$hash,$key]);
            if (self::q($db,'UPDATE catalog_media_removal_approvals SET operation_id=? WHERE approval_ref=? AND operation_id IS NULL',[$operation,$approval])->rowCount()!==1) self::fail('MEDIA_REMOVAL_APPROVAL_REQUIRED');
            $db->commit();
            return ['operation_id'=>$operation,'after_fingerprint'=>$after,'replayed'=>false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
