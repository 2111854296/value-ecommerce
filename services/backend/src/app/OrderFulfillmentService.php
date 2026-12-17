<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Internal full-order express shipment. No public route or carrier integration.
 * Authentication and resource authorization must be trusted server callbacks.
 */
final class OrderFulfillmentService
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }

    public static function ship(PDO $db,int $merchant,int $actor,string $public,string $key,string $carrier,string $tracking,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null) throw new DomainException('FULFILLMENT_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[a-z0-9_-]{1,60}$/D',$key)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$carrier)||!preg_match('/^[A-Za-z0-9_-]{1,100}$/D',$tracking)) throw new DomainException('INVALID_SHIPMENT');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            $member=self::q($db,"SELECT m.role_id FROM merchant_members m JOIN roles r ON r.id=m.role_id WHERE m.merchant_id=? AND m.user_id=? AND r.scope='merchant' AND r.code='merchant-owner' FOR UPDATE",[$merchant,$actor])->fetchColumn();
            $scope=['action'=>'ship','merchant_id'=>(string)$merchant,'actor_user_id'=>(string)$actor,'order_public_id'=>$public,'shipment_key'=>$key,'carrier_code'=>$carrier,'tracking_number'=>$tracking];
            if (!$member||$authenticate($db)!==(string)$actor||$authorize($scope)!==true) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,status,buyer_id,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $oid=$o['id'];
            $paid=self::q($db,"SELECT id FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL AND provider_reference IS NOT NULL AND requested_amount=? FOR UPDATE",[$merchant,$oid,$o['buyer_id'],$o['total_amount']])->fetchAll(PDO::FETCH_COLUMN);
            if (count($paid)!==1) throw new DomainException('PAYMENT_NOT_VERIFIED');
            if (!self::q($db,'SELECT order_id FROM order_delivery_snapshots WHERE merchant_id=? AND order_id=? FOR UPDATE',[$merchant,$oid])->fetchColumn()) throw new DomainException('DELIVERY_REQUIRED');
            $existing=self::q($db,'SELECT id,shipment_key,carrier_code,tracking_number,state,delivery_method FROM order_shipments WHERE merchant_id=? AND order_id=? FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if ($existing) {
                $s=$existing[0];
                if (count($existing)!==1||$s['shipment_key']!==$key||$s['carrier_code']!==$carrier||$s['tracking_number']!==$tracking||$s['delivery_method']!=='express'||$s['state']!=='shipped'||$o['status']!=='shipped') throw new DomainException('SHIPMENT_CONFLICT');
                $db->commit();return ['shipment_id'=>(string)$s['id'],'order_status'=>'shipped','replayed'=>true];
            }
            if ($o['status']!=='paid') throw new DomainException('INVALID_STATE');
            $items=self::q($db,'SELECT id,quantity FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY id FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if (!$items) throw new DomainException('EMPTY_ORDER');
            foreach ($items as $item) if ((int)$item['quantity']<1) throw new DomainException('INVALID_ORDER_ITEM');
            self::q($db,"INSERT INTO order_shipments(merchant_id,order_id,shipment_key,delivery_method,carrier_code,tracking_number,state,shipped_at,actor_user_id) VALUES(?,?,?,'express',?,?,'shipped',UTC_TIMESTAMP(),?)",[$merchant,$oid,$key,$carrier,$tracking,$actor]);
            $sid=$db->lastInsertId();
            foreach ($items as $item) self::q($db,'INSERT INTO order_shipment_items(merchant_id,order_id,shipment_id,order_item_id,quantity) VALUES(?,?,?,?,?)',[$merchant,$oid,$sid,$item['id'],$item['quantity']]);
            self::q($db,"INSERT INTO shipment_tracking_events(merchant_id,order_id,shipment_id,event_key,event_kind,event_source,occurred_at) VALUES(?,?,?,'merchant-dispatch','shipped','merchant',UTC_TIMESTAMP())",[$merchant,$oid,$sid]);
            self::q($db,"UPDATE orders SET status='shipped' WHERE merchant_id=? AND id=?",[$merchant,$oid]);
            self::q($db,"INSERT INTO order_status_events(merchant_id,order_id,actor_user_id,event_key,from_status,to_status) VALUES(?,?,?,'fulfillment-shipped','paid','shipped')",[$merchant,$oid,$actor]);
            $db->commit();return ['shipment_id'=>(string)$sid,'order_status'=>'shipped','replayed'=>false];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
}
