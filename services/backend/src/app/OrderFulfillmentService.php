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

    /** Buyer acknowledgement is not a carrier-verified delivery or settlement trigger. */
    public static function receive(PDO $db,int $merchant,int $buyer,string $public,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        $db->beginTransaction();
        try {
            $o=self::buyerOrder($db,$merchant,$buyer,$public,'receive',$authenticate,$authorize);
            $oid=$o['id'];
            $shipments=self::q($db,'SELECT id,state,shipped_at FROM order_shipments WHERE merchant_id=? AND order_id=? FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if (count($shipments)!==1||$shipments[0]['state']!=='shipped'||$shipments[0]['shipped_at']===null) throw new DomainException('INVALID_SHIPMENT_STATE');
            $sid=$shipments[0]['id'];
            $lines=self::q($db,'SELECT i.id,i.quantity,s.quantity AS shipped_quantity FROM order_items i LEFT JOIN order_shipment_items s ON s.merchant_id=i.merchant_id AND s.order_id=i.order_id AND s.order_item_id=i.id AND s.shipment_id=? WHERE i.merchant_id=? AND i.order_id=? ORDER BY i.id FOR UPDATE',[$sid,$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if (!$lines) throw new DomainException('EMPTY_ORDER');
            foreach ($lines as $line) if ((int)$line['quantity']<1||(int)$line['quantity']!==(int)$line['shipped_quantity']) throw new DomainException('SHIPMENT_INCOMPLETE');
            $event=self::q($db,"SELECT actor_user_id,from_status,to_status FROM order_status_events WHERE merchant_id=? AND order_id=? AND event_key='fulfillment-received' FOR UPDATE",[$merchant,$oid])->fetch(PDO::FETCH_ASSOC);
            if ($o['status']==='received') {
                if (!$event||(string)$event['actor_user_id']!==(string)$buyer||$event['from_status']!=='shipped'||$event['to_status']!=='received') throw new DomainException('RECEIPT_INCONSISTENT');
                $db->commit();return ['order_status'=>'received','replayed'=>true];
            }
            if ($o['status']!=='shipped'||$event) throw new DomainException('INVALID_STATE');
            self::q($db,"INSERT INTO order_status_events(merchant_id,order_id,actor_user_id,event_key,from_status,to_status) VALUES(?,?,?,'fulfillment-received','shipped','received')",[$merchant,$oid,$buyer]);
            self::q($db,"INSERT INTO shipment_tracking_events(merchant_id,order_id,shipment_id,event_key,event_kind,event_source,occurred_at) VALUES(?,?,?,'buyer-receipt','buyer_received','buyer',UTC_TIMESTAMP())",[$merchant,$oid,$sid]);
            self::q($db,"UPDATE orders SET status='received' WHERE merchant_id=? AND id=?",[$merchant,$oid]);
            $db->commit();return ['order_status'=>'received','replayed'=>false];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Minimal buyer-scoped logistics projection; no addresses or internal actors. */
    public static function tracking(PDO $db,int $merchant,int $buyer,string $public,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        $db->beginTransaction();
        try {
            $o=self::buyerOrder($db,$merchant,$buyer,$public,'tracking',$authenticate,$authorize);
            $shipments=self::q($db,'SELECT id,delivery_method,carrier_code,carrier_name,tracking_number,state,shipped_at,delivered_at FROM order_shipments WHERE merchant_id=? AND order_id=? ORDER BY id',[$merchant,$o['id']])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($shipments as &$s) {
                $s['events']=self::q($db,'SELECT event_kind,event_source,occurred_at,verified_at FROM shipment_tracking_events WHERE merchant_id=? AND order_id=? AND shipment_id=? ORDER BY id',[$merchant,$o['id'],$s['id']])->fetchAll(PDO::FETCH_ASSOC);
                unset($s['id']);
            }
            unset($s);
            $db->commit();return ['order_status'=>$o['status'],'shipments'=>$shipments];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    private static function buyerOrder(PDO $db,int $merchant,int $buyer,string $public,string $action,?callable $authenticate,?callable $authorize):array
    {
        if ($authenticate===null||$authorize===null) throw new DomainException('FULFILLMENT_DISABLED');
        // C fixtures may use UUID; A drafts use 32-hex. Accept both without changing ownership rules.
        if (min($merchant,$buyer)<1||!preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/D',$public)) throw new DomainException('INVALID_ORDER');
        if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
        if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$buyer])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
        if ($authenticate($db)!==(string)$buyer||$authorize(['action'=>$action,'merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public])!==true) throw new DomainException('FORBIDDEN');
        $o=self::q($db,'SELECT id,status FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',[$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
        if (!$o) throw new DomainException('ORDER_NOT_FOUND');
        return $o;
    }
}
