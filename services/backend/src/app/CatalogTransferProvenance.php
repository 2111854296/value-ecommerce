<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/** Read-only provenance guard for transferred new-product drafts.
 * Locks merchant, source review and target revision in the caller transaction.
 * Does not grant permission, issue receipts or change live product status.
 */
final class CatalogTransferProvenance
{
    private static function q(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    public static function verify(PDO $db,string $merchant,string $draft,string $revision): ?array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        if(self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 AND closed_at IS NULL FOR UPDATE',[$merchant])->fetchColumn()===false)throw new DomainException('NOT_FOUND');
        $target=self::q($db,'SELECT r.payload,r.request_key,CAST(r.actor_user_id AS CHAR) AS actor FROM catalog_product_draft_revisions r JOIN catalog_product_drafts d ON d.merchant_id=r.merchant_id AND d.id=r.draft_id WHERE r.merchant_id=? AND r.draft_id=? AND r.revision=? AND d.revision=r.revision FOR UPDATE',[$merchant,$draft,$revision])->fetch(PDO::FETCH_ASSOC);
        if(!$target)throw new DomainException('VERSION_CONFLICT');
        // Identify transfers by the original revision, even after later edits.
        $original=self::q($db,'SELECT request_key FROM catalog_product_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=1 FOR UPDATE',[$merchant,$draft])->fetchColumn();
        $audit=self::q($db,"SELECT event_key,CAST(actor_user_id AS CHAR) AS actor,resource_reference,detail_hash,correlation_key FROM platform_audit_event_records WHERE event_key=? AND BINARY resource_kind='merchant_catalog_draft_transfer' FOR UPDATE",[$original])->fetch(PDO::FETCH_ASSOC);
        if(!$audit)return null;
        $candidate=$audit['correlation_key'];
        if(!is_string($candidate)||!preg_match('/\A[1-9][0-9]{0,19}\z/D',$candidate)||$audit['resource_reference']!==$draft.':'.$revision||$audit['actor']!==$target['actor']||$audit['event_key']!==hash('sha256','merchant-transfer-v1:'.$merchant.':'.$candidate))throw new DomainException('TRANSFER_SCOPE_CONFLICT');
        $source=self::q($db,'SELECT CAST(c.draft_id AS CHAR) AS draft_id,CAST(c.revision AS CHAR) AS revision,CAST(d.revision AS CHAR) AS current_revision,c.payload_sha256,r.payload FROM merchant_catalog_review_candidates c JOIN merchant_catalog_drafts d ON d.merchant_id=c.merchant_id AND d.id=c.draft_id JOIN merchant_catalog_draft_revisions r ON r.merchant_id=c.merchant_id AND r.draft_id=c.draft_id AND r.revision=c.revision WHERE c.merchant_id=? AND c.id=? FOR UPDATE',[$merchant,$candidate])->fetch(PDO::FETCH_ASSOC);
        if(!$source||$source['revision']!==$source['current_revision']||!hash_equals($source['payload_sha256'],hash('sha256',$source['payload']))||!hash_equals($source['payload_sha256'],hash('sha256',$target['payload'])))throw new DomainException('TRANSFER_SCOPE_CONFLICT');
        $review=self::q($db,"SELECT CAST(id AS CHAR) AS id,CAST(actor_user_id AS CHAR) AS actor,detail_hash,correlation_key FROM platform_audit_event_records WHERE event_key=? AND BINARY resource_kind='merchant_catalog_review_decision' AND BINARY resource_reference=? AND BINARY action_code='accept_candidate' AND BINARY outcome_code='recorded' FOR UPDATE",[hash('sha256','merchant-review-decision-v1:'.$merchant.':'.$candidate),$candidate])->fetch(PDO::FETCH_ASSOC);
        if(!$review)throw new DomainException('REVIEW_REQUIRED');
        $evidence=['actor_user_id'=>$review['actor'],'merchant_id'=>$merchant,'candidate_id'=>$candidate,'draft_id'=>$source['draft_id'],'revision'=>$source['revision'],'payload_sha256'=>$source['payload_sha256'],'decision'=>'accept_candidate','request_key'=>$review['correlation_key']];
        if(!hash_equals($review['detail_hash'],hash('sha256',json_encode($evidence,JSON_THROW_ON_ERROR))))throw new DomainException('REVIEW_REQUIRED');
        $context=['actor_user_id'=>$audit['actor'],'merchant_id'=>$merchant,'candidate_id'=>$candidate,'revision'=>$source['revision'],'review_audit_id'=>$review['id'],'payload_sha256'=>$source['payload_sha256']];
        if(!hash_equals($audit['detail_hash'],hash('sha256',json_encode($context,JSON_THROW_ON_ERROR))))throw new DomainException('TRANSFER_SCOPE_CONFLICT');
        return $context;
    }
}
