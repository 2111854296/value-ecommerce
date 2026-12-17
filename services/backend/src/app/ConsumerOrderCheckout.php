<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Internal V2 checkout candidate. No public route or payment.
 * The caller must supply a trusted server-side authenticator that resolves the
 * current buyer in the same transaction, and an explicit authorization policy.
 * Never pass a request-provided callable or treat a client buyer ID as identity.
 */
final class ConsumerOrderCheckout
{
    private static function gate(?callable $authenticate,?callable $authorize,string $action,array $resource): callable
    {
        if($authenticate===null||$authorize===null)throw new DomainException('CHECKOUT_DISABLED');
        return static function(PDO $db,int $merchant,int $buyer,int $actor)use($authenticate,$authorize,$action,$resource):bool{
            return $actor===$buyer&&$authenticate($db)===(string)$buyer
                &&$authorize(['merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'action'=>$action]+$resource)===true;
        };
    }
    /** Immutable saved order projection, independent of current catalog price/name.
     * Authorization is evaluated before returning any order data.
     */
    public static function snapshot(PDO $db,int $merchant,int $buyer,string $public,?callable $authenticate=null,?callable $authorize=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if (min($merchant,$buyer)<1||!preg_match('/^[a-f0-9]{32}$/D',$public)) throw new DomainException('INVALID_ORDER');
        $gate=self::gate($authenticate,$authorize,'snapshot',['order_public_id'=>$public]);
        $db->beginTransaction();
        try {
            $s=$db->prepare('SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE');$s->execute([$merchant]);
            if (!$s->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            $s=$db->prepare('SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE');$s->execute([$buyer]);
            if (!$s->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if (!$gate($db,$merchant,$buyer,$buyer)) throw new DomainException('FORBIDDEN');
            $s=$db->prepare('SELECT id,public_id,store_id,status,total_amount FROM orders WHERE merchant_id=? AND buyer_id=? AND public_id=? FOR UPDATE');
            $s->execute([$merchant,$buyer,$public]);$o=$s->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('ORDER_NOT_FOUND');
            $s=$db->prepare('SELECT sku_id,sku_name_snapshot,quantity,unit_price,product_name_snapshot,sku_code_snapshot,spec_label_snapshot,line_amount FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY sku_id FOR UPDATE');
            $s->execute([$merchant,$o['id']]);$items=[];$total=0;
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $line) {
                $price=(string)$line['unit_price'];$qty=(int)$line['quantity'];
                if ($qty<1||$qty>1000||!preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D',$price,$m)) throw new DomainException('INVALID_ORDER_ITEM');
                $cents=((int)$m[1]*100+(int)$m[2])*$qty;$total+=$cents;
                if ($total>99999999999999) throw new DomainException('AMOUNT_OVERFLOW');
                $lineAmount=intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
                if ($line['line_amount']!==null&&(string)$line['line_amount']!==$lineAmount) throw new DomainException('ORDER_AMOUNT_MISMATCH');
                $items[]=['sku_id'=>(string)$line['sku_id'],'product_name'=>$line['product_name_snapshot']??$line['sku_name_snapshot'],'sku_code'=>$line['sku_code_snapshot'],'spec_label'=>$line['spec_label_snapshot'],'quantity'=>$qty,'unit_price'=>$price,'line_amount'=>$lineAmount];
            }
            if (!$items) throw new DomainException('EMPTY_ORDER');
            $amount=intdiv($total,100).'.'.str_pad((string)($total%100),2,'0',STR_PAD_LEFT);
            if ($amount!==(string)$o['total_amount']) throw new DomainException('ORDER_AMOUNT_MISMATCH');
            $result=['public_id'=>$o['public_id'],'merchant_id'=>(string)$merchant,'store_id'=>(string)$o['store_id'],'status'=>$o['status'],'merchandise_subtotal'=>$amount,'items'=>$items];
            // Delivery PII requires a separate affirmative resource-level grant.
            $deliveryGate=self::gate($authenticate,$authorize,'delivery_snapshot',['order_public_id'=>$public]);
            if ($deliveryGate($db,$merchant,$buyer,$buyer)) {
                $s=$db->prepare('SELECT recipient_name,recipient_phone,country_code,province_name,city_name,district_name,street_address,postal_code FROM order_delivery_snapshots WHERE merchant_id=? AND order_id=? FOR UPDATE');
                $s->execute([$merchant,$o['id']]);$delivery=$s->fetch(PDO::FETCH_ASSOC);
                $result['delivery_address']=$delivery===false?null:$delivery;
            }
            $db->commit();return $result;
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
    public static function quote(PDO $db,int $merchant,int $buyer,int $store,array $items,?callable $authenticate=null,?callable $authorize=null,?int $address=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if (min($merchant,$buyer,$store)<1) throw new DomainException('INVALID_DRAFT');
        $gate=self::gate($authenticate,$authorize,'quote',['store_id'=>(string)$store,'items'=>$items]+($address===null?[]:['address_id'=>(string)$address]));
        $db->beginTransaction();
        try {
            $s=$db->prepare('SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE');$s->execute([$merchant]);
            if (!$s->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            $s=$db->prepare('SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE');$s->execute([$buyer]);
            if (!$s->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if (!$gate($db,$merchant,$buyer,$buyer)) throw new DomainException('FORBIDDEN');
            $s=$db->prepare('SELECT id FROM stores WHERE merchant_id=? AND id=? AND status=1 FOR UPDATE');$s->execute([$merchant,$store]);
            if (!$s->fetchColumn()) throw new DomainException('INVALID_STORE');
            $result=OrderDraftService::quoteLocked($db,$merchant,$buyer,$store,$items,[ConsumerCatalogRead::class,'offer'],$address);
            $db->commit();return $result;
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
    public static function createConfirmed(PDO $db,int $merchant,int $buyer,int $store,string $key,array $items,string $quoteFingerprint,?callable $authenticate=null,?callable $authorize=null,?int $address=null): array
    {
        return OrderDraftService::create($db,$merchant,$buyer,$buyer,$store,$key,$items,[ConsumerCatalogRead::class,'offer'],self::gate($authenticate,$authorize,'create',['store_id'=>(string)$store,'items'=>$items,'idempotency_key'=>$key,'quote_fingerprint'=>$quoteFingerprint]+($address===null?[]:['address_id'=>(string)$address])),$quoteFingerprint,$address);
    }
    public static function create(PDO $db,int $merchant,int $buyer,int $store,string $key,array $items,?callable $authenticate=null,?callable $authorize=null):array
    {
        return OrderDraftService::create($db,$merchant,$buyer,$buyer,$store,$key,$items,[ConsumerCatalogRead::class,'offer'],self::gate($authenticate,$authorize,'create',['store_id'=>(string)$store,'items'=>$items,'idempotency_key'=>$key]));
    }
    public static function transition(PDO $db,int $merchant,int $buyer,string $public,string $action,string $key,?int $expiresAt=null,?callable $authenticate=null,?callable $authorize=null):array
    {
        if(!in_array($action,['reserve','cancel'],true))throw new DomainException('INVALID_TRANSITION');
        $gate=self::gate($authenticate,$authorize,$action,[
            'order_public_id'=>$public,'idempotency_key'=>$key,'expires_at'=>$expiresAt
        ]);
        if ($action==='cancel') {
            // OrderStockService invokes this hook after locking the order and before releasing stock.
            $gate=static function(PDO $db,int $merchant,int $buyer,int $actor)use($gate,$public):bool {
                if (!$gate($db,$merchant,$buyer,$actor)) return false;
                $query=$db->prepare('SELECT p.order_id,p.id,p.state,p.provider_reference,p.verified_at
                    FROM orders o JOIN order_payment_intents p ON p.merchant_id=o.merchant_id AND p.order_id=o.id
                    WHERE o.merchant_id=? AND o.buyer_id=? AND o.public_id=? ORDER BY p.id FOR UPDATE');
                $query->execute([$merchant,$buyer,$public]);
                foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $intent) {
                    if ($intent['state']!=='internal_closed' || $intent['provider_reference']!==null || $intent['verified_at']!==null) {
                        throw new DomainException('PAYMENT_REQUIRES_RECONCILIATION');
                    }
                    foreach (['payment_observation_events','payment_dispatch_bindings','wechat_callback_evidence'] as $table) {
                        $proof=$db->prepare("SELECT payment_intent_id FROM $table
                            WHERE merchant_id=? AND order_id=? AND payment_intent_id=? LIMIT 1 FOR UPDATE");
                        $proof->execute([$merchant,$intent['order_id'],$intent['id']]);
                        if ($proof->fetchColumn()!==false) throw new DomainException('PAYMENT_REQUIRES_RECONCILIATION');
                    }
                }
                return true;
            };
        }
        return OrderStockService::transition($db,$merchant,$buyer,$public,$action,$key,$expiresAt,
            [ConsumerCatalogRead::class,'offer'],$gate);
    }
}
