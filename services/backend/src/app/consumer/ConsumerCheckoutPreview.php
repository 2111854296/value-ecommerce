<?php
declare(strict_types=1);
namespace app\consumer;

use app\ConsumerCatalogRead;
use PDO;
use DomainException;

/** Read-only candidate; caller owns transaction and verifies consumer session.
 * No delivery promise, currency assumption, order, reservation or monetary write.
 */
final class ConsumerCheckoutPreview
{
    private static function q(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function money(int $cents): string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }
    public static function preview(PDO $db,string $actor,string $address,string $sessionKey,?string $expected=null): array
    {
        if (!$db->inTransaction() || PHP_INT_SIZE<8) throw new \LogicException('Transaction and 64-bit integers required');
        if (!self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn())
            throw new DomainException('FORBIDDEN');
        $a=self::q($db,'SELECT recipient_name,recipient_phone,province_name,city_name,district_name,street_address,country_code,postal_code FROM user_addresses WHERE user_id=? AND id=? AND archived_at IS NULL FOR UPDATE',[$actor,$address])->fetch(PDO::FETCH_ASSOC);
        if (!$a) throw new DomainException('NOT_FOUND');
        foreach (array_slice($a,0,6) as $field) {
            if (!is_string($field)||trim($field)==='') throw new DomainException('ADDRESS_INCOMPLETE');
        }
        // Align technical maximum with the existing A draft service, not a sales rule.
        $rows=self::q($db,'SELECT CAST(id AS CHAR) AS id,CAST(merchant_id AS CHAR) AS merchant_id,CAST(store_id AS CHAR) AS store_id,CAST(sku_id AS CHAR) AS sku_id,quantity FROM shopping_cart_items WHERE user_id=? AND selected=1 ORDER BY sku_id,id LIMIT 51 FOR UPDATE',[$actor])->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) throw new DomainException('EMPTY_SELECTION');
        if (count($rows)>50) throw new DomainException('SELECTION_LIMIT');
        $merchant=$rows[0]['merchant_id'];$store=$rows[0]['store_id'];$lines=[];$total=0;
        foreach ($rows as $r) {
            if ($r['merchant_id']!==$merchant||$r['store_id']!==$store) throw new DomainException('MULTI_STORE_UNSUPPORTED');
            $qty=(int)$r['quantity'];
            if ($qty<1||$qty>1000) throw new DomainException('INVALID_QUANTITY');
            $offer=ConsumerCatalogRead::offer($db,$r['sku_id'],$store);
            if (!$offer||$offer['merchant_id']!==$merchant) throw new DomainException('SKU_UNAVAILABLE');
            if ($qty>(int)$offer['available_quantity']) throw new DomainException('INSUFFICIENT_STOCK');
            $price=$offer['price'];
            if (!is_string($price)||!preg_match('/\A([0-9]{1,12})\.([0-9]{2})\z/D',$price,$m)) throw new DomainException('INVALID_PRICE');
            // 50 * 1000 * (10^14-1) cents is below signed 64-bit capacity.
            $line=((int)$m[1]*100+(int)$m[2])*$qty;
            $total+=$line;
            $lines[]=['cart_item_id'=>$r['id'],'sku_id'=>$r['sku_id'],'product_id'=>$offer['product_id'],
                'name'=>$offer['name'],'spec_label'=>$offer['spec_label'],'quantity'=>$qty,'unit_price'=>$price,'line_amount'=>self::money($line)];
        }
        $result=['address_id'=>$address,'store_id'=>$store,'merchant_id'=>$merchant,'merchant_public_id'=>$offer['merchant_public_id'],
            'items'=>$lines,'goods_amount'=>self::money($total),'shipping_amount'=>null,'discount_amount'=>null,
            'voucher_amount'=>null,'payable_amount'=>null,'delivery_status'=>'unverified','status'=>'subtotal_only','can_create_order'=>false];
        // Non-authorizing change detector; no secret or address details are returned.
        $result['snapshot_token']=hash_hmac('sha256',json_encode(['checkout-v2',$actor,$a,$result],JSON_THROW_ON_ERROR),$sessionKey);
        if ($expected!==null&&!hash_equals($result['snapshot_token'],$expected)) throw new DomainException('CHECKOUT_CHANGED');
        return $result;
    }
}
