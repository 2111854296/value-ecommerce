<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Internal stock maintenance candidate. Trusted caller supplies a verified session actor.
 * Caller owns transaction and must roll back on error. Existing row only.
 * No order reservation, payment, product approval or public route is changed.
 */
final class InventoryMaintenance
{
    private static function q(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function id(string $id): void
    {
        if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))throw new InvalidArgumentException('INVALID_REQUEST');
    }
    public static function setQuantity(PDO $db,string $actor,string $merchant,string $store,string $sku,int $expected,int $desired,?string $sessionHash=null,?callable $authorize=null): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        foreach([$actor,$merchant,$store,$sku] as $id)self::id($id);
        if(min($expected,$desired)<0||max($expected,$desired)>4294967295)throw new InvalidArgumentException('INVALID_REQUEST');
        if($authorize===null)throw new DomainException('ADJUSTMENT_DISABLED');
        if($sessionHash===null||!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash))throw new DomainException('FORBIDDEN');
        // Merchant-first lock order matches OrderStockService.
        if(self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 AND closed_at IS NULL FOR UPDATE',[$merchant])->fetchColumn()===false)throw new DomainException('NOT_FOUND');
        $sessionActor=self::q($db,"SELECT CAST(user_id AS CHAR) FROM auth_sessions WHERE token_hash=? AND portal='merchant' AND merchant_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash,$merchant])->fetchColumn();
        if($sessionActor===false||$sessionActor!==$actor)throw new DomainException('FORBIDDEN');
        if(self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()===false)throw new DomainException('FORBIDDEN');
        // Internal candidate, not an authorization grant or HTTP session resolver.
        if(self::q($db,"SELECT mm.user_id FROM merchant_members mm JOIN roles r ON r.id=mm.role_id WHERE mm.merchant_id=? AND mm.user_id=? AND r.scope='merchant' AND r.code='merchant-owner' FOR UPDATE",[$merchant,$actor])->fetchColumn()===false)throw new DomainException('FORBIDDEN');
        if($authorize(['actor_user_id'=>$actor,'merchant_id'=>$merchant,'store_id'=>$store,'sku_id'=>$sku,'expected_quantity'=>$expected,'desired_quantity'=>$desired])!==true)throw new DomainException('FORBIDDEN');
        if(self::q($db,'SELECT id FROM stores WHERE merchant_id=? AND id=? AND status=1 AND closed_at IS NULL FOR UPDATE',[$merchant,$store])->fetchColumn()===false)throw new DomainException('NOT_FOUND');
        $row=self::q($db,'SELECT i.quantity,i.reserved_quantity FROM inventory i JOIN product_skus s ON s.merchant_id=i.merchant_id AND s.id=i.sku_id JOIN products p ON p.merchant_id=s.merchant_id AND p.id=s.product_id WHERE i.merchant_id=? AND i.store_id=? AND i.sku_id=? AND s.archived_at IS NULL AND p.archived_at IS NULL FOR UPDATE',[$merchant,$store,$sku])->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('NOT_FOUND');
        $current=(int)$row['quantity'];$reserved=(int)$row['reserved_quantity'];
        if($reserved>$current)throw new DomainException('INVENTORY_INCONSISTENT');
        if($current!==$expected)throw new DomainException('STOCK_CONFLICT');
        if($desired<$reserved)throw new DomainException('STOCK_RESERVED');
        if($desired!==$current){
            $s=self::q($db,'UPDATE inventory SET quantity=? WHERE merchant_id=? AND store_id=? AND sku_id=? AND quantity=? AND reserved_quantity<=?',[$desired,$merchant,$store,$sku,$expected,$desired]);
            if($s->rowCount()!==1)throw new DomainException('STOCK_CONFLICT');
        }
        return ['store_id'=>$store,'sku_id'=>$sku,'quantity'=>$desired,'reserved_quantity'=>$reserved,'available_quantity'=>$desired-$reserved,'changed'=>$desired!==$current];
    }
}
