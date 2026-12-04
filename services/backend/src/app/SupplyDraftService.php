<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/** Internal draft service. Trusted caller authenticates actor; current merchant-owner
 * membership is checked here. No HTTP write route, external requests or real procurement.
 */
final class SupplyDraftService
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    private static function key(string $key,int $max=80):void
    {
        if(strlen($key)>$max||!preg_match('/^[A-Za-z0-9_-]+$/D',$key))throw new DomainException('INVALID_KEY');
    }
    private static function tx(PDO $db,int $actor,int $merchant,callable $fn):array
    {
        if($db->inTransaction())throw new \LogicException('Service owns transaction');
        if($actor<1||$merchant<1)throw new DomainException('INVALID_REQUEST');
        $db->beginTransaction();
        try{
            if(!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn())throw new DomainException('INVALID_MERCHANT');
            if(!self::q($db,"SELECT u.id FROM users u JOIN merchant_members mm ON mm.user_id=u.id JOIN roles r ON r.id=mm.role_id WHERE u.id=? AND u.status=1 AND mm.merchant_id=? AND r.scope='merchant' AND r.code='merchant-owner' FOR UPDATE",[$actor,$merchant])->fetchColumn())throw new DomainException('FORBIDDEN');
            $result=$fn();$db->commit();return $result;
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    private static function supplier(PDO $db,int $merchant,int $id):array
    {
        if($id<1)throw new DomainException('INVALID_REQUEST');
        $r=self::q($db,'SELECT * FROM supply_suppliers WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$id])->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new DomainException('SUPPLIER_NOT_FOUND');
        return $r;
    }
    private static function active(array $r):void
    {
        if($r['state']!=='draft')throw new DomainException('INVALID_STATE');
    }
    private static function match(array $row,array $expected):void
    {
        foreach($expected as $k=>$v)if((string)$row[$k]!== (string)$v)throw new DomainException('IDEMPOTENCY_CONFLICT');
    }
    private static function event(PDO $db,int $actor,int $merchant,int $supplier,string $op,string $key):void
    {
        self::q($db,'INSERT INTO supply_audit_events(merchant_id,supplier_id,actor_user_id,operation,event_key) VALUES (?,?,?,?,?)',[$merchant,$supplier,$actor,$op,$key]);
    }
    public static function create(PDO $db,int $actor,int $merchant,string $key,string $name):array
    {
        self::key($key);
        if($name===''||trim($name)!==$name||!mb_check_encoding($name,'UTF-8')||mb_strlen($name,'UTF-8')>160||preg_match('/[\x00-\x1f\x7f]/',$name))throw new DomainException('INVALID_NAME');
        return self::tx($db,$actor,$merchant,function()use($db,$actor,$merchant,$key,$name){
            $r=self::q($db,'SELECT * FROM supply_suppliers WHERE merchant_id=? AND supplier_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            if($r){self::match($r,['actor_user_id'=>$actor,'name'=>$name]);return ['id'=>(string)$r['id'],'state'=>$r['state'],'replayed'=>true];}
            self::q($db,'INSERT INTO supply_suppliers(merchant_id,actor_user_id,supplier_key,name) VALUES (?,?,?,?)',[$merchant,$actor,$key,$name]);
            $id=$db->lastInsertId();self::event($db,$actor,$merchant,(int)$id,'supplier_create',$key);
            return ['id'=>$id,'state'=>'draft','replayed'=>false];
        });
    }
    public static function map(PDO $db,int $actor,int $merchant,int $supplier,int $sku,string $external):array
    {
        self::key($external,128);
        if($sku<1)throw new DomainException('INVALID_REQUEST');
        return self::tx($db,$actor,$merchant,function()use($db,$actor,$merchant,$supplier,$sku,$external){
            self::active(self::supplier($db,$merchant,$supplier));
            if(!self::q($db,'SELECT id FROM product_skus WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$sku])->fetchColumn())throw new DomainException('SKU_NOT_FOUND');
            $r=self::q($db,'SELECT * FROM supply_sku_mappings WHERE merchant_id=? AND supplier_id=? AND external_sku_key=? FOR UPDATE',[$merchant,$supplier,$external])->fetch(PDO::FETCH_ASSOC);
            if($r){self::match($r,['actor_user_id'=>$actor,'sku_id'=>$sku]);return ['id'=>(string)$r['id'],'replayed'=>true];}
            self::q($db,'INSERT INTO supply_sku_mappings(merchant_id,supplier_id,sku_id,actor_user_id,external_sku_key) VALUES (?,?,?,?,?)',[$merchant,$supplier,$sku,$actor,$external]);
            $id=$db->lastInsertId();self::event($db,$actor,$merchant,$supplier,'sku_map',$external);
            return ['id'=>$id,'replayed'=>false];
        });
    }
    public static function sync(PDO $db,int $actor,int $merchant,int $supplier,string $key,string $hash):array
    {
        self::key($key);
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new DomainException('INVALID_HASH');
        return self::tx($db,$actor,$merchant,function()use($db,$actor,$merchant,$supplier,$key,$hash){
            self::active(self::supplier($db,$merchant,$supplier));
            $r=self::q($db,'SELECT * FROM supply_sync_drafts WHERE merchant_id=? AND supplier_id=? AND request_key=? FOR UPDATE',[$merchant,$supplier,$key])->fetch(PDO::FETCH_ASSOC);
            if($r){self::match($r,['actor_user_id'=>$actor,'input_hash'=>$hash]);return ['id'=>(string)$r['id'],'state'=>$r['state'],'replayed'=>true];}
            self::q($db,'INSERT INTO supply_sync_drafts(merchant_id,supplier_id,actor_user_id,request_key,input_hash) VALUES (?,?,?,?,?)',[$merchant,$supplier,$actor,$key,$hash]);
            $id=$db->lastInsertId();self::event($db,$actor,$merchant,$supplier,'sync_draft',$key);
            return ['id'=>$id,'state'=>'draft','replayed'=>false];
        });
    }
    public static function disable(PDO $db,int $actor,int $merchant,int $supplier,string $key):array
    {
        self::key($key);
        return self::tx($db,$actor,$merchant,function()use($db,$actor,$merchant,$supplier,$key){
            $r=self::supplier($db,$merchant,$supplier);
            $e=self::q($db,"SELECT * FROM supply_audit_events WHERE merchant_id=? AND supplier_id=? AND operation='supplier_disable' AND event_key=? FOR UPDATE",[$merchant,$supplier,$key])->fetch(PDO::FETCH_ASSOC);
            if($e){self::match($e,['actor_user_id'=>$actor]);return ['id'=>(string)$supplier,'state'=>$r['state'],'replayed'=>true];}
            self::active($r);
            self::q($db,"UPDATE supply_suppliers SET state='disabled' WHERE merchant_id=? AND id=?",[$merchant,$supplier]);
            self::event($db,$actor,$merchant,$supplier,'supplier_disable',$key);
            return ['id'=>(string)$supplier,'state'=>'disabled','replayed'=>false];
        });
    }
}
