<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/**
 * Internal draft service, not a public HTTP route.
 * Caller must establish merchant, buyer and actor authorization before invoking.
 * A draft checks stock, never reserves or decrements it and never executes payment.
 */
final class OrderDraftService
{
    private const MAX_CENTS=99999999999999;
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $stmt=$db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }

    private static function cents(string $price): int
    {
        if (!preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D',$price,$m)) throw new DomainException('INVALID_PRICE');
        return (int)$m[1]*100+(int)$m[2];
    }

    private static function lines(array $items): array
    {
        if (!array_is_list($items)||count($items)<1||count($items)>50) throw new DomainException('INVALID_DRAFT');
        $lines=[];
        foreach ($items as $item) {
            if (!is_array($item)||count($item)!==2||!is_int($item['sku_id']??null)||!is_int($item['quantity']??null)
                || $item['sku_id']<1 || $item['quantity']<1 || $item['quantity']>1000 || isset($lines[$item['sku_id']]))
                throw new DomainException('INVALID_ITEM');
            $lines[$item['sku_id']]=$item['quantity'];
        }
        ksort($lines,SORT_NUMERIC);
        return $lines;
    }

    /** Address must belong to the authenticated buyer. No client-supplied PII. */
    public static function addressLocked(PDO $db,int $buyer,int $address): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if ($address<1) throw new DomainException('INVALID_ADDRESS');
        $row=self::q($db,'SELECT recipient_name,recipient_phone,country_code,province_name,city_name,district_name,street_address,postal_code FROM user_addresses WHERE user_id=? AND id=? AND archived_at IS NULL FOR UPDATE',[$buyer,$address])->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('ADDRESS_NOT_FOUND');
        foreach (['recipient_name','recipient_phone','street_address'] as $field) {
            if (trim((string)$row[$field])==='') throw new DomainException('INVALID_ADDRESS');
        }
        return $row;
    }

    /** Merchandise subtotal only; no freight, promotion or payment claim. */
    public static function quoteLocked(PDO $db,int $merchant,int $buyer,int $store,array $items,callable $eligible,?int $address=null): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        $lines=self::lines($items);$total=0;$quoted=[];
        foreach ($lines as $sku=>$qty) {
            $offer=$eligible($db,(string)$sku,(string)$store);
            if (!is_array($offer)||($offer['merchant_id']??null)!==(string)$merchant) throw new DomainException('SKU_UNAVAILABLE');
            if ((int)$offer['available_quantity']<$qty) throw new DomainException('INSUFFICIENT_STOCK');
            $unit=self::cents((string)$offer['price']);$total+=$unit*$qty;
            if ($total>self::MAX_CENTS) throw new DomainException('AMOUNT_OVERFLOW');
            $quoted[]=['sku_id'=>(string)$sku,'quantity'=>$qty,'unit_price'=>self::money($unit),'line_amount'=>self::money($unit*$qty),'product_name'=>$offer['name'],'spec_label'=>$offer['spec_label']];
        }
        $amount=self::money($total);
        $fingerprint=hash('sha256',json_encode(['merchandise-quote-v1',(string)$merchant,(string)$buyer,(string)$store,$quoted,$amount],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $result=['merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'store_id'=>(string)$store,'items'=>$quoted,'merchandise_subtotal'=>$amount,'quote_fingerprint'=>$fingerprint];
        if ($address!==null) {
            $delivery=self::addressLocked($db,$buyer,$address);
            $result['address_id']=(string)$address;
            $result['delivery_address']=$delivery;
            $result['quote_fingerprint']=hash('sha256',json_encode(['delivery-quote-v1',$fingerprint,(string)$address,$delivery],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        }
        return $result;
    }

    public static function create(PDO $db,int $merchant,int $buyer,int $actor,int $store,string $key,array $items,?callable $eligible=null,?callable $authorize=null,?string $confirmedQuote=null,?int $address=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if (min($merchant,$buyer,$actor,$store)<1 || !preg_match('/^[a-z0-9_-]{1,80}$/D',$key)) throw new DomainException('INVALID_DRAFT');
        $lines=self::lines($items);
        if ($confirmedQuote!==null && ($eligible===null||!preg_match('/\A[0-9a-f]{64}\z/D',$confirmedQuote))) throw new DomainException('INVALID_DRAFT');
        $hash=hash('sha256',json_encode($confirmedQuote===null?[$store,$actor,$lines]:[$store,$actor,$lines,$confirmedQuote],JSON_THROW_ON_ERROR));
        if ($address!==null) {
            if ($address<1||$confirmedQuote===null||$authorize===null) throw new DomainException('INVALID_ADDRESS');
            $hash=hash('sha256',json_encode(['delivery-draft-v1',$hash,(string)$address],JSON_THROW_ON_ERROR));
        }
        $db->beginTransaction();
        try {
            // Serialize draft creation per merchant; future high-throughput reservation needs separate review.
            if (!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn())
                throw new DomainException('INVALID_MERCHANT');
            if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$buyer])->fetchColumn()
                || !self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn())
                throw new DomainException('INVALID_ACCOUNT');
            if ($authorize!==null && $authorize($db,$merchant,$buyer,$actor)!==true) throw new DomainException('FORBIDDEN');
            $existing=self::q($db,'SELECT public_id,status,total_amount,request_hash FROM orders WHERE merchant_id=? AND buyer_id=? AND idempotency_key=? FOR UPDATE',[$merchant,$buyer,$key])->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if (!is_string($existing['request_hash'])||!hash_equals($existing['request_hash'],$hash))
                    throw new DomainException('IDEMPOTENCY_CONFLICT');
                $db->commit();
                unset($existing['request_hash']);
                return $existing+['replayed'=>true];
            }
            if (!self::q($db,'SELECT id FROM stores WHERE merchant_id=? AND id=? AND status=1 FOR UPDATE',[$merchant,$store])->fetchColumn())
                throw new DomainException('INVALID_STORE');
            if ($confirmedQuote!==null) {
                $quote=self::quoteLocked($db,$merchant,$buyer,$store,$items,$eligible,$address);
                if (!hash_equals($quote['quote_fingerprint'],$confirmedQuote)) throw new DomainException('QUOTE_CHANGED');
            }
            $public=bin2hex(random_bytes(16));
            self::q($db,"INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,request_hash,status,total_amount) VALUES (?,?,?,?,?,?,'draft',0)",[$merchant,$store,$buyer,$public,$key,$hash]);
            $order=(int)$db->lastInsertId();
            if ($address!==null) {
                $delivery=$quote['delivery_address'];
                self::q($db,'INSERT INTO order_delivery_snapshots(merchant_id,order_id,recipient_name,recipient_phone,country_code,province_name,city_name,district_name,street_address,postal_code) VALUES (?,?,?,?,?,?,?,?,?,?)',[$merchant,$order,...array_values($delivery)]);
            }
            $total=0;
            foreach ($lines as $sku=>$qty) {
                $row=self::q($db,'SELECT s.price,p.name,p.status,i.quantity,i.reserved_quantity FROM product_skus s JOIN products p ON p.merchant_id=s.merchant_id AND p.id=s.product_id JOIN inventory i ON i.merchant_id=s.merchant_id AND i.sku_id=s.id WHERE s.merchant_id=? AND s.id=? AND i.store_id=? FOR UPDATE',[$merchant,$sku,$store])->fetch(PDO::FETCH_ASSOC);
                if (!$row||(int)$row['status']!==1) throw new DomainException('SKU_UNAVAILABLE');
                if ((int)$row['quantity']-(int)$row['reserved_quantity']<$qty) throw new DomainException('INSUFFICIENT_STOCK');
                if ($eligible!==null) {
                    $offer=$eligible($db,(string)$sku,(string)$store);
                    if (!is_array($offer)||($offer['merchant_id']??null)!==(string)$merchant) throw new DomainException('SKU_UNAVAILABLE');
                    if ((int)$offer['available_quantity']<$qty) throw new DomainException('INSUFFICIENT_STOCK');
                    if ($offer['price']!==(string)$row['price']) throw new DomainException('PRICE_CHANGED');
                }
                $unit=self::cents((string)$row['price']);
                $total+=$unit*$qty;
                if ($total>self::MAX_CENTS) throw new DomainException('AMOUNT_OVERFLOW');
                if ($eligible!==null) {
                    $skuMeta=self::q($db,'SELECT sku_code,spec_label FROM product_skus WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$sku])->fetch(PDO::FETCH_ASSOC);
                    if (!$skuMeta) throw new DomainException('SKU_UNAVAILABLE');
                    self::q($db,'INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,product_name_snapshot,sku_code_snapshot,spec_label_snapshot,line_amount,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$merchant,$order,$sku,$row['name'],$qty,self::money($unit),$row['name'],$skuMeta['sku_code'],$skuMeta['spec_label'],self::money($unit*$qty)]);
                } else {
                    self::q($db,'INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price) VALUES (?,?,?,?,?,?)',[$merchant,$order,$sku,$row['name'],$qty,self::money($unit)]);
                }
            }
            $amount=self::money($total);
            self::q($db,'UPDATE orders SET total_amount=? WHERE id=? AND merchant_id=?',[$amount,$order,$merchant]);
            self::q($db,"INSERT INTO order_status_events(merchant_id,order_id,actor_user_id,event_key,from_status,to_status) VALUES (?,?,?,'draft-created',NULL,'draft')",[$merchant,$order,$actor]);
            $db->commit();
            return ['public_id'=>$public,'status'=>'draft','total_amount'=>$amount,'replayed'=>false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
