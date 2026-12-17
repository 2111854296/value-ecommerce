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

    /** Review records a decision only; it cannot authorize or execute movement of funds. */
    public static function review(PDO $db,int $merchant,int $actor,string $public,string $refundId,string $decision,string $reason,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$refundId)||!in_array($decision,['approved','rejected'],true)||!preg_match('/^[a-z0-9_-]{1,64}$/D',$reason)) throw new DomainException('INVALID_REVIEW');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            $member=self::q($db,"SELECT m.role_id FROM merchant_members m JOIN roles r ON r.id=m.role_id WHERE m.merchant_id=? AND m.user_id=? AND r.scope='merchant' AND r.code='merchant-owner' FOR UPDATE",[$merchant,$actor])->fetchColumn();
            if (!$member||$authenticate($db)!==(string)$actor) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,buyer_id,status,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $rid=$refundId;$oid=$o['id'];
            $r=self::q($db,'SELECT buyer_id,payment_intent_id,request_kind,requested_amount,currency_code,state,reviewer_user_id,reviewed_at FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',[$merchant,$oid,$rid])->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new DomainException('REFUND_NOT_FOUND');
            if ((string)$r['buyer_id']!==(string)$o['buyer_id']||$r['request_kind']!=='full_order'||$r['requested_amount']!==$o['total_amount']||!in_array($o['status'],['paid','shipped','received'],true)) throw new DomainException('INVALID_STATE');
            $p=self::q($db,"SELECT requested_amount,currency_code FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL AND provider_reference IS NOT NULL FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$p||$p['requested_amount']!==$r['requested_amount']||$p['currency_code']!==$r['currency_code']) throw new DomainException('PAYMENT_NOT_VERIFIED');
            $scope=['action'=>'refund_request_review','merchant_id'=>(string)$merchant,'actor_user_id'=>(string)$actor,'order_public_id'=>$public,'refund_id'=>$rid,'decision'=>$decision,'reason_code'=>$reason,'requested_amount'=>$r['requested_amount'],'currency_code'=>$r['currency_code']];
            if ($authorize($scope)!==true) throw new DomainException('FORBIDDEN');
            $event=self::q($db,"SELECT actor_user_id,from_state,to_state,reason_code FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='review' FOR UPDATE",[$merchant,$oid,$rid])->fetch(PDO::FETCH_ASSOC);
            if ($r['state']!=='submitted') {
                if ($r['state']!==$decision||$r['reviewed_at']===null||(string)$r['reviewer_user_id']!==(string)$actor||!$event||(string)$event['actor_user_id']!==(string)$actor||$event['from_state']!=='submitted'||$event['to_state']!==$decision||$event['reason_code']!==$reason) throw new DomainException('REVIEW_CONFLICT');
                $db->commit();return ['refund_id'=>$rid,'state'=>$decision,'replayed'=>true];
            }
            if ($event||$r['reviewer_user_id']!==null||$r['reviewed_at']!==null) throw new DomainException('REVIEW_CONFLICT');
            $lines=self::q($db,'SELECT i.quantity,i.line_amount,r.requested_quantity,r.requested_amount FROM order_items i LEFT JOIN order_refund_items r ON r.merchant_id=i.merchant_id AND r.order_id=i.order_id AND r.order_item_id=i.id AND r.refund_request_id=? WHERE i.merchant_id=? AND i.order_id=? ORDER BY i.id FOR UPDATE',[$rid,$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if (!$lines) throw new DomainException('EMPTY_ORDER');
            $sum=0;
            foreach ($lines as $line) {
                if ((int)$line['quantity']<1||(int)$line['quantity']!==(int)$line['requested_quantity']||!is_string($line['line_amount'])||!preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D',$line['line_amount'])||$line['line_amount']!==$line['requested_amount']) throw new DomainException('REFUND_ITEMS_MISMATCH');
                $sum+=(int)str_replace('.','',$line['line_amount']);
                if ($sum>99999999999999) throw new DomainException('REFUND_ITEMS_MISMATCH');
            }
            if ($sum!==(int)str_replace('.','',$r['requested_amount'])) throw new DomainException('REFUND_ITEMS_MISMATCH');
            self::q($db,"UPDATE order_refund_requests SET state=?,reviewer_user_id=?,reviewed_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=?",[$decision,$actor,$merchant,$oid,$rid]);
            self::q($db,"INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES(?,?,?,?,'review','review','submitted',?,?)",[$merchant,$oid,$rid,$actor,$decision,$reason]);
            $db->commit();return ['refund_id'=>$rid,'state'=>$decision,'replayed'=>false];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Durable claim for an authorized refund execution candidate.
     * No provider I/O. A repeated claim requires reconciliation, never resending.
     * The trusted policy must separately authorize the exact funds operation.
     */
    public static function claimDispatch(PDO $db,int $merchant,int $actor,string $public,string $refundId,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$refundId)) throw new DomainException('INVALID_REFUND');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$actor) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,buyer_id,status,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $oid=$o['id'];
            $r=self::q($db,'SELECT buyer_id,payment_intent_id,request_kind,requested_amount,currency_code,state,reviewer_user_id,reviewed_at FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new DomainException('REFUND_NOT_FOUND');
            if ((string)$r['buyer_id']!==(string)$o['buyer_id']||$r['request_kind']!=='full_order'||$r['requested_amount']!==$o['total_amount']||$r['currency_code']!=='CNY'||!in_array($o['status'],['paid','shipped','received'],true)) throw new DomainException('INVALID_STATE');
            $p=self::q($db,"SELECT id,requested_amount,currency_code,payment_channel,provider_reference FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$p||$p['requested_amount']!==$r['requested_amount']||$p['currency_code']!==$r['currency_code']||$p['payment_channel']!=='wechat'||!is_string($p['provider_reference'])||!preg_match('/^[0-9]{1,64}$/D',$p['provider_reference'])) throw new DomainException('PAYMENT_NOT_VERIFIED');
            $scope=['action'=>'refund_claim_dispatch','merchant_id'=>(string)$merchant,'actor_user_id'=>(string)$actor,'order_public_id'=>$public,'refund_id'=>$refundId,'payment_intent_id'=>(string)$p['id'],'provider_reference'=>$p['provider_reference'],'requested_amount'=>$r['requested_amount'],'currency_code'=>$r['currency_code'],'payment_channel'=>$p['payment_channel']];
            if ($authorize($scope)!==true) throw new DomainException('FORBIDDEN');
            $review=self::q($db,"SELECT actor_user_id,from_state,to_state FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='review' FOR UPDATE",[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$review||$review['from_state']!=='submitted'||$review['to_state']!=='approved'||$r['reviewed_at']===null||(string)$review['actor_user_id']!==(string)$r['reviewer_user_id']) throw new DomainException('REFUND_NOT_APPROVED');
            $others=self::q($db,'SELECT id FROM order_refund_requests WHERE merchant_id=? AND order_id=? FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_COLUMN);
            if (count($others)!==1||(string)$others[0]!==$refundId) throw new DomainException('REFUND_REQUEST_CONFLICT');
            $claimed=self::q($db,"SELECT from_state,to_state FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-claim' FOR UPDATE",[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if ($r['state']==='dispatch_pending'||$claimed) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            if ($r['state']!=='approved') throw new DomainException('REFUND_NOT_APPROVED');
            $lines=self::q($db,'SELECT i.quantity,i.line_amount,r.requested_quantity,r.requested_amount FROM order_items i LEFT JOIN order_refund_items r ON r.merchant_id=i.merchant_id AND r.order_id=i.order_id AND r.order_item_id=i.id AND r.refund_request_id=? WHERE i.merchant_id=? AND i.order_id=? ORDER BY i.id FOR UPDATE',[$refundId,$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
            if (!$lines) throw new DomainException('EMPTY_ORDER');
            $sum=0;
            foreach ($lines as $line) {
                if ((int)$line['quantity']<1||(int)$line['quantity']!==(int)$line['requested_quantity']||!is_string($line['line_amount'])||!preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D',$line['line_amount'])||$line['line_amount']!==$line['requested_amount']) throw new DomainException('REFUND_ITEMS_MISMATCH');
                $sum+=(int)str_replace('.','',$line['line_amount']);
                if ($sum>99999999999999) throw new DomainException('REFUND_ITEMS_MISMATCH');
            }
            if ($sum<1||$sum!==(int)str_replace('.','',$r['requested_amount'])) throw new DomainException('REFUND_ITEMS_MISMATCH');
            self::q($db,"UPDATE order_refund_requests SET state='dispatch_pending',updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=?",[$merchant,$oid,$refundId]);
            self::q($db,"INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state) VALUES(?,?,?,?,'dispatch-claim','dispatch_claim','approved','dispatch_pending')",[$merchant,$oid,$refundId,$actor]);
            $db->commit();
            return ['refund_id'=>$refundId,'state'=>'dispatch_pending','requested_amount'=>$r['requested_amount'],'currency_code'=>$r['currency_code'],'may_resend'=>false];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
}
