<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

// Internal creation candidate. Keep the original new-product draft history
// immutable; link its resulting product separately. Never set sale status,
// inventory, cost, approval state or other unconfirmed business defaults.
final class CatalogProductCreation
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function fail(string $code): never {throw new DomainException($code);}
    private static function id(string $v): void
    {
        if (!preg_match('/\A[1-9][0-9]{0,19}\z/D',$v)||strlen($v)===20&&strcmp($v,'18446744073709551615')>0) self::fail('INVALID_REQUEST');
    }
    private static function hash(array $v): string
    {
        return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    private static function canonical(mixed $v): mixed
    {
        if (!is_array($v)) return $v;
        if (!array_is_list($v)) ksort($v,SORT_STRING);
        foreach ($v as &$x) $x=self::canonical($x);
        unset($x);
        return $v;
    }
    private static function load(PDO $db,string $merchant,string $draft,string $revision): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        foreach ([$merchant,$draft,$revision] as $v) self::id($v);
        $m=self::q($db,'SELECT public_id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn();
        if ($m===false) self::fail('NOT_FOUND');
        $d=self::q($db,'SELECT product_id,CAST(revision AS CHAR) AS revision FROM catalog_product_drafts WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$draft])->fetch();
        if (!$d||$d['product_id']!==null) self::fail('NOT_FOUND');
        if (self::q($db,'SELECT product_id FROM catalog_product_creation_links WHERE merchant_id=? AND draft_id=? FOR UPDATE',[$merchant,$draft])->fetchColumn()!==false) self::fail('CATALOG_ALREADY_CREATED');
        if ($d['revision']!==$revision) self::fail('VERSION_CONFLICT');
        $r=self::q($db,'SELECT request_hash,payload FROM catalog_product_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$revision])->fetch();
        if (!$r) throw new \RuntimeException('Missing draft revision');
        $data=json_decode($r['payload'],true,16,JSON_THROW_ON_ERROR);
        if (!is_array($data)||($data['product_id']??null)!==null||($data['merchant_public_id']??null)!==$m) self::fail('PUBLICATION_DRAFT_INCOMPATIBLE');
        $input=$data;unset($input['product_id']);
        foreach ($input['skus'] as &$sku) {
            if (($sku['id']??null)!==null) self::fail('PUBLICATION_SKU_SCOPE_UNSUPPORTED');
            unset($sku['id']);
        }
        unset($sku);
        $input['draft_id']=$draft;$input['expected_version']=$revision;$input['idempotency_key']='creation-validation-only';
        $data=CatalogDraftInput::parse(json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $category=self::q($db,'SELECT * FROM product_categories WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$data['category_id']])->fetch();
        if (!$category) self::fail('NOT_FOUND');
        $chain=[];$leaf=$data['platform_category_id'];$id=$leaf;
        for ($i=0;$id!==null&&$i<3;$i++) {
            $row=self::q($db,'SELECT * FROM platform_catalog_categories WHERE id=? FOR UPDATE',[$id])->fetch();
            if (!$row) self::fail('INVALID_CATEGORY');
            $chain[]=$row;$id=$row['parent_id'];
        }
        if ($id!==null||count($chain)!==3||self::q($db,'SELECT id FROM platform_catalog_categories WHERE parent_id=? LIMIT 1 FOR UPDATE',[$leaf])->fetchColumn()!==false) self::fail('INVALID_CATEGORY');
        $brand=null;
        if ($data['brand_id']!==null) {
            $brand=self::q($db,'SELECT * FROM catalog_brands WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$data['brand_id']])->fetch();
            if (!$brand) self::fail('NOT_FOUND');
        }
        if (isset($data['attributes']['spu_code'])&&self::q($db,'SELECT id FROM products WHERE merchant_id=? AND spu_code=? FOR UPDATE',[$merchant,$data['attributes']['spu_code']])->fetchColumn()!==false) self::fail('SPU_CODE_CONFLICT');
        foreach ($data['skus'] as $sku) if (self::q($db,'SELECT id FROM product_skus WHERE merchant_id=? AND sku_code=? FOR UPDATE',[$merchant,$sku['sku_code']])->fetchColumn()!==false) self::fail('SKU_CODE_CONFLICT');
        $assets=[];
        if (isset($data['media'])) {
            $media=$data['media'];
            $keys=array_merge($media['cover_key']===null?[]:[$media['cover_key']],array_column($media['gallery'],'object_key'),array_column($media['detail'],'object_key'),array_column($media['sku_images'],'object_key'));
            foreach (array_unique($keys) as $key) {
                if (!str_starts_with($key,'catalog-images/')) self::fail('MEDIA_NOT_AVAILABLE');
                $assets[$key]=hash('sha256',CatalogImageUpload::checkedBytes(CatalogImageUpload::registered($db,$merchant,$key,true)));
            }
            ksort($assets,SORT_STRING);
        }
        return ['data'=>$data,'fingerprint'=>self::hash([$merchant,$draft,$revision,$r['request_hash'],$r['payload'],$category,$chain,$brand,$assets])];
    }
    public static function inspect(PDO $db,string $merchant,string $draft,string $revision): array
    {
        require_once __DIR__.'/CatalogTransferProvenance.php';
        CatalogTransferProvenance::verify($db,$merchant,$draft,$revision);
        $v=self::load($db,$merchant,$draft,$revision);
        return ['draft_id'=>$draft,'revision'=>$revision,'fingerprint'=>$v['fingerprint'],'execution_allowed'=>false];
    }
    public static function requestHash(string $actor,string $merchant,string $draft,string $revision,string $fingerprint,string $key,string $receipt): string
    {
        foreach ([$actor,$merchant,$draft,$revision] as $v) self::id($v);
        if (!preg_match('/\A[0-9a-f]{64}\z/D',$fingerprint)) self::fail('INVALID_REQUEST');
        foreach ([$key,$receipt] as $v) if (!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$v)) self::fail('INVALID_REQUEST');
        return self::hash(['catalog-create-v1',$actor,$merchant,$draft,$revision,$fingerprint,$key,$receipt]);
    }
    public static function execute(PDO $db,string $actor,string $merchant,string $draft,string $revision,string $fingerprint,string $key,string $receipt,?string $sessionHash=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Operation owns transaction');
        $hash=self::requestHash($actor,$merchant,$draft,$revision,$fingerprint,$key,$receipt);
        $db->beginTransaction();
        try {
            if ($sessionHash===null||!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)) self::fail('UNAUTHENTICATED');
            {
                $sessionActor=self::q($db,"SELECT CAST(s.user_id AS CHAR) FROM auth_sessions s WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash])->fetchColumn();
                if ($sessionActor===false||$sessionActor!==$actor) self::fail('UNAUTHENTICATED');
            }
            if (self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()===false||
                self::q($db,"SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.scope='platform' AND r.code='platform-admin' FOR UPDATE",[$actor])->fetchColumn()===false) self::fail('FORBIDDEN');
            if (self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()===false) self::fail('NOT_FOUND');
            $prior=self::q($db,'SELECT CAST(id AS CHAR) AS operation_id,CAST(product_id AS CHAR) AS product_id,request_hash,after_fingerprint FROM catalog_media_role_operations WHERE actor_user_id=? AND request_key=? FOR UPDATE',[$actor,$key])->fetch();
            if ($prior&&!hash_equals($prior['request_hash'],$hash)) self::fail('IDEMPOTENCY_CONFLICT');
            $approval=self::q($db,'SELECT CAST(actor_user_id AS CHAR) AS actor,request_hash,CAST(operation_id AS CHAR) AS operation_id,revoked_at,(expires_at>UTC_TIMESTAMP()) AS unexpired FROM catalog_product_creation_receipts WHERE receipt_ref=? FOR UPDATE',[$receipt])->fetch();
            if (!$approval||$approval['actor']!==$actor||!hash_equals($approval['request_hash'],$hash)||$approval['revoked_at']!==null) self::fail('PUBLICATION_APPROVAL_REQUIRED');
            if ($prior) {
                if ($approval['operation_id']!==$prior['operation_id']) self::fail('PUBLICATION_APPROVAL_REQUIRED');
                $db->commit();
                return ['product_id'=>$prior['product_id'],'operation_id'=>$prior['operation_id'],'after_fingerprint'=>$prior['after_fingerprint'],'replayed'=>true];
            }
            if ($approval['operation_id']!==null||(int)$approval['unexpired']!==1) self::fail('PUBLICATION_APPROVAL_REQUIRED');
            require_once __DIR__.'/CatalogTransferProvenance.php';
            CatalogTransferProvenance::verify($db,$merchant,$draft,$revision);
            $loaded=self::load($db,$merchant,$draft,$revision);
            if (!hash_equals($loaded['fingerprint'],$fingerprint)) self::fail('PUBLICATION_SCOPE_CONFLICT');
            $d=$loaded['data'];$a=$d['attributes']??[];$media=$d['media']??['cover_key'=>null,'gallery'=>[],'detail'=>[],'sku_images'=>[]];
            self::q($db,'INSERT INTO products(merchant_id,category_id,name,subtitle,summary,unit_name,spu_code,barcode,search_keywords,manufacturer_name,origin_country_code,warranty_summary,cover_key) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',[$merchant,$d['category_id'],$d['name'],$d['subtitle'],$d['summary'],$d['unit_name'],$a['spu_code']??null,$a['barcode']??null,$a['search_keywords']??null,$a['manufacturer_name']??null,$a['origin_country_code']??null,$a['warranty_summary']??null,$media['cover_key']]);
            $product=$db->lastInsertId();
            self::q($db,'INSERT INTO product_catalog_links(merchant_id,product_id,brand_id,platform_category_id) VALUES (?,?,?,?)',[$merchant,$product,$d['brand_id'],$d['platform_category_id']]);
            foreach ($a['parameters']??[] as $i=>$p) self::q($db,'INSERT INTO product_parameters(merchant_id,product_id,parameter_name,parameter_value,sort_order) VALUES (?,?,?,?,?)',[$merchant,$product,$p['parameter_name'],$p['parameter_value'],$i+1]);
            $spec=$d['specifications']??['options'=>[],'sku_details'=>[]];
            $optionIds=[];$valueIds=[];
            foreach ($spec['options'] as $i=>$o) {
                self::q($db,'INSERT INTO product_options(merchant_id,product_id,option_name,sort_order) VALUES (?,?,?,?)',[$merchant,$product,$o['option_name'],$i+1]);
                $option=$db->lastInsertId();$optionIds[$o['option_name']]=$option;
                foreach ($o['values'] as $j=>$label) {
                    self::q($db,'INSERT INTO product_option_values(merchant_id,product_id,option_id,value_label,sort_order) VALUES (?,?,?,?,?)',[$merchant,$product,$option,$label,$j+1]);
                    $valueIds[$o['option_name']][$label]=$db->lastInsertId();
                }
            }
            $details=array_column($spec['sku_details'],null,'sku_code');
            $skuImages=array_column($media['sku_images'],'object_key','sku_code');$ids=[];
            foreach ($d['skus'] as $sku) {
                $code=$sku['sku_code'];$s=$details[$code]??[];
                self::q($db,'INSERT INTO product_skus(merchant_id,product_id,sku_code,spec_label,price,list_price,barcode,weight_grams,length_mm,width_mm,height_mm,image_key) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',[$merchant,$product,$code,$sku['spec_label'],$sku['price'],$sku['list_price'],$s['barcode']??null,$s['weight_grams']??null,$s['length_mm']??null,$s['width_mm']??null,$s['height_mm']??null,$skuImages[$code]??null]);
                $skuId=$db->lastInsertId();$ids[$code]=$skuId;
                foreach ($s['selections']??[] as $selection) {
                    $name=$selection['option_name'];$label=$selection['value_label'];
                    self::q($db,'INSERT INTO product_sku_option_values(merchant_id,product_id,sku_id,option_id,option_value_id) VALUES (?,?,?,?,?)',[$merchant,$product,$skuId,$optionIds[$name],$valueIds[$name][$label]]);
                }
            }
            foreach (['gallery','detail'] as $role) foreach ($media[$role] as $i=>$item) self::q($db,"INSERT INTO product_media(merchant_id,product_id,media_kind,object_key,alt_text,image_role,sort_order) VALUES (?,?,'image',?,?,?,?)",[$merchant,$product,$item['object_key'],$item['alt_text'],$role,$i+1]);
            $read=CatalogDraftRead::prepareProduct($db,$merchant,$product);
            if ($read['truncated']) self::fail('PREFILL_INCOMPLETE');
            $actual=$read['payload'];
            foreach (['category_id','platform_category_id','brand_id','name','subtitle','summary','unit_name'] as $field) if ($actual[$field]!==$d[$field]) self::fail('PUBLICATION_READBACK_MISMATCH');
            $expectedSkus=$d['skus'];foreach ($expectedSkus as &$s) $s['id']=$ids[$s['sku_code']];unset($s);
            if (self::canonical($expectedSkus)!==self::canonical($actual['skus'])) self::fail('PUBLICATION_READBACK_MISMATCH');
            foreach (['attributes','specifications','media'] as $section) if (isset($d[$section])&&self::canonical($d[$section])!==self::canonical($actual[$section]??null)) self::fail('PUBLICATION_READBACK_MISMATCH');
            $status=self::q($db,'SELECT status FROM products WHERE merchant_id=? AND id=?',[$merchant,$product])->fetchColumn();
            if ((string)$status!=='0') self::fail('PUBLICATION_STATUS_UNSUPPORTED');
            $after=self::hash($actual);
            self::q($db,'INSERT INTO catalog_media_role_operations(merchant_id,product_id,draft_id,revision,actor_user_id,request_key,request_hash,before_fingerprint,after_fingerprint) VALUES (?,?,?,?,?,?,?,?,?)',[$merchant,$product,$draft,$revision,$actor,$key,$hash,$fingerprint,$after]);
            $op=$db->lastInsertId();
            self::q($db,'INSERT INTO catalog_product_creation_links(merchant_id,draft_id,revision,product_id,operation_id) VALUES (?,?,?,?,?)',[$merchant,$draft,$revision,$product,$op]);
            self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?,'catalog_media_role_operation',?,'create_catalog_product','success',?,?)",[$actor,hash('sha256','catalog-media-role:'.$actor.':'.$key),$op,$hash,$key]);
            if (self::q($db,'UPDATE catalog_product_creation_receipts SET operation_id=? WHERE receipt_ref=? AND operation_id IS NULL',[$op,$receipt])->rowCount()!==1) self::fail('PUBLICATION_APPROVAL_REQUIRED');
            $db->commit();
            return ['product_id'=>$product,'operation_id'=>$op,'after_fingerprint'=>$after,'replayed'=>false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
