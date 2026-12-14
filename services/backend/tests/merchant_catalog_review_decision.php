<?php
declare(strict_types=1);
use app\MerchantCatalogReviewDecision as Review;
require_once __DIR__.'/../src/app/MerchantCatalogReviewDecision.php';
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
    $policy=static fn(array $v):bool=>$v['actor_user_id']==='996201'&&$v['merchant_id']==='996201'&&$v['candidate_id']==='996201';
    $apply=fn(string $token,string $decision,?callable $p=null,string $rev='1',string $m='996201')=>Review::record($db,$token,$m,'996201',$rev,$decision,$key,$p);
    reject(fn()=>$apply($admin,'accept_candidate'),'REVIEW_DISABLED');
    reject(fn()=>$apply($merchant,'accept_candidate',$policy),'FORBIDDEN');
    reject(fn()=>$apply($admin,'accept_candidate',static fn(array $v):bool=>false),'FORBIDDEN');
    reject(fn()=>$apply($admin,'accept_candidate',$policy,'2'),'VERSION_CONFLICT');
    reject(fn()=>$apply($admin,'accept_candidate',$policy,'1','996202'),'NOT_FOUND');
    reject(fn()=>$apply($admin,'approved',$policy),'INVALID_REQUEST');
    $r=$apply($admin,'accept_candidate',$policy);
    check(!$r['replayed']&&!$r['publication_allowed']&&$r['revision']==='1','review recorded only');
    check($apply($admin,'accept_candidate',$policy)===array_replace($r,['replayed'=>true]),'exact replay');
    reject(fn()=>$apply($admin,'reject_candidate',$policy),'REVIEW_DECISION_CONFLICT');
    check((string)$db->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE actor_user_id=996201 AND resource_kind='merchant_catalog_review_decision'")->fetchColumn()==='1','one immutable decision');
    check((string)$db->query("SELECT COUNT(*) FROM products WHERE merchant_id=996201")->fetchColumn()==='0','no product publication');
    $db->exec("UPDATE merchant_catalog_drafts SET revision=2 WHERE id=996201");
    reject(fn()=>$apply($admin,'accept_candidate',$policy),'VERSION_CONFLICT');
    $db->exec("UPDATE merchant_catalog_drafts SET revision=1 WHERE id=996201");
    $db->exec("UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE user_id=996201");
    reject(fn()=>$apply($admin,'accept_candidate',$policy),'FORBIDDEN');
    $db->rollBack();
}finally{if($db->inTransaction())$db->rollBack();}
check((string)$db->query("SELECT COUNT(*) FROM platform_audit_event_records WHERE actor_user_id=996201")->fetchColumn()==='0','rollback');
echo "R1-02C real MySQL merchant review decision: $n checks passed\n";
