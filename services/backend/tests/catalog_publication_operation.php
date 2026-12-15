<?php
declare(strict_types=1);
use app\CatalogPublicationOperation as Edit;
use app\CatalogPublicationScope as Scope;
use app\CatalogDraftService;
use app\CatalogDraftRead;
foreach (['CatalogImageUpload','CatalogDraftInput','CatalogDraftRead','CatalogDraftService','CatalogMediaRoleCandidate','CatalogPublicationScope','CatalogPublicationOperation'] as $class) require dirname(__DIR__).'/src/app/'.$class.'.php';
if (PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1') exit(1);
function connect(): PDO {
    return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
}
$db=connect();$other=connect();$checks=0;
function check(bool $ok,string $name): void {global $checks;if (!$ok) throw new RuntimeException('Failed: '.$name);$checks++;}
function reject(callable $fn,string $code): void {try {$fn();} catch (DomainException $e) {check($e->getMessage()===$code,$code);return;} throw new RuntimeException('Expected '.$code);}
function snapshot(PDO $db): array {
    $out=[];
    foreach (['products'=>'id','product_skus'=>'id','product_catalog_links'=>'merchant_id,product_id','product_parameters'=>'id','product_options'=>'id','product_option_values'=>'id','product_sku_option_values'=>'merchant_id,product_id,sku_id,option_id','product_media'=>'id','inventory'=>'merchant_id,store_id,sku_id','orders'=>'id','order_items'=>'id','catalog_image_assets'=>'merchant_id,object_key'] as $table=>$order) $out[$table]=$db->query("SELECT * FROM $table ORDER BY $order")->fetchAll();
    return $out;
}
function countEdits(PDO $db): int {return (int)$db->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE action_code='apply_catalog_edit'")->fetchColumn();}
$originalLifecycle=$db->query('SELECT status,review_status,published_at FROM products WHERE merchant_id=101 AND id=101')->fetch();
// Explicitly exercise the approved-product branch in disposable CI.
// Seed only the existing synthetic target, before baseline and preflight.
$db->exec("UPDATE products SET status=1,review_status='approved',published_at=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE merchant_id=101 AND id=101");
$baseline=snapshot($db);
$db->beginTransaction();
try {
    $head=$db->query("SELECT CAST(d.id AS CHAR) AS id,CAST(d.revision AS CHAR) AS revision,CAST(r.actor_user_id AS CHAR) AS actor FROM catalog_product_drafts d JOIN catalog_product_draft_revisions r ON r.merchant_id=d.merchant_id AND r.draft_id=d.id AND r.revision=d.revision WHERE d.merchant_id=101 AND d.product_id=101")->fetch();
    check($head!==false&&$head['revision']==='8','prior draft');
    $draft=$head['id'];$actor=$head['actor'];
    // Start from actual formal projection, not unrelated older draft edits.
    $data=CatalogDraftRead::prepareProduct($db,'101','101')['payload'];
    $data['draft_id']=$draft;$data['expected_version']='8';$data['idempotency_key']='catalog-ci-edit-draft-009';
    $data['name']='CI unified product edit';
    $data['subtitle']='CI subtitle';$data['summary']='CI summary';$data['unit_name']='box';
    $data['attributes']['manufacturer_name']='CI manufacturer';
    $data['attributes']['parameters'][]=['parameter_name'=>'CI extra parameter','parameter_value'=>'CI value'];
    $data['skus'][0]['price']='23.45';$data['skus'][0]['list_price']='25.00';
    $data['specifications']['sku_details'][0]['weight_grams']='123';
    $own=$db->query("SELECT object_key FROM catalog_image_assets WHERE merchant_id=101 LIMIT 1")->fetchColumn();
    $data['media']['cover_key']=$own;$data['media']['gallery'][]=['object_key'=>$own,'alt_text'=>'CI unified cover'];
    $saved=CatalogDraftService::save($db,$actor,$data);
    check($saved['revision']==='9','combined draft saved');
    $scope=Scope::inspect($db,'101','101',$draft,'9');
    $db->commit();
} finally {if ($db->inTransaction()) $db->rollBack();}
$catalog=$scope['catalog_fingerprint'];$payload=$scope['draft_fingerprint'];
$key='catalog-ci-edit-apply-001';$receipt='catalog-ci-edit-receipt-001';
$session=hash('sha256','ci-edit-session-'.bin2hex(random_bytes(16)));
$wrongSession=hash('sha256','ci-edit-wrong-'.bin2hex(random_bytes(16)));
$sessionInsert=$db->prepare("INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,?,'admin',NULL,UTC_TIMESTAMP()+INTERVAL 1 HOUR)");
$sessionInsert->execute([$session,$actor]);$sessionInsert->execute([$wrongSession,'104']);
$run=static fn(PDO $c,string $k,string $r)=>Edit::execute($c,$actor,'101','101',$draft,'9',$catalog,$payload,$k,$r,$session);
function issue(PDO $db,string $ref,string $actor,string $hash,bool $expired=false): void {
    $st=$db->prepare("INSERT INTO catalog_publication_receipts(receipt_ref,actor_user_id,request_hash,expires_at) VALUES (?,?,?,UTC_TIMESTAMP() ".($expired?'-':'+')." INTERVAL 1 HOUR)");
    $st->execute([$ref,$actor,$hash]);
}
$bind=static fn(string $k,string $r)=>Edit::requestHash($actor,'101','101',$draft,'9',$catalog,$payload,$k,$r);
reject(fn()=>$run($db,$key,$receipt),'PUBLICATION_APPROVAL_REQUIRED');
issue($db,$receipt,$actor,$bind($key,$receipt));
reject(fn()=>Edit::execute($db,'104','101','101',$draft,'9',$catalog,$payload,$key,$receipt,$wrongSession),'FORBIDDEN');
reject(fn()=>Edit::execute($db,$actor,'101','101',$draft,'9',$catalog,$payload,$key,$receipt),'UNAUTHENTICATED');
reject(fn()=>Edit::execute($db,$actor,'101','101',$draft,'9',$catalog,$payload,$key,$receipt,$wrongSession),'UNAUTHENTICATED');
reject(fn()=>$run($db,'catalog-ci-edit-apply-other',$receipt),'PUBLICATION_APPROVAL_REQUIRED');
$expired='catalog-ci-edit-expired-001';issue($db,$expired,$actor,$bind($key,$expired),true);
reject(fn()=>$run($db,$key,$expired),'PUBLICATION_APPROVAL_REQUIRED');
$badKey='catalog-ci-edit-audit-fail';$badRef='catalog-ci-edit-receipt-fail';
issue($db,$badRef,$actor,$bind($badKey,$badRef));
$st=$db->prepare("INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES (?,?,'ci_probe','synthetic','collision_probe','test',?)");
$st->execute([$actor,hash('sha256','catalog-media-role:'.$actor.':'.$badKey),str_repeat('0',64)]);
$blocked=false;
try {$run($db,$badKey,$badRef);} catch (PDOException $e) {$blocked=(int)($e->errorInfo[1]??0)===1062;}
check($blocked&&snapshot($other)===$baseline&&countEdits($other)===0,'audit failure rolls back all business writes');
$result=$run($db,$key,$receipt);
check(!$result['replayed']&&$result['after_fingerprint']!==$catalog&&countEdits($other)===1,'atomic combined edit');
$read=CatalogDraftRead::prepareProduct($other,'101','101')['payload'];
check($read['name']===$data['name']&&$read['subtitle']===$data['subtitle']&&$read['summary']===$data['summary']&&$read['unit_name']===$data['unit_name'],'basic data roundtrip');
check($read['skus'][0]['price']==='23.45'&&$read['skus'][0]['list_price']==='25.00','exact decimal roundtrip');
check($read['attributes']['manufacturer_name']==='CI manufacturer'&&in_array('CI extra parameter',array_column($read['attributes']['parameters'],'parameter_name'),true),'attributes and parameters roundtrip');
check($read['specifications']['sku_details'][0]['weight_grams']==='123','SKU physical detail roundtrip');
check($read['media']['cover_key']===$own&&in_array($own,array_column($read['media']['gallery'],'object_key'),true),'cover and gallery roundtrip');
$after=snapshot($other);
foreach (['inventory','orders','order_items','product_options','product_option_values','product_sku_option_values','catalog_image_assets'] as $table) check($after[$table]===$baseline[$table],'untouched '.$table);
foreach (['products','product_skus','product_media','product_parameters','product_catalog_links'] as $table) {
    $outside=static fn($rows)=>array_values(array_filter($rows,static fn($r)=>(string)$r['merchant_id']!=='101'||(string)($r['product_id']??$r['id'])!=='101'));
    check($outside($after[$table])===$outside($baseline[$table]),'other product/tenant '.$table);
}
$beforeProduct=array_column($baseline['products'],null,'id')[101];$afterProduct=array_column($after['products'],null,'id')[101];
check((int)$beforeProduct['status']===1&&$beforeProduct['review_status']==='approved','approved fixture');
check((int)$afterProduct['status']===0&&$afterProduct['review_status']===null,'approved content edit invalidates approval and sale');
check($afterProduct['published_at']===$beforeProduct['published_at'],'publication history preserved');
$checksBeforeVisibility=$checks;
require_once dirname(__DIR__).'/src/app/ConsumerCatalogRead.php';
$other->beginTransaction();
try{
    reject(fn()=>app\ConsumerCatalogRead::read($other,['id'=>'101'],true),'NOT_FOUND');
}finally{$other->rollBack();}
check($checks===$checksBeforeVisibility+1,'edited product hidden from consumer');

check($run($other,$key,$receipt)===array_replace($result,['replayed'=>true]),'durable replay');
$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=?')->execute([$session]);
reject(fn()=>$run($other,$key,$receipt),'UNAUTHENTICATED');
$db->prepare('UPDATE auth_sessions SET revoked_at=NULL WHERE token_hash=?')->execute([$session]);
check(snapshot($other)===$after&&countEdits($other)===1,'no duplicate mutation');
echo "Catalog combined edit real MySQL: $checks checks passed (receipt, basic fields, prices, parameters, physical SKU, media, atomic rollback, replay; approved edit invalidates approval and sale)\n";

// Subsequent legacy CI fixtures expect the original lifecycle fields. Restore
// only those fields after all assertions; keep actual edited content.
$restore=$db->prepare('UPDATE products SET status=?,review_status=?,published_at=? WHERE merchant_id=101 AND id=101');
$restore->execute([$originalLifecycle['status'],$originalLifecycle['review_status'],$originalLifecycle['published_at']]);

$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash IN (?,?)')->execute([$session,$wrongSession]);
