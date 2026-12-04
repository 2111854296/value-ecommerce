<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/**
 * Internal draft planning only. Never changes voucher balances, dispatches vouchers,
 * redeems, destroys, converts, transfers or writes to a chain. Caller must authorize
 * actor, owner and source. No business policy or actual issuance limit is encoded.
 */
final class VoucherPlanningService
{
    private const MAX_UNITS=1000000000000000;
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    private static function validate(PDO $db,int $actor,string $key,int $units):void
    {
        if($db->inTransaction())throw new \LogicException('Service owns transaction');
        if($actor<1||!preg_match('/^[a-z0-9_-]{1,80}$/D',$key)||$units<1||$units>self::MAX_UNITS)
            throw new DomainException('INVALID_INTENT');
    }
    private static function actor(PDO $db,int $actor):void
    {
        if(!self::q($db,'SELECT id FROM users WHERE id=? AND status=1',[$actor])->fetchColumn())
            throw new DomainException('INACTIVE_ACTOR');
    }
    public static function createBatch(PDO $db,int $actor,string $key,int $units):array
    {
        self::validate($db,$actor,$key,$units);
        $db->beginTransaction();
        try{
            self::actor($db,$actor);
            self::q($db,"INSERT INTO voucher_dispatch_batches(batch_key,actor_user_id,planned_units) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=id",[$key,$actor,$units]);
            $row=self::q($db,'SELECT id,actor_user_id,planned_units,state FROM voucher_dispatch_batches WHERE batch_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
            if(!$row||(int)$row['actor_user_id']!==$actor||(int)$row['planned_units']!==$units)
                throw new DomainException('IDEMPOTENCY_CONFLICT');
            if($row['state']!=='draft')throw new DomainException('INVALID_BATCH_STATE');
            $db->commit();
            return ['id'=>(int)$row['id'],'planned_units'=>(string)$row['planned_units'],'state'=>'draft'];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    public static function plan(PDO $db,string $ownerType,int $ownerId,int $actor,string $key,string $kind,int $units,?int $batchId=null):array
    {
        self::validate($db,$actor,$key,$units);
        if(!in_array($ownerType,['user','merchant'],true)||$ownerId<1||
            !in_array($kind,['dispatch','release','ownership','redeem','destroy'],true)||
            ($kind==='dispatch')!==($batchId!==null)||($batchId!==null&&$batchId<1))
            throw new DomainException('INVALID_INTENT');
        $field=$ownerType==='user'?'user_id':'merchant_id';
        $other=$ownerType==='user'?'merchant_id':'user_id';
        $table=$ownerType==='user'?'users':'merchants';
        $db->beginTransaction();
        try{
            self::actor($db,$actor);
            // Consistent batch-before-account lock order. No account balance update.
            $batch=null;
            if($batchId!==null){
                $batch=self::q($db,'SELECT planned_units,allocated_units,state FROM voucher_dispatch_batches WHERE id=? FOR UPDATE',[$batchId])->fetch(PDO::FETCH_ASSOC);
                if(!$batch||$batch['state']!=='draft')throw new DomainException('INVALID_BATCH');
            }
            $a=self::q($db,"SELECT id,user_id,merchant_id FROM voucher_accounts WHERE $field=? FOR UPDATE",[$ownerId])->fetch(PDO::FETCH_ASSOC);
            if(!$a)throw new DomainException('ACCOUNT_NOT_FOUND');
            if($a[$other]!==null)throw new DomainException('INVALID_ACCOUNT_OWNER');
            if(!self::q($db,"SELECT id FROM $table WHERE id=? AND status=1",[$ownerId])->fetchColumn())throw new DomainException('INACTIVE_OWNER');
            $account=(int)$a['id'];
            $prior=self::q($db,'SELECT id,batch_id,actor_user_id,event_kind,planned_units,state FROM voucher_lifecycle_intents WHERE account_id=? AND event_key=? FOR UPDATE',[$account,$key])->fetch(PDO::FETCH_ASSOC);
            if($prior){
                $oldBatch=$prior['batch_id']===null?null:(int)$prior['batch_id'];
                if($oldBatch!==$batchId||(int)$prior['actor_user_id']!==$actor||$prior['event_kind']!==$kind||(int)$prior['planned_units']!==$units)
                    throw new DomainException('IDEMPOTENCY_CONFLICT');
                if($prior['state']!=='draft')throw new DomainException('INVALID_INTENT_STATE');
                $db->commit();
                return ['id'=>(int)$prior['id'],'state'=>'draft','replayed'=>true];
            }
            if($batch!==null){
                $capacity=(int)$batch['planned_units'];$allocated=(int)$batch['allocated_units'];
                if($capacity<1||$capacity>self::MAX_UNITS||$allocated<0||$allocated>$capacity)throw new DomainException('BATCH_INCONSISTENT');
                if($units>$capacity-$allocated)throw new DomainException('PLAN_CAPACITY_EXCEEDED');
                self::q($db,'UPDATE voucher_dispatch_batches SET allocated_units=? WHERE id=?',[$allocated+$units,$batchId]);
            }
            self::q($db,'INSERT INTO voucher_lifecycle_intents(account_id,batch_id,event_key,actor_user_id,event_kind,planned_units) VALUES (?,?,?,?,?,?)',[$account,$batchId,$key,$actor,$kind,$units]);
            $id=(int)$db->lastInsertId();
            $db->commit();
            return ['id'=>$id,'state'=>'draft','replayed'=>false];
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
