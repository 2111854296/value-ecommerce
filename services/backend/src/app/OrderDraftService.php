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

    public static function create(PDO $db,int $merchant,int $buyer,int $actor,int $store,string $key,array $items,?callable $eligible=null,?callable $authorize=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if (min($merchant,$buyer,$actor,$store)<1 || !preg_match('/^[a-z0-9_-]{1,80}$/D',$key) ||
            !array_is_list($items) || count($items)<1 || count($items)>50) throw new DomainException('INVALID_DRAFT');
        $lines=[];
        foreach ($items as $item) {
            if (!is_array($item)||count($item)!==2||!is_int($item['sku_id']??null)||!is_int($item['quantity']??null)
                || $item['sku_id']<1 || $item['quantity']<1 || $item['quantity']>1000 || isset($lines[$item['sku_id']]))
                throw new DomainException('INVALID_ITEM');
            $lines[$item['sku_id']]=$item['quantity'];
        }
        ksort($lines,SORT_NUMERIC);
        $hash=hash('sha256',json_encode([$store,$actor,$lines],JSON_THROW_ON_ERROR));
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
            $public=bin2hex(random_bytes(16));
            self::q($db,"INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,request_hash,status,total_amount) VALUES (?,?,?,?,?,?,'draft',0)",[$merchant,$store,$buyer,$public,$key,$hash]);
            $order=(int)$db->lastInsertId();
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
                self::q($db,'INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price) VALUES (?,?,?,?,?,?)',[$merchant,$order,$sku,$row['name'],$qty,self::money($unit)]);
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
