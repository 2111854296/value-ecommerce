<?php
declare(strict_types=1);
use app\CatalogMediaRemovalOperation as Removal;
use app\CatalogMediaRoleCandidate as Candidate;
use app\CatalogDraftService;
foreach (['CatalogImageUpload','CatalogDraftInput','CatalogDraftService','CatalogDraftRead','CatalogMediaRoleCandidate','CatalogMediaRemovalOperation'] as $class) require dirname(__DIR__).'/src/app/'.$class.'.php';
if (PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1') exit(1);
function connect(): PDO {
    return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
}
$db=connect();$second=connect();$checks=0;
function check(bool $ok,string $name): void {global $checks;if (!$ok) throw new RuntimeException('Failed: '.$name);$checks++;}
function reject(callable $fn,string $code): void {
    try {$fn();} catch (DomainException $e) {check($e->getMessage()===$code,$code);return;}
    throw new RuntimeException('Expected '.$code);
}
function business(PDO $db): array {
    $out=[];
    foreach (['products','product_skus','product_media','orders','order_items','catalog_image_assets'] as $table) $out[$table]=$db->query("SELECT * FROM $table ORDER BY ".($table==='catalog_image_assets'?'merchant_id,object_key':'id'))->fetchAll();
    $out['inventory']=$db->query('SELECT * FROM inventory ORDER BY merchant_id,store_id,sku_id')->fetchAll();
    return $out;
}
function ops(PDO $db): array {
    return [(int)$db->query('SELECT COUNT(*) FROM catalog_media_role_operations')->fetchColumn(),(int)$db->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_media_role_operation'")->fetchColumn()];
}
$originalLifecycle=$db->query('SELECT status,review_status,published_at FROM products WHERE merchant_id=101 AND id=101')->fetch();
$db->exec("UPDATE products SET status=1,review_status='approved',published_at=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE merchant_id=101 AND id=101");
$baseline=business($db);
$db->beginTransaction();
try {
    $head=$db->query("SELECT CAST(d.id AS CHAR) AS id,CAST(d.revision AS CHAR) AS revision,CAST(r.actor_user_id AS CHAR) AS actor,r.payload FROM catalog_product_drafts d JOIN catalog_product_draft_revisions r ON r.merchant_id=d.merchant_id AND r.draft_id=d.id AND r.revision=d.revision WHERE d.merchant_id=101 AND d.product_id=101")->fetch();
    check($head!==false&&$head['revision']==='7','actual preceding committed draft');
    $actor=$head['actor'];$draft=$head['id'];
    $snap=Candidate::snapshot($db,'101','101');$hash=$snap['fingerprint'];
    $own=$snap['state']['product']['cover_key'];
    $images=array_column($snap['state']['images'],null,'object_key');
    $id=$images[$own]['id'];
    $skus=array_column($snap['state']['skus'],null,'id');$code=$skus[201]['sku_code'];
    check($skus[201]['image_key']===$own,'target shared image associations');
    $input=json_decode($head['payload'],true,16,JSON_THROW_ON_ERROR);
    $input['draft_id']=$draft;$input['expected_version']='7';$input['idempotency_key']='catalog-ci-removal-draft-008';
    $input['media']['cover_key']=null;
    $input['media']['gallery']=array_values(array_filter($input['media']['gallery'],static fn($r)=>$r['object_key']!==$own));
    $input['media']['sku_images']=array_values(array_filter($input['media']['sku_images'],static fn($r)=>$r['sku_code']!==$code));
    check(CatalogDraftService::save($db,$actor,$input)['revision']==='8','removal-only draft saved');
    $db->commit();
} finally {if ($db->inTransaction()) $db->rollBack();}
$confirm=['media_ids'=>[$id],'sku_ids'=>['201'],'clear_cover'=>true];
$key='catalog-ci-removal-apply-001';$approval='catalog-ci-removal-receipt-001';
$run=static fn(PDO $c,string $k,string $a,array $scope,string $version='8',?string $fp=null)=>Removal::execute($c,$actor,'101','101',$draft,$version,$fp??$hash,$k,$a,$scope,static fn(array $context): bool => true);
$bind=static fn(string $k,string $a,array $scope,string $version='8',?string $fp=null)=>Removal::requestHash($actor,'101','101',$draft,$version,$fp??$hash,$k,$a,$scope);
// Synthetic receipts only. No real approval issuer or production permissions.
function receipt(PDO $db,string $ref,string $actor,string $hash,bool $expired=false,bool $revoked=false): void {
    $st=$db->prepare("INSERT INTO catalog_media_removal_approvals(approval_ref,actor_user_id,request_hash,expires_at,revoked_at) VALUES (?,?,?,UTC_TIMESTAMP() ".($expired?'-':'+')." INTERVAL 1 HOUR,".($revoked?'UTC_TIMESTAMP()':'NULL').")");
    $st->execute([$ref,$actor,$hash]);
}
function consumed(PDO $db,string $ref): ?string {
    $st=$db->prepare('SELECT CAST(operation_id AS CHAR) FROM catalog_media_removal_approvals WHERE approval_ref=?');$st->execute([$ref]);return $st->fetchColumn();
}
check(ops($db)===[3,3],'preceding operations intact');
reject(fn()=>$run($db,$key,$approval,$confirm),'MEDIA_REMOVAL_APPROVAL_REQUIRED');
receipt($db,$approval,$actor,$bind($key,$approval,$confirm));
reject(fn()=>Removal::execute($db,$actor,'101','101',$draft,'8',$hash,$key,$approval,$confirm),'MEDIA_REMOVAL_DISABLED');
reject(fn()=>Removal::execute($db,$actor,'101','101',$draft,'8',$hash,$key,$approval,$confirm,static fn(array $ctx): bool => false),'FORBIDDEN');
reject(fn()=>Removal::execute($db,'104','101','101',$draft,'8',$hash,$key,$approval,$confirm,static fn(array $context): bool => true),'FORBIDDEN');
reject(fn()=>$run($db,$key,$approval,['media_ids'=>[$id],'sku_ids'=>[],'clear_cover'=>true]),'MEDIA_REMOVAL_APPROVAL_REQUIRED');
reject(fn()=>$run($db,$key,$approval,$confirm,'7'),'MEDIA_REMOVAL_APPROVAL_REQUIRED');
$expired='catalog-ci-removal-expired-001';receipt($db,$expired,$actor,$bind($key,$expired,$confirm),true);
reject(fn()=>$run($db,$key,$expired,$confirm),'MEDIA_REMOVAL_APPROVAL_REQUIRED');
$revoked='catalog-ci-removal-revoked-001';receipt($db,$revoked,$actor,$bind($key,$revoked,$confirm),false,true);
reject(fn()=>$run($db,$key,$revoked,$confirm),'MEDIA_REMOVAL_APPROVAL_REQUIRED');
$stale='catalog-ci-removal-stale-001';receipt($db,$stale,$actor,$bind($key,$stale,$confirm,'7'));
reject(fn()=>$run($db,$key,$stale,$confirm,'7'),'VERSION_CONFLICT');
check(business($second)===$baseline&&ops($second)===[3,3]&&consumed($second,$approval)===null,'failed gates leave live rows and receipt unchanged');
$file=getenv('VALUE_CATALOG_IMAGE_ROOT').'/'.basename($own);
$bytes=file_get_contents($file);
if ($bytes===false) throw new RuntimeException('Fixture missing');
$sha=hash('sha256',$bytes);
file_put_contents($file,str_repeat('x',strlen($bytes)));$blocked=false;
try {$run($db,$key,$approval,$confirm);} catch (RuntimeException $e) {$blocked=true;}
finally {file_put_contents($file,$bytes);}
check($blocked&&business($second)===$baseline&&consumed($second,$approval)===null,'corrupt source blocks removal');
$badKey='catalog-ci-removal-audit-fail';$badRef='catalog-ci-removal-receipt-fail';
receipt($db,$badRef,$actor,$bind($badKey,$badRef,$confirm));
$st=$db->prepare("INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES (?,?,'ci_probe','synthetic','collision_probe','test',?)");
$st->execute([$actor,hash('sha256','catalog-media-role:'.$actor.':'.$badKey),str_repeat('0',64)]);
$blocked=false;
try {$run($db,$badKey,$badRef,$confirm);} catch (PDOException $e) {$blocked=(int)($e->errorInfo[1]??0)===1062;}
check($blocked&&business($second)===$baseline&&ops($second)===[3,3]&&consumed($second,$badRef)===null,'audit fault rolls back deletion and clears');
$result=$run($db,$key,$approval,$confirm);
check(!$result['replayed']&&$result['after_fingerprint']!==$hash&&ops($second)===[4,4],'removal committed once');
check(consumed($second,$approval)===$result['operation_id'],'receipt consumed with operation');
$expected=$baseline;
$expected['product_media']=array_values(array_filter($expected['product_media'],static fn($r)=>(string)$r['id']!==$id));
foreach ($expected['products'] as &$p) if ((string)$p['id']==='101') { $p['cover_key']=null; $p['status']=0; $p['review_status']=null; }

unset($p);
foreach ($expected['product_skus'] as &$sku) if ((string)$sku['id']==='201') $sku['image_key']=null;
unset($sku);
check(business($second)===$expected,'only approved row and references changed; assets and other business intact');
check(hash_file('sha256',$file)===$sha,'original file intact');
$read=\app\CatalogDraftRead::prepareProduct($second,'101','101');
$media=$read['payload']['media'];
check($media['cover_key']===null&&array_column($media['gallery'],'object_key')===['demo-products/orange.jpg']&&array_column($media['detail'],'object_key')===['demo-products/apple.jpg'],'formal prefill after removal');
check(!isset(array_column($media['sku_images'],'object_key','sku_code')[$code]),'cleared SKU absent from prefill');
reject(fn()=>Removal::execute($second,$actor,'101','101',$draft,'8',$hash,$key,$approval,$confirm,static fn(array $ctx): bool => false),'FORBIDDEN');
check($run($second,$key,$approval,$confirm)===array_replace($result,['replayed'=>true]),'durable exact replay');
reject(fn()=>$run($second,$key,$approval,['media_ids'=>[$id],'sku_ids'=>[],'clear_cover'=>true]),'IDEMPOTENCY_CONFLICT');
reject(fn()=>$run($second,'catalog-ci-removal-apply-002',$approval,$confirm),'MEDIA_REMOVAL_APPROVAL_REQUIRED');
check(ops($second)===[4,4]&&business($second)===$expected,'replay cannot repeat removal');
check((int)$second->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_media_role_operation' AND action_code='apply_removal'")->fetchColumn()===1,'single removal audit');
check((string)$second->query("SELECT status FROM products WHERE merchant_id=101 AND id=101")->fetchColumn()==='0','media removal offlines approved product');
check($second->query("SELECT review_status FROM products WHERE merchant_id=101 AND id=101")->fetchColumn()===null,'media removal invalidates review');
echo "Catalog approved removal candidate real MySQL: $checks checks passed (receipt binding, expiry/revocation, scoped deletion/clears, original file retained, atomic audit/replay; isolated CI only)\n";

$restore=$db->prepare('UPDATE products SET status=?,review_status=?,published_at=? WHERE merchant_id=101 AND id=101');
$restore->execute([$originalLifecycle['status'],$originalLifecycle['review_status'],$originalLifecycle['published_at']]);
