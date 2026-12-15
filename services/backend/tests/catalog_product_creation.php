<?php
declare(strict_types=1);
use app\CatalogProductCreation as Create;
use app\CatalogDraftService;
use app\CatalogDraftRead;
foreach (['CatalogImageUpload','CatalogDraftInput','CatalogDraftRead','CatalogDraftService','CatalogProductCreation'] as $class) require dirname(__DIR__).'/src/app/'.$class.'.php';
if (PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1') exit(1);
function connect(): PDO {
    return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
}
$db=connect();$other=connect();$checks=0;
function check(bool $ok,string $name): void {global $checks;if (!$ok) throw new RuntimeException('Failed: '.$name);$checks++;}
function reject(callable $fn,string $code): void {try {$fn();} catch (DomainException $e) {check($e->getMessage()===$code,$code);return;} throw new RuntimeException('Expected '.$code);}
function state(PDO $db): array {
    $out=[];
    foreach (['products'=>'id','product_skus'=>'id','product_catalog_links'=>'merchant_id,product_id','product_parameters'=>'id','product_options'=>'id','product_option_values'=>'id','product_sku_option_values'=>'merchant_id,product_id,sku_id,option_id','product_media'=>'id','inventory'=>'merchant_id,store_id,sku_id','orders'=>'id','order_items'=>'id','catalog_image_assets'=>'merchant_id,object_key'] as $table=>$order) $out[$table]=$db->query("SELECT * FROM $table ORDER BY $order")->fetchAll();
    return $out;
}
$baseline=state($db);$actor='101';
$db->beginTransaction();
try {
    $own=$db->query("SELECT object_key FROM catalog_image_assets WHERE merchant_id=101 LIMIT 1")->fetchColumn();
    $input=['merchant_public_id'=>'ci-shop-a','category_id'=>'101','platform_category_id'=>'703','brand_id'=>'801','name'=>'CI complete new product','subtitle'=>'New product subtitle','summary'=>'New product summary','unit_name'=>'box','idempotency_key'=>'catalog-ci-create-draft-001','product_id'=>null,'draft_id'=>null,'expected_version'=>null,
        'attributes'=>['spu_code'=>'CI-CREATE-SPU','barcode'=>'001234','search_keywords'=>'CI new','manufacturer_name'=>'CI manufacturer','origin_country_code'=>'CN','warranty_summary'=>'CI warranty','parameters'=>[['parameter_name'=>'Material','parameter_value'=>'Cotton']]],
        'skus'=>[['id'=>null,'sku_code'=>'CI-CREATE-SKU-A','spec_label'=>'Red','price'=>'15.20','list_price'=>'19.90'],['id'=>null,'sku_code'=>'CI-CREATE-SKU-B','spec_label'=>'Blue','price'=>'16.30','list_price'=>'20.90']],
        'specifications'=>['options'=>[['option_name'=>'Color','values'=>['Red','Blue']]],'sku_details'=>[]],
        'media'=>['cover_key'=>$own,'gallery'=>[['object_key'=>$own,'alt_text'=>'Front']],'detail'=>[['object_key'=>$own,'alt_text'=>'Detail']],'sku_images'=>[['sku_code'=>'CI-CREATE-SKU-A','object_key'=>$own]]]];
    foreach (['CI-CREATE-SKU-A'=>'Red','CI-CREATE-SKU-B'=>'Blue'] as $code=>$color) $input['specifications']['sku_details'][]=['sku_code'=>$code,'barcode'=>null,'weight_grams'=>'100','length_mm'=>'20','width_mm'=>'30','height_mm'=>'40','selections'=>[['option_name'=>'Color','value_label'=>$color]]];
    $saved=CatalogDraftService::save($db,$actor,$input);$draft=$saved['draft_id'];
    check($saved['revision']==='1','new product draft saved');
    $pre=Create::inspect($db,'101',$draft,'1');
    check(!$pre['execution_allowed'],'preflight cannot authorize execution');
    $db->commit();
} finally {if ($db->inTransaction()) $db->rollBack();}
$fp=$pre['fingerprint'];$key='catalog-ci-create-apply-001';$receipt='catalog-ci-create-receipt-001';
$session=hash('sha256','ci-create-session-'.bin2hex(random_bytes(16)));
$wrongSession=hash('sha256','ci-create-wrong-'.bin2hex(random_bytes(16)));
$sessionInsert=$db->prepare("INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,?,'admin',NULL,UTC_TIMESTAMP()+INTERVAL 1 HOUR)");
$sessionInsert->execute([$session,$actor]);$sessionInsert->execute([$wrongSession,'104']);
$run=static fn(PDO $c,string $k,string $r)=>Create::execute($c,$actor,'101',$draft,'1',$fp,$k,$r,$session);
$bind=static fn(string $k,string $r)=>Create::requestHash($actor,'101',$draft,'1',$fp,$k,$r);
function issue(PDO $db,string $r,string $actor,string $h): void {
    $s=$db->prepare('INSERT INTO catalog_product_creation_receipts(receipt_ref,actor_user_id,request_hash,expires_at) VALUES (?,?,?,UTC_TIMESTAMP()+INTERVAL 1 HOUR)');$s->execute([$r,$actor,$h]);
}
reject(fn()=>$run($db,$key,$receipt),'PUBLICATION_APPROVAL_REQUIRED');
issue($db,$receipt,$actor,$bind($key,$receipt));
reject(fn()=>Create::execute($db,'104','101',$draft,'1',$fp,$key,$receipt,$wrongSession),'FORBIDDEN');
reject(fn()=>Create::execute($db,$actor,'101',$draft,'1',$fp,$key,$receipt),'UNAUTHENTICATED');
reject(fn()=>Create::execute($db,$actor,'101',$draft,'1',$fp,$key,$receipt,$wrongSession),'UNAUTHENTICATED');
reject(fn()=>$run($db,'catalog-ci-create-apply-other',$receipt),'PUBLICATION_APPROVAL_REQUIRED');
$badKey='catalog-ci-create-audit-fail';$badRef='catalog-ci-create-receipt-fail';
issue($db,$badRef,$actor,$bind($badKey,$badRef));
$st=$db->prepare("INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES (?,?,'ci_probe','synthetic','collision_probe','test',?)");$st->execute([$actor,hash('sha256','catalog-media-role:'.$actor.':'.$badKey),str_repeat('0',64)]);
$blocked=false;
try {$run($db,$badKey,$badRef);} catch (PDOException $e) {$blocked=(int)($e->errorInfo[1]??0)===1062;}
check($blocked&&state($other)===$baseline&&(int)$other->query('SELECT COUNT(*) FROM catalog_product_creation_links')->fetchColumn()===0,'audit failure rolls back all created rows');
$result=$run($db,$key,$receipt);$product=$result['product_id'];
check(!$result['replayed']&&(int)$other->query('SELECT COUNT(*) FROM catalog_product_creation_links')->fetchColumn()===1,'one creation committed');
$read=CatalogDraftRead::prepareProduct($other,'101',$product)['payload'];
check($read['name']===$input['name']&&$read['attributes']['spu_code']==='CI-CREATE-SPU'&&$read['attributes']['barcode']==='001234','base and exact barcode');
check(array_column($read['skus'],'price')===['15.20','16.30'],'two exact prices');
check($read['specifications']===$input['specifications'],'complete option matrix and physical SKU fields');
check($read['media']===$input['media'],'cover/gallery/detail/SKU image readback');
$after=state($other);
foreach (['inventory','orders','order_items','catalog_image_assets'] as $table) check($after[$table]===$baseline[$table],'unchanged '.$table);
foreach (['products','product_skus','product_catalog_links','product_parameters','product_options','product_option_values','product_sku_option_values','product_media'] as $table) {
    $old=array_values(array_filter($after[$table],static fn($r)=>(string)($r['product_id']??$r['id'])!==$product||(string)$r['merchant_id']!=='101'));
    check($old===$baseline[$table],'preexisting rows unchanged '.$table);
}
$p=array_column($after['products'],null,'id')[$product];
check((string)$p['status']==='0'&&$p['published_at']===null&&$p['review_status']===null,'new product not published or approved');
check($run($other,$key,$receipt)===array_replace($result,['replayed'=>true]),'durable replay');
$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=?')->execute([$session]);
reject(fn()=>$run($other,$key,$receipt),'UNAUTHENTICATED');
$db->prepare('UPDATE auth_sessions SET revoked_at=NULL WHERE token_hash=?')->execute([$session]);
$newKey='catalog-ci-create-apply-002';$newRef='catalog-ci-create-receipt-002';issue($db,$newRef,$actor,$bind($newKey,$newRef));
reject(fn()=>$run($db,$newKey,$newRef),'CATALOG_ALREADY_CREATED');
check(state($other)===$after&&(int)$other->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE action_code='create_catalog_product'")->fetchColumn()===1,'no duplicate creation');
echo "Catalog new product creation real MySQL: $checks checks passed (receipt, complete SKU/options/attributes/media, unpublished status, atomic rollback, replay; isolated CI only)\n";

$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash IN (?,?)')->execute([$session,$wrongSession]);
