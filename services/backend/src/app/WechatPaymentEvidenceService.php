<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Offline authenticated callback evidence only. Never changes order, stock or payment state. */
final class WechatPaymentEvidenceService
{
    private static function q(PDO $db,string $sql,array $args):\PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    public static function record(PDO $db,string $serial,string $timestamp,string $nonce,string $body,string $signature,array $trustedKeys,int $now,int $maxSkew,string $apiV3Key,string $configuredMchid,string $configuredAppid,?callable $authorize=null):array
    {
        if($db->inTransaction())throw new \LogicException('Service owns transaction');
        if($authorize===null)throw new DomainException('PAYMENT_DISABLED');
        $decoded=WechatPaymentCallbackDecoder::decode($serial,$timestamp,$nonce,$body,$signature,$trustedKeys,$now,$maxSkew,$apiV3Key);
        $p=$decoded['resource'];
        if(!preg_match('/^[0-9]{1,32}$/D',$configuredMchid)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$configuredAppid)||($p->mchid??null)!==$configuredMchid||($p->appid??null)!==$configuredAppid||!is_string($p->out_trade_no??null)||!preg_match('/^[A-Za-z0-9_*-]{6,32}$/D',$p->out_trade_no))throw new DomainException('CALLBACK_IDENTITY_MISMATCH');
        $db->beginTransaction();
        try{
            $binding=self::q($db,'SELECT merchant_id,order_id,payment_intent_id,appid,mchid,out_trade_no,requested_amount,currency_code FROM payment_dispatch_bindings WHERE mchid=? AND out_trade_no=?',[$configuredMchid,$p->out_trade_no])->fetch(PDO::FETCH_ASSOC);
            if(!$binding)throw new DomainException('CALLBACK_BINDING_NOT_FOUND');
            $scope=[$binding['merchant_id'],$binding['order_id'],$binding['payment_intent_id']];
            // Same order-before-intent lock order as dispatch. Binding itself is insert-only.
            $order=self::q($db,'SELECT id FROM orders WHERE merchant_id=? AND id=? FOR UPDATE',array_slice($scope,0,2))->fetchColumn();
            $intent=self::q($db,'SELECT state,payment_channel,requested_amount,currency_code FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',$scope)->fetch(PDO::FETCH_ASSOC);
            if(!$order||!$intent||$intent['requested_amount']!==$binding['requested_amount']||$intent['currency_code']!==$binding['currency_code']||$binding['appid']!==$configuredAppid)throw new DomainException('INVALID_CALLBACK_BINDING');
            if($authorize(['action'=>'payment_callback_evidence','merchant_id'=>(string)$scope[0],'order_id'=>(string)$scope[1],'intent_id'=>(string)$scope[2],'mchid'=>$configuredMchid,'appid'=>$configuredAppid,'requested_amount'=>$binding['requested_amount'],'currency_code'=>$binding['currency_code']])!==true)throw new DomainException('FORBIDDEN');
            $matched=WechatPaymentCallbackMatcher::match($serial,$timestamp,$nonce,$body,$signature,$trustedKeys,$now,$maxSkew,$apiV3Key,array_merge($binding,['state'=>$intent['state'],'payment_channel'=>$intent['payment_channel']]));
            $old=self::q($db,'SELECT event_id,provider_reference,evidence_sha256,amount_minor,currency_code FROM wechat_callback_evidence WHERE merchant_id=? AND order_id=? AND payment_intent_id=? FOR UPDATE',$scope)->fetch(PDO::FETCH_ASSOC);
            if($old){
                if($old['event_id']!==$matched['event_id']||$old['provider_reference']!==$matched['provider_reference']||$old['evidence_sha256']!==$matched['evidence_sha256']||(string)$old['amount_minor']!==(string)$matched['amount_minor']||$old['currency_code']!==$matched['currency_code'])throw new DomainException('CALLBACK_REQUIRES_RECONCILIATION');
            }else{
                self::q($db,'INSERT INTO wechat_callback_evidence(merchant_id,order_id,payment_intent_id,event_id,provider_reference,evidence_sha256,amount_minor,currency_code,mchid) VALUES(?,?,?,?,?,?,?,?,?)',array_merge($scope,[$matched['event_id'],$matched['provider_reference'],$matched['evidence_sha256'],$matched['amount_minor'],$matched['currency_code'],$configuredMchid]));
            }
            $db->commit();
            return ['intent_id'=>(string)$scope[2],'evidence_recorded'=>true,'replayed'=>(bool)$old,'payment_state'=>'not_confirmed'];
        }catch(\Throwable $e){
            if($db->inTransaction())$db->rollBack();
            if($e instanceof \PDOException&&$e->getCode()==='23000')throw new DomainException('CALLBACK_REQUIRES_RECONCILIATION');
            throw $e;
        }
    }
}
