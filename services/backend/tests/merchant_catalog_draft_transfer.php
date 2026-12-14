<?php
declare(strict_types=1);
use app\MerchantCatalogReviewDecision as Review;
require_once __DIR__.'/../src/app/MerchantCatalogReviewDecision.php';
require_once __DIR__.'/../src/app/MerchantCatalogDraftTransfer.php';
require_once __DIR__.'/../src/app/CatalogDraftInput.php';
require_once __DIR__.'/../src/app/CatalogDraftService.php';
require_once __DIR__.'/../src/app/CatalogTransferProvenance.php';
require_once __DIR__.'/../src/app/CatalogProductCreation.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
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
    $db->exec("UPDATE merchant_catalog_drafts SET revision=2 WHERE id=996201");
    reject($guard,'TRANSFER_SCOPE_CONFLICT');
    reject(fn()=>app\CatalogProductCreation::inspect($db,'996201',$r['draft_id'],'1'),'TRANSFER_SCOPE_CONFLICT');

    reject(fn()=>$transfer($admin,$policy),'VERSION_CONFLICT');
    $db->exec("UPDATE merchant_catalog_drafts SET revision=1 WHERE id=996201");
    check($guard()['candidate_id']==='996201','source restored in isolated fixture');
    $db->exec("UPDATE catalog_product_drafts SET revision=2 WHERE merchant_id=996201");
    reject($guard,'VERSION_CONFLICT');
    reject(fn()=>$transfer($admin,$policy),'TRANSFER_CONFLICT');
    $db->exec("UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE user_id=996201");
    reject(fn()=>$transfer($admin,$policy),'FORBIDDEN');
    $db->rollBack();
}finally{if($db->inTransaction())$db->rollBack();}
check((string)$db->query('SELECT COUNT(*) FROM catalog_product_drafts WHERE merchant_id=996201')->fetchColumn()==='0','rollback');
echo "R1-02D/E real MySQL merchant draft transfer and creation provenance: $n checks passed\n";
