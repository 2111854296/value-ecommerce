<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/** Payment is unavailable until A provides an approved payment contract. */
final class ConsumerPaymentController
{
    private static function unavailable(): Response
    {
        return json(['code' => 'CAPABILITY_DISABLED', 'message' => 'CAPABILITY_DISABLED'], 503)
            ->header(['Cache-Control' => 'no-store']);
    }

    public static function preview(Request $request): Response
    {
        if(getenv('CONSUMER_PAYMENT_STATUS_ENABLED')!=='1')return self::unavailable();
        $error=static fn(string $code,int $status):Response=>json(['code'=>$code,'message'=>$code],$status)->header(['Cache-Control'=>'no-store']);
        $ctx=ConsumerAuthService::consumerContext($request);
        if($ctx instanceof Response)return $ctx;
        $query=$request->get(false);
        if(!is_array($query)||count($query)!==1||!is_string($query['order_public_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$query['order_public_id']))return $error('INVALID_REQUEST',422);
        $db=$ctx['db'];$buyer=(string)$ctx['session']['user_id'];
        try{
            $q=$db->prepare('SELECT CAST(merchant_id AS CHAR) FROM orders WHERE public_id=? AND buyer_id=? AND request_hash IS NOT NULL');
            $q->execute([$query['order_public_id'],$buyer]);$merchant=$q->fetchColumn();
            if($merchant===false)return $error('NOT_FOUND',404);
            $policy=static fn(array $scope):bool=>getenv('CONSUMER_PAYMENT_STATUS_ENABLED')==='1'&&$scope['action']==='snapshot'&&$scope['merchant_id']===(string)$merchant&&$scope['buyer_id']===$buyer&&$scope['order_public_id']===$query['order_public_id'];
            $snapshot=\app\ConsumerOrderCheckout::snapshot($db,(int)$merchant,(int)$buyer,$query['order_public_id'],ConsumerAuthService::checkoutAuthenticator($request,$buyer),$policy);
            return json(['data'=>['order_public_id'=>$snapshot['public_id'],'order_status'=>$snapshot['status'],'merchandise_subtotal'=>$snapshot['merchandise_subtotal'],'shipping_amount'=>null,'discount_amount'=>null,'voucher_amount'=>null,'payable_amount'=>null,'available_methods'=>[],'can_pay'=>false]])->header(['Cache-Control'=>'no-store']);
        }catch(\DomainException $e){
            return match($e->getMessage()){
                'FORBIDDEN','INVALID_ACCOUNT'=>$error('UNAUTHENTICATED',401),
                'ORDER_NOT_FOUND','INVALID_MERCHANT'=>$error('NOT_FOUND',404),
                'ORDER_AMOUNT_MISMATCH','INVALID_ORDER_ITEM','EMPTY_ORDER','AMOUNT_OVERFLOW'=>$error('PAYMENT_REQUIRES_RECONCILIATION',409),
                default=>$error('SERVICE_UNAVAILABLE',503)
            };
        }catch(\Throwable){return $error('SERVICE_UNAVAILABLE',503);}
    }

    public static function selectMethod(Request $request): Response
    {
        return self::unavailable();
    }

    public static function result(Request $request): Response
    {
        if (getenv('CONSUMER_PAYMENT_STATUS_ENABLED') !== '1') return self::unavailable();
        $error=static fn(string $code,int $status):Response=>json(['code'=>$code,'message'=>$code],$status)->header(['Cache-Control'=>'no-store']);
        $ctx=ConsumerAuthService::consumerContext($request);
        if($ctx instanceof Response)return $ctx;
        $query=$request->get(false);
        if(!is_array($query)||count($query)!==1||!is_string($query['order_public_id']??null)||!preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})$/D',$query['order_public_id']))return $error('INVALID_REQUEST',422);
        $db=$ctx['db'];$buyer=(string)$ctx['session']['user_id'];
        try{
            $db->beginTransaction();
            if(!ConsumerAuthService::recheckConsumerSession($db,$request,$buyer)){
                $db->rollBack();return $error('UNAUTHENTICATED',401);
            }
            $q=$db->prepare('SELECT id,merchant_id FROM orders WHERE buyer_id=? AND public_id=? LIMIT 1');
            $q->execute([$buyer,$query['order_public_id']]);$o=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$o){$db->rollBack();return $error('NOT_FOUND',404);}
            $q=$db->prepare('SELECT CAST(id AS CHAR) AS intent_id,state,currency_code FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND payer_user_id=? ORDER BY id LIMIT 2');
            $q->execute([$o['merchant_id'],$o['id'],$buyer]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
            $db->commit();
            // Local state only; never infer receipt or payable amount from an intent.
            $data=['order_public_id'=>$query['order_public_id'],'payment_state'=>'not_confirmed','intent_state'=>null,'intent_id'=>null,'currency_code'=>null,'can_pay'=>false,'payable_amount'=>null];
            if(count($rows)===1){
                $row=$rows[0];$data['intent_id']=$row['intent_id'];$data['currency_code']=$row['currency_code'];
                $data['intent_state']=in_array($row['state'],['draft','internal_closed','dispatch_pending'],true)?$row['state']:'requires_reconciliation';
            }elseif(count($rows)>1){$data['intent_state']='requires_reconciliation';}
            return json(['data'=>$data])->header(['Cache-Control'=>'no-store']);
        }catch(\Throwable){
            if($db->inTransaction())$db->rollBack();
            return $error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function attempt(Request $request): Response
    {
        return self::unavailable();
    }
}
