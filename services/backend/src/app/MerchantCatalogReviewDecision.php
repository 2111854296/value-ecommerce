<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
use InvalidArgumentException;

/** Internal review evidence only; does not issue publication receipts or change products.
 * Trusted server policy defaults to deny. Caller owns transaction and rollback.
 */
final class MerchantCatalogReviewDecision
{
    private static function q(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    public static function record(PDO $db,string $sessionHash,string $merchant,string $candidate,string $revision,string $decision,string $key,?callable $authorize=null): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        foreach([$merchant,$candidate,$revision] as $id)if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))throw new InvalidArgumentException('INVALID_REQUEST');
        if(!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)||!preg_match('/\A[0-9a-f]{32}\z/D',$key)||!in_array($decision,['accept_candidate','reject_candidate'],true))throw new InvalidArgumentException('INVALID_REQUEST');
        if($authorize===null)throw new DomainException('REVIEW_DISABLED');
        if(self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 AND closed_at IS NULL FOR UPDATE',[$merchant])->fetchColumn()===false)throw new DomainException('NOT_FOUND');
        $actor=self::q($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash])->fetchColumn();
        if($actor===false)throw new DomainException('FORBIDDEN');
        $row=self::q($db,'SELECT CAST(c.draft_id AS CHAR) AS draft_id,CAST(c.revision AS CHAR) AS revision,CAST(d.revision AS CHAR) AS current_revision,c.payload_sha256,r.payload FROM merchant_catalog_review_candidates c JOIN merchant_catalog_drafts d ON d.merchant_id=c.merchant_id AND d.id=c.draft_id JOIN merchant_catalog_draft_revisions r ON r.merchant_id=c.merchant_id AND r.draft_id=c.draft_id AND r.revision=c.revision WHERE c.merchant_id=? AND c.id=? FOR UPDATE',[$merchant,$candidate])->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('NOT_FOUND');
        if($row['revision']!==$revision||$row['current_revision']!==$revision)throw new DomainException('VERSION_CONFLICT');
        if(!hash_equals($row['payload_sha256'],hash('sha256',$row['payload'])))throw new \RuntimeException('Review payload integrity');
        $context=['actor_user_id'=>$actor,'merchant_id'=>$merchant,'candidate_id'=>$candidate,'draft_id'=>$row['draft_id'],'revision'=>$revision,'payload_sha256'=>$row['payload_sha256'],'decision'=>$decision,'request_key'=>$key];
        if($authorize($context)!==true)throw new DomainException('FORBIDDEN');
        $hash=hash('sha256',json_encode($context,JSON_THROW_ON_ERROR));
        // One immutable decision per candidate; lock candidate before checking audit.
        $event=hash('sha256','merchant-review-decision-v1:'.$merchant.':'.$candidate);
        $prior=self::q($db,'SELECT CAST(id AS CHAR) AS id,detail_hash FROM platform_audit_event_records WHERE event_key=? FOR UPDATE',[$event])->fetch(PDO::FETCH_ASSOC);
        $replay=$prior!==false;
        if($replay){
            if(!hash_equals($prior['detail_hash'],$hash))throw new DomainException('REVIEW_DECISION_CONFLICT');
            $id=$prior['id'];
        }else{
            self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES(?,?,'merchant_catalog_review_decision',?,?,'recorded',?,?)",[$actor,$event,$candidate,$decision,$hash,$key]);
            $id=$db->lastInsertId();
        }
        return ['audit_id'=>$id,'candidate_id'=>$candidate,'revision'=>$revision,'decision'=>$decision,'replayed'=>$replay,'publication_allowed'=>false];
    }
}
