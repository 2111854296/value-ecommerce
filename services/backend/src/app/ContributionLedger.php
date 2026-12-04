<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/**
 * Internal technical accounting primitive, no HTTP route, reward policy or voucher conversion.
 * The trusted caller must authorize the owner and actor and validate an approved source event.
 * Units are opaque integers until the business scale is approved.
 */
final class ContributionLedger
{
    private const MAX_UNITS=1000000000000000;

    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    public static function post(PDO $db,string $ownerType,int $ownerId,int $actor,string $eventKey,int $delta): array
    {
        if ($db->inTransaction()) throw new \LogicException('Ledger owns its transaction');
        if (!in_array($ownerType,['user','merchant'],true)||min($ownerId,$actor)<1||
            !preg_match('/^[a-z0-9_-]{1,80}$/D',$eventKey)||$delta===0||
            $delta>self::MAX_UNITS||$delta< -self::MAX_UNITS) throw new DomainException('INVALID_ENTRY');
        $ownerField=$ownerType==='user'?'user_id':'merchant_id';
        $otherField=$ownerType==='user'?'merchant_id':'user_id';
        $ownerTable=$ownerType==='user'?'users':'merchants';
        $db->beginTransaction();
        try {
            $a=self::q($db,"SELECT id,user_id,merchant_id,balance_units,revision FROM contribution_accounts WHERE $ownerField=? FOR UPDATE",[$ownerId])->fetch(PDO::FETCH_ASSOC);
            if (!$a) throw new DomainException('ACCOUNT_NOT_FOUND');
            if ($a[$otherField]!==null) throw new DomainException('INVALID_ACCOUNT_OWNER');
            if (!self::q($db,"SELECT id FROM $ownerTable WHERE id=? AND status=1",[$ownerId])->fetchColumn()||
                !self::q($db,'SELECT id FROM users WHERE id=? AND status=1',[$actor])->fetchColumn())
                throw new DomainException('INACTIVE_ACCOUNT_OR_ACTOR');
            $account=(int)$a['id'];
            $prior=self::q($db,'SELECT revision,delta_units,before_units,after_units,actor_user_id FROM contribution_entries WHERE account_id=? AND event_key=?',[$account,$eventKey])->fetch(PDO::FETCH_ASSOC);
            if ($prior) {
                if ((int)$prior['delta_units']!==$delta||(int)$prior['actor_user_id']!==$actor)
                    throw new DomainException('IDEMPOTENCY_CONFLICT');
                $db->commit();
                return self::result($prior,true);
            }
            $before=(int)$a['balance_units'];$revision=(int)$a['revision'];
            if ($before<0||$before>self::MAX_UNITS||$revision<0||$revision>=self::MAX_UNITS) throw new DomainException('ACCOUNT_INCONSISTENT');
            if ($revision===0) {
                if ($before!==0) throw new DomainException('ACCOUNT_INCONSISTENT');
            } else {
                $last=self::q($db,'SELECT after_units FROM contribution_entries WHERE account_id=? AND revision=?',[$account,$revision])->fetchColumn();
                if ($last===false||(int)$last!==$before) throw new DomainException('ACCOUNT_INCONSISTENT');
            }
            $after=$before+$delta;
            if ($after<0) throw new DomainException('INSUFFICIENT_UNITS');
            if ($after>self::MAX_UNITS) throw new DomainException('BALANCE_OVERFLOW');
            $revision++;
            self::q($db,'UPDATE contribution_accounts SET balance_units=?,revision=? WHERE id=?',[$after,$revision,$account]);
            self::q($db,'INSERT INTO contribution_entries(account_id,revision,event_key,actor_user_id,delta_units,before_units,after_units) VALUES (?,?,?,?,?,?,?)',[$account,$revision,$eventKey,$actor,$delta,$before,$after]);
            $db->commit();
            return self::result(['revision'=>$revision,'delta_units'=>$delta,'before_units'=>$before,'after_units'=>$after],false);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
    private static function result(array $row,bool $replayed): array
    {
        return ['revision'=>(string)$row['revision'],'delta_units'=>(string)$row['delta_units'],
            'before_units'=>(string)$row['before_units'],'after_units'=>(string)$row['after_units'],'replayed'=>$replayed];
    }
}
