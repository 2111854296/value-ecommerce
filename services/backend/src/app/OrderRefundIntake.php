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
            if ((string)$r['buyer_id']!==(string)$o['buyer_id']||!in_array($o['status'],['paid','shipped','received'],true)) throw new DomainException('INVALID_STATE');
            $kind=(string)$r['request_kind'];
            if ($kind==='full_order') {
                if ($r['requested_amount']!==$o['total_amount']) throw new DomainException('INVALID_STATE');
                $p=self::q($db,"SELECT requested_amount,currency_code FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL AND provider_reference IS NOT NULL FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
                if (!$p||$p['requested_amount']!==$r['requested_amount']||$p['currency_code']!==$r['currency_code']) throw new DomainException('PAYMENT_NOT_VERIFIED');
            } elseif ($kind==='refund') {
                // Line-item applications may omit payment_intent_id while funds stay gated.
                if (!is_string($r['requested_amount'])||!preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D',$r['requested_amount'])||$r['requested_amount']==='0.00') throw new DomainException('INVALID_STATE');
                if (!is_string($r['currency_code'])||!preg_match('/^[A-Z]{3}$/D',$r['currency_code'])) throw new DomainException('INVALID_STATE');
                if ((int)str_replace('.','',$r['requested_amount'])>(int)str_replace('.','',(string)$o['total_amount'])) throw new DomainException('INVALID_STATE');
            } else {
                throw new DomainException('INVALID_STATE');
            }
            $scope=['action'=>'refund_request_review','merchant_id'=>(string)$merchant,'actor_user_id'=>(string)$actor,'order_public_id'=>$public,'refund_id'=>$rid,'decision'=>$decision,'reason_code'=>$reason,'requested_amount'=>$r['requested_amount'],'currency_code'=>$r['currency_code'],'request_kind'=>$kind];
            if ($authorize($scope)!==true) throw new DomainException('FORBIDDEN');
            $event=self::q($db,"SELECT actor_user_id,from_state,to_state,reason_code FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='review' FOR UPDATE",[$merchant,$oid,$rid])->fetch(PDO::FETCH_ASSOC);
            if ($r['state']!=='submitted') {
                if ($r['state']!==$decision||$r['reviewed_at']===null||(string)$r['reviewer_user_id']!==(string)$actor||!$event||(string)$event['actor_user_id']!==(string)$actor||$event['from_state']!=='submitted'||$event['to_state']!==$decision||$event['reason_code']!==$reason) throw new DomainException('REVIEW_CONFLICT');
                $db->commit();return ['refund_id'=>$rid,'state'=>$decision,'replayed'=>true];
            }
            if ($event||$r['reviewer_user_id']!==null||$r['reviewed_at']!==null) throw new DomainException('REVIEW_CONFLICT');
            if ($kind==='refund') {
                self::assertLineRefundItemsMatch($db,$merchant,$oid,$rid,$r['requested_amount']);
            } else {
                $lines=self::q($db,'SELECT i.quantity,i.line_amount,r.requested_quantity,r.requested_amount FROM order_items i LEFT JOIN order_refund_items r ON r.merchant_id=i.merchant_id AND r.order_id=i.order_id AND r.order_item_id=i.id AND r.refund_request_id=? WHERE i.merchant_id=? AND i.order_id=? ORDER BY i.id FOR UPDATE',[$rid,$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
                if (!$lines) throw new DomainException('EMPTY_ORDER');
                $sum=0;
                foreach ($lines as $line) {
                    if ((int)$line['quantity']<1||(int)$line['quantity']!==(int)$line['requested_quantity']||!is_string($line['line_amount'])||!preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D',$line['line_amount'])||$line['line_amount']!==$line['requested_amount']) throw new DomainException('REFUND_ITEMS_MISMATCH');
                    $sum+=(int)str_replace('.','',$line['line_amount']);
                    if ($sum>99999999999999) throw new DomainException('REFUND_ITEMS_MISMATCH');
                }
                if ($sum!==(int)str_replace('.','',$r['requested_amount'])) throw new DomainException('REFUND_ITEMS_MISMATCH');
            }
            self::q($db,"UPDATE order_refund_requests SET state=?,reviewer_user_id=?,reviewed_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=?",[$decision,$actor,$merchant,$oid,$rid]);
            self::q($db,"INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES(?,?,?,?,'review','review','submitted',?,?)",[$merchant,$oid,$rid,$actor,$decision,$reason]);
            $db->commit();return ['refund_id'=>$rid,'state'=>$decision,'replayed'=>false];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Durable claim for an authorized refund execution candidate.
     * No provider I/O. A repeated claim requires reconciliation, never resending.
     * The trusted policy must separately authorize the exact funds operation.
     * Optional $resolveBinding may persist an immutable WeChat refund identity commitment
     * in the same transaction (no channel request).
     */
    public static function claimDispatch(PDO $db,int $merchant,int $actor,string $public,string $refundId,?callable $authenticate=null,?callable $authorize=null,?callable $resolveBinding=null,?callable $resolvePaymentBinding=null):array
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
            $business=self::businessScope($merchant,$public,$refundId,(string)$p['id'],$p['provider_reference'],$r['requested_amount'],$r['currency_code'],$p['payment_channel']);
            $scope=['action'=>'refund_claim_dispatch','actor_user_id'=>(string)$actor]+$business;
            if ($authorize($scope)!==true) throw new DomainException('FORBIDDEN');
            $review=self::q($db,"SELECT actor_user_id,from_state,to_state FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='review' FOR UPDATE",[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$review||$review['from_state']!=='submitted'||$review['to_state']!=='approved'||$r['reviewed_at']===null||(string)$review['actor_user_id']!==(string)$r['reviewer_user_id']) throw new DomainException('REFUND_NOT_APPROVED');
            $others=self::q($db,'SELECT id FROM order_refund_requests WHERE merchant_id=? AND order_id=? FOR UPDATE',[$merchant,$oid])->fetchAll(PDO::FETCH_COLUMN);
            if (count($others)!==1||(string)$others[0]!==$refundId) throw new DomainException('REFUND_REQUEST_CONFLICT');
            $claimed=self::q($db,"SELECT from_state,to_state FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-claim' FOR UPDATE",[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if ($r['state']==='dispatch_pending'||$claimed) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            if ($r['state']!=='approved') throw new DomainException('REFUND_NOT_APPROVED');
            self::assertRefundItemsMatch($db,$merchant,$oid,$refundId,$r['requested_amount']);
            if ($resolveBinding!==null) {
                if ($resolvePaymentBinding===null) throw new DomainException('REFUND_DISABLED');
                self::persistBinding($db,$merchant,$oid,$actor,$refundId,$business,$p['provider_reference'],(string)$o['buyer_id'],$resolveBinding,$resolvePaymentBinding);
            }
            self::q($db,"UPDATE order_refund_requests SET state='dispatch_pending',updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=?",[$merchant,$oid,$refundId]);
            self::q($db,"INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state) VALUES(?,?,?,?,'dispatch-claim','dispatch_claim','approved','dispatch_pending')",[$merchant,$oid,$refundId,$actor]);
            $db->commit();
            return ['refund_id'=>$refundId,'state'=>'dispatch_pending','requested_amount'=>$r['requested_amount'],'currency_code'=>$r['currency_code'],'may_resend'=>false,'binding_committed'=>$resolveBinding!==null];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Persist WeChat refund identity on an already-claimed dispatch_pending refund.
     * No provider I/O. Binding may be written once; duplicates require reconciliation.
     * Business identity excludes operator; actor is audit-only for recovery.
     */
    public static function commitDispatchBinding(PDO $db,int $merchant,int $actor,string $public,string $refundId,?callable $authenticate=null,?callable $authorize=null,?callable $resolveBinding=null,?callable $resolvePaymentBinding=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null||$resolveBinding===null||$resolvePaymentBinding===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$refundId)) throw new DomainException('INVALID_REFUND');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$actor) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,buyer_id,status,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $oid=$o['id'];
            $r=self::q($db,'SELECT buyer_id,payment_intent_id,request_kind,requested_amount,currency_code,state FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new DomainException('REFUND_NOT_FOUND');
            if ((string)$r['buyer_id']!==(string)$o['buyer_id']||$r['request_kind']!=='full_order'||$r['requested_amount']!==$o['total_amount']||$r['currency_code']!=='CNY'||$r['state']!=='dispatch_pending'||!in_array($o['status'],['paid','shipped','received'],true)) throw new DomainException('INVALID_STATE');
            $p=self::q($db,"SELECT id,requested_amount,currency_code,payment_channel,provider_reference FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$p||$p['requested_amount']!==$r['requested_amount']||$p['currency_code']!==$r['currency_code']||$p['payment_channel']!=='wechat'||!is_string($p['provider_reference'])||!preg_match('/^[0-9]{1,64}$/D',$p['provider_reference'])) throw new DomainException('PAYMENT_NOT_VERIFIED');
            $claimed=self::q($db,"SELECT id FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-claim' FOR UPDATE",[$merchant,$oid,$refundId])->fetchColumn();
            if ($claimed===false) throw new DomainException('INVALID_STATE');
            if (self::q($db,"SELECT id FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-binding-v1' FOR UPDATE",[$merchant,$oid,$refundId])->fetchColumn()!==false) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            self::assertRefundItemsMatch($db,$merchant,$oid,$refundId,$r['requested_amount']);
            $business=self::businessScope($merchant,$public,$refundId,(string)$p['id'],$p['provider_reference'],$r['requested_amount'],$r['currency_code'],$p['payment_channel']);
            if ($authorize(['action'=>'refund_commit_dispatch_binding','actor_user_id'=>(string)$actor]+$business)!==true) throw new DomainException('FORBIDDEN');
            $digest=self::persistBinding($db,$merchant,$oid,$actor,$refundId,$business,$p['provider_reference'],(string)$o['buyer_id'],$resolveBinding,$resolvePaymentBinding);
            $db->commit();
            return ['refund_id'=>$refundId,'state'=>'dispatch_pending','binding_committed'=>true,'binding_digest'=>$digest,'may_resend'=>false];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /**
     * Build an offline WeChat domestic refund request from a locked dispatch binding.
     * Offline resign is allowed before channel observation; HTTP resend is never authorized here.
     * Signs with the existing API v3 signer; does not open sockets or move funds.
     */
    public static function prepareWechatRefundRequest(PDO $db,int $merchant,int $actor,string $public,string $refundId,int $timestamp,string $nonce,string $serial,\OpenSSLAsymmetricKey $key,?callable $authenticate=null,?callable $authorize=null,?callable $resolveBinding=null,?callable $resolvePaymentBinding=null,?callable $authorizeCredential=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null||$resolveBinding===null||$resolvePaymentBinding===null||$authorizeCredential===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$refundId)||$timestamp<1) throw new DomainException('INVALID_REFUND');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$actor) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,buyer_id,status,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $oid=$o['id'];
            $r=self::q($db,'SELECT buyer_id,payment_intent_id,request_kind,requested_amount,currency_code,state FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$r||$r['state']!=='dispatch_pending') throw new DomainException('INVALID_STATE');
            if ((string)$r['buyer_id']!==(string)$o['buyer_id']||$r['request_kind']!=='full_order'||$r['requested_amount']!==$o['total_amount']||$r['currency_code']!=='CNY'||!in_array($o['status'],['paid','shipped','received'],true)) throw new DomainException('INVALID_STATE');
            $p=self::q($db,"SELECT id,requested_amount,currency_code,payment_channel,provider_reference FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$p||$p['requested_amount']!==$r['requested_amount']||$p['currency_code']!==$r['currency_code']||$p['payment_channel']!=='wechat'||!is_string($p['provider_reference'])||!preg_match('/^[0-9]{1,64}$/D',$p['provider_reference'])) throw new DomainException('PAYMENT_NOT_VERIFIED');
            if (self::q($db,"SELECT id FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-claim' FOR UPDATE",[$merchant,$oid,$refundId])->fetchColumn()===false) throw new DomainException('INVALID_STATE');
            if (self::q($db,"SELECT id FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_kind='wechat_refund_callback' LIMIT 1 FOR UPDATE",[$merchant,$oid,$refundId])->fetchColumn()!==false) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            if (self::q($db,"SELECT id FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='apply-observed' FOR UPDATE",[$merchant,$oid,$refundId])->fetchColumn()!==false) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            self::assertRefundItemsMatch($db,$merchant,$oid,$refundId,$r['requested_amount']);
            $business=self::businessScope($merchant,$public,$refundId,(string)$p['id'],$p['provider_reference'],$r['requested_amount'],$r['currency_code'],$p['payment_channel']);
            if ($authorize(['action'=>'refund_prepare_wechat_request','actor_user_id'=>(string)$actor]+$business)!==true) throw new DomainException('FORBIDDEN');
            $commitment=self::q($db,"SELECT reason_code FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-binding-v1' AND event_kind='dispatch_binding' FOR UPDATE",[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$commitment||!is_string($commitment['reason_code'])||strlen($commitment['reason_code'])!==64) throw new DomainException('REFUND_BINDING_MISSING');
            $binding=self::normalizeBinding($business,$p['provider_reference'],$resolveBinding($business));
            if (!hash_equals($commitment['reason_code'],self::bindingDigest($business,$binding))) throw new DomainException('REFUND_BINDING_MISMATCH');
            self::assertPaymentChannelAligned($db,$merchant,$oid,(string)$o['buyer_id'],$public,(string)$p['id'],$r['requested_amount'],$r['currency_code'],$binding,$resolvePaymentBinding);
            if (!self::claimGlobalOutRefundNo($db,['payment_channel'=>'wechat','out_refund_no'=>$binding['out_refund_no'],'merchant_id'=>(string)$merchant,'order_id'=>(string)$oid,'refund_id'=>$refundId])) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            if ($authorizeCredential(['action'=>'refund_sign_credential','merchant_id'=>(string)$merchant,'payment_channel'=>'wechat','mchid'=>$binding['mchid'],'serial'=>$serial,'refund_id'=>$refundId])!==true) throw new DomainException('INVALID_SIGNING_CREDENTIAL');
            $amountMinor=(int)str_replace('.','',$r['requested_amount']);
            if ($amountMinor<1) throw new DomainException('INVALID_AMOUNT');
            $body=json_encode([
                'transaction_id'=>$binding['transaction_id'],
                'out_refund_no'=>$binding['out_refund_no'],
                'reason'=>'authorized_full_order_refund',
                'amount'=>['refund'=>$amountMinor,'total'=>$amountMinor,'currency'=>'CNY'],
            ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
            $target='/v3/refund/domestic/refunds';
            $authorization=WechatPaymentRequestSigner::sign('POST',$target,$body,$timestamp,$nonce,$binding['mchid'],$serial,$key);
            $db->commit();
            return [
                'refund_id'=>$refundId,
                'state'=>'dispatch_pending',
                'method'=>'POST',
                'target'=>$target,
                'body'=>$body,
                'authorization'=>$authorization,
                'may_resend'=>false,
                'offline_resign'=>true,
                'funds_moved'=>false,
            ];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /**
     * Observe an authenticated WeChat refund callback against the locked binding.
     * Evidence only: does not mark refunded, move funds, restock, or call the channel.
     */
    public static function observeWechatRefund(PDO $db,int $merchant,int $actor,string $public,string $refundId,string $serial,string $timestamp,string $nonce,string $body,string $signature,array $trustedKeys,int $now,int $maxSkew,string $apiV3Key,?callable $authenticate=null,?callable $authorize=null,?callable $resolveBinding=null,?callable $resolvePaymentBinding=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null||$resolveBinding===null||$resolvePaymentBinding===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$refundId)) throw new DomainException('INVALID_REFUND');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$actor) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,buyer_id,status,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $oid=$o['id'];
            $r=self::q($db,'SELECT buyer_id,payment_intent_id,request_kind,requested_amount,currency_code,state FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$r||$r['state']!=='dispatch_pending'||(string)$r['buyer_id']!==(string)$o['buyer_id']||$r['request_kind']!=='full_order'||$r['requested_amount']!==$o['total_amount']||$r['currency_code']!=='CNY'||!in_array($o['status'],['paid','shipped','received'],true)) throw new DomainException('INVALID_STATE');
            $p=self::q($db,"SELECT id,requested_amount,currency_code,payment_channel,provider_reference FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$p||$p['requested_amount']!==$r['requested_amount']||$p['currency_code']!==$r['currency_code']||$p['payment_channel']!=='wechat'||!is_string($p['provider_reference'])||!preg_match('/^[0-9]{1,64}$/D',$p['provider_reference'])) throw new DomainException('PAYMENT_NOT_VERIFIED');
            $business=self::businessScope($merchant,$public,$refundId,(string)$p['id'],$p['provider_reference'],$r['requested_amount'],$r['currency_code'],$p['payment_channel']);
            if ($authorize(['action'=>'refund_observe_wechat','actor_user_id'=>(string)$actor]+$business)!==true) throw new DomainException('FORBIDDEN');
            if (self::q($db,"SELECT id FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-claim' FOR UPDATE",[$merchant,$oid,$refundId])->fetchColumn()===false) throw new DomainException('INVALID_STATE');
            $commitment=self::q($db,"SELECT reason_code FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-binding-v1' AND event_kind='dispatch_binding' FOR UPDATE",[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$commitment||!is_string($commitment['reason_code'])||strlen($commitment['reason_code'])!==64) throw new DomainException('REFUND_BINDING_MISSING');
            $binding=self::normalizeBinding($business,$p['provider_reference'],$resolveBinding($business));
            if (!hash_equals($commitment['reason_code'],self::bindingDigest($business,$binding))) throw new DomainException('REFUND_BINDING_MISMATCH');
            self::assertPaymentChannelAligned($db,$merchant,$oid,(string)$o['buyer_id'],$public,(string)$p['id'],$r['requested_amount'],$r['currency_code'],$binding,$resolvePaymentBinding);
            $matched=WechatRefundCallbackMatcher::match($serial,$timestamp,$nonce,$body,$signature,$trustedKeys,$now,$maxSkew,$apiV3Key,$binding+[
                'requested_amount'=>$r['requested_amount'],
                'currency_code'=>$r['currency_code'],
                'payment_channel'=>'wechat',
                'state'=>'dispatch_pending',
            ]);
            $eventKey='wx_rf_evt_'.substr(hash('sha256',$matched['event_id']),0,32);
            $refundKey='wx_rf_id_'.substr(hash('sha256',$matched['provider_refund_id']),0,32);
            $rows=self::q($db,"SELECT event_key,reason_code,event_kind FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_kind='wechat_refund_callback' FOR UPDATE",[$merchant,$oid,$refundId])->fetchAll(PDO::FETCH_ASSOC);
            $replayed=false;
            if ($rows) {
                $byKey=array_column($rows,null,'event_key');
                if (count($rows)!==2||!isset($byKey[$eventKey],$byKey[$refundKey])) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
                foreach ($byKey as $row) {
                    if (!hash_equals((string)$row['reason_code'],$matched['evidence_sha256'])) throw new DomainException('REFUND_CALLBACK_EVENT_CONFLICT');
                }
                $replayed=true;
            } else {
                foreach ([$eventKey,$refundKey] as $key) {
                    self::q($db,"INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES(?,?,?,?,?,'wechat_refund_callback','dispatch_pending','refund_success_observed',?)",[$merchant,$oid,$refundId,$actor,$key,$matched['evidence_sha256']]);
                }
            }
            $db->commit();
            return [
                'refund_id'=>$refundId,
                'state'=>'dispatch_pending',
                'observation'=>'refund_success_observed',
                'provider_refund_id'=>$matched['provider_refund_id'],
                'replayed'=>$replayed,
                'funds_moved'=>false,
            ];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /**
     * Offline query-body verification against the locked refund binding.
     * Does not open sockets, mark refunded, or move funds.
     */
    public static function inspectWechatRefundQuery(PDO $db,int $merchant,int $actor,string $public,string $refundId,object $payload,?callable $authenticate=null,?callable $authorize=null,?callable $resolveBinding=null,?callable $resolvePaymentBinding=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null||$resolveBinding===null||$resolvePaymentBinding===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$refundId)) throw new DomainException('INVALID_REFUND');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$actor) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,buyer_id,status,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $oid=$o['id'];
            $r=self::q($db,'SELECT buyer_id,payment_intent_id,request_kind,requested_amount,currency_code,state FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$r||$r['state']!=='dispatch_pending') throw new DomainException('INVALID_STATE');
            $p=self::q($db,"SELECT id,requested_amount,currency_code,payment_channel,provider_reference FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$p||$p['requested_amount']!==$r['requested_amount']||$p['currency_code']!==$r['currency_code']||$p['payment_channel']!=='wechat'||!is_string($p['provider_reference'])) throw new DomainException('PAYMENT_NOT_VERIFIED');
            $business=self::businessScope($merchant,$public,$refundId,(string)$p['id'],$p['provider_reference'],$r['requested_amount'],$r['currency_code'],$p['payment_channel']);
            if ($authorize(['action'=>'refund_inspect_wechat_query','actor_user_id'=>(string)$actor]+$business)!==true) throw new DomainException('FORBIDDEN');
            $commitment=self::q($db,"SELECT reason_code FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-binding-v1' AND event_kind='dispatch_binding' FOR UPDATE",[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$commitment||!is_string($commitment['reason_code'])||strlen($commitment['reason_code'])!==64) throw new DomainException('REFUND_BINDING_MISSING');
            $binding=self::normalizeBinding($business,$p['provider_reference'],$resolveBinding($business));
            if (!hash_equals($commitment['reason_code'],self::bindingDigest($business,$binding))) throw new DomainException('REFUND_BINDING_MISMATCH');
            self::assertPaymentChannelAligned($db,$merchant,$oid,(string)$o['buyer_id'],$public,(string)$p['id'],$r['requested_amount'],$r['currency_code'],$binding,$resolvePaymentBinding);
            $matched=WechatRefundCallbackMatcher::matchQuery($payload,$binding+[
                'requested_amount'=>$r['requested_amount'],
                'currency_code'=>$r['currency_code'],
                'payment_channel'=>'wechat',
                'state'=>'dispatch_pending',
            ]);
            $db->commit();
            return [
                'refund_id'=>$refundId,
                'state'=>'dispatch_pending',
                'query'=>'refund_success_observed',
                'provider_refund_id'=>$matched['provider_refund_id'],
                'funds_moved'=>false,
                'evidence_consistent'=>true,
            ];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /**
     * Read-only recovery classification of durable refund evidence.
     * Never implies channel timeout failure, HTTP resend, funds movement, or inventory change.
     */
    public static function recoveryStatus(PDO $db,int $merchant,int $actor,string $public,string $refundId,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$refundId)) throw new DomainException('INVALID_REFUND');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$actor) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,buyer_id,status,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $oid=$o['id'];
            $r=self::q($db,'SELECT buyer_id,payment_intent_id,request_kind,requested_amount,currency_code,state FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new DomainException('REFUND_NOT_FOUND');
            $p=self::q($db,"SELECT id,requested_amount,currency_code,payment_channel,provider_reference,state FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new DomainException('PAYMENT_NOT_VERIFIED');
            $business=self::businessScope($merchant,$public,$refundId,(string)$p['id'],is_string($p['provider_reference'])?$p['provider_reference']:'', $r['requested_amount'],$r['currency_code'],(string)$p['payment_channel']);
            if ($authorize(['action'=>'refund_recovery_status','actor_user_id'=>(string)$actor]+$business)!==true) throw new DomainException('FORBIDDEN');
            $events=self::q($db,'SELECT event_key,event_kind,from_state,to_state,reason_code FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? ORDER BY event_key FOR UPDATE',[$merchant,$oid,$refundId])->fetchAll(PDO::FETCH_ASSOC);
            $byKey=[];
            foreach ($events as $e) $byKey[$e['event_key']]=$e;
            $result='manual_reconciliation';
            $paymentOk=$p['state']==='verified_paid'&&is_string($p['provider_reference'])&&$p['requested_amount']===$r['requested_amount']&&$p['currency_code']===$r['currency_code']&&$p['payment_channel']==='wechat'
                &&(string)$r['buyer_id']===(string)$o['buyer_id']&&$r['request_kind']==='full_order'&&$r['requested_amount']===$o['total_amount']&&$r['currency_code']==='CNY'
                &&in_array($o['status'],['paid','shipped','received'],true);
            if ($paymentOk) {
                $claimed=isset($byKey['dispatch-claim'])&&$byKey['dispatch-claim']['event_kind']==='dispatch_claim'&&$byKey['dispatch-claim']['from_state']==='approved'&&$byKey['dispatch-claim']['to_state']==='dispatch_pending';
                $binding=isset($byKey['dispatch-binding-v1'])&&$byKey['dispatch-binding-v1']['event_kind']==='dispatch_binding'&&is_string($byKey['dispatch-binding-v1']['reason_code']??null)&&strlen((string)$byKey['dispatch-binding-v1']['reason_code'])===64;
                $obs=[];
                foreach ($events as $e) {
                    if ($e['event_kind']==='wechat_refund_callback') $obs[]=$e;
                }
                $applied=isset($byKey['apply-observed'])&&$byKey['apply-observed']['event_kind']==='apply_observed'&&$byKey['apply-observed']['from_state']==='dispatch_pending'&&$byKey['apply-observed']['to_state']==='verified_refunded';
                if ($r['state']==='dispatch_pending'&&$claimed&&$binding) {
                    if (!$obs&&!$applied) $result='provider_query_required';
                    elseif (count($obs)===2&&!$applied) {
                        $evt=null;$rid=null;$evidence=null;$valid=true;
                        foreach ($obs as $row) {
                            if ($row['from_state']!=='dispatch_pending'||$row['to_state']!=='refund_success_observed'||!is_string($row['reason_code'])||strlen($row['reason_code'])!==64) {$valid=false;break;}
                            if (str_starts_with((string)$row['event_key'],'wx_rf_evt_')&&strlen((string)$row['event_key'])===42) $evt=$row;
                            elseif (str_starts_with((string)$row['event_key'],'wx_rf_id_')&&strlen((string)$row['event_key'])===41) $rid=$row;
                            else {$valid=false;break;}
                            if ($evidence===null) $evidence=$row['reason_code'];
                            elseif (!hash_equals($evidence,$row['reason_code'])) {$valid=false;break;}
                        }
                        if ($valid&&$evt&&$rid) $result='verified_observation_pending_application';
                    }
                } elseif ($r['state']==='verified_refunded'&&$claimed&&$binding&&$applied&&count($obs)===2) {
                    $evidence=$byKey['apply-observed']['reason_code']??null;
                    $valid=is_string($evidence)&&strlen($evidence)===64;
                    foreach ($obs as $row) {
                        if ($row['to_state']!=='refund_success_observed'||!is_string($row['reason_code'])||!hash_equals((string)$evidence,$row['reason_code'])) {$valid=false;break;}
                    }
                    if ($valid) $result='verified_refund_applied';
                }
            }
            $db->commit();
            return [
                'refund_id'=>$refundId,
                'refund_state'=>$r['state'],
                'order_status'=>$o['status'],
                'payment_state'=>$p['state'],
                'recovery_status'=>$result,
                'may_resend'=>false,
                'funds_moved'=>false,
            ];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /**
     * Apply authenticated refund-success observations to the refund request only.
     * Does not restock, change order/payment state, open sockets, or move funds.
     */
    public static function applyObservedWechatRefund(PDO $db,int $merchant,int $actor,string $public,string $refundId,string $providerRefundId,?callable $authenticate=null,?callable $authorize=null,?callable $claimProviderRefund=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null||$claimProviderRefund===null) throw new DomainException('REFUND_DISABLED');
        if (min($merchant,$actor)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$refundId)||!preg_match('/^[0-9]{1,64}$/D',$providerRefundId)) throw new DomainException('INVALID_REFUND');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$actor])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$actor) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,buyer_id,status,total_amount FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE',[$merchant,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $oid=$o['id'];
            $r=self::q($db,'SELECT buyer_id,payment_intent_id,request_kind,requested_amount,currency_code,state FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            if (!$r) throw new DomainException('REFUND_NOT_FOUND');
            $p=self::q($db,"SELECT id,requested_amount,currency_code,payment_channel,provider_reference FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? AND payer_user_id=? AND state='verified_paid' AND verified_at IS NOT NULL FOR UPDATE",[$merchant,$oid,$r['payment_intent_id'],$o['buyer_id']])->fetch(PDO::FETCH_ASSOC);
            if (!$p||$p['requested_amount']!==$r['requested_amount']||$p['currency_code']!==$r['currency_code']||$p['payment_channel']!=='wechat'||!is_string($p['provider_reference'])) throw new DomainException('PAYMENT_NOT_VERIFIED');
            $business=self::businessScope($merchant,$public,$refundId,(string)$p['id'],$p['provider_reference'],$r['requested_amount'],$r['currency_code'],$p['payment_channel']);
            $scope=['actor_user_id'=>(string)$actor,'provider_refund_id'=>$providerRefundId]+$business;
            if ($authorize(['action'=>'refund_apply_observed']+$scope)!==true) throw new DomainException('FORBIDDEN');
            if ((string)$r['buyer_id']!==(string)$o['buyer_id']||$r['request_kind']!=='full_order'||$r['requested_amount']!==$o['total_amount']||$r['currency_code']!=='CNY') throw new DomainException('INVALID_STATE');
            if (self::q($db,"SELECT id FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-claim' FOR UPDATE",[$merchant,$oid,$refundId])->fetchColumn()===false) throw new DomainException('INVALID_STATE');
            if (self::q($db,"SELECT id FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='dispatch-binding-v1' AND event_kind='dispatch_binding' FOR UPDATE",[$merchant,$oid,$refundId])->fetchColumn()===false) throw new DomainException('REFUND_BINDING_MISSING');
            $obs=self::q($db,"SELECT event_key,reason_code,from_state,to_state FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_kind='wechat_refund_callback' FOR UPDATE",[$merchant,$oid,$refundId])->fetchAll(PDO::FETCH_ASSOC);
            $eventKey=null;$refundKey='wx_rf_id_'.substr(hash('sha256',$providerRefundId),0,32);$evidence=null;
            foreach ($obs as $row) {
                if (!is_string($row['reason_code'])||strlen($row['reason_code'])!==64||$row['from_state']!=='dispatch_pending'||$row['to_state']!=='refund_success_observed') throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
                if ($row['event_key']===$refundKey) {$evidence=$row['reason_code'];}
                elseif (str_starts_with((string)$row['event_key'],'wx_rf_evt_')&&strlen((string)$row['event_key'])===42) {$eventKey=$row['event_key'];}
                else throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            }
            if (count($obs)!==2||$eventKey===null||$evidence===null) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            foreach ($obs as $row) {
                if (!hash_equals($evidence,(string)$row['reason_code'])) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            }
            $applied=self::q($db,"SELECT reason_code,from_state,to_state FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=? AND event_key='apply-observed' FOR UPDATE",[$merchant,$oid,$refundId])->fetch(PDO::FETCH_ASSOC);
            // Replay ignores original operator so an authorized recovery actor may finish the same evidence.
            $replayed=$r['state']==='verified_refunded'&&$applied&&$applied['from_state']==='dispatch_pending'&&$applied['to_state']==='verified_refunded'&&is_string($applied['reason_code'])&&hash_equals($applied['reason_code'],$evidence);
            if (!$replayed&&($r['state']!=='dispatch_pending'||$applied)) throw new DomainException('INVALID_STATE');
            $claimScope=['payment_channel'=>'wechat','provider_refund_id'=>$providerRefundId,'merchant_id'=>(string)$merchant,'order_id'=>(string)$oid,'refund_id'=>$refundId]+$scope;
            if (!self::claimGlobalProviderRefundId($db,$claimScope)||$claimProviderRefund($db,$scope)!==true||!$db->inTransaction()) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
            if (!$replayed) {
                self::q($db,"UPDATE order_refund_requests SET state='verified_refunded',updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=?",[$merchant,$oid,$refundId]);
                self::q($db,"INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES(?,?,?,?,'apply-observed','apply_observed','dispatch_pending','verified_refunded',?)",[$merchant,$oid,$refundId,$actor,$evidence]);
            }
            $db->commit();
            return [
                'refund_id'=>$refundId,
                'state'=>'verified_refunded',
                'provider_refund_id'=>$providerRefundId,
                'replayed'=>$replayed,
                'funds_moved'=>false,
                'inventory_changed'=>false,
                'order_status_changed'=>false,
            ];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Immutable refund channel identity; operator identity is audit-only and excluded. */
    private static function businessScope(int $merchant,string $public,string $refundId,string $intentId,string $providerReference,string $amount,string $currency,string $channel):array
    {
        return [
            'merchant_id'=>(string)$merchant,
            'order_public_id'=>$public,
            'refund_id'=>$refundId,
            'payment_intent_id'=>$intentId,
            'provider_reference'=>$providerReference,
            'requested_amount'=>$amount,
            'currency_code'=>$currency,
            'payment_channel'=>$channel,
        ];
    }

    /** Line-item refund review: selected snapshots only; funds dispatch stays closed. */
    private static function assertLineRefundItemsMatch(PDO $db,int $merchant,string|int $oid,string $refundId,string $requestedAmount):void
    {
        $lines=self::q($db,'SELECT i.quantity,i.line_amount,r.requested_quantity,r.requested_amount FROM order_refund_items r JOIN order_items i ON i.merchant_id=r.merchant_id AND i.order_id=r.order_id AND i.id=r.order_item_id WHERE r.merchant_id=? AND r.order_id=? AND r.refund_request_id=? ORDER BY r.order_item_id FOR UPDATE',[$merchant,$oid,$refundId])->fetchAll(PDO::FETCH_ASSOC);
        if (!$lines) throw new DomainException('EMPTY_ORDER');
        $sum=0;
        foreach ($lines as $line) {
            $lineAmount=(string)$line['line_amount'];
            $itemAmount=(string)$line['requested_amount'];
            if ((int)$line['quantity']<1||(int)$line['quantity']!==(int)$line['requested_quantity']||!preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D',$lineAmount)||$lineAmount!==$itemAmount) throw new DomainException('REFUND_ITEMS_MISMATCH');
            $sum+=(int)str_replace('.','',$lineAmount);
            if ($sum>99999999999999) throw new DomainException('REFUND_ITEMS_MISMATCH');
        }
        if ($sum<1||$sum!==(int)str_replace('.','',$requestedAmount)) throw new DomainException('REFUND_ITEMS_MISMATCH');
    }

    private static function assertRefundItemsMatch(PDO $db,int $merchant,string|int $oid,string $refundId,string $requestedAmount):void
    {
        $lines=self::q($db,'SELECT i.quantity,i.line_amount,r.requested_quantity,r.requested_amount FROM order_items i LEFT JOIN order_refund_items r ON r.merchant_id=i.merchant_id AND r.order_id=i.order_id AND r.order_item_id=i.id AND r.refund_request_id=? WHERE i.merchant_id=? AND i.order_id=? ORDER BY i.id FOR UPDATE',[$refundId,$merchant,$oid])->fetchAll(PDO::FETCH_ASSOC);
        if (!$lines) throw new DomainException('EMPTY_ORDER');
        $sum=0;
        foreach ($lines as $line) {
            if ((int)$line['quantity']<1||(int)$line['quantity']!==(int)$line['requested_quantity']||!is_string($line['line_amount'])||!preg_match('/^[0-9]{1,12}\.[0-9]{2}$/D',$line['line_amount'])||$line['line_amount']!==$line['requested_amount']) throw new DomainException('REFUND_ITEMS_MISMATCH');
            $sum+=(int)str_replace('.','',$line['line_amount']);
            if ($sum>99999999999999) throw new DomainException('REFUND_ITEMS_MISMATCH');
        }
        if ($sum<1||$sum!==(int)str_replace('.','',$requestedAmount)) throw new DomainException('REFUND_ITEMS_MISMATCH');
    }

    private static function persistBinding(PDO $db,int $merchant,string|int $oid,int $actor,string $refundId,array $business,string $providerReference,string $buyerId,callable $resolveBinding,callable $resolvePaymentBinding):string
    {
        $binding=self::normalizeBinding($business,$providerReference,$resolveBinding($business));
        self::assertPaymentChannelAligned($db,$merchant,$oid,$buyerId,$business['order_public_id'],$business['payment_intent_id'],$business['requested_amount'],$business['currency_code'],$binding,$resolvePaymentBinding);
        if (!self::claimGlobalOutRefundNo($db,['payment_channel'=>'wechat','out_refund_no'=>$binding['out_refund_no'],'merchant_id'=>(string)$merchant,'order_id'=>(string)$oid,'refund_id'=>$refundId])) throw new DomainException('REFUND_REQUIRES_RECONCILIATION');
        $digest=self::bindingDigest($business,$binding);
        self::q($db,"INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES(?,?,?,?,'dispatch-binding-v1','dispatch_binding',NULL,'dispatch_pending',?)",[$merchant,$oid,$refundId,$actor,$digest]);
        return $digest;
    }

    /** Align refund appid/mchid with the durable payment dispatch binding commitment. */
    private static function assertPaymentChannelAligned(PDO $db,int $merchant,string|int $oid,string $buyerId,string $public,string $intentId,string $amount,string $currency,array $refundBinding,callable $resolvePaymentBinding):void
    {
        $payScope=['merchant_id'=>(string)$merchant,'buyer_id'=>$buyerId,'order_public_id'=>$public,'intent_id'=>$intentId,'requested_amount'=>$amount,'currency_code'=>$currency,'payment_channel'=>'wechat'];
        $raw=$resolvePaymentBinding($payScope);
        if (!is_array($raw)
            ||!is_string($raw['appid']??null)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$raw['appid'])
            ||!is_string($raw['mchid']??null)||!preg_match('/^[0-9]{1,32}$/D',$raw['mchid'])
            ||!is_string($raw['out_trade_no']??null)||!preg_match('/^[A-Za-z0-9_*-]{6,32}$/D',$raw['out_trade_no'])) {
            throw new DomainException('REFUND_PAYMENT_BINDING_MISMATCH');
        }
        $payBinding=['appid'=>$raw['appid'],'mchid'=>$raw['mchid'],'out_trade_no'=>$raw['out_trade_no']];
        $commitment=self::q($db,"SELECT evidence_sha256,reported_amount,currency_code FROM payment_observation_events WHERE merchant_id=? AND order_id=? AND payment_intent_id=? AND event_key='dispatch_binding_v1' AND source_kind='internal_binding' AND reported_state='dispatch_pending' FOR UPDATE",[$merchant,$oid,$intentId])->fetch(PDO::FETCH_ASSOC);
        if (!$commitment||$commitment['reported_amount']!==$amount||$commitment['currency_code']!==$currency
            ||!hash_equals((string)$commitment['evidence_sha256'],hash('sha256',json_encode(['v'=>1,'scope'=>$payScope,'binding'=>$payBinding],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)))) {
            throw new DomainException('REFUND_PAYMENT_BINDING_MISMATCH');
        }
        if ($refundBinding['appid']!==$payBinding['appid']||$refundBinding['mchid']!==$payBinding['mchid']) throw new DomainException('REFUND_PAYMENT_CHANNEL_MISMATCH');
    }

    /**
     * Require the additive global out_refund_no claim table.
     * Same refund may reclaim; another refund_id is denied.
     */
    public static function claimGlobalOutRefundNo(PDO $db,array $scope):bool
    {
        if (!$db->inTransaction()||($scope['payment_channel']??null)!=='wechat'
            ||!is_string($scope['out_refund_no']??null)||!preg_match('/^[A-Za-z0-9_*-]{6,64}$/D',$scope['out_refund_no'])
            ||!is_string($scope['merchant_id']??null)||!is_string($scope['order_id']??null)||!is_string($scope['refund_id']??null)) return false;
        $pk=self::q($db,"SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='refund_out_refund_claims' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);
        if ($pk!==['payment_channel','out_refund_no']) return false;
        $owner=self::q($db,'SELECT merchant_id,order_id,refund_request_id FROM refund_out_refund_claims WHERE payment_channel=? AND out_refund_no=? FOR UPDATE',['wechat',$scope['out_refund_no']])->fetch(PDO::FETCH_ASSOC);
        if ($owner===false) {
            try {
                self::q($db,'INSERT INTO refund_out_refund_claims(payment_channel,out_refund_no,merchant_id,order_id,refund_request_id) VALUES(?,?,?,?,?)',['wechat',$scope['out_refund_no'],$scope['merchant_id'],$scope['order_id'],$scope['refund_id']]);
            } catch (\PDOException $e) {
                if ((string)$e->getCode()==='23000') return false;
                throw $e;
            }
            return true;
        }
        return (string)$owner['merchant_id']===$scope['merchant_id']&&(string)$owner['order_id']===$scope['order_id']&&(string)$owner['refund_request_id']===$scope['refund_id'];
    }

    /**
     * Require the additive global WeChat provider refund_id claim table.
     * Same refund may reclaim; another refund_request is denied.
     */
    public static function claimGlobalProviderRefundId(PDO $db,array $scope):bool
    {
        if (!$db->inTransaction()||($scope['payment_channel']??null)!=='wechat'
            ||!is_string($scope['provider_refund_id']??null)||!preg_match('/^[0-9]{1,64}$/D',$scope['provider_refund_id'])
            ||!is_string($scope['merchant_id']??null)||!is_string($scope['order_id']??null)||!is_string($scope['refund_id']??null)) return false;
        $pk=self::q($db,"SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='refund_provider_refund_claims' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);
        if ($pk!==['payment_channel','provider_refund_id']) return false;
        $owner=self::q($db,'SELECT merchant_id,order_id,refund_request_id FROM refund_provider_refund_claims WHERE payment_channel=? AND provider_refund_id=? FOR UPDATE',['wechat',$scope['provider_refund_id']])->fetch(PDO::FETCH_ASSOC);
        if ($owner===false) {
            try {
                self::q($db,'INSERT INTO refund_provider_refund_claims(payment_channel,provider_refund_id,merchant_id,order_id,refund_request_id) VALUES(?,?,?,?,?)',['wechat',$scope['provider_refund_id'],$scope['merchant_id'],$scope['order_id'],$scope['refund_id']]);
            } catch (\PDOException $e) {
                if ((string)$e->getCode()==='23000') return false;
                throw $e;
            }
            return true;
        }
        return (string)$owner['merchant_id']===$scope['merchant_id']&&(string)$owner['order_id']===$scope['order_id']&&(string)$owner['refund_request_id']===$scope['refund_id'];
    }

    private static function normalizeBinding(array $scope,string $providerReference,mixed $binding):array
    {
        if (!is_array($binding)||($scope['payment_channel']??'')!=='wechat'||($scope['currency_code']??'')!=='CNY'
            ||!is_string($binding['appid']??null)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$binding['appid'])
            ||!is_string($binding['mchid']??null)||!preg_match('/^[0-9]{1,32}$/D',$binding['mchid'])
            ||!is_string($binding['out_refund_no']??null)||!preg_match('/^[A-Za-z0-9_*-]{6,64}$/D',$binding['out_refund_no'])
            ||!is_string($binding['transaction_id']??null)||$binding['transaction_id']!==$providerReference) {
            throw new DomainException('INVALID_REFUND_BINDING');
        }
        return [
            'appid'=>$binding['appid'],
            'mchid'=>$binding['mchid'],
            'out_refund_no'=>$binding['out_refund_no'],
            'transaction_id'=>$binding['transaction_id'],
        ];
    }

    private static function bindingDigest(array $scope,array $binding):string
    {
        $orderedScope=$scope;
        ksort($orderedScope);
        $orderedBinding=$binding;
        ksort($orderedBinding);
        return hash('sha256',json_encode(['v'=>1,'scope'=>$orderedScope,'binding'=>$orderedBinding],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    }
}
