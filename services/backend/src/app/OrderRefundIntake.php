<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Internal after-sales intake only. No approval, provider refund or inventory return.
 * A trusted policy must explicitly allow the exact full-order request and amount.
 */
final class OrderRefundIntake
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    public static function submit(PDO $db,int $merchant,int $buyer,string $public,string $key,string $reason,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$buyer)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[a-z0-9_-]{1,80}$/D',$key)||!preg_match('/^[a-z0-9_-]{1,64}$/D',$reason)) throw new DomainException('INVALID_REFUND');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$buyer])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$buyer) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,status,total_amount FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',[$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            if (!in_array($o['status'],['paid','shipped','received'],true)) throw new DomainException('INVALID_STATE');
            $oid=$o['id'];
            $paid=self::q($db,"SELECT id,requested_amount,currency_code FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL AND provider_reference IS NOT NULL FOR UPDATE",[$merchant,$oid,$buyer])->fetchAll(PDO::FETCH_ASSOC);
            if (count($paid)!==1||$paid[0]['requested_amount']!==$o['total_amount']) throw new DomainException('PAYMENT_NOT_VERIFIED');
            $p=$paid[0];$amount=$p['requested_amount'];
            if (!is_string($amount)||!preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D',$amount)||$amount==='0.00') throw new DomainException('INVALID_AMOUNT');
            $scope=['action'=>'refund_request_submit','merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'order_status'=>$o['status'],'payment_intent_id'=>(string)$p['id'],'request_key'=>$key,'reason_code'=>$reason,'requested_amount'=>$amount,'currency_code'=>$p['currency_code'],'request_kind'=>'full_order'];
            if ($authorize($scope)!==true) throw new DomainException('FORBIDDEN');
            $existing=self::q($db,'SELECT id,request_key,request_kind,reason_code,requested_amount,currency_code,payment_intent_id,state FROM order_refund_requests WHERE merchant_id=? AND order_id=? FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if ($existing) {
                $r=$existing[0];
                if (count($existing)!==1||$r['request_key']!==$key||$r['request_kind']!=='full_order'||$r['reason_code']!==$reason||$r['requested_amount']!==$amount||$r['currency_code']!==$p['currency_code']||(string)$r['payment_intent_id']!==(string)$p['id']||$r['state']!=='submitted') throw new DomainException('REFUND_REQUEST_CONFLICT');
                $db->commit();return ['refund_id'=>(string)$r['id'],'state'=>'submitted','requested_amount'=>$amount,'replayed'=>true];
            }
            $items=self::q($db,'SELECT id,quantity,unit_price,line_amount FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY id FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if (!$items) throw new DomainException('EMPTY_ORDER');
            $sum=0;
            foreach ($items as $i) {
                $qty=(int)$i['quantity'];$price=$i['unit_price'];
                if ($qty<1||$qty>1000||!is_string($price)||!preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D',$price)) throw new DomainException('INVALID_ORDER_ITEM');
                $minor=(int)str_replace('.','',$price)*$qty;
                if ($minor>99999999999999) throw new DomainException('INVALID_AMOUNT');
                $line=intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);
                if ($i['line_amount']!==$line) throw new DomainException('ORDER_AMOUNT_MISMATCH');
                $sum+=$minor;
                if ($sum>99999999999999) throw new DomainException('INVALID_AMOUNT');
            }
            if ($sum!==(int)str_replace('.','',$amount)) throw new DomainException('ORDER_AMOUNT_MISMATCH');
            self::q($db,"INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,payment_intent_id,request_key,request_kind,reason_code,requested_amount,currency_code,state,submitted_at) VALUES(?,?,?,?,?,'full_order',?,?,?,'submitted',UTC_TIMESTAMP())",[$merchant,$oid,$buyer,$p['id'],$key,$reason,$amount,$p['currency_code']]);
            $rid=$db->lastInsertId();
            foreach ($items as $i) self::q($db,'INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) VALUES(?,?,?,?,?,?)',[$merchant,$oid,$rid,$i['id'],$i['quantity'],$i['line_amount']]);
            self::q($db,"INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES(?,?,?,?,'submit','submit',NULL,'submitted',?)",[$merchant,$oid,$rid,$buyer,$reason]);
            $db->commit();return ['refund_id'=>(string)$rid,'state'=>'submitted','requested_amount'=>$amount,'replayed'=>false];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
}
