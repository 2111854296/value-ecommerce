<?php
declare(strict_types=1);
use app\MerchantCatalogReviewDecision as Review;
require_once __DIR__.'/../src/app/MerchantCatalogReviewDecision.php';
require_once __DIR__.'/../src/app/MerchantCatalogDraftTransfer.php';
require_once __DIR__.'/../src/app/CatalogDraftInput.php';
require_once __DIR__.'/../src/app/CatalogDraftService.php';
require_once __DIR__.'/../src/app/CatalogTransferProvenance.php';
require_once __DIR__.'/../src/app/CatalogDraftRead.php';
require_once __DIR__.'/../src/app/CatalogImageUpload.php';
require_once __DIR__.'/../src/app/CatalogProductCreation.php';
require_once __DIR__.'/../src/app/CatalogCreationReceiptIssuer.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1')exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$n=0;
function check(bool $ok,string $m):void{global $n;if(!$ok)throw new RuntimeException($m);$n++;}
function reject(callable $f,string $m):void{try{$f();}catch(DomainException|InvalidArgumentException $e){check($e->getMessage()===$m,$m);return;}throw new RuntimeException('Expected '.$m);}
$db->beginTransaction();
try{
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(996201,'ci-review-admin',1),(996202,'ci-review-merchant',1)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status) VALUES(996201,'ci-review-m1','CI Review 1',1),(996202,'ci-review-m2','CI Review 2',1)");
    $db->exec("INSERT INTO user_roles(user_id,role_id) SELECT 996201,id FROM roles WHERE code='platform-admin' AND scope='platform'");
    $db->exec("INSERT INTO merchant_catalog_drafts(id,merchant_id,revision,created_by) VALUES(996201,996201,1,996202)");
    $db->exec("INSERT INTO merchant_catalog_draft_revisions(merchant_id,draft_id,revision,actor_user_id,request_key,request_hash,payload) VALUES(996201,996201,1,996202,'ci-review-decision-draft',REPEAT('a',64),JSON_OBJECT('name','CI Review'))");
    $db->exec("INSERT INTO merchant_catalog_review_candidates(id,merchant_id,draft_id,revision,actor_user_id,request_key,payload_sha256) SELECT 996201,merchant_id,draft_id,revision,996202,'ci-review-decision-submit',SHA2(CAST(payload AS CHAR),256) FROM merchant_catalog_draft_revisions WHERE draft_id=996201");
    $admin=str_repeat('1',64);$merchant=str_repeat('2',64);$key=str_repeat('3',32);
    $s=$db->prepare('INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES(?,?,?,?,?)');
    $s->execute([$admin,996201,'admin',null,'2090-01-01']);$s->execute([$merchant,996202,'merchant',996201,'2090-01-01']);

    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(996201,996201,'CI Transfer Category',1)");
    $leaf=(string)$db->query("SELECT leaf.id FROM platform_catalog_categories leaf JOIN platform_catalog_categories parent ON parent.id=leaf.parent_id JOIN platform_catalog_categories root ON root.id=parent.parent_id AND root.parent_id IS NULL WHERE NOT EXISTS(SELECT 1 FROM platform_catalog_categories c WHERE c.parent_id=leaf.id) ORDER BY leaf.id LIMIT 1")->fetchColumn();
    check($leaf!=='','platform leaf fixture');
    $body=['merchant_public_id'=>'ci-review-m1','category_id'=>'996201','platform_category_id'=>$leaf,'name'=>'CI Transfer','skus'=>[['sku_code'=>'CI-TRANSFER-996201','price'=>'12.34']],'idempotency_key'=>'ci-transfer-source-001'];
    $payload=app\CatalogDraftInput::parse(json_encode($body,JSON_THROW_ON_ERROR));
    unset($payload['idempotency_key'],$payload['draft_id'],$payload['expected_version']);
    $s=$db->prepare('UPDATE merchant_catalog_draft_revisions SET payload=? WHERE draft_id=996201 AND revision=1');
    $s->execute([json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    $db->exec("UPDATE merchant_catalog_review_candidates c JOIN merchant_catalog_draft_revisions r ON r.merchant_id=c.merchant_id AND r.draft_id=c.draft_id AND r.revision=c.revision SET c.payload_sha256=SHA2(CAST(r.payload AS CHAR),256) WHERE c.id=996201");
    $policy=static fn(array $v):bool=>$v['actor_user_id']==='996201'&&$v['merchant_id']==='996201'&&$v['candidate_id']==='996201';
    $transfer=fn(string $token,?callable $p=null,string $rev='1',string $m='996201')=>app\MerchantCatalogDraftTransfer::transfer($db,$token,$m,'996201',$rev,$p);
    reject(fn()=>$transfer($admin),'TRANSFER_DISABLED');
    reject(fn()=>$transfer($merchant,$policy),'FORBIDDEN');
    reject(fn()=>$transfer($admin,$policy),'REVIEW_REQUIRED');
    Review::record($db,$admin,'996201','996201','1','accept_candidate',$key,$policy);
    reject(fn()=>$transfer($admin,$policy,'2'),'VERSION_CONFLICT');
    reject(fn()=>$transfer($admin,$policy,'1','996202'),'NOT_FOUND');
    reject(fn()=>$transfer($admin,static fn(array $v):bool=>false),'FORBIDDEN');
    $r=$transfer($admin,$policy);
    check(!$r['replayed']&&!$r['publication_allowed']&&$r['revision']==='1','transfer');
    check($transfer($admin,$policy)===array_replace($r,['replayed'=>true]),'replay');
    check((string)$db->query('SELECT COUNT(*) FROM catalog_product_drafts WHERE merchant_id=996201')->fetchColumn()==='1','one platform draft');
    check((string)$db->query('SELECT COUNT(*) FROM products WHERE merchant_id=996201')->fetchColumn()==='0','no live product');
    check((string)$db->query('SELECT COUNT(*) FROM platform_audit_event_records WHERE actor_user_id=996201 AND resource_kind="merchant_catalog_draft_transfer"')->fetchColumn()==='1','transfer audit');
    $guard=fn()=>app\CatalogTransferProvenance::verify($db,'996201',$r['draft_id'],'1');
    check($guard()['candidate_id']==='996201','verified source provenance');
    $pre=app\CatalogProductCreation::inspect($db,'996201',$r['draft_id'],'1');
    check(!$pre['execution_allowed']&&strlen($pre['fingerprint'])===64,'creation preflight remains closed');
    $issueKey=str_repeat('7',32);
    $issue=fn(?callable $p=null,?string $fp=null,string $token='')=>app\CatalogCreationReceiptIssuer::issue($db,$token===''?$admin:$token,'996201',$r['draft_id'],'1',$fp??$pre['fingerprint'],$issueKey,$p);
    reject(fn()=>$issue(),'ISSUANCE_DISABLED');
    reject(fn()=>$issue($policy,null,$merchant),'FORBIDDEN');
    reject(fn()=>$issue(static fn(array $v):bool=>false),'FORBIDDEN');
    reject(fn()=>$issue($policy,str_repeat('0',64)),'PUBLICATION_SCOPE_CONFLICT');
    $receiptPolicy=static fn(array $v):bool=>$v['actor_user_id']==='996201'&&$v['source']['candidate_id']==='996201';
    $issued=$issue($receiptPolicy);
    check(!$issued['replayed']&&!$issued['publication_allowed'],'candidate receipt issued');
    check($issue($receiptPolicy)===array_replace($issued,['replayed'=>true]),'receipt replay');
    $st=$db->prepare('SELECT request_hash FROM catalog_product_creation_receipts WHERE receipt_ref=?');
    $st->execute([$issued['receipt_ref']]);
    check($st->fetchColumn()===app\CatalogProductCreation::requestHash('996201','996201',$r['draft_id'],'1',$pre['fingerprint'],$issueKey,$issued['receipt_ref']),'receipt bound to execution hash');

    // Persist synthetic fixtures so the real execution service can own its
    // own transaction. This test is run LAST in the disposable CI database.
    $db->commit();
}finally{if($db->inTransaction())$db->rollBack();}
$actor='996201';$tenant='996201';$draft=$r['draft_id'];$revision='1';
$fp=$pre['fingerprint'];$ref=$issued['receipt_ref'];
$execute=fn(?string $token=null,?string $request=null,?string $receipt=null)=>app\CatalogProductCreation::execute($db,$actor,$tenant,$draft,$revision,$fp,$request??$issueKey,$receipt??$ref,$token??$admin);
$scalar=function(string $sql,array $args=[])use($db){$s=$db->prepare($sql);$s->execute($args);return $s->fetchColumn();};
$unchanged=function()use($scalar,$tenant,$ref):bool{return (string)$scalar('SELECT COUNT(*) FROM products WHERE merchant_id=?',[$tenant])==='0'&&(string)$scalar('SELECT COUNT(*) FROM catalog_product_creation_links WHERE merchant_id=?',[$tenant])==='0'&&$scalar('SELECT operation_id FROM catalog_product_creation_receipts WHERE receipt_ref=?',[$ref])===null;};
reject(fn()=>$execute($merchant),'UNAUTHENTICATED');
reject(fn()=>$execute($admin,str_repeat('8',32)),'PUBLICATION_APPROVAL_REQUIRED');
check($unchanged(),'wrong actor or request leaves catalog unchanged');
$db->exec("UPDATE merchant_catalog_drafts SET revision=2 WHERE id=996201");
reject(fn()=>$execute(),'TRANSFER_SCOPE_CONFLICT');
check($unchanged(),'source drift leaves receipt unconsumed');
$db->exec("UPDATE merchant_catalog_drafts SET revision=1 WHERE id=996201");
$db->exec("UPDATE catalog_product_drafts SET revision=2 WHERE merchant_id=996201");
reject(fn()=>$execute(),'VERSION_CONFLICT');
check($unchanged(),'target drift leaves receipt unconsumed');
$db->exec("UPDATE catalog_product_drafts SET revision=1 WHERE merchant_id=996201");
$st=$db->prepare('UPDATE catalog_product_creation_receipts SET revoked_at=UTC_TIMESTAMP() WHERE receipt_ref=?');
$st->execute([$ref]);
reject(fn()=>$execute(),'PUBLICATION_APPROVAL_REQUIRED');
check($unchanged(),'revoked receipt cannot create');
$st=$db->prepare('UPDATE catalog_product_creation_receipts SET revoked_at=NULL,expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE receipt_ref=?');
$st->execute([$ref]);
reject(fn()=>$execute(),'PUBLICATION_APPROVAL_REQUIRED');
check($unchanged(),'expired receipt cannot create');
$st=$db->prepare('UPDATE catalog_product_creation_receipts SET expires_at=UTC_TIMESTAMP()+INTERVAL 5 MINUTE WHERE receipt_ref=?');
$st->execute([$ref]);
// Inject a synthetic audit collision to prove rollback after writes.
$collision=hash('sha256','catalog-media-role:'.$actor.':'.$issueKey);
$st=$db->prepare("INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash) VALUES(?,?,'ci_probe','synthetic','collision_probe','test',?)");
$st->execute([$actor,$collision,str_repeat('0',64)]);
$failed=false;
try{$execute();}catch(PDOException $e){$failed=(int)($e->errorInfo[1]??0)===1062;}
check($failed&&$unchanged(),'audit failure rolls back creation and consumption');
// No DELETE grant required: move only the synthetic collision key.
$st=$db->prepare("UPDATE platform_audit_event_records SET event_key=? WHERE event_key=? AND resource_kind='ci_probe'");
$st->execute([hash('sha256','r102e3-retired-collision'),$collision]);
$result=$execute();
check(!$result['replayed'],'first execution committed');
$product=$result['product_id'];
check((string)$scalar('SELECT COUNT(*) FROM products WHERE merchant_id=?',[$tenant])==='1','one product');
check((string)$scalar('SELECT status FROM products WHERE merchant_id=? AND id=?',[$tenant,$product])==='0','not on sale');
check($scalar('SELECT published_at FROM products WHERE merchant_id=? AND id=?',[$tenant,$product])===null,'not published');
check($scalar('SELECT review_status FROM products WHERE merchant_id=? AND id=?',[$tenant,$product])===null,'not formally approved');
check((string)$scalar('SELECT COUNT(*) FROM product_skus WHERE merchant_id=? AND product_id=?',[$tenant,$product])==='1','one SKU');
check((string)$scalar('SELECT price FROM product_skus WHERE merchant_id=? AND product_id=?',[$tenant,$product])==='12.34','exact reviewed price');
check((string)$scalar('SELECT COUNT(*) FROM inventory WHERE merchant_id=?',[$tenant])==='0','no inventory invented');
check((string)$scalar('SELECT operation_id FROM catalog_product_creation_receipts WHERE receipt_ref=?',[$ref])===$result['operation_id'],'receipt consumed by operation');
check($execute()===array_replace($result,['replayed'=>true]),'durable replay');
check((string)$scalar('SELECT COUNT(*) FROM catalog_product_creation_links WHERE merchant_id=?',[$tenant])==='1','no duplicate product link');
echo "R1-02E3 real MySQL reviewed creation end-to-end: $n checks passed (including setup, issue, consume, drift, rollback, replay and unpublished state)\n";
$n=0;
require_once __DIR__.'/../src/app/CatalogProductStatus.php';
$db->beginTransaction();
try{
    $state=fn()=>app\CatalogProductStatus::inspect($db,$tenant,$product);
    $before=$state();
    $change=fn(string $action,?callable $p=null,?string $token=null,?string $fp=null,string $key='99999999999999999999999999999999')=>app\CatalogProductStatus::transition($db,$token??$admin,$tenant,$product,$action,$fp??$before['fingerprint'],$key,$p);
    $allow=static fn(array $v):bool=>$v['actor_user_id']==='996201'&&$v['merchant_id']==='996201';
    check($before['status']===0&&$before['review_status']===null&&!$before['stock_available'],'created product remains offline and unapproved');
    reject(fn()=>$change('approve'),'STATUS_TRANSITION_DISABLED');
    reject(fn()=>$change('approve',$allow,$merchant),'FORBIDDEN');
    reject(fn()=>$change('approve',static fn(array $v):bool=>false),'FORBIDDEN');
    reject(fn()=>$change('approve',$allow,null,str_repeat('0',64)),'VERSION_CONFLICT');
    reject(fn()=>$change('publish',$allow),'SALE_NOT_READY');
    check($state()===$before,'denials do not mutate product');
    $db->exec("UPDATE merchants SET review_status='approved',approved_at=UTC_TIMESTAMP() WHERE id=996201");
    $admitted=$state();
    $approved=$change('approve',$allow,null,$admitted['fingerprint']);
    check($approved['after']['review_status']==='approved'&&$approved['after']['status']===0,'formal approval does not publish');
    reject(fn()=>$change('publish',$allow,null,$approved['after']['fingerprint'],str_repeat('a',32)),'SALE_NOT_READY');
    check($state()['published_at']===null,'no stock no publication');
    check((string)$scalar("SELECT COUNT(*) FROM platform_audit_event_records WHERE resource_kind='catalog_product_status' AND resource_reference=?",[$tenant.':'.$product])==='1','approval audit recorded');
    $db->rollBack();
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
$db->beginTransaction();
try{check($state()['review_status']===null,'rollback restores unapproved state');}finally{$db->rollBack();}
$db->exec("UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE user_id=996201");
reject(fn()=>$execute(),'UNAUTHENTICATED');
echo "R1-02F1 real MySQL formal status candidate: $n checks passed\n";
