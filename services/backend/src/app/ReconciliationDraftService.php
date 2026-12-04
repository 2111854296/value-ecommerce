<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/** Internal unverified observation. Trusted caller authenticates platform actor.
 * Amount is a reported observation in the order's declared unit, not verified receipt.
 * No matching decision, currency conversion, settlement, payment or balance changes.
 */
final class ReconciliationDraftService
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    public static function record(PDO $db,int $actor,int $merchant,int $order,string $key,string $amount,string $hash):array
    {
        if($db->inTransaction())throw new \LogicException('Service owns transaction');
        if($actor<1||$merchant<1||$order<1||!preg_match('/^[a-z0-9_-]{1,80}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!preg_match('/^(0|[1-9][0-9]{0,11})\.[0-9]{2}$/D',$amount))throw new DomainException('INVALID_REQUEST');
        $db->beginTransaction();
        try{
            if(!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn())throw new DomainException('INVALID_MERCHANT');
            if(!self::q($db,"SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.id=? AND u.status=1 AND r.scope='platform' AND r.code='platform-admin' FOR UPDATE",[$actor])->fetchColumn())throw new DomainException('FORBIDDEN');
            $r=self::q($db,'SELECT * FROM reconciliation_drafts WHERE merchant_id=? AND request_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            if($r){
                if((int)$r['actor_user_id']!==$actor||(int)$r['order_id']!==$order||$r['reported_amount']!==$amount||$r['evidence_hash']!==$hash)throw new DomainException('IDEMPOTENCY_CONFLICT');
                $replayed=true;
            }else{
                $total=self::q($db,'SELECT total_amount FROM orders WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$order])->fetchColumn();
                if($total===false)throw new DomainException('ORDER_NOT_FOUND');
                self::q($db,'INSERT INTO reconciliation_drafts(merchant_id,order_id,actor_user_id,request_key,evidence_hash,order_amount_snapshot,reported_amount) VALUES (?,?,?,?,?,?,?)',[$merchant,$order,$actor,$key,$hash,$total,$amount]);
                $r=['id'=>$db->lastInsertId(),'order_amount_snapshot'=>$total,'reported_amount'=>$amount,'state'=>'draft'];
                $replayed=false;
            }
            $db->commit();
            return ['id'=>(string)$r['id'],'order_amount_snapshot'=>(string)$r['order_amount_snapshot'],'reported_amount'=>(string)$r['reported_amount'],'state'=>$r['state'],'replayed'=>$replayed];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
