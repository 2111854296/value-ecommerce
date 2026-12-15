<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Internal candidate. The server must supply a trusted authorization policy;
 * a missing policy is deny-all. Caller owns the transaction and MUST roll
 * back on any exception. Never construct the policy from request data.
 */
final class InventoryAdjustment
{
    private static function q(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function id(string $v): void
    {
        if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$v)||(strlen($v)===20&&strcmp($v,'18446744073709551615')>0))throw new InvalidArgumentException('INVALID_REQUEST');
    }

    public static function apply(PDO $db,string $sessionHash,string $merchant,string $store,string $sku,int $expected,int $desired,string $key,string $reason,?callable $authorize=null): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        foreach([$merchant,$store,$sku] as $id)self::id($id);
        if(!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)||!preg_match('/\A[0-9a-f]{32}\z/D',$key)||!preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D',$reason)||min($expected,$desired)<0||max($expected,$desired)>4294967295)throw new InvalidArgumentException('INVALID_REQUEST');
        if($authorize===null)throw new DomainException('ADJUSTMENT_DISABLED');
        // All stock adjustment callers follow the merchant-first lock order.
        if(self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 AND closed_at IS NULL FOR UPDATE',[$merchant])->fetchColumn()===false)throw new DomainException('FORBIDDEN');
        $actor=self::q($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN merchant_members mm ON mm.user_id=u.id AND mm.merchant_id=s.merchant_id JOIN roles r ON r.id=mm.role_id AND r.scope='merchant' AND r.code='merchant-owner' WHERE s.token_hash=? AND s.portal='merchant' AND s.merchant_id=? AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash,$merchant])->fetchColumn();
        if($actor===false)throw new DomainException('FORBIDDEN');
        $context=['actor_user_id'=>$actor,'merchant_id'=>$merchant,'store_id'=>$store,'sku_id'=>$sku,'expected_quantity'=>$expected,'desired_quantity'=>$desired,'request_key'=>$key,'reason_code'=>$reason];
        if($authorize($context)!==true)throw new DomainException('FORBIDDEN');
        $event='maint-'.$key;
        $prior=self::q($db,'SELECT CAST(id AS CHAR) AS id,event_key,CAST(actor_user_id AS CHAR) AS actor,movement_kind,delta_quantity,before_quantity,after_quantity,state,reason_code,warehouse_id,location_id,recorded_at FROM inventory_movement_records WHERE merchant_id=? AND store_id=? AND sku_id=? AND event_key=? FOR UPDATE',[$merchant,$store,$sku,$event])->fetch(PDO::FETCH_ASSOC);
        if($prior){
            if($prior['event_key']!==$event||$prior['actor']!==$actor||$prior['movement_kind']!=='manual_quantity_candidate'||$prior['state']!=='recorded'||$prior['reason_code']!==$reason||$prior['warehouse_id']!==null||$prior['location_id']!==null||$prior['recorded_at']===null||$prior['before_quantity']===null||$prior['after_quantity']===null||(int)$prior['before_quantity']!==$expected||(int)$prior['after_quantity']!==$desired||(int)$prior['delta_quantity']!==$desired-$expected)throw new DomainException('IDEMPOTENCY_CONFLICT');
            return ['movement_id'=>$prior['id'],'store_id'=>$store,'sku_id'=>$sku,'before_quantity'=>$expected,'after_quantity'=>$desired,'delta_quantity'=>$desired-$expected,'replayed'=>true];
        }
        // Existing candidate enforces ownership, stock floor and current quantity.
        InventoryMaintenance::setQuantity($db,$actor,$merchant,$store,$sku,$expected,$desired,$sessionHash,static fn(array $scope): bool => $scope===array_intersect_key($context,$scope));
        self::q($db,"INSERT INTO inventory_movement_records(merchant_id,store_id,sku_id,actor_user_id,event_key,movement_kind,delta_quantity,before_quantity,after_quantity,state,reason_code,recorded_at) VALUES(?,?,?,?,?,'manual_quantity_candidate',?,?,?,'recorded',?,UTC_TIMESTAMP())",[$merchant,$store,$sku,$actor,$event,$desired-$expected,$expected,$desired,$reason]);
        $id=self::q($db,'SELECT CAST(id AS CHAR) FROM inventory_movement_records WHERE merchant_id=? AND store_id=? AND sku_id=? AND event_key=?',[$merchant,$store,$sku,$event])->fetchColumn();
        if($id===false)throw new \RuntimeException('Missing inventory movement');
        return ['movement_id'=>$id,'store_id'=>$store,'sku_id'=>$sku,'before_quantity'=>$expected,'after_quantity'=>$desired,'delta_quantity'=>$desired-$expected,'replayed'=>false];
    }
}
