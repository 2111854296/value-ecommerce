<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/** Formal status candidate. Internal only, explicit trusted policy required.
 * Caller owns transaction. No implicit approval from a draft decision.
 * Offlining never changes the historical review result.
 */
final class CatalogProductStatus
{
    private static function q(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function fail(string $reason): never {throw new DomainException($reason);}
    public static function inspect(PDO $db,string $merchant,string $product): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        foreach([$merchant,$product] as $id)if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))self::fail('INVALID_REQUEST');
        $m=self::q($db,'SELECT *, (status=1 AND BINARY review_status=\'approved\' AND approved_at IS NOT NULL AND approved_at<=UTC_TIMESTAMP() AND closed_at IS NULL) AS admitted FROM merchants WHERE id=? FOR UPDATE',[$merchant])->fetch(PDO::FETCH_ASSOC);
        if(!$m)self::fail('NOT_FOUND');
        $p=self::q($db,'SELECT * FROM products WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$product])->fetch(PDO::FETCH_ASSOC);
        if(!$p)self::fail('NOT_FOUND');
        $category=self::q($db,'SELECT * FROM product_categories WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$p['category_id']])->fetch(PDO::FETCH_ASSOC);
        $skus=self::q($db,'SELECT * FROM product_skus WHERE merchant_id=? AND product_id=? ORDER BY id LIMIT 101 FOR UPDATE',[$merchant,$product])->fetchAll(PDO::FETCH_ASSOC);
        if(count($skus)>100)self::fail('PREFILL_INCOMPLETE');
        $sellable=false;
        foreach($skus as $sku){
            if((int)$sku['sale_status']!==1||$sku['archived_at']!==null)continue;
            $stock=self::q($db,'SELECT i.sku_id FROM inventory i JOIN stores st ON st.merchant_id=i.merchant_id AND st.id=i.store_id WHERE i.merchant_id=? AND i.sku_id=? AND st.status=1 AND st.closed_at IS NULL AND i.quantity>i.reserved_quantity LIMIT 1 FOR UPDATE',[$merchant,$sku['id']])->fetchColumn();
            if($stock!==false)$sellable=true;
        }
        // Exclude time-derived admission flag from the content hash; it is
        // checked again on every transition.
        $admitted=(int)$m['admitted']===1;unset($m['admitted']);
        $content=['merchant'=>$m,'product'=>$p,'category'=>$category,'skus'=>$skus];
        foreach([
            'product_catalog_links'=>['product_id',1],
            'product_parameters'=>['id',50],
            'product_options'=>['id',8],
            'product_option_values'=>['id',400],
            'product_sku_option_values'=>['sku_id,option_id',800],
            'product_media'=>['id',100],
        ] as $table=>[$order,$limit]){
            $rows=self::q($db,"SELECT * FROM $table WHERE merchant_id=? AND product_id=? ORDER BY $order LIMIT ".($limit+1)." FOR UPDATE",[$merchant,$product])->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)>$limit)self::fail('PREFILL_INCOMPLETE');
            $content[$table]=$rows;
        }
        $link=$content['product_catalog_links'][0]??[];
        if(isset($link['brand_id'])){
            $content['brand']=self::q($db,'SELECT * FROM catalog_brands WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$link['brand_id']])->fetch(PDO::FETCH_ASSOC);
        }
        $categoryId=$link['platform_category_id']??null;
        $chain=[];
        while($categoryId!==null){
            if(count($chain)>=3)self::fail('INVALID_CATEGORY');
            $row=self::q($db,'SELECT * FROM platform_catalog_categories WHERE id=? FOR UPDATE',[$categoryId])->fetch(PDO::FETCH_ASSOC);
            if(!$row)self::fail('INVALID_CATEGORY');
            $chain[]=$row;$categoryId=$row['parent_id'];
        }
        $content['platform_categories']=$chain;
        $hash=hash('sha256',json_encode($content,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        return ['fingerprint'=>$hash,'status'=>(int)$p['status'],'review_status'=>$p['review_status'],'published_at'=>$p['published_at'],'archived'=>$p['archived_at']!==null,'ordinary_sale'=>$p['presale_starts_at']===null&&$p['presale_ends_at']===null,'merchant_admitted'=>$admitted,'category_visible'=>$category&&(int)$category['visibility']===1,'stock_available'=>$sellable];
    }
    public static function transition(PDO $db,string $sessionHash,string $merchant,string $product,string $action,string $expected,string $key,?callable $authorize=null): array
    {
        if(!$db->inTransaction())throw new \LogicException('Transaction required');
        if(!in_array($action,['approve','publish','unpublish'],true)||!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)||!preg_match('/\A[0-9a-f]{64}\z/D',$expected)||!preg_match('/\A[0-9a-f]{32}\z/D',$key))self::fail('INVALID_REQUEST');
        if($authorize===null)self::fail('STATUS_TRANSITION_DISABLED');
        $actor=self::q($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$sessionHash])->fetchColumn();
        if($actor===false)self::fail('FORBIDDEN');
        $state=self::inspect($db,$merchant,$product);
        if(!hash_equals($state['fingerprint'],$expected))self::fail('VERSION_CONFLICT');
        $context=['actor_user_id'=>$actor,'merchant_id'=>$merchant,'product_id'=>$product,'action'=>$action,'fingerprint'=>$expected,'request_key'=>$key];
        if($authorize($context)!==true)self::fail('FORBIDDEN');
        if($state['archived'])self::fail('STATUS_CONFLICT');
        if($action==='approve'){
            if($state['status']!==0||$state['review_status']!==null||!$state['merchant_admitted']||!$state['category_visible'])self::fail('STATUS_CONFLICT');
            $sql="UPDATE products SET review_status='approved' WHERE merchant_id=? AND id=?";
        }elseif($action==='publish'){
            if($state['status']!==0||$state['review_status']!=='approved'||!$state['merchant_admitted']||!$state['category_visible']||!$state['ordinary_sale']||!$state['stock_available'])self::fail('SALE_NOT_READY');
            $sql='UPDATE products SET status=1,published_at=UTC_TIMESTAMP() WHERE merchant_id=? AND id=?';
        }else{
            if($state['status']!==1)self::fail('STATUS_CONFLICT');
            $sql='UPDATE products SET status=0 WHERE merchant_id=? AND id=?';
        }
        $event=hash('sha256','catalog-status-v1:'.$actor.':'.$key);
        if(self::q($db,'SELECT id FROM platform_audit_event_records WHERE event_key=? FOR UPDATE',[$event])->fetchColumn()!==false)self::fail('IDEMPOTENCY_CONFLICT');
        if(self::q($db,$sql,[$merchant,$product])->rowCount()!==1)self::fail('STATUS_CONFLICT');
        $after=self::inspect($db,$merchant,$product);
        self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES(?,?,'catalog_product_status',?,?, 'recorded',?,?)",[$actor,$event,$merchant.':'.$product,$action,hash('sha256',json_encode([$context,$after['fingerprint']],JSON_THROW_ON_ERROR)),$key]);
        return ['before'=>$state,'after'=>$after,'action'=>$action];
    }

    /** HTTP-safe projection. Does not expose locked content rows. */
    public static function allowedActions(array $state): array
    {
        if (!empty($state['archived'])) {
            return [];
        }
        $actions = [];
        if ((int)$state['status'] === 0 && ($state['review_status'] ?? null) === null && !empty($state['merchant_admitted']) && !empty($state['category_visible'])) {
            $actions[] = 'approve';
        }
        if ((int)$state['status'] === 0 && ($state['review_status'] ?? null) === 'approved' && !empty($state['merchant_admitted']) && !empty($state['category_visible']) && !empty($state['ordinary_sale']) && !empty($state['stock_available'])) {
            $actions[] = 'publish';
        }
        if ((int)$state['status'] === 1) {
            $actions[] = 'unpublish';
        }
        return $actions;
    }

    public static function project(array $state, string $merchant, string $product): array
    {
        return [
            'merchant_id' => $merchant,
            'product_id' => $product,
            'fingerprint' => $state['fingerprint'],
            'status' => (int)$state['status'],
            'review_status' => $state['review_status'],
            'published_at' => $state['published_at'],
            'archived' => (bool)$state['archived'],
            'ordinary_sale' => (bool)$state['ordinary_sale'],
            'merchant_admitted' => (bool)$state['merchant_admitted'],
            'category_visible' => (bool)$state['category_visible'],
            'stock_available' => (bool)$state['stock_available'],
            'allowed_actions' => self::allowedActions($state),
            'publication_execute_required' => false,
        ];
    }
}
