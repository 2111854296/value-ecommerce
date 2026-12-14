<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Internal issuance candidate for reviewed new-product drafts only.
 * The trusted server policy must authorize the exact fingerprint and request.
 * No HTTP route, no production enablement, no sale-state transition.
 * Caller owns transaction and rollback.
 */
final class CatalogCreationReceiptIssuer
{
    private static function q(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    public static function issue(PDO $db,string $sessionHash,string $merchant,string $draft,string $revision,string $fingerprint,string $key,?callable $authorize=null): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        foreach([$merchant,$draft,$revision] as $id)if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))throw new InvalidArgumentException('INVALID_REQUEST');
        if(!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)||!preg_match('/\A[0-9a-f]{64}\z/D',$fingerprint)||!preg_match('/\A[0-9a-f]{32}\z/D',$key))throw new InvalidArgumentException('INVALID_REQUEST');
        if($authorize===null)throw new DomainException('ISSUANCE_DISABLED');
        $actor=self::q($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash])->fetchColumn();
        if($actor===false)throw new DomainException('FORBIDDEN');
        require_once __DIR__.'/CatalogTransferProvenance.php';
        $source=CatalogTransferProvenance::verify($db,$merchant,$draft,$revision);
        if($source===null)throw new DomainException('REVIEW_REQUIRED');
        $pre=CatalogProductCreation::inspect($db,$merchant,$draft,$revision);
        if(!hash_equals($pre['fingerprint'],$fingerprint))throw new DomainException('PUBLICATION_SCOPE_CONFLICT');
        $context=['actor_user_id'=>$actor,'merchant_id'=>$merchant,'draft_id'=>$draft,'revision'=>$revision,'fingerprint'=>$fingerprint,'request_key'=>$key,'source'=>$source];
        if($authorize($context)!==true)throw new DomainException('FORBIDDEN');
        // Deterministic opaque reference binds one actor/request. Not a bearer credential.
        $ref=hash('sha256','reviewed-create-receipt-v1:'.$actor.':'.$key);
        $hash=CatalogProductCreation::requestHash($actor,$merchant,$draft,$revision,$fingerprint,$key,$ref);
        $digest=hash('sha256',json_encode($context,JSON_THROW_ON_ERROR));
        $event=hash('sha256','reviewed-create-issue-v1:'.$ref);
        $prior=self::q($db,'SELECT CAST(actor_user_id AS CHAR) AS actor,request_hash,revoked_at,operation_id,(expires_at>UTC_TIMESTAMP()) AS unexpired FROM catalog_product_creation_receipts WHERE receipt_ref=? FOR UPDATE',[$ref])->fetch(PDO::FETCH_ASSOC);
        if($prior){
            $e=self::q($db,"SELECT detail_hash FROM platform_audit_event_records WHERE event_key=? AND BINARY resource_kind='catalog_creation_receipt' AND BINARY resource_reference=? AND BINARY action_code='issue_candidate' FOR UPDATE",[$event,$ref])->fetchColumn();
            if($prior['actor']!==$actor||!hash_equals($prior['request_hash'],$hash)||!is_string($e)||!hash_equals($e,$digest)||$prior['revoked_at']!==null||$prior['operation_id']!==null||(int)$prior['unexpired']!==1)throw new DomainException('RECEIPT_CONFLICT');
            return ['receipt_ref'=>$ref,'request_key'=>$key,'fingerprint'=>$fingerprint,'replayed'=>true,'publication_allowed'=>false];
        }
        // Fixed short technical candidate expiry; not a business policy.
        self::q($db,'INSERT INTO catalog_product_creation_receipts(receipt_ref,actor_user_id,request_hash,expires_at) VALUES(?,?,?,UTC_TIMESTAMP()+INTERVAL 5 MINUTE)',[$ref,$actor,$hash]);
        self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES(?,?,'catalog_creation_receipt',?,'issue_candidate','recorded',?,?)",[$actor,$event,$ref,$digest,$key]);
        return ['receipt_ref'=>$ref,'request_key'=>$key,'fingerprint'=>$fingerprint,'replayed'=>false,'publication_allowed'=>false];
    }
}
