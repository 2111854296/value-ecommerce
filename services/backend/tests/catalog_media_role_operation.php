<?php
declare(strict_types=1);
use app\CatalogMediaRoleCandidate as Candidate;
use app\CatalogMediaRoleOperation as Operation;
use app\CatalogDraftService;
foreach (['CatalogImageUpload','CatalogDraftInput','CatalogDraftService','CatalogMediaRoleCandidate','CatalogMediaRoleOperation'] as $class) require dirname(__DIR__).'/src/app/'.$class.'.php';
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
function rows(PDO $db): array {return $db->query('SELECT * FROM product_media ORDER BY id')->fetchAll();}
function untouched(PDO $db): array {
    $out=[];
    foreach (['products','product_skus','orders','order_items'] as $table) $out[$table]=$db->query("SELECT * FROM $table ORDER BY id")->fetchAll();
    $out['inventory']=$db->query('SELECT * FROM inventory ORDER BY merchant_id,store_id,sku_id')->fetchAll();
    return $out;
}
function countOps(PDO $db): array {
    return [(int)$db->query('SELECT COUNT(*) FROM catalog_media_role_operations')->fetchColumn(),(int)$db->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_media_role_operation'")->fetchColumn()];
}
$before=rows($db);$other=untouched($db);
$db->beginTransaction();
try {
    $head=$db->query("SELECT CAST(d.id AS CHAR) AS id,CAST(d.revision AS CHAR) AS revision,CAST(r.actor_user_id AS CHAR) AS actor,r.payload FROM catalog_product_drafts d JOIN catalog_product_draft_revisions r ON r.merchant_id=d.merchant_id AND r.draft_id=d.id AND r.revision=d.revision WHERE d.merchant_id=101 AND d.product_id=101")->fetch();
    check($head!==false&&$head['revision']==='4','original regression revision');
    $draft=$head['id'];$actor=$head['actor'];
    $snap=Candidate::snapshot($db,'101','101');$hash=$snap['fingerprint'];
    $byKey=array_column($snap['state']['images'],null,'object_key');
    $item=static fn($r)=>['object_key'=>$r['object_key'],'alt_text'=>$r['alt_text']];
    $input=json_decode($head['payload'],true,16,JSON_THROW_ON_ERROR);
    $input['draft_id']=$draft;$input['expected_version']='4';$input['idempotency_key']='catalog-ci-role-commit-draft';
    $input['media']['gallery']=[$item($byKey['demo-products/orange.jpg'])];
    $input['media']['detail']=[$item($byKey['demo-products/apple.jpg'])];
    $saved=CatalogDraftService::save($db,$actor,$input);
    check($saved['revision']==='5','compatible draft saved');
    $db->commit();
} finally {if ($db->inTransaction()) $db->rollBack();}
$drafts=$db->query('SELECT * FROM catalog_product_drafts ORDER BY id')->fetchAll();
$revisions=$db->query('SELECT * FROM catalog_product_draft_revisions ORDER BY merchant_id,draft_id,revision')->fetchAll();
$key='catalog-ci-role-commit-001';
$run=static fn(PDO $conn,string $request,string $version='5',?string $expected=null)=>Operation::execute($conn,$actor,'101','101',$draft,$version,$expected??$hash,$request);
check(countOps($db)===[0,0],'empty operation ledger');
reject(fn()=>Operation::execute($db,'104','101','101',$draft,'5',$hash,$key),'FORBIDDEN');
reject(fn()=>Operation::execute($db,$actor,'102','101',$draft,'5',$hash,$key),'NOT_FOUND');
reject(fn()=>$run($db,$key,'4'),'VERSION_CONFLICT');
reject(fn()=>$run($db,$key,'5',str_repeat('0',64)),'MEDIA_VERSION_CONFLICT');
check(rows($db)===$before&&countOps($db)===[0,0],'negative requests leave state unchanged');
// Create a synthetic audit-key collision in isolated CI, not a success event.
// The collision occurs AFTER classification and operation insert, proving rollback.
$bad='catalog-ci-role-audit-fail';
$st=$db->prepare("INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES (?,?,'ci_probe','synthetic','collision_probe','test',?)");
$st->execute([$actor,hash('sha256','catalog-media-role:'.$actor.':'.$bad),str_repeat('0',64)]);
$failed=false;
try {$run($db,$bad);} catch (PDOException $e) {$failed=(int)($e->errorInfo[1]??0)===1062;}
check($failed&&!$db->inTransaction(),'audit uniqueness failure rolls back transaction');
check(rows($second)===$before&&countOps($second)===[0,0],'no partial media or operation visible after audit failure');
$first=$run($db,$key);
check(!$first['replayed']&&$first['after_fingerprint']!==$hash,'committed operation result');
check(countOps($second)===[1,1],'independent connection sees exactly one operation and audit');
$second->beginTransaction();
try {
    $after=Candidate::snapshot($second,'101','101');
    check($after['fingerprint']===$first['after_fingerprint'],'committed fingerprint matches');
    $images=array_column($after['state']['images'],null,'object_key');
    check($images['demo-products/orange.jpg']['image_role']==='gallery'&&$images['demo-products/apple.jpg']['image_role']==='detail','committed classification');
    check($after['state']['product']===$snap['state']['product']&&$after['state']['skus']===$snap['state']['skus'],'cover/SKU associations unchanged');
    $second->commit();
} finally {if ($second->inTransaction()) $second->rollBack();}
$committed=rows($second);
$again=$run($second,$key);
check($again===array_replace($first,['replayed'=>true]),'persistent replay from independent session');
reject(fn()=>$run($second,$key,'4'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>$run($second,'catalog-ci-role-commit-002'),'MEDIA_VERSION_CONFLICT');
check(countOps($second)===[1,1]&&rows($second)===$committed,'replay and conflicts do not mutate');
$record=$second->query('SELECT * FROM catalog_media_role_operations')->fetch();
$event=$second->query("SELECT * FROM platform_audit_event_records WHERE resource_kind='catalog_media_role_operation'")->fetch();
check((string)$record['merchant_id']==='101'&&(string)$record['product_id']==='101'&&(string)$record['draft_id']===$draft&&(string)$record['revision']==='5','operation scope and revision recorded');
check($record['before_fingerprint']===$hash&&$record['after_fingerprint']===$first['after_fingerprint']&&$event['detail_hash']===$record['request_hash']&&(string)$event['actor_user_id']===$actor&&$event['resource_reference']===$first['operation_id'],'audit linked to operation and actor');
$otherRows=static fn($rs)=>array_values(array_filter($rs,static fn($r)=>(string)$r['merchant_id']!=='101'||(string)$r['product_id']!=='101'||$r['media_kind']!=='image'));
check($otherRows($committed)===$otherRows($before)&&count($committed)===count($before),'other rows and row count unchanged');
check(untouched($second)===$other,'non-media business tables unchanged');
check($second->query('SELECT * FROM catalog_product_drafts ORDER BY id')->fetchAll()===$drafts&&$second->query('SELECT * FROM catalog_product_draft_revisions ORDER BY merchant_id,draft_id,revision')->fetchAll()===$revisions,'operation leaves saved draft history unchanged');
echo "Catalog media operation real MySQL: $checks checks passed (committed classification, persistent replay, role, tenant, audit atomicity; isolated CI only)\n";

$checks=0;
$baseline=rows($db);$baselineBusiness=untouched($db);
$own=(string)$db->query("SELECT object_key FROM catalog_image_assets WHERE merchant_id=101 LIMIT 1")->fetchColumn();
$foreign=(string)$db->query("SELECT object_key FROM catalog_image_assets WHERE merchant_id=102 LIMIT 1")->fetchColumn();
check($own!==''&&$foreign!==''&&$own!==$foreign,'actual uploaded asset fixtures');
$priorHash=$first['after_fingerprint'];
$db->beginTransaction();
try {
    $st=$db->prepare('SELECT payload FROM catalog_product_draft_revisions WHERE merchant_id=101 AND draft_id=? AND revision=5');$st->execute([$draft]);
    $input=json_decode($st->fetchColumn(),true,16,JSON_THROW_ON_ERROR);
    $input['draft_id']=$draft;$input['expected_version']='5';$input['idempotency_key']='catalog-ci-additive-draft-001';
    $input['media']['gallery'][]=['object_key'=>$own,'alt_text'=>'Registered image'];
    $input['media']['cover_key']=$own;
    $skuCode=null;
    foreach ($input['skus'] as $sku) if ($sku['id']==='201') $skuCode=$sku['sku_code'];
    check($skuCode!==null,'existing SKU fixture');
    $replaced=false;
    foreach ($input['media']['sku_images'] as &$image) {
        if ($image['sku_code']===$skuCode) {$image['object_key']=$own;$replaced=true;}
    }
    unset($image);
    check($replaced,'existing SKU image association');
    $saved=CatalogDraftService::save($db,$actor,$input);
    check($saved['revision']==='6','additive draft saved');
    $db->commit();
} finally {if ($db->inTransaction()) $db->rollBack();}
$addKey='catalog-ci-additive-apply-001';
$add=static fn(PDO $conn,string $request,string $version='6',?string $expected=null)=>Operation::executeAdditive($conn,$actor,'101','101',$draft,$version,$expected??$priorHash,$request);
reject(fn()=>Operation::execute($db,$actor,'101','101',$draft,'6',$priorHash,$addKey),'MEDIA_DRAFT_INCOMPATIBLE');
reject(fn()=>$add($db,$addKey,'5'),'VERSION_CONFLICT');
reject(fn()=>$add($db,$addKey,'6',str_repeat('0',64)),'MEDIA_VERSION_CONFLICT');
reject(fn()=>Operation::executeAdditive($db,$actor,'102','101',$draft,'6',$priorHash,$addKey),'NOT_FOUND');
check(rows($db)===$baseline&&untouched($db)===$baselineBusiness&&countOps($db)===[1,1],'failed operations unchanged');
// Test a corrupt registered file after a valid draft was saved.
$file=getenv('VALUE_CATALOG_IMAGE_ROOT').'/'.basename($own);
$bytes=file_get_contents($file);
if ($bytes===false) throw new RuntimeException('Fixture unavailable');
file_put_contents($file,str_repeat('x',strlen($bytes)));$blocked=false;
try {$add($db,$addKey);} catch (RuntimeException $e) {$blocked=true;}
finally {file_put_contents($file,$bytes);}
check($blocked&&rows($second)===$baseline&&untouched($second)===$baselineBusiness&&countOps($second)===[1,1],'corrupt registered asset rejected atomically');
// Simulate a malformed historical stored draft that bypassed the draft service.
// Roll back this test-only payload substitution, including any candidate writes.
$db->beginTransaction();
try {
    $changed=$input;$changed['media']['cover_key']=$foreign;
    unset($changed['draft_id'],$changed['expected_version'],$changed['idempotency_key']);
    $st=$db->prepare('UPDATE catalog_product_draft_revisions SET payload=? WHERE merchant_id=101 AND draft_id=? AND revision=6');
    $st->execute([json_encode($changed,JSON_THROW_ON_ERROR),$draft]);
    reject(fn()=>Candidate::applyDraft($db,'101','101',$draft,'6',$priorHash,true),'NOT_FOUND');
    $changed['media']['cover_key']=$own;$changed['media']['detail']=[];
    $st->execute([json_encode($changed,JSON_THROW_ON_ERROR),$draft]);
    reject(fn()=>Candidate::applyDraft($db,'101','101',$draft,'6',$priorHash,true),'MEDIA_DRAFT_INCOMPATIBLE');
    $changed=$input;$changed['media']['cover_key']=null;
    $st->execute([json_encode($changed,JSON_THROW_ON_ERROR),$draft]);
    reject(fn()=>Candidate::applyDraft($db,'101','101',$draft,'6',$priorHash,true),'MEDIA_DRAFT_INCOMPATIBLE');
    check(rows($db)===$baseline&&untouched($db)===$baselineBusiness,'foreign reference, deletion and clearing leave rows unchanged');
} finally {if ($db->inTransaction()) $db->rollBack();}
// Force an audit insert failure after new row and association writes.
$badAdd='catalog-ci-additive-audit-fail';
$st=$db->prepare("INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES (?,?,'ci_probe','synthetic','collision_probe','test',?)");
$st->execute([$actor,hash('sha256','catalog-media-role:'.$actor.':'.$badAdd),str_repeat('0',64)]);
$blocked=false;
try {$add($db,$badAdd);} catch (PDOException $e) {$blocked=(int)($e->errorInfo[1]??0)===1062;}
check($blocked&&rows($second)===$baseline&&untouched($second)===$baselineBusiness&&countOps($second)===[1,1],'audit failure rolls back inserted row and associations');
$result=$add($db,$addKey);
check(!$result['replayed']&&$result['after_fingerprint']!==$priorHash&&countOps($second)===[2,2],'additive commit visible in separate session');
$second->beginTransaction();
try {
    $live=Candidate::snapshot($second,'101','101');
    check($live['fingerprint']===$result['after_fingerprint'],'new committed fingerprint');
    check($live['state']['product']['cover_key']===$own,'registered cover association');
    $liveSku=array_column($live['state']['skus'],null,'id');
    check($liveSku[201]['image_key']===$own,'registered SKU association');
    $liveImages=array_column($live['state']['images'],null,'object_key');
    check($liveImages[$own]['image_role']==='gallery'&&$liveImages[$own]['sort_order']==='2'&&$liveImages[$own]['alt_text']==='Registered image','registered gallery row');
    $second->commit();
} finally {if ($second->inTransaction()) $second->rollBack();}
$finalRows=rows($second);
check(count($finalRows)===count($baseline)+1,'exactly one new row');
$byId=array_column($finalRows,null,'id');
foreach ($baseline as $r) check($byId[$r['id']]===$r,'original row unchanged');
$expectedBusiness=$baselineBusiness;
foreach ($expectedBusiness['products'] as &$p) if ((string)$p['id']==='101') $p['cover_key']=$own;
unset($p);
foreach ($expectedBusiness['product_skus'] as &$sku) if ((string)$sku['id']==='201') $sku['image_key']=$own;
unset($sku);
check(untouched($second)===$expectedBusiness,'only target cover and SKU changed in business tables');
check($add($second,$addKey)===array_replace($result,['replayed'=>true]),'persistent additive replay');
reject(fn()=>Operation::execute($second,$actor,'101','101',$draft,'6',$priorHash,$addKey),'IDEMPOTENCY_CONFLICT');
reject(fn()=>$add($second,'catalog-ci-additive-apply-002'),'MEDIA_VERSION_CONFLICT');
check(countOps($second)===[2,2]&&rows($second)===$finalRows&&untouched($second)===$expectedBusiness,'replays and conflicts do not duplicate writes');
check((int)$second->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_media_role_operation' AND action_code='apply_additive'")->fetchColumn()===1,'distinct additive audit action');
require dirname(__DIR__).'/src/app/CatalogDraftRead.php';
$read=\app\CatalogDraftRead::prepareProduct($second,'101','101');
$media=$read['payload']['media'];
check(!$read['truncated']&&$media['cover_key']===$own,'formal prefill cover roundtrip');
check(array_column($media['gallery'],'object_key')===['demo-products/orange.jpg',$own]&&array_column($media['detail'],'object_key')===['demo-products/apple.jpg'],'formal prefill roles and order roundtrip');
check(array_column($media['sku_images'],'object_key','sku_code')[$skuCode]===$own,'formal prefill SKU roundtrip');

echo "Catalog additive media operation real MySQL: $checks checks passed (registered row, cover/SKU, foreign/corrupt rejection, atomic rollback, replay; isolated CI only)\n";
