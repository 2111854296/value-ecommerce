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
            $amount=self::validatedAmount($db,$merchant,$o);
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
    /** Close only an unsent internal draft. This is not a provider close operation. */
    public static function closeUnsent(PDO $db,int $merchant,int $buyer,string $public,string $intentId,?callable $authenticate=null,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null) throw new DomainException('PAYMENT_DISABLED');
        if (min($merchant,$buyer)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$intentId)) throw new DomainException('INVALID_PAYMENT_INTENT');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$buyer])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$buyer||$authorize(['action'=>'payment_intent_close_unsent','merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'intent_id'=>$intentId])!==true) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,status,request_hash FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',[$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            if (!is_string($o['request_hash'])) throw new DomainException('INVALID_STATE');
            $p=self::q($db,'SELECT id,state,provider_reference,verified_at FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND payer_user_id=? AND id=? FOR UPDATE',[$merchant,$o['id'],$buyer,$intentId])->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new DomainException('PAYMENT_INTENT_NOT_FOUND');
            if ($p['provider_reference']!==null||$p['verified_at']!==null||self::q($db,'SELECT id FROM payment_observation_events WHERE merchant_id=? AND order_id=? AND payment_intent_id=? LIMIT 1 FOR UPDATE',[$merchant,$o['id'],$intentId])->fetchColumn()!==false) throw new DomainException('PAYMENT_REQUIRES_RECONCILIATION');
            $replayed=$p['state']==='internal_closed';
            if (!$replayed) {
                if ($o['status']!=='reserved'||$p['state']!=='draft') throw new DomainException('INVALID_STATE');
                self::q($db,"UPDATE order_payment_intents SET state='internal_closed',updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=?",[$merchant,$o['id'],$intentId]);
            }
            $db->commit();
            return ['intent_id'=>$intentId,'order_public_id'=>$public,'state'=>'internal_closed','replayed'=>$replayed];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Persist uncertainty before any external send. Never calls a provider.
     * A repeated claim is rejected: the caller must reconcile rather than resend.
     */
    public static function claimDispatch(PDO $db,int $merchant,int $buyer,string $public,string $intentId,?callable $authenticate=null,?callable $authorize=null,?callable $resolveBinding=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authenticate===null||$authorize===null) throw new DomainException('PAYMENT_DISABLED');
        if (min($merchant,$buyer)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$intentId)) throw new DomainException('INVALID_PAYMENT_INTENT');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$buyer])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if ($authenticate($db)!==(string)$buyer) throw new DomainException('FORBIDDEN');
            $o=self::q($db,'SELECT id,store_id,status,request_hash,total_amount,reservation_expires_at FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',[$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $p=self::q($db,'SELECT id,state,provider_reference,verified_at,requested_amount,currency_code,payment_channel FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND payer_user_id=? AND id=? FOR UPDATE',[$merchant,$o['id'],$buyer,$intentId])->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new DomainException('PAYMENT_INTENT_NOT_FOUND');
            if ($authorize(['action'=>'payment_intent_claim_dispatch','merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'intent_id'=>$intentId,'requested_amount'=>$p['requested_amount'],'currency_code'=>$p['currency_code'],'payment_channel'=>$p['payment_channel']])!==true) throw new DomainException('FORBIDDEN');
            if ($p['state']==='dispatch_pending'||$p['provider_reference']!==null||$p['verified_at']!==null||self::q($db,'SELECT id FROM payment_observation_events WHERE merchant_id=? AND order_id=? AND payment_intent_id=? LIMIT 1 FOR UPDATE',[$merchant,$o['id'],$intentId])->fetchColumn()!==false) throw new DomainException('PAYMENT_REQUIRES_RECONCILIATION');
            if ($p['state']!=='draft'||$o['status']!=='reserved'||!is_string($o['request_hash'])||($o['reservation_expires_at']!==null&&strtotime($o['reservation_expires_at'].' UTC')<=time())) throw new DomainException('INVALID_STATE');
            if ($p['requested_amount']!==$o['total_amount']||!preg_match('/^[A-Z]{3}$/D',(string)$p['currency_code'])||!preg_match('/^[a-z][a-z0-9_-]{0,31}$/D',(string)$p['payment_channel'])||$p['requested_amount']==='0.00') throw new DomainException('INVALID_PAYMENT_INTENT');
            self::validatedAmount($db,$merchant,$o);
            $all=self::q($db,'SELECT id FROM order_payment_intents WHERE merchant_id=? AND order_id=? ORDER BY id FOR UPDATE',[$merchant,$o['id']])->fetchAll(PDO::FETCH_COLUMN);
            if (count($all)!==1||(string)$all[0]!==$intentId) throw new DomainException('PAYMENT_INTENT_EXISTS');
            // Optional offline binding: persist immutable, non-secret channel identity in the same transaction.
            // Only a trusted server resolver may supply this; no provider request is made.
            $binding=null;
            if ($resolveBinding!==null) {
                $scope=['merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'intent_id'=>$intentId,'requested_amount'=>$p['requested_amount'],'currency_code'=>$p['currency_code'],'payment_channel'=>$p['payment_channel']];
                $binding=$resolveBinding($scope);
                if (!is_array($binding)||$p['payment_channel']!=='wechat'||$p['currency_code']!=='CNY'
                    ||!is_string($binding['appid']??null)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$binding['appid'])
                    ||!is_string($binding['mchid']??null)||!preg_match('/^[0-9]{1,32}$/D',$binding['mchid'])
                    ||!is_string($binding['out_trade_no']??null)||!preg_match('/^[A-Za-z0-9_*-]{6,32}$/D',$binding['out_trade_no']))
                    throw new DomainException('INVALID_CALLBACK_BINDING');
                $binding=['appid'=>$binding['appid'],'mchid'=>$binding['mchid'],'out_trade_no'=>$binding['out_trade_no']];
                // Existing observation schema stores only a commitment, never credentials or raw payload.
                $digest=self::bindingDigest($scope,$binding);
                self::q($db,"INSERT INTO payment_observation_events(merchant_id,order_id,payment_intent_id,event_key,source_kind,reported_state,reported_amount,currency_code,evidence_sha256,observed_at) VALUES(?,?,?,'dispatch_binding_v1','internal_binding','dispatch_pending',?,?,?,UTC_TIMESTAMP())",[$merchant,$o['id'],$intentId,$p['requested_amount'],$p['currency_code'],$digest]);
            }
            self::q($db,"UPDATE order_payment_intents SET state='dispatch_pending',updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=?",[$merchant,$o['id'],$intentId]);
            $db->commit();
            return ['intent_id'=>$intentId,'order_public_id'=>$public,'state'=>'dispatch_pending','merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'requested_amount'=>$p['requested_amount'],'currency_code'=>$p['currency_code'],'payment_channel'=>$p['payment_channel']];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
    /** Verify raw callback against locked dispatch commitment, persist observation exactly once.
     * Internal evidence only: does not acknowledge HTTP, mark paid, or mutate stock.
     * Resolver and authorization must be supplied by trusted server code, never request fields.
     */
    public static function observeWechat(PDO $db,int $merchant,int $buyer,string $public,string $intentId,string $serial,string $timestamp,string $nonce,string $body,string $signature,array $trustedKeys,int $now,int $maxSkew,string $apiV3Key,?callable $authorize=null,?callable $resolveBinding=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authorize===null||$resolveBinding===null) throw new DomainException('PAYMENT_DISABLED');
        if (min($merchant,$buyer)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$intentId)) throw new DomainException('INVALID_PAYMENT_INTENT');
        $db->beginTransaction();
        try {
            // Same lock ordering as dispatch, including inactive accounts for reconciliation.
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$buyer])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            $o=self::q($db,'SELECT id,store_id,status,request_hash,total_amount FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',[$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $p=self::q($db,'SELECT state,provider_reference,verified_at,requested_amount,currency_code,payment_channel FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND payer_user_id=? AND id=? FOR UPDATE',[$merchant,$o['id'],$buyer,$intentId])->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new DomainException('PAYMENT_INTENT_NOT_FOUND');
            $scope=['merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'intent_id'=>$intentId,'requested_amount'=>$p['requested_amount'],'currency_code'=>$p['currency_code'],'payment_channel'=>$p['payment_channel']];
            if ($authorize(['action'=>'payment_intent_observe_wechat']+$scope)!==true) throw new DomainException('FORBIDDEN');
            if ($p['state']!=='dispatch_pending'||$o['status']!=='reserved'||!is_string($o['request_hash'])||$p['provider_reference']!==null||$p['verified_at']!==null) throw new DomainException('INVALID_STATE');
            if (self::validatedAmount($db,$merchant,$o)!==$p['requested_amount']) throw new DomainException('ORDER_AMOUNT_MISMATCH');
            $binding=$resolveBinding($scope);
            if (!is_array($binding)) throw new DomainException('INVALID_CALLBACK_BINDING');
            foreach (['appid','mchid','out_trade_no'] as $field) if (!is_string($binding[$field]??null)) throw new DomainException('INVALID_CALLBACK_BINDING');
            $binding=['appid'=>$binding['appid'],'mchid'=>$binding['mchid'],'out_trade_no'=>$binding['out_trade_no']];
            $commitment=self::q($db,"SELECT evidence_sha256,reported_amount,currency_code FROM payment_observation_events WHERE merchant_id=? AND order_id=? AND payment_intent_id=? AND event_key='dispatch_binding_v1' AND source_kind='internal_binding' AND reported_state='dispatch_pending' AND verified_at IS NULL FOR UPDATE",[$merchant,$o['id'],$intentId])->fetch(PDO::FETCH_ASSOC);
            if (!$commitment||$commitment['reported_amount']!==$p['requested_amount']||$commitment['currency_code']!==$p['currency_code']||!hash_equals($commitment['evidence_sha256'],self::bindingDigest($scope,$binding))) throw new DomainException('CALLBACK_BINDING_MISMATCH');
            $matched=WechatPaymentCallbackMatcher::match($serial,$timestamp,$nonce,$body,$signature,$trustedKeys,$now,$maxSkew,$apiV3Key,$binding+$scope+['state'=>$p['state']]);
            $eventKey='wx_event_'.hash('sha256',$matched['event_id']);
            // Persist both notification and transaction commitments; a different notification for
            // the same transaction is conservatively held for reconciliation, not applied again.
            $transactionKey='wx_tx_'.hash('sha256',$matched['provider_reference']);
            $rows=self::q($db,"SELECT event_key,evidence_sha256,reported_amount,currency_code FROM payment_observation_events WHERE merchant_id=? AND order_id=? AND payment_intent_id=? AND source_kind='wechat_callback' FOR UPDATE",[$merchant,$o['id'],$intentId])->fetchAll(PDO::FETCH_ASSOC);
            $replayed=false;
            if ($rows) {
                $byKey=array_column($rows,null,'event_key');
                if (count($rows)!==2||!isset($byKey[$eventKey],$byKey[$transactionKey])) throw new DomainException('PAYMENT_REQUIRES_RECONCILIATION');
                foreach ($byKey as $row) if (!hash_equals($row['evidence_sha256'],$matched['evidence_sha256'])||$row['reported_amount']!==$p['requested_amount']||$row['currency_code']!==$p['currency_code']) throw new DomainException('CALLBACK_EVENT_CONFLICT');
                $replayed=true;
            } else {
                foreach ([$eventKey,$transactionKey] as $key) self::q($db,"INSERT INTO payment_observation_events(merchant_id,order_id,payment_intent_id,event_key,source_kind,reported_state,reported_amount,currency_code,evidence_sha256,observed_at,verified_at) VALUES(?,?,?,?,'wechat_callback','success_observed',?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())",[$merchant,$o['id'],$intentId,$key,$p['requested_amount'],$p['currency_code'],$matched['evidence_sha256']]);
            }
            $db->commit();
            return ['intent_id'=>$intentId,'state'=>'dispatch_pending','observation'=>'success_observed','replayed'=>$replayed];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Read-only recovery of persisted, authenticated payment evidence.
     * No timeout implies failure or permits resend. No stock or financial state is changed.
     */
    public static function recoveryStatus(PDO $db,int $merchant,int $buyer,string $public,string $intentId,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authorize===null) throw new DomainException('PAYMENT_DISABLED');
        if (min($merchant,$buyer)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$intentId)) throw new DomainException('INVALID_PAYMENT_INTENT');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$buyer])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            $o=self::q($db,'SELECT id,status,total_amount,request_hash FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',[$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $p=self::q($db,'SELECT state,provider_reference,verified_at,requested_amount,currency_code,payment_channel FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND payer_user_id=? AND id=? FOR UPDATE',[$merchant,$o['id'],$buyer,$intentId])->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new DomainException('PAYMENT_INTENT_NOT_FOUND');
            if ($authorize(['action'=>'payment_intent_recovery_status','merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'intent_id'=>$intentId])!==true) throw new DomainException('FORBIDDEN');
            $rows=self::q($db,'SELECT event_key,source_kind,reported_state,reported_amount,currency_code,evidence_sha256,verified_at FROM payment_observation_events WHERE merchant_id=? AND order_id=? AND payment_intent_id=? ORDER BY event_key FOR UPDATE',[$merchant,$o['id'],$intentId])->fetchAll(PDO::FETCH_ASSOC);
            $result='manual_reconciliation';
            if ($o['status']==='reserved'&&is_string($o['request_hash'])&&$o['total_amount']===$p['requested_amount']&&$p['provider_reference']===null&&$p['verified_at']===null) {
                if ($p['state']==='draft'&&!$rows) $result='unsent_draft';
                if ($p['state']==='internal_closed'&&!$rows) $result='closed_unsent';
                if ($p['state']==='dispatch_pending') {
                    $binding=null;$event=null;$tx=null;$valid=true;
                    foreach ($rows as $r) {
                        if ($r['reported_amount']!==$p['requested_amount']||$r['currency_code']!==$p['currency_code']||!is_string($r['evidence_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$r['evidence_sha256'])) {$valid=false;break;}
                        if ($r['event_key']==='dispatch_binding_v1'&&$r['source_kind']==='internal_binding'&&$r['reported_state']==='dispatch_pending'&&$r['verified_at']===null) $binding=$r;
                        elseif ($r['source_kind']==='wechat_callback'&&$r['reported_state']==='success_observed'&&$r['verified_at']!==null) {
                            if (preg_match('/^wx_event_[a-f0-9]{64}$/D',$r['event_key'])) $event=$r;
                            elseif (preg_match('/^wx_tx_[a-f0-9]{64}$/D',$r['event_key'])) $tx=$r;
                            else $valid=false;
                        } else $valid=false;
                    }
                    if ($valid&&$binding&&$p['payment_channel']==='wechat'&&$p['currency_code']==='CNY') {
                        if (count($rows)===1) $result='provider_query_required';
                        elseif (count($rows)===3&&$event&&$tx&&hash_equals($event['evidence_sha256'],$tx['evidence_sha256'])) $result='verified_observation_pending_application';
                    }
                }
            }
            $db->commit();
            return ['intent_id'=>$intentId,'order_status'=>$o['status'],'payment_state'=>$p['state'],'recovery_status'=>$result,'may_resend'=>false];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Internal, explicitly authorized application of authenticated payment evidence.
     * Global provider transaction ownership is a mandatory external atomic gate.
     * Gate must use this PDO transaction and reject another intent's claim.
     * No provider call, rewards, settlement, or external HTTP acknowledgment.
     */
    public static function applyObservedWechat(PDO $db,int $merchant,int $buyer,string $public,string $intentId,string $reference,?callable $authorize=null,?callable $claimProviderTransaction=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if ($authorize===null||$claimProviderTransaction===null) throw new DomainException('PAYMENT_DISABLED');
        if (min($merchant,$buyer)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)||!preg_match('/^[1-9][0-9]{0,19}$/D',$intentId)||!preg_match('/^[0-9]{1,64}$/D',$reference)) throw new DomainException('INVALID_PAYMENT_INTENT');
        $db->beginTransaction();
        try {
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? FOR UPDATE',[$buyer])->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            $o=self::q($db,'SELECT id,store_id,status,total_amount,request_hash FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',[$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $p=self::q($db,'SELECT state,provider_reference,verified_at,requested_amount,currency_code,payment_channel FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND payer_user_id=? AND id=? FOR UPDATE',[$merchant,$o['id'],$buyer,$intentId])->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new DomainException('PAYMENT_INTENT_NOT_FOUND');
            $scope=['merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'intent_id'=>$intentId,'requested_amount'=>$p['requested_amount'],'currency_code'=>$p['currency_code'],'payment_channel'=>$p['payment_channel'],'provider_reference'=>$reference];
            if ($authorize(['action'=>'payment_intent_apply_observed']+$scope)!==true) throw new DomainException('FORBIDDEN');
            if (!is_string($o['request_hash'])||$p['payment_channel']!=='wechat'||$p['currency_code']!=='CNY'||$p['requested_amount']!==$o['total_amount']) throw new DomainException('INVALID_STATE');
            $rows=self::q($db,'SELECT event_key,source_kind,reported_state,reported_amount,currency_code,evidence_sha256,verified_at FROM payment_observation_events WHERE merchant_id=? AND order_id=? AND payment_intent_id=? FOR UPDATE',[$merchant,$o['id'],$intentId])->fetchAll(PDO::FETCH_ASSOC);
            $binding=null;$event=null;$tx=null;
            foreach ($rows as $r) {
                if ($r['reported_amount']!==$p['requested_amount']||$r['currency_code']!==$p['currency_code']||!is_string($r['evidence_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$r['evidence_sha256'])) throw new DomainException('PAYMENT_REQUIRES_RECONCILIATION');
                if ($r['event_key']==='dispatch_binding_v1'&&$r['source_kind']==='internal_binding'&&$r['reported_state']==='dispatch_pending'&&$r['verified_at']===null) $binding=$r;
                elseif ($r['source_kind']==='wechat_callback'&&$r['reported_state']==='success_observed'&&$r['verified_at']!==null) {
                    if (preg_match('/^wx_event_[a-f0-9]{64}$/D',$r['event_key'])) $event=$r;
                    elseif ($r['event_key']==='wx_tx_'.hash('sha256',$reference)) $tx=$r;
                }
            }
            if (count($rows)!==3||!$binding||!$event||!$tx||!hash_equals($event['evidence_sha256'],$tx['evidence_sha256'])) throw new DomainException('PAYMENT_REQUIRES_RECONCILIATION');
            $replayed=$p['state']==='verified_paid'&&$p['provider_reference']===$reference&&$p['verified_at']!==null&&$o['status']==='paid';
            if (!$replayed&&($p['state']!=='dispatch_pending'||$p['provider_reference']!==null||$p['verified_at']!==null||$o['status']!=='reserved')) throw new DomainException('INVALID_STATE');
            if (!self::claimGlobalWechatReference($db,$scope)||$claimProviderTransaction($db,$scope)!==true||!$db->inTransaction()) throw new DomainException('PAYMENT_REQUIRES_RECONCILIATION');
            if (!$replayed) {
                self::validatedAmount($db,$merchant,$o);
                $reservations=self::q($db,'SELECT store_id,sku_id,quantity FROM order_stock_reservations WHERE merchant_id=? AND order_id=? ORDER BY sku_id FOR UPDATE',[$merchant,$o['id']])->fetchAll(PDO::FETCH_ASSOC);
                foreach ($reservations as $r) {
                    $qty=(int)$r['quantity'];
                    $st=self::q($db,'UPDATE inventory SET quantity=quantity-?,reserved_quantity=reserved_quantity-? WHERE merchant_id=? AND store_id=? AND sku_id=? AND quantity>=reserved_quantity AND reserved_quantity>=?',[$qty,$qty,$merchant,$r['store_id'],$r['sku_id'],$qty]);
                    if ($st->rowCount()!==1) throw new DomainException('RESERVATION_INCONSISTENT');
                    self::q($db,'UPDATE order_stock_reservations SET released_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND sku_id=?',[$merchant,$o['id'],$r['sku_id']]);
                }
                self::q($db,"UPDATE order_payment_intents SET state='verified_paid',provider_reference=?,verified_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=?",[$reference,$merchant,$o['id'],$intentId]);
                self::q($db,"UPDATE orders SET status='paid' WHERE merchant_id=? AND id=?",[$merchant,$o['id']]);
                self::q($db,"INSERT INTO order_status_events(merchant_id,order_id,actor_user_id,event_key,from_status,to_status) VALUES(?,?,?,'payment-verified','reserved','paid')",[$merchant,$o['id'],$buyer]);
            }
            $db->commit();
            return ['intent_id'=>$intentId,'state'=>'verified_paid','order_status'=>'paid','replayed'=>$replayed];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }

    /** Require a database-enforced global provider reference constraint.
     * Installation is an explicit additive migration, never performed at runtime.
     * The unique index serializes conflicting cross-tenant transactions even when
     * merchant locks differ. Legacy conflicts block migration rather than being erased.
     */
    public static function claimGlobalWechatReference(PDO $db,array $scope):bool
    {
        if (!$db->inTransaction()||($scope['payment_channel']??null)!=='wechat'||!is_string($scope['provider_reference']??null)||!preg_match('/^[0-9]{1,64}$/D',$scope['provider_reference'])||!is_string($scope['intent_id']??null)) return false;
        $index=self::q($db,"SELECT COLUMN_NAME,NON_UNIQUE,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='order_payment_intents' AND INDEX_NAME='uq_payment_provider_global' ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
        if (array_column($index,'COLUMN_NAME')!==['payment_channel','provider_reference']) return false;
        foreach ($index as $column) if ((int)$column['NON_UNIQUE']!==0||$column['SUB_PART']!==null) return false;
        $owner=self::q($db,"SELECT id FROM order_payment_intents WHERE payment_channel='wechat' AND provider_reference=? FOR UPDATE",[$scope['provider_reference']])->fetchColumn();
        return $owner===false||(string)$owner===$scope['intent_id'];
    }

    /** Versioned, deterministic commitment; caller must retain trusted identity separately.
     * The digest is not a credential, signature or proof of provider success.
     */
    private static function bindingDigest(array $scope,array $binding):string
    {
        return hash('sha256',json_encode(['v'=>1,'scope'=>$scope,'binding'=>$binding],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    }

    /** Validate locked persisted lines and reservations before create or dispatch. */
    private static function validatedAmount(PDO $db,int $merchant,array $o):string
    {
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
            return $amount;
    }
    private static function amount(int $cents):string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
}
