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
$originalLifecycle=$db->query('SELECT status,review_status,published_at FROM products WHERE merchant_id=101 AND id=101')->fetch();
$approveFixture=static fn()=> $db->exec("UPDATE products SET status=1,review_status='approved',published_at=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE merchant_id=101 AND id=101");
$approveFixture();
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
$session=hash('sha256','ci-media-2-'.bin2hex(random_bytes(16)));
$wrongSession=hash('sha256','ci-media-wrong-2-'.bin2hex(random_bytes(16)));
$sessionInsert=$db->prepare("INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,?,'admin',NULL,UTC_TIMESTAMP()+INTERVAL 1 HOUR)");
$sessionInsert->execute([$session,$actor]);$sessionInsert->execute([$wrongSession,'104']);
$run=static fn(PDO $conn,string $request,string $version='5',?string $expected=null)=>Operation::execute($conn,$actor,'101','101',$draft,$version,$expected??$hash,$request,static fn(array $context): bool => true,$session);
check(countOps($db)===[0,0],'empty operation ledger');
reject(fn()=>Operation::execute($db,$actor,'101','101',$draft,'5',$hash,$key,static fn(array $ctx): bool => true),'UNAUTHENTICATED');
reject(fn()=>Operation::execute($db,$actor,'101','101',$draft,'5',$hash,$key,static fn(array $ctx): bool => true,$wrongSession),'UNAUTHENTICATED');
reject(fn()=>Operation::execute($db,$actor,'101','101',$draft,'5',$hash,$key),'MEDIA_OPERATION_DISABLED');
reject(fn()=>Operation::executeAdditive($db,$actor,'101','101',$draft,'5',$hash,$key),'MEDIA_OPERATION_DISABLED');
reject(fn()=>Operation::execute($db,$actor,'101','101',$draft,'5',$hash,$key,static fn(array $ctx): bool => false,$session),'FORBIDDEN');
check(rows($second)===$before&&untouched($second)===$other&&countOps($second)===[0,0],'missing or denied policy leaves all business and audit rows unchanged');
reject(fn()=>Operation::execute($db,'104','101','101',$draft,'5',$hash,$key,static fn(array $context): bool => true,$wrongSession),'FORBIDDEN');
reject(fn()=>Operation::execute($db,$actor,'102','101',$draft,'5',$hash,$key,static fn(array $context): bool => true,$session),'NOT_FOUND');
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
check(rows($second)===$before&&untouched($second)===$other&&countOps($second)===[0,0],'no partial media, lifecycle or operation visible after audit failure');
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
reject(fn()=>Operation::execute($second,$actor,'101','101',$draft,'5',$hash,$key,static fn(array $ctx): bool => false,$session),'FORBIDDEN');
$again=$run($second,$key);
check($again===array_replace($first,['replayed'=>true]),'persistent replay from independent session');
$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=?')->execute([$session]);
reject(fn()=>$run($second,$key),'UNAUTHENTICATED');
$db->prepare('UPDATE auth_sessions SET revoked_at=NULL WHERE token_hash=?')->execute([$session]);
reject(fn()=>$run($second,$key,'4'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>$run($second,'catalog-ci-role-commit-002'),'MEDIA_VERSION_CONFLICT');
check(countOps($second)===[1,1]&&rows($second)===$committed,'replay and conflicts do not mutate');
$record=$second->query('SELECT * FROM catalog_media_role_operations')->fetch();
$event=$second->query("SELECT * FROM platform_audit_event_records WHERE resource_kind='catalog_media_role_operation'")->fetch();
check((string)$record['merchant_id']==='101'&&(string)$record['product_id']==='101'&&(string)$record['draft_id']===$draft&&(string)$record['revision']==='5','operation scope and revision recorded');
check($record['before_fingerprint']===$hash&&$record['after_fingerprint']===$first['after_fingerprint']&&$event['detail_hash']===$record['request_hash']&&(string)$event['actor_user_id']===$actor&&$event['resource_reference']===$first['operation_id'],'audit linked to operation and actor');
$otherRows=static fn($rs)=>array_values(array_filter($rs,static fn($r)=>(string)$r['merchant_id']!=='101'||(string)$r['product_id']!=='101'||$r['media_kind']!=='image'));
check($otherRows($committed)===$otherRows($before)&&count($committed)===count($before),'other rows and row count unchanged');
foreach ($other['products'] as &$row) if ((string)$row['id']==='101') {$row['status']=0;$row['review_status']=null;}
unset($row);
check(untouched($second)===$other,'classification invalidates approval and sale only on target; preserves publication history');
check($second->query('SELECT * FROM catalog_product_drafts ORDER BY id')->fetchAll()===$drafts&&$second->query('SELECT * FROM catalog_product_draft_revisions ORDER BY merchant_id,draft_id,revision')->fetchAll()===$revisions,'operation leaves saved draft history unchanged');
echo "Catalog media operation real MySQL: $checks checks passed (committed classification, persistent replay, role, tenant, audit atomicity; isolated CI only)\n";

$checks=0;
$approveFixture();
$baseline=rows($db);$baselineBusiness=untouched($db);
$own=(string)$db->query("SELECT object_key FROM catalog_image_assets WHERE merchant_id=101 LIMIT 1")->fetchColumn();
$foreign=(string)$db->query("SELECT object_key FROM catalog_image_assets WHERE merchant_id=102 LIMIT 1")->fetchColumn();
check($own!==''&&$foreign!==''&&$own!==$foreign,'actual uploaded asset fixtures');
$db->beginTransaction();
try{$priorHash=Candidate::snapshot($db,'101','101')['fingerprint'];$db->commit();}finally{if($db->inTransaction())$db->rollBack();}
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
$add=static fn(PDO $conn,string $request,string $version='6',?string $expected=null)=>Operation::executeAdditive($conn,$actor,'101','101',$draft,$version,$expected??$priorHash,$request,static fn(array $context): bool => true,$session);
reject(fn()=>Operation::execute($db,$actor,'101','101',$draft,'6',$priorHash,$addKey,static fn(array $context): bool => true,$session),'MEDIA_DRAFT_INCOMPATIBLE');
reject(fn()=>$add($db,$addKey,'5'),'VERSION_CONFLICT');
reject(fn()=>$add($db,$addKey,'6',str_repeat('0',64)),'MEDIA_VERSION_CONFLICT');
reject(fn()=>Operation::executeAdditive($db,$actor,'102','101',$draft,'6',$priorHash,$addKey,static fn(array $context): bool => true,$session),'NOT_FOUND');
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
foreach ($expectedBusiness['products'] as &$p) if ((string)$p['id']==='101') {$p['cover_key']=$own;$p['status']=0;$p['review_status']=null;}
unset($p);
foreach ($expectedBusiness['product_skus'] as &$sku) if ((string)$sku['id']==='201') $sku['image_key']=$own;
unset($sku);
check(untouched($second)===$expectedBusiness,'additive change invalidates target approval and sale, preserves publication history and unrelated rows');
check($add($second,$addKey)===array_replace($result,['replayed'=>true]),'persistent additive replay');
reject(fn()=>Operation::execute($second,$actor,'101','101',$draft,'6',$priorHash,$addKey,static fn(array $context): bool => true,$session),'IDEMPOTENCY_CONFLICT');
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

$checks=0;
$baselineRows=rows($db);$baselineBusiness=untouched($db);$removalHash=$result['after_fingerprint'];
$db->beginTransaction();
try {
    $remove=$input;$remove['draft_id']=$draft;$remove['expected_version']='6';$remove['idempotency_key']='catalog-ci-removal-draft-001';
    $remove['media']['gallery']=array_values(array_filter($remove['media']['gallery'],static fn($r)=>$r['object_key']!==$own));
    $remove['media']['cover_key']=null;
    $remove['media']['sku_images']=array_values(array_filter($remove['media']['sku_images'],static fn($r)=>$r['sku_code']!==$skuCode));
    $saved=CatalogDraftService::save($db,$actor,$remove);
    check($saved['revision']==='7','explicit removal draft saved');
    $id=$liveImages[$own]['id'];
    $confirm=['media_ids'=>[$id],'sku_ids'=>['201'],'clear_cover'=>true];
    $preview=static fn(array $c,string $rev='7',?string $fp=null)=>Candidate::previewRemoval($db,'101','101',$draft,$rev,$fp??$removalHash,$c);
    reject(fn()=>$preview($confirm,'6'),'VERSION_CONFLICT');
    reject(fn()=>$preview($confirm,'7',str_repeat('0',64)),'MEDIA_VERSION_CONFLICT');
    reject(fn()=>Candidate::previewRemoval($db,'102','101',$draft,'7',$removalHash,$confirm),'NOT_FOUND');
    reject(fn()=>$preview(['media_ids'=>[],'sku_ids'=>['201'],'clear_cover'=>true]),'MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
    reject(fn()=>$preview(['media_ids'=>[$id,$id],'sku_ids'=>['201'],'clear_cover'=>true]),'MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
    reject(fn()=>$preview(['media_ids'=>[$id],'sku_ids'=>[],'clear_cover'=>true]),'MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
    reject(fn()=>$preview(['media_ids'=>[$id],'sku_ids'=>['201'],'clear_cover'=>false]),'MEDIA_REMOVAL_CONFIRMATION_REQUIRED');
    $plan=$preview($confirm);
    check($plan['remove_media_ids']===[$id]&&$plan['clear_sku_ids']===['201']&&$plan['clear_cover']&&!$plan['execution_allowed'],'exact read-only removal plan');
    check(count($plan['retain_media_ids'])===2,'retained rows explicit');
    check(rows($db)===$baselineRows&&untouched($db)===$baselineBusiness&&countOps($db)===[2,2],'preview never mutates live state');
    $db->rollBack();
} finally {if ($db->inTransaction()) $db->rollBack();}
check(rows($second)===$baselineRows&&untouched($second)===$baselineBusiness,'preview rollback unchanged');
// Save a real compatible reordered draft and race the same persistent key.
$db->beginTransaction();
try {
    $race=$input;$race['draft_id']=$draft;$race['expected_version']='6';$race['idempotency_key']='catalog-ci-race-draft-001';
    $race['media']['gallery']=array_reverse($race['media']['gallery']);
    $saved=CatalogDraftService::save($db,$actor,$race);
    check($saved['revision']==='7','race draft saved');
    $db->commit();
} finally {if ($db->inTransaction()) $db->rollBack();}
$dir=sys_get_temp_dir().'/catalog-race-'.bin2hex(random_bytes(8));
if (!mkdir($dir,0700)) throw new RuntimeException('Race directory unavailable');
$workers=[];$outputs=[];$key='catalog-ci-race-apply-001';
try {
    $db->beginTransaction();
    $lock=$db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$lock->execute([$actor]);$lock->fetchColumn();$lock->closeCursor();
    for ($i=0;$i<2;$i++) {
        $cmd=[PHP_BINARY,__DIR__.'/catalog_media_role_worker.php',$actor,$draft,'7',$removalHash,$key,$dir.'/ready'.$i,$session];
        $proc=proc_open($cmd,[0=>['pipe','r'],1=>['file',$dir.'/out'.$i,'w'],2=>['file',$dir.'/err'.$i,'w']],$pipes);
        if (!is_resource($proc)) throw new RuntimeException('Worker start failed');
        fclose($pipes[0]);$workers[]=$proc;
    }
    $deadline=microtime(true)+8;
    while ((!is_file($dir.'/ready0')||!is_file($dir.'/ready1'))&&microtime(true)<$deadline) usleep(10000);
    check(is_file($dir.'/ready0')&&is_file($dir.'/ready1'),'two independent processes ready while actor lock held');
    $db->commit();
    foreach ($workers as $i=>$proc) {
        $status=proc_close($proc);unset($workers[$i]);
        if ($status!==0) throw new RuntimeException('Race worker failed: '.$status);
        $outputs[]=json_decode(file_get_contents($dir.'/out'.$i),true,16,JSON_THROW_ON_ERROR);
    }
} finally {
    if ($db->inTransaction()) $db->rollBack();
    foreach ($workers as $proc) {proc_terminate($proc);proc_close($proc);}
    foreach (glob($dir.'/*') as $f) unlink($f);
    rmdir($dir);
}
check(count($outputs)===2&&$outputs[0]['replayed']!==$outputs[1]['replayed'],'one commit and one concurrent replay');
check($outputs[0]['operation_id']===$outputs[1]['operation_id']&&$outputs[0]['after_fingerprint']===$outputs[1]['after_fingerprint'],'same durable operation receipt');
check(countOps($second)===[3,3],'exactly one additional operation and audit');
$second->beginTransaction();
try {
    $fresh=Candidate::snapshot($second,'101','101');
    check($fresh['fingerprint']===$outputs[0]['after_fingerprint']&&$fresh['fingerprint']!==$removalHash,'race committed new fingerprint');
    $byKey=array_column($fresh['state']['images'],null,'object_key');
    check($byKey[$own]['sort_order']==='1'&&$byKey['demo-products/orange.jpg']['sort_order']==='2','one final intended order');
    $second->commit();
} finally {if ($second->inTransaction()) $second->rollBack();}
check(count(rows($second))===count($baselineRows)&&untouched($second)===$baselineBusiness,'no duplicate media or unrelated changes');
echo "Catalog removal preview and concurrent replay real MySQL: $checks checks passed (explicit scope, no deletion, two process commit/replay, audit uniqueness; isolated CI only)\n";

$restore=$db->prepare('UPDATE products SET status=?,review_status=?,published_at=? WHERE merchant_id=101 AND id=101');
$restore->execute([$originalLifecycle['status'],$originalLifecycle['review_status'],$originalLifecycle['published_at']]);

$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash IN (?,?)')->execute([$session,$wrongSession]);
