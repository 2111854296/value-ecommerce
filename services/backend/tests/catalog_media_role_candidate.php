<?php
declare(strict_types=1);
use app\CatalogMediaRoleCandidate as Candidate;
require dirname(__DIR__).'/src/app/CatalogImageUpload.php';
require dirname(__DIR__).'/src/app/CatalogMediaRoleCandidate.php';
if (PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1') exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$checks=0;
function check(bool $ok,string $name): void {global $checks;if (!$ok) throw new RuntimeException('Failed: '.$name);$checks++;}
function reject(callable $fn,string $code): void {
    try {$fn();} catch (DomainException $e) {check($e->getMessage()===$code,$code);return;}
    throw new RuntimeException('Expected '.$code);
}
function state(PDO $db): array {
    return $db->query('SELECT * FROM product_media ORDER BY id')->fetchAll();
}
$before=state($db);
try {
    $db->beginTransaction();
    $snap=Candidate::snapshot($db,'101','101');
    $rows=$snap['state']['images'];
    check(count($rows)===2,'fixture two historical images');
    $ids=array_column($rows,'id','object_key');
    $apple=$ids['demo-products/apple.jpg'];$orange=$ids['demo-products/orange.jpg'];
    $plan=['gallery'=>[$orange],'detail'=>[$apple]];
    $hash=$snap['fingerprint'];
    reject(fn()=>Candidate::snapshot($db,'102','101'),'NOT_FOUND');
    reject(fn()=>Candidate::apply($db,'101','101',str_repeat('0',64),$plan),'MEDIA_VERSION_CONFLICT');
    reject(fn()=>Candidate::apply($db,'101','101',$hash,['gallery'=>[$apple],'detail'=>[$apple]]),'INVALID_MEDIA_PLAN');
    reject(fn()=>Candidate::apply($db,'101','101',$hash,['gallery'=>[$apple],'detail'=>[]]),'INVALID_MEDIA_PLAN');
    $foreign=(string)$db->query("SELECT id FROM product_media WHERE merchant_id=102 AND product_id=102 LIMIT 1")->fetchColumn();
    reject(fn()=>Candidate::apply($db,'101','101',$hash,['gallery'=>[$apple],'detail'=>[$foreign]]),'INVALID_MEDIA_PLAN');
    $file=getenv('VALUE_CATALOG_LEGACY_IMAGE_ROOT').'/orange.jpg';
    $bytes=file_get_contents($file);
    if ($bytes===false) throw new RuntimeException('Fixture unavailable');
    file_put_contents($file,str_repeat('x',strlen($bytes)));
    $rejected=false;
    try {Candidate::apply($db,'101','101',$hash,$plan);}
    catch (RuntimeException $e) {$rejected=true;}
    finally {file_put_contents($file,$bytes);}
    check($rejected,'corrupt bytes rejected');
    check(state($db)===$before,'failure leaves every media row unchanged');
    $after=Candidate::apply($db,'101','101',$hash,$plan);
    $byKey=array_column($after['state']['images'],null,'object_key');
    check($byKey['demo-products/orange.jpg']['image_role']==='gallery'&&$byKey['demo-products/apple.jpg']['image_role']==='detail','explicit classification');
    check($byKey['demo-products/apple.jpg']['sort_order']==='1'&&$byKey['demo-products/orange.jpg']['sort_order']==='1','independent sort order');
    check($after['state']['product']===$snap['state']['product']&&$after['state']['skus']===$snap['state']['skus'],'cover and SKU association unchanged');
    check($after['fingerprint']!==$hash,'version fingerprint changed');
    reject(fn()=>Candidate::apply($db,'101','101',$hash,$plan),'MEDIA_VERSION_CONFLICT');
    check(Candidate::apply($db,'101','101',$after['fingerprint'],$plan)===$after,'same current plan stable');
    $all=state($db);
    $others=static fn(array $rows): array=>array_values(array_filter($rows,static fn($r)=>(string)$r['merchant_id']!=='101'||(string)$r['product_id']!=='101'||$r['media_kind']!=='image'));
    check($others($all)===$others($before),'other tenant and non-image rows unchanged');
    check(count($all)===count($before),'no insertion or deletion');
    $db->rollBack();
    check(state($db)===$before,'actual rollback restores all media rows');
} finally {if ($db->inTransaction()) $db->rollBack();}
echo "Catalog formal media role candidate real MySQL: $checks checks passed (explicit roles, sort, integrity, tenant, stale fingerprint, rollback; no publication)\n";

require dirname(__DIR__).'/src/app/CatalogDraftInput.php';
require dirname(__DIR__).'/src/app/CatalogDraftService.php';
$checks=0;
$draftBefore=$db->query('SELECT * FROM catalog_product_drafts ORDER BY id')->fetchAll();
$revBefore=$db->query('SELECT * FROM catalog_product_draft_revisions ORDER BY merchant_id,draft_id,revision')->fetchAll();
$auditBefore=$db->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_product_draft'")->fetchColumn();
$second=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$second->exec('SET SESSION innodb_lock_wait_timeout=1');
try {
    $db->beginTransaction();
    $head=$db->query("SELECT CAST(d.id AS CHAR) AS id,CAST(d.revision AS CHAR) AS revision,CAST(r.actor_user_id AS CHAR) AS actor,r.payload FROM catalog_product_drafts d JOIN catalog_product_draft_revisions r ON r.merchant_id=d.merchant_id AND r.draft_id=d.id AND r.revision=d.revision WHERE d.merchant_id=101 AND d.product_id=101")->fetch();
    check($head!==false&&$head['revision']==='4','actual HTTP draft revision');
    $draft=$head['id'];$snap=Candidate::snapshot($db,'101','101');$hash=$snap['fingerprint'];
    reject(fn()=>Candidate::applyDraft($db,'102','101',$draft,'4',$hash),'NOT_FOUND');
    reject(fn()=>Candidate::applyDraft($db,'101','101',$draft,'3',$hash),'VERSION_CONFLICT');
    reject(fn()=>Candidate::applyDraft($db,'101','101',$draft,'4',str_repeat('0',64)),'MEDIA_VERSION_CONFLICT');
    reject(fn()=>Candidate::applyDraft($db,'101','101',$draft,'4',$hash),'MEDIA_DRAFT_INCOMPATIBLE');
    check(state($db)===$before,'all rejected bindings leave rows unchanged');
    // Create a genuine new draft revision through the existing service, inside
    // this isolated rollback-only transaction. Do not mutate saved history.
    $input=json_decode($head['payload'],true,16,JSON_THROW_ON_ERROR);
    $input['draft_id']=$draft;$input['expected_version']='4';$input['idempotency_key']='catalog-ci-role-bound-001';
    $rows=array_column($snap['state']['images'],null,'object_key');
    $item=static fn($r)=>['object_key'=>$r['object_key'],'alt_text'=>$r['alt_text']];
    $input['media']['gallery']=[$item($rows['demo-products/orange.jpg'])];
    $input['media']['detail']=[$item($rows['demo-products/apple.jpg'])];
    $saved=\app\CatalogDraftService::save($db,$head['actor'],$input);
    check($saved['revision']==='5'&&!$saved['replayed'],'new bound draft revision saved');
    reject(fn()=>Candidate::applyDraft($db,'101','101',$draft,'4',$hash),'VERSION_CONFLICT');
    $after=Candidate::applyDraft($db,'101','101',$draft,'5',$hash);
    $byKey=array_column($after['state']['images'],null,'object_key');
    check($byKey['demo-products/orange.jpg']['image_role']==='gallery'&&$byKey['demo-products/apple.jpg']['image_role']==='detail','classification derived from stored draft');
    check($after['state']['product']===$snap['state']['product']&&$after['state']['skus']===$snap['state']['skus'],'live cover and SKU unchanged');
    reject(fn()=>Candidate::applyDraft($db,'101','101',$draft,'5',$hash),'MEDIA_VERSION_CONFLICT');
    check(Candidate::applyDraft($db,'101','101',$draft,'5',$after['fingerprint'])===$after,'same current state stable');
    // A separate real database session cannot acquire the held merchant lock.
    // The bounded timeout proves contention, not throughput or deadlock freedom.
    $second->beginTransaction();$blocked=false;
    try {Candidate::applyDraft($second,'101','101',$draft,'4',$hash);}
    catch (PDOException $e) {$blocked=(int)($e->errorInfo[1]??0)===1205;}
    finally {if ($second->inTransaction()) $second->rollBack();}
    check($blocked,'second independent session lock wait timeout');
    check(state($second)===$before,'uncommitted classification invisible to second session');
    $db->rollBack();
    $second->beginTransaction();
    check(Candidate::snapshot($second,'101','101')['fingerprint']===$hash,'second session acquires lock after rollback');
    $second->rollBack();
    check(state($db)===$before,'media rollback');
    check($db->query('SELECT * FROM catalog_product_drafts ORDER BY id')->fetchAll()===$draftBefore,'draft header rollback');
    check($db->query('SELECT * FROM catalog_product_draft_revisions ORDER BY merchant_id,draft_id,revision')->fetchAll()===$revBefore,'draft revision rollback');
    check($db->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_product_draft'")->fetchColumn()===$auditBefore,'draft audit rollback');
} finally {
    if ($db->inTransaction()) $db->rollBack();
    if ($second->inTransaction()) $second->rollBack();
}
echo "Catalog draft-bound media candidate real MySQL: $checks checks passed (latest revision, stored plan, incompatible edits, two-session lock contention, rollback; no publication)\n";
