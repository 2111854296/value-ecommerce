<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

// Internal classification and additive media candidate. No HTTP route, session issuance,
// general product publication or deployment. Caller must authenticate the
// actor and obtain approval before invoking; a role alone is not approval.
final class CatalogMediaRoleOperation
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

    public static function execute(PDO $db,string $actor,string $merchant,string $product,string $draft,string $revision,string $expected,string $key,?callable $authorize=null,?string $sessionHash=null): array
    {
        return self::executeMode($db,$actor,$merchant,$product,$draft,$revision,$expected,$key,false,$authorize,$sessionHash);
    }

    public static function executeAdditive(PDO $db,string $actor,string $merchant,string $product,string $draft,string $revision,string $expected,string $key,?callable $authorize=null,?string $sessionHash=null): array
    {
        return self::executeMode($db,$actor,$merchant,$product,$draft,$revision,$expected,$key,true,$authorize,$sessionHash);
    }

    private static function executeMode(PDO $db,string $actor,string $merchant,string $product,string $draft,string $revision,string $expected,string $key,bool $additive,?callable $authorize,?string $sessionHash): array
    {
        if ($db->inTransaction()) throw new \LogicException('Operation owns transaction');
        foreach ([$actor,$merchant,$product,$draft,$revision] as $id) self::id($id);
        if (!preg_match('/\A[0-9a-f]{64}\z/D',$expected)||!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$key)) self::fail('INVALID_REQUEST');
        if ($authorize===null) self::fail('MEDIA_OPERATION_DISABLED');
        $hash=hash('sha256',json_encode([$additive?'media-additive-v1':'media-role-v1',$actor,$merchant,$product,$draft,$revision,$expected],JSON_THROW_ON_ERROR));
        $db->beginTransaction();
        try {
            if ($sessionHash===null||!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)) self::fail('UNAUTHENTICATED');
            $sessionActor=self::q($db,"SELECT CAST(user_id AS CHAR) FROM auth_sessions WHERE token_hash=? AND portal='admin' AND merchant_id IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash])->fetchColumn();
            if ($sessionActor===false||$sessionActor!==$actor) self::fail('UNAUTHENTICATED');
            // Serialize actor requests, recheck active platform role before replay.
            if (self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()===false
                ||self::q($db,"SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.scope='platform' AND r.code='platform-admin' FOR UPDATE",[$actor])->fetchColumn()===false) self::fail('FORBIDDEN');
            if (self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()===false) self::fail('NOT_FOUND');
            // A trusted server-side policy must authorize this exact request, including replay.
            if ($authorize(['actor_user_id'=>$actor,'merchant_id'=>$merchant,'product_id'=>$product,'draft_id'=>$draft,'revision'=>$revision,'fingerprint'=>$expected,'request_key'=>$key,'action'=>$additive?'apply_additive':'apply_roles','request_hash'=>$hash])!==true) self::fail('FORBIDDEN');
            $prior=self::q($db,'SELECT CAST(id AS CHAR) AS operation_id,request_hash,after_fingerprint FROM catalog_media_role_operations WHERE actor_user_id=? AND request_key=? FOR UPDATE',[$actor,$key])->fetch();
            if ($prior) {
                if (!hash_equals($prior['request_hash'],$hash)) self::fail('IDEMPOTENCY_CONFLICT');
                $result=['operation_id'=>$prior['operation_id'],'after_fingerprint'=>$prior['after_fingerprint'],'replayed'=>true];
                $db->commit();
                return $result;
            }
            $after=CatalogMediaRoleCandidate::applyDraft($db,$merchant,$product,$draft,$revision,$expected,$additive);
            // Media changes invalidate formal approval in the same transaction.
            self::q($db,"UPDATE products SET status=0,review_status=NULL WHERE merchant_id=? AND id=? AND BINARY review_status='approved'",[$merchant,$product]);
            $fingerprint=CatalogMediaRoleCandidate::snapshot($db,$merchant,$product)['fingerprint'];
            self::q($db,'INSERT INTO catalog_media_role_operations(merchant_id,product_id,draft_id,revision,actor_user_id,request_key,request_hash,before_fingerprint,after_fingerprint) VALUES (?,?,?,?,?,?,?,?,?)',[$merchant,$product,$draft,$revision,$actor,$key,$hash,$expected,$fingerprint]);
            $operation=$db->lastInsertId();
            self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?,'catalog_media_role_operation',?,?,'success',?,?)",[$actor,hash('sha256','catalog-media-role:'.$actor.':'.$key),$operation,$additive?'apply_additive':'apply_roles',$hash,$key]);
            $db->commit();
            return ['operation_id'=>$operation,'after_fingerprint'=>$fingerprint,'replayed'=>false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
