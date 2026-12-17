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
    public static function claimDispatch(PDO $db,int $merchant,int $buyer,string $public,string $intentId,?callable $authenticate=null,?callable $authorize=null,?array $wechatBinding=null):array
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
            self::validatedAmount($db,$merchant,$o,true);
            $all=self::q($db,'SELECT id FROM order_payment_intents WHERE merchant_id=? AND order_id=? ORDER BY id FOR UPDATE',[$merchant,$o['id']])->fetchAll(PDO::FETCH_COLUMN);
            if (count($all)!==1||(string)$all[0]!==$intentId) throw new DomainException('PAYMENT_INTENT_EXISTS');
            // The server supplies the identity only after explicit channel and amount authorization.
            // Persist the binding in the same transaction as the uncertainty marker.
            if ($p['payment_channel']==='wechat') {
                if ($wechatBinding===null||count($wechatBinding)!==3||!is_string($wechatBinding['appid']??null)||!is_string($wechatBinding['mchid']??null)||!is_string($wechatBinding['out_trade_no']??null)
                    ||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$wechatBinding['appid'])
                    ||!preg_match('/^[0-9]{1,32}$/D',$wechatBinding['mchid'])
                    ||!preg_match('/^[A-Za-z0-9_*-]{6,32}$/D',$wechatBinding['out_trade_no'])
                    ||$p['currency_code']!=='CNY') throw new DomainException('INVALID_DISPATCH_BINDING');
                if ($authorize(['action'=>'payment_intent_bind_wechat','merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'intent_id'=>$intentId,'requested_amount'=>$p['requested_amount'],'currency_code'=>$p['currency_code'],'appid'=>$wechatBinding['appid'],'mchid'=>$wechatBinding['mchid'],'out_trade_no'=>$wechatBinding['out_trade_no']])!==true) throw new DomainException('FORBIDDEN');
                self::q($db,'INSERT INTO payment_dispatch_bindings(merchant_id,order_id,payment_intent_id,appid,mchid,out_trade_no,requested_amount,currency_code) VALUES(?,?,?,?,?,?,?,?)',[$merchant,$o['id'],$intentId,$wechatBinding['appid'],$wechatBinding['mchid'],$wechatBinding['out_trade_no'],$p['requested_amount'],$p['currency_code']]);
            } elseif ($wechatBinding!==null) {
                throw new DomainException('INVALID_DISPATCH_BINDING');
            }
            // Binding and lock waits may outlive the reservation. Guard the write itself.
            $claimed=self::q($db,"UPDATE order_payment_intents p
                JOIN orders o ON o.merchant_id=p.merchant_id AND o.id=p.order_id
                SET p.state='dispatch_pending',p.updated_at=UTC_TIMESTAMP()
                WHERE p.merchant_id=? AND p.order_id=? AND p.id=? AND p.state='draft'
                  AND o.status='reserved'
                  AND (o.reservation_expires_at IS NULL OR o.reservation_expires_at>UTC_TIMESTAMP())",
                [$merchant,$o['id'],$intentId]);
            if ($claimed->rowCount()!==1) throw new DomainException('INVALID_STATE');
            $db->commit();
            return ['intent_id'=>$intentId,'order_public_id'=>$public,'state'=>'dispatch_pending'];
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
    /** Validate locked persisted lines and reservations before create or dispatch. */
    /** Internal consistency check only. Never use this snapshot as authorization to settle. */
    public static function inspectWechatConfirmation(PDO $db,int $merchant,int $buyer,string $public,string $intentId,?callable $authorize=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if (!$authorize) throw new DomainException('PAYMENT_DISABLED');
        if ($merchant<1 || $buyer<1 || !preg_match('/^[1-9][0-9]{0,19}$/D',$intentId)) {
            throw new DomainException('INVALID_SCOPE');
        }
        $scope=['action'=>'payment_confirmation_inspect','merchant_id'=>(string)$merchant,
            'buyer_id'=>(string)$buyer,'order_public_id'=>$public,'intent_id'=>$intentId];
        if ($authorize($scope)!==true) throw new DomainException('FORBIDDEN');

        $db->beginTransaction();
        try {
            $order=self::q($db,'SELECT id,public_id,store_id,status,request_hash,total_amount,reservation_expires_at
                FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE',
                [$merchant,$buyer,$public])->fetch(PDO::FETCH_ASSOC);
            if (!$order || $order['public_id']!==$public || $order['status']!=='reserved' || !is_string($order['request_hash'])) {
                throw new DomainException('INVALID_STATE');
            }
            $ids=[$merchant,$order['id'],$intentId];
            $intent=self::q($db,'SELECT id,payer_user_id,state,payment_channel,requested_amount,currency_code,provider_reference,verified_at
                FROM order_payment_intents WHERE merchant_id=? AND order_id=? AND id=? FOR UPDATE',$ids)->fetch(PDO::FETCH_ASSOC);
            if (!$intent || (string)$intent['id']!==$intentId || (string)$intent['payer_user_id']!==(string)$buyer
                || $intent['state']!=='dispatch_pending' || $intent['payment_channel']!=='wechat'
                || $intent['currency_code']!=='CNY' || $intent['provider_reference']!==null || $intent['verified_at']!==null) {
                throw new DomainException('INVALID_STATE');
            }
            $amount=self::validatedAmount($db,$merchant,$order,true);
            $binding=self::q($db,'SELECT mchid,appid,requested_amount,currency_code FROM payment_dispatch_bindings
                WHERE merchant_id=? AND order_id=? AND payment_intent_id=? FOR UPDATE',$ids)->fetch(PDO::FETCH_ASSOC);
            $proof=self::q($db,'SELECT mchid,amount_minor,currency_code,provider_reference,evidence_sha256 FROM wechat_callback_evidence
                WHERE merchant_id=? AND order_id=? AND payment_intent_id=? FOR UPDATE',$ids)->fetch(PDO::FETCH_ASSOC);
            if (!$binding || !$proof || $proof['mchid']!==$binding['mchid'] || !$proof['provider_reference']
                || !$proof['evidence_sha256'] || $binding['currency_code']!=='CNY' || $proof['currency_code']!=='CNY'
                || $intent['requested_amount']!==$amount || $binding['requested_amount']!==$amount
                || (string)$proof['amount_minor']!==ltrim(str_replace('.','',$amount),'0')) {
                throw new DomainException('CALLBACK_REQUIRES_RECONCILIATION');
            }
            if ($authorize(array_merge($scope,['action'=>'payment_confirmation_check_binding',
                'appid'=>$binding['appid'],'mchid'=>$binding['mchid'],'requested_amount'=>$amount,'currency_code'=>'CNY']))!==true) {
                throw new DomainException('FORBIDDEN');
            }
            if ($order['reservation_expires_at']!==null && strtotime($order['reservation_expires_at'].' UTC')<=time()) {
                throw new DomainException('INVALID_STATE');
            }
            $db->commit();
            return ['intent_id'=>$intentId,'evidence_consistent'=>true,'payment_state'=>'not_confirmed'];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Lock all stock rows before the first consistent read of active reservations.
     * Reserve and release both update these same rows in SKU order.
     */
    private static function inspectStockCoverage(PDO $db,int $merchant,array $order,array $lines):void
    {
        $stock=[];
        foreach ($lines as $line) {
            $key=[$merchant,$order['store_id'],$line['sku_id']];
            $row=self::q($db,'SELECT quantity,reserved_quantity FROM inventory
                WHERE merchant_id=? AND store_id=? AND sku_id=? FOR UPDATE',$key)->fetch(PDO::FETCH_ASSOC);
            if (!$row || (int)$row['reserved_quantity']<(int)$line['quantity']
                || (int)$row['quantity']<(int)$row['reserved_quantity']) {
                throw new DomainException('INVENTORY_REQUIRES_RECONCILIATION');
            }
            $stock[$line['sku_id']]=(int)$row['reserved_quantity'];
        }
        // Other sources can reserve stock too. Only enforce a lower bound here.
        $marks=implode(',',array_fill(0,count($stock),'?'));
        $active=self::q($db,"SELECT sku_id,SUM(quantity) AS units FROM order_stock_reservations
            WHERE merchant_id=? AND store_id=? AND released_at IS NULL AND sku_id IN ($marks)
            GROUP BY sku_id",array_merge([$merchant,$order['store_id']],array_keys($stock)))->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($stock as $sku=>$reserved) {
            if (!isset($active[$sku]) || (int)$active[$sku]>$reserved) {
                throw new DomainException('INVENTORY_REQUIRES_RECONCILIATION');
            }
        }
    }

    private static function validatedAmount(PDO $db,int $merchant,array $o,bool $inspectStock=false):string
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
            if ($inspectStock) self::inspectStockCoverage($db,$merchant,$o,$lines);
            return $amount;
    }
    private static function amount(int $cents):string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
}
