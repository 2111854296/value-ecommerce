<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Internal only. Caller must authorize buyer consent, merchant and actor.
 * Technical provisional lifecycle: draft -> reserved -> cancelled; no payment or shipment.
 */
final class OrderStockService
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    public static function transition(PDO $db,int $merchant,int $actor,string $public,string $action,string $key,?int $expiresAt=null,?callable $eligible=null,?callable $authorize=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!in_array($action,['reserve','cancel','expire'],true)||!preg_match('/^[a-z0-9_-]{1,80}$/D',$key)||$key==='draft-created'||($action==='expire')!==($key==='system-expire')||($expiresAt!==null&&($action!=='reserve'||$expiresAt<1||$expiresAt>253402300799)))
            throw new DomainException('INVALID_TRANSITION');
        $target=match($action){'reserve'=>'reserved','cancel'=>'cancelled','expire'=>'expired'};
        $deadline=$expiresAt===null?null:gmdate('Y-m-d H:i:s',$expiresAt);
        $source=$action==='reserve'?'draft':'reserved';
        $db->beginTransaction();
        try {
            // Same merchant-first locking order as draft service.
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACTOR');
            $o=self::q($db,'SELECT id,store_id,buyer_id,status,request_hash,reservation_expires_at,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            if ($authorize!==null && $authorize($db,$merchant,(int)$o['buyer_id'],$actor)!==true) throw new DomainException('FORBIDDEN');
            if (!is_string($o['request_hash'])) throw new DomainException('LEGACY_ORDER');
            $oid=(int)$o['id'];$store=(int)$o['store_id'];
            $event=self::q($db,'SELECT actor_user_id,from_status,to_status FROM order_status_events WHERE merchant_id=? AND order_id=? AND event_key=?',[$merchant,$oid,$key])->fetch(PDO::FETCH_ASSOC);
            if ($event) {
                $eventSourceMatches=$event['from_status']===$source||($eligible!==null&&$authorize!==null&&$action==='cancel'&&$event['from_status']==='draft');
                if ((int)$event['actor_user_id']!==$actor||!$eventSourceMatches||$event['to_status']!==$target||($action==='reserve'&&$o['reservation_expires_at']!==$deadline))
                    throw new DomainException('IDEMPOTENCY_CONFLICT');
                $db->commit();
                return ['public_id'=>$public,'status'=>$o['status'],'event_status'=>$target,'replayed'=>true];
            }
            // A strict authenticated buyer may abandon an unreserved draft. No inventory release.
            if ($action==='cancel'&&$eligible!==null&&$authorize!==null&&$o['status']==='draft') $source='draft';
            if ($o['status']!==$source) throw new DomainException('INVALID_STATE');
            if ($action==='expire'&&($o['reservation_expires_at']===null||strtotime($o['reservation_expires_at'].' UTC')>time())) throw new DomainException('NOT_EXPIRED');
            // V2 payment candidates must be resolved before any inventory release.
            // Detect the optional V2 table, keeping the original V1 schema usable.
            if ($action!=='reserve') {
                $hasPayments=self::q($db,"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='order_payment_intents'")->fetchColumn();
                if ((int)$hasPayments===1) {
                    $payment=self::q($db,"SELECT p.id FROM order_payment_intents p WHERE p.merchant_id=? AND p.order_id=? AND (p.state<>'internal_closed' OR p.provider_reference IS NOT NULL OR p.verified_at IS NOT NULL OR EXISTS(SELECT 1 FROM payment_observation_events e WHERE e.merchant_id=p.merchant_id AND e.order_id=p.order_id AND e.payment_intent_id=p.id)) LIMIT 1 FOR UPDATE",[$merchant,$oid])->fetchColumn();
                    if ($payment!==false) throw new DomainException('PAYMENT_INTENT_EXISTS');
                }
            }
            if ($action==='reserve') {
                if ($expiresAt!==null&&$expiresAt<=time()) throw new DomainException('INVALID_DEADLINE');
                if (!self::q($db,'SELECT id FROM stores WHERE merchant_id=? AND id=? AND status=1 FOR UPDATE',[$merchant,$store])->fetchColumn()) throw new DomainException('INVALID_STORE');
                if ($eligible!==null && $authorize!==null && self::q($db,'SELECT sku_id FROM order_stock_reservations WHERE merchant_id=? AND order_id=? LIMIT 1 FOR UPDATE',[$merchant,$oid])->fetchColumn()!==false)
                    throw new DomainException('INVALID_RESERVATION');
                $lines=self::q($db,'SELECT sku_id,quantity,unit_price'.($eligible!==null?',line_amount':'').' FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY sku_id FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
                if (!$lines) throw new DomainException('EMPTY_ORDER');
                $seen=[];$snapshotTotal=0;
                foreach ($lines as $line) {
                    $sku=(int)$line['sku_id'];$qty=(int)$line['quantity'];
                    if ($qty<1||isset($seen[$sku])) throw new DomainException('INVALID_ORDER_ITEM');
                    $seen[$sku]=true;
                    $row=self::q($db,'SELECT i.quantity,i.reserved_quantity,p.status FROM inventory i JOIN product_skus s ON s.merchant_id=i.merchant_id AND s.id=i.sku_id JOIN products p ON p.merchant_id=s.merchant_id AND p.id=s.product_id WHERE i.merchant_id=? AND i.store_id=? AND i.sku_id=? FOR UPDATE',[$merchant,$store,$sku])->fetch(PDO::FETCH_ASSOC);
                    if (!$row||(int)$row['status']!==1) throw new DomainException('SKU_UNAVAILABLE');
                    if ((int)$row['quantity']-(int)$row['reserved_quantity']<$qty) throw new DomainException('INSUFFICIENT_STOCK');
                    if ($eligible!==null) {
                        $offer=$eligible($db,(string)$sku,(string)$store);
                        if (!is_array($offer)||($offer['merchant_id']??null)!==(string)$merchant) throw new DomainException('SKU_UNAVAILABLE');
                        if ((int)$offer['available_quantity']<$qty) throw new DomainException('INSUFFICIENT_STOCK');
                        $price=(string)$line['unit_price'];
                        if ($offer['price']!==$price) throw new DomainException('PRICE_CHANGED');
                        if (!preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D',$price,$parts)||$qty>1000) throw new DomainException('INVALID_ORDER_ITEM');
                        $unit=(int)$parts[1]*100+(int)$parts[2];
                        $lineCents=$unit*$qty;
                        $lineAmount=intdiv($lineCents,100).'.'.str_pad((string)($lineCents%100),2,'0',STR_PAD_LEFT);
                        if ($line['line_amount']!==null && (string)$line['line_amount']!==$lineAmount) throw new DomainException('ORDER_AMOUNT_MISMATCH');
                        $snapshotTotal+=$lineCents;
                        if ($snapshotTotal>99999999999999) throw new DomainException('AMOUNT_OVERFLOW');
                    }
                    self::q($db,'UPDATE inventory SET reserved_quantity=reserved_quantity+? WHERE merchant_id=? AND store_id=? AND sku_id=?',[$qty,$merchant,$store,$sku]);
                    self::q($db,'INSERT INTO order_stock_reservations(merchant_id,order_id,store_id,sku_id,quantity) VALUES (?,?,?,?,?)',[$merchant,$oid,$store,$sku,$qty]);
                }
                if ($eligible!==null) {
                    $amount=intdiv($snapshotTotal,100).'.'.str_pad((string)($snapshotTotal%100),2,'0',STR_PAD_LEFT);
                    if ($amount!==(string)$o['total_amount']) throw new DomainException('ORDER_AMOUNT_MISMATCH');
                }
            } elseif ($source==='draft') {
                if (self::q($db,'SELECT sku_id FROM order_stock_reservations WHERE merchant_id=? AND order_id=? LIMIT 1 FOR UPDATE',[$merchant,$oid])->fetchColumn()!==false) throw new DomainException('INVALID_RESERVATION');
            } else {
                $lines=self::q($db,'SELECT store_id,sku_id,quantity,released_at FROM order_stock_reservations WHERE merchant_id=? AND order_id=? ORDER BY sku_id FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
                if (!$lines) throw new DomainException('MISSING_RESERVATION');
                if ($eligible!==null && $authorize!==null) {
                    // Verify the complete reservation set against immutable order lines
                    // before releasing any stock. Never infer missing reservations.
                    $expected=self::q($db,'SELECT sku_id,quantity FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY sku_id FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
                    if (count($expected)!==count($lines)) throw new DomainException('INVALID_RESERVATION');
                    foreach ($expected as $i=>$item) {
                        if ((int)$item['sku_id']!==(int)$lines[$i]['sku_id']||(int)$item['quantity']!==(int)$lines[$i]['quantity'])
                            throw new DomainException('INVALID_RESERVATION');
                    }
                }
                foreach ($lines as $line) {
                    $qty=(int)$line['quantity'];$sku=(int)$line['sku_id'];
                    if ($qty<1||(int)$line['store_id']!==$store||$line['released_at']!==null) throw new DomainException('INVALID_RESERVATION');
                    $st=self::q($db,'UPDATE inventory SET reserved_quantity=reserved_quantity-? WHERE merchant_id=? AND store_id=? AND sku_id=? AND reserved_quantity>=?',[$qty,$merchant,$store,$sku,$qty]);
                    if ($st->rowCount()!==1) throw new DomainException('RESERVATION_INCONSISTENT');
                    self::q($db,'UPDATE order_stock_reservations SET released_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND sku_id=?',[$merchant,$oid,$sku]);
                }
            }
            if ($action==='reserve') self::q($db,'UPDATE orders SET status=?,reservation_expires_at=? WHERE merchant_id=? AND id=?',[$target,$deadline,$merchant,$oid]);
            else self::q($db,'UPDATE orders SET status=? WHERE merchant_id=? AND id=?',[$target,$merchant,$oid]);
            self::q($db,'INSERT INTO order_status_events(merchant_id,order_id,actor_user_id,event_key,from_status,to_status) VALUES (?,?,?,?,?,?)',[$merchant,$oid,$actor,$key,$source,$target]);
            $db->commit();
            return ['public_id'=>$public,'status'=>$target,'event_status'=>$target,'replayed'=>false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
