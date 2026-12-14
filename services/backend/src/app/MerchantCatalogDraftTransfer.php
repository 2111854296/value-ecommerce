<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Convert only a current accepted new-product proposal into a platform draft.
 * No publication receipt issuance or live product mutation. Trusted policy
 * must explicitly authorize conversion; caller owns transaction and rollback.
 */
final class MerchantCatalogDraftTransfer
{
    private static function q(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function canonical(mixed $v): mixed
    {
        if(!is_array($v))return $v;
        if(!array_is_list($v))ksort($v,SORT_STRING);
        foreach($v as &$x)$x=self::canonical($x);
        unset($x);
        return $v;
    }
    public static function transfer(PDO $db,string $sessionHash,string $merchant,string $candidate,string $revision,?callable $authorize=null): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        foreach([$merchant,$candidate,$revision] as $id)if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))throw new InvalidArgumentException('INVALID_REQUEST');
        if(!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash))throw new InvalidArgumentException('INVALID_REQUEST');
        if($authorize===null)throw new DomainException('TRANSFER_DISABLED');
        $public=self::q($db,'SELECT public_id FROM merchants WHERE id=? AND status=1 AND closed_at IS NULL FOR UPDATE',[$merchant])->fetchColumn();
        if($public===false)throw new DomainException('NOT_FOUND');
        $actor=self::q($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash])->fetchColumn();
        if($actor===false)throw new DomainException('FORBIDDEN');
        $row=self::q($db,'SELECT CAST(c.draft_id AS CHAR) AS draft_id,CAST(c.revision AS CHAR) AS revision,CAST(d.revision AS CHAR) AS current_revision,d.product_id,c.payload_sha256,r.payload FROM merchant_catalog_review_candidates c JOIN merchant_catalog_drafts d ON d.merchant_id=c.merchant_id AND d.id=c.draft_id JOIN merchant_catalog_draft_revisions r ON r.merchant_id=c.merchant_id AND r.draft_id=c.draft_id AND r.revision=c.revision WHERE c.merchant_id=? AND c.id=? FOR UPDATE',[$merchant,$candidate])->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('NOT_FOUND');
        if($row['revision']!==$revision||$row['current_revision']!==$revision)throw new DomainException('VERSION_CONFLICT');
        if($row['product_id']!==null)throw new DomainException('TRANSFER_EDIT_UNSUPPORTED');
        if(!hash_equals($row['payload_sha256'],hash('sha256',$row['payload'])))throw new \RuntimeException('Review payload integrity');
        $event=hash('sha256','merchant-review-decision-v1:'.$merchant.':'.$candidate);
        $review=self::q($db,"SELECT CAST(id AS CHAR) AS id,CAST(actor_user_id AS CHAR) AS actor,detail_hash,correlation_key FROM platform_audit_event_records WHERE event_key=? AND BINARY resource_kind='merchant_catalog_review_decision' AND BINARY resource_reference=? AND BINARY action_code='accept_candidate' AND BINARY outcome_code='recorded' FOR UPDATE",[$event,$candidate])->fetch(PDO::FETCH_ASSOC);
        if(!$review)throw new DomainException('REVIEW_REQUIRED');
        $evidence=['actor_user_id'=>$review['actor'],'merchant_id'=>$merchant,'candidate_id'=>$candidate,'draft_id'=>$row['draft_id'],'revision'=>$revision,'payload_sha256'=>$row['payload_sha256'],'decision'=>'accept_candidate','request_key'=>$review['correlation_key']];
        if(!hash_equals($review['detail_hash'],hash('sha256',json_encode($evidence,JSON_THROW_ON_ERROR))))throw new DomainException('REVIEW_REQUIRED');
        $context=['actor_user_id'=>$actor,'merchant_id'=>$merchant,'candidate_id'=>$candidate,'revision'=>$revision,'review_audit_id'=>$review['id'],'payload_sha256'=>$row['payload_sha256']];
        if($authorize($context)!==true)throw new DomainException('FORBIDDEN');
        $payload=json_decode($row['payload'],true,16,JSON_THROW_ON_ERROR);
        if(!is_array($payload)||($payload['merchant_public_id']??null)!==$public||($payload['product_id']??null)!==null)throw new DomainException('TRANSFER_SCOPE_CONFLICT');
        // Restore request shape from normalized immutable payload, revalidate.
        $body=$payload;unset($body['product_id']);
        foreach($body['skus'] as &$sku)if(array_key_exists('id',$sku)&&$sku['id']===null)unset($sku['id']);
        unset($sku);
        $key=hash('sha256','merchant-transfer-v1:'.$merchant.':'.$candidate);
        $body['idempotency_key']=$key;
        $input=CatalogDraftInput::parse(json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $normalized=$input;unset($normalized['idempotency_key'],$normalized['draft_id'],$normalized['expected_version']);
        if(self::canonical($normalized)!==self::canonical($payload))throw new DomainException('TRANSFER_PAYLOAD_CONFLICT');
        // Bind the one platform draft to the source via a unique audit event.
        $prior=self::q($db,"SELECT CAST(actor_user_id AS CHAR) AS actor,resource_reference,detail_hash FROM platform_audit_event_records WHERE event_key=? FOR UPDATE",[$key])->fetch(PDO::FETCH_ASSOC);
        $digest=hash('sha256',json_encode($context,JSON_THROW_ON_ERROR));
        if($prior){
            if($prior['actor']!==$actor||!hash_equals($prior['detail_hash'],$digest))throw new DomainException('TRANSFER_CONFLICT');
            $parts=explode(':',$prior['resource_reference']);
            if(count($parts)!==2)throw new \RuntimeException('Transfer audit invalid');
            $draft=$parts[0];$rev=$parts[1];
            $copy=self::q($db,'SELECT r.payload,CAST(d.revision AS CHAR) AS current_revision FROM catalog_product_draft_revisions r JOIN catalog_product_drafts d ON d.merchant_id=r.merchant_id AND d.id=r.draft_id WHERE r.merchant_id=? AND r.draft_id=? AND r.revision=? FOR UPDATE',[$merchant,$draft,$rev])->fetch(PDO::FETCH_ASSOC);
            if(!$copy||$copy['current_revision']!==$rev||!hash_equals($row['payload_sha256'],hash('sha256',$copy['payload'])))throw new DomainException('TRANSFER_CONFLICT');
            return ['draft_id'=>$draft,'revision'=>$rev,'replayed'=>true,'publication_allowed'=>false];
        }
        $saved=CatalogDraftService::save($db,$actor,$input);
        if($saved['replayed'])throw new DomainException('TRANSFER_CONFLICT');
        $draft=$saved['draft_id'];$rev=$saved['revision'];
        $copy=self::q($db,'SELECT payload FROM catalog_product_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$rev])->fetchColumn();
        if(!is_string($copy)||!hash_equals($row['payload_sha256'],hash('sha256',$copy)))throw new DomainException('TRANSFER_PAYLOAD_CONFLICT');
        self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES(?,?,'merchant_catalog_draft_transfer',?,'transfer_candidate','recorded',?,?)",[$actor,$key,$draft.':'.$rev,$digest,$candidate]);
        return ['draft_id'=>$draft,'revision'=>$rev,'replayed'=>false,'publication_allowed'=>false];
    }
}
