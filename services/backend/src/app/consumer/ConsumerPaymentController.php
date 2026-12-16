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
        return self::unavailable();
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
