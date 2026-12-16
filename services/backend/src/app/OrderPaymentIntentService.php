<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Internal V2 payment intent candidate. No provider call or payment success. */
final class OrderPaymentIntentService
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    public static function create(PDO $db,int $merchant,int $buyer,string $public,string $key,string $channel,string $currency,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null) throw new DomainException('PAYMENT_DISABLED');
        if (min($merchant,$buyer)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[a-z0-9_-]{1,80}$/D',$key)||!preg_match('/^[a-z][a-z0-9_-]{0,31}$/D',$channel)||!preg_match('/^[A-Z]{3}$/D',$currency))
            throw new DomainException('INVALID_PAYMENT_INTENT');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$buyer])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$buyer||$authorize(['action'=>'payment_intent_create','merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'idempotency_key'=>$key,'payment_channel'=>$channel,'currency_code'=>$currency])!==true) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,store_id,status,total_amount,request_hash,reservation_expires_at FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',[$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            if ($o['status']!=='reserved'||!is_string($o['request_hash'])||($o['reservation_expires_at']!==null&&strtotime($o['reservation_expires_at'].' UTC')<=time())) throw new DomainException('INVALID_STATE');
            $oid=$o['id'];
            $lines=self::q($db,'SELECT sku_id,quantity,unit_price,line_amount FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY sku_id FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            $reservations=self::q($db,'SELECT sku_id,store_id,quantity,released_at FROM order_stock_reservations WHERE merchant_id=? AND order_id=? ORDER BY sku_id FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if (!$lines||count($lines)!==count($reservations)) throw new DomainException('INVALID_RESERVATION');
            $total=0;$seen=[];
            foreach ($lines as $i=>$line) {
                $sku=(string)$line['sku_id'];$qty=(int)$line['quantity'];$r=$reservations[$i];
                if (isset($seen[$sku])||$qty<1||$qty>1000||(string)$r['sku_id']!==$sku||(int)$r['quantity']!==$qty||(string)$r['store_id']!==(string)$o['store_id']||$r['released_at']!==null) throw new DomainException('INVALID_RESERVATION');
                $seen[$sku]=true;
                if (!preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D',(string)$line['unit_price'],$m)) throw new DomainException('INVALID_ORDER_ITEM');
                $cents=((int)$m[1]*100+(int)$m[2])*$qty;
                $lineAmount=self::amount($cents);
                if ($line['line_amount']===null||(string)$line['line_amount']!==$lineAmount) throw new DomainException('ORDER_AMOUNT_MISMATCH');
                $total+=$cents;
                if ($total>99999999999999) throw new DomainException('AMOUNT_OVERFLOW');
            }
            $amount=self::amount($total);
            if ($total<1||$amount!==(string)$o['total_amount']) throw new DomainException('ORDER_AMOUNT_MISMATCH');
            $existing=self::q($db,'SELECT id,intent_key,payer_user_id,payment_channel,currency_code,requested_amount,state FROM order_payment_intents WHERE merchant_id=? AND order_id=? ORDER BY id FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if ($existing) {
                if (count($existing)!==1||$existing[0]['intent_key']!==$key) throw new DomainException('PAYMENT_INTENT_EXISTS');
                $p=$existing[0];
                if ((string)$p['payer_user_id']!==(string)$buyer||$p['payment_channel']!==$channel||$p['currency_code']!==$currency||$p['requested_amount']!==$amount||$p['state']!=='draft') throw new DomainException('IDEMPOTENCY_CONFLICT');
                $id=(string)$p['id'];$replayed=true;
            } else {
                self::q($db,'INSERT INTO order_payment_intents(merchant_id,order_id,payer_user_id,intent_key,payment_channel,requested_amount,currency_code,state,actor_user_id) VALUES(?,?,?,?,?,?,?,\'draft\',?)',[$merchant,$oid,$buyer,$key,$channel,$amount,$currency,$buyer]);
                $id=$db->lastInsertId();$replayed=false;
            }
            $db->commit();
            return ['intent_id'=>$id,'order_public_id'=>$public,'state'=>'draft','requested_amount'=>$amount,'currency_code'=>$currency,'payment_channel'=>$channel,'replayed'=>$replayed];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
    private static function amount(int $cents):string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
}
