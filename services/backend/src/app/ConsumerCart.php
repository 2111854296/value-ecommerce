<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;
use LogicException;

/** Trusted consumer caller supplies actor from verified session; caller owns transaction.
 * No reservation, order, payment, currency inference or checkout price guarantee.
 */
final class ConsumerCart
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function id(string $id): string
    {
        if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))throw new InvalidArgumentException('INVALID_REQUEST');
        return $id;
    }
    private static function actor(PDO $db,string $actor): void
    {
        if(!$db->inTransaction())throw new LogicException('Transaction required');
        if(self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[self::id($actor)])->fetchColumn()===false)throw new DomainException('FORBIDDEN');
    }
    private static function owned(PDO $db,string $actor,string $id): array
    {
        $r=self::q($db,'SELECT CAST(id AS CHAR) AS id,CAST(merchant_id AS CHAR) AS merchant_id,CAST(store_id AS CHAR) AS store_id,CAST(sku_id AS CHAR) AS sku_id,quantity,selected FROM shopping_cart_items WHERE user_id=? AND id=? FOR UPDATE',[$actor,self::id($id)])->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new DomainException('NOT_FOUND');
        return $r;
    }
    private static function project(PDO $db,array $row): array
    {
        $offer=ConsumerCatalogRead::offer($db,$row['sku_id'],$row['store_id']);
        if($offer!==null&&$offer['merchant_id']!==$row['merchant_id'])$offer=null;
        $qty=(int)$row['quantity'];
        return ['id'=>$row['id'],'sku_id'=>$row['sku_id'],'store_id'=>$row['store_id'],'quantity'=>$qty,'selected'=>(int)$row['selected']===1,
            'available'=>$offer!==null&&$qty>=1&&$qty<=(int)$offer['available_quantity'],
            'product_id'=>$offer['product_id']??null,'merchant_public_id'=>$offer['merchant_public_id']??null,
            'name'=>$offer['name']??null,'spec_label'=>$offer['spec_label']??null,'price'=>$offer['price']??null];
    }
    public static function list(PDO $db,string $actor,int $page=1,int $size=20): array
    {
        self::actor($db,$actor);
        if($page<1||$page>10000||$size<1||$size>100)throw new InvalidArgumentException('INVALID_REQUEST');
        $total=(string)self::q($db,'SELECT COUNT(*) FROM shopping_cart_items WHERE user_id=?',[$actor])->fetchColumn();
        $rows=self::q($db,'SELECT CAST(id AS CHAR) AS id,CAST(merchant_id AS CHAR) AS merchant_id,CAST(store_id AS CHAR) AS store_id,CAST(sku_id AS CHAR) AS sku_id,quantity,selected FROM shopping_cart_items WHERE user_id=? ORDER BY id DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size),[$actor])->fetchAll(PDO::FETCH_ASSOC);
        return ['items'=>array_map(static fn($r)=>self::project($db,$r),$rows),'total'=>$total,'page'=>$page,'page_size'=>$size];
    }
    private static function quantity(int $qty): void
    {
        if($qty<1||$qty>1000)throw new InvalidArgumentException('INVALID_REQUEST');
    }
    private static function requireOffer(PDO $db,string $sku,string $store,int $qty): array
    {
        self::quantity($qty);
        $o=ConsumerCatalogRead::offer($db,self::id($sku),self::id($store));
        if(!$o)throw new DomainException('SKU_UNAVAILABLE');
        if($qty>(int)$o['available_quantity'])throw new DomainException('INSUFFICIENT_STOCK');
        return $o;
    }
    // Absolute desired quantity, not additive retry; duplicate key preserves ID.
    public static function put(PDO $db,string $actor,string $sku,string $store,int $qty,bool $selected=true): array
    {
        self::actor($db,$actor);$o=self::requireOffer($db,$sku,$store,$qty);
        self::q($db,'INSERT INTO shopping_cart_items(user_id,merchant_id,store_id,sku_id,quantity,selected) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE quantity=VALUES(quantity),selected=VALUES(selected),updated_at=UTC_TIMESTAMP()',[$actor,$o['merchant_id'],$store,$sku,$qty,(int)$selected]);
        $id=self::q($db,'SELECT CAST(id AS CHAR) FROM shopping_cart_items WHERE user_id=? AND merchant_id=? AND store_id=? AND sku_id=?',[$actor,$o['merchant_id'],$store,$sku])->fetchColumn();
        return self::project($db,self::owned($db,$actor,$id));
    }
    public static function update(PDO $db,string $actor,string $id,?int $qty,?bool $selected): array
    {
        self::actor($db,$actor);$r=self::owned($db,$actor,$id);
        if($qty===null&&$selected===null)throw new InvalidArgumentException('INVALID_REQUEST');
        $q=$qty??(int)$r['quantity'];$s=$selected??((int)$r['selected']===1);
        if($qty!==null||$selected===true)self::requireOffer($db,$r['sku_id'],$r['store_id'],$q);
        self::q($db,'UPDATE shopping_cart_items SET quantity=?,selected=?,updated_at=UTC_TIMESTAMP() WHERE user_id=? AND id=?',[$q,(int)$s,$actor,$id]);
        return self::project($db,self::owned($db,$actor,$id));
    }
    public static function remove(PDO $db,string $actor,string $id): void
    {
        self::actor($db,$actor);self::owned($db,$actor,$id);
        self::q($db,'DELETE FROM shopping_cart_items WHERE user_id=? AND id=?',[$actor,$id]);
    }

    public static function selectBatch(PDO $db,string $actor,?string $store,bool $selected): array
    {
        self::actor($db,$actor);
        $where='user_id=?';$args=[$actor];
        if($store!==null){$where.=' AND store_id=?';$args[]=self::id($store);}
        $rows=self::q($db,'SELECT CAST(id AS CHAR) AS id,CAST(sku_id AS CHAR) AS sku_id,CAST(store_id AS CHAR) AS store_id,quantity FROM shopping_cart_items WHERE '.$where.' ORDER BY id FOR UPDATE',$args)->fetchAll(PDO::FETCH_ASSOC);
        if($selected)foreach($rows as $row)self::requireOffer($db,$row['sku_id'],$row['store_id'],(int)$row['quantity']);
        self::q($db,'UPDATE shopping_cart_items SET selected=?,updated_at=UTC_TIMESTAMP() WHERE '.$where,[(int)$selected,...$args]);
        return ['matched_count'=>(string)count($rows),'selected'=>$selected];
    }
    public static function removeSelected(PDO $db,string $actor): array
    {
        self::actor($db,$actor);
        $q=self::q($db,'DELETE FROM shopping_cart_items WHERE user_id=? AND selected=1',[$actor]);
        return ['deleted_count'=>(string)$q->rowCount()];
    }
}
