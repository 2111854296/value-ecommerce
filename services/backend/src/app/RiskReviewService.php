<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/** Internal manual triage only. No OTC execution, money movement, clearance or reward.
 * Trusted caller authenticates and authorizes actor/merchant; an active platform-admin
 * is additionally required here. Closure is administrative, never a business approval.
 */
final class RiskReviewService
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    private static function tx(PDO $db,int $actor,int $merchant,string $key,callable $fn):array
    {
        if($db->inTransaction())throw new \LogicException('Service owns transaction');
        if($actor<1||$merchant<1||!preg_match('/^[a-z0-9_-]{1,80}$/D',$key))throw new DomainException('INVALID_REQUEST');
        $db->beginTransaction();
        try{
            // Lock current merchant first, then verify current platform role and active actor.
            if(!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn())throw new DomainException('INVALID_MERCHANT');
            if(!self::q($db,"SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.id=? AND u.status=1 AND r.code='platform-admin' AND r.scope='platform' FOR UPDATE",[$actor])->fetchColumn())throw new DomainException('FORBIDDEN');
            $r=$fn();$db->commit();return $r;
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    public static function open(PDO $db,int $actor,int $merchant,int $order,string $key,string $category,string $hash):array
    {
        if($order<1||!in_array($category,['manual_check','data_inconsistency','reported_issue'],true)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new DomainException('INVALID_REQUEST');
        return self::tx($db,$actor,$merchant,$key,function()use($db,$actor,$merchant,$order,$key,$category,$hash){
            if(!self::q($db,'SELECT id FROM orders WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$order])->fetchColumn())throw new DomainException('ORDER_NOT_FOUND');
            self::q($db,'INSERT INTO risk_review_cases(merchant_id,order_id,actor_user_id,case_key,category,evidence_hash) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$merchant,$order,$actor,$key,$category,$hash]);
            $r=self::q($db,'SELECT * FROM risk_review_cases WHERE merchant_id=? AND case_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            if((int)$r['order_id']!==$order||(int)$r['actor_user_id']!==$actor||$r['category']!==$category||$r['evidence_hash']!==$hash)throw new DomainException('IDEMPOTENCY_CONFLICT');
            return ['id'=>(string)$r['id'],'state'=>$r['state'],'revision'=>(string)$r['revision']];
        });
    }
    public static function move(PDO $db,int $actor,int $merchant,int $case,string $key,int $expectedRevision,string $target,string $reason):array
    {
        if($case<1||$expectedRevision<0||$expectedRevision>=1000000000000000||!in_array($target,['in_review','closed'],true)||!in_array($reason,['manual_triage','record_complete','duplicate_record'],true))throw new DomainException('INVALID_REQUEST');
        return self::tx($db,$actor,$merchant,$key,function()use($db,$actor,$merchant,$case,$key,$expectedRevision,$target,$reason){
            $r=self::q($db,'SELECT * FROM risk_review_cases WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$case])->fetch(PDO::FETCH_ASSOC);
            if(!$r)throw new DomainException('CASE_NOT_FOUND');
            $prior=self::q($db,'SELECT * FROM risk_case_events WHERE merchant_id=? AND case_id=? AND event_key=? FOR UPDATE',[$merchant,$case,$key])->fetch(PDO::FETCH_ASSOC);
            if($prior){
                if((int)$prior['actor_user_id']!==$actor||(int)$prior['revision']!==$expectedRevision+1||$prior['to_state']!==$target||$prior['reason_code']!==$reason)throw new DomainException('IDEMPOTENCY_CONFLICT');
                return ['state'=>$r['state'],'revision'=>(string)$r['revision'],'event_state'=>$prior['to_state'],'replayed'=>true];
            }
            if((int)$r['revision']!==$expectedRevision)throw new DomainException('STALE_REVISION');
            if(!($r['state']==='pending'&&$target==='in_review'&&$reason==='manual_triage')&&!($r['state']==='in_review'&&$target==='closed'&&in_array($reason,['record_complete','duplicate_record'],true)))throw new DomainException('INVALID_TRANSITION');
            $revision=$expectedRevision+1;
            self::q($db,'UPDATE risk_review_cases SET state=?,revision=? WHERE merchant_id=? AND id=?',[$target,$revision,$merchant,$case]);
            self::q($db,'INSERT INTO risk_case_events(merchant_id,case_id,actor_user_id,event_key,revision,from_state,to_state,reason_code) VALUES (?,?,?,?,?,?,?,?)',[$merchant,$case,$actor,$key,$revision,$r['state'],$target,$reason]);
            return ['state'=>$target,'revision'=>(string)$revision,'event_state'=>$target,'replayed'=>false];
        });
    }
}
