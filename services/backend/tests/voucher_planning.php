<?php
declare(strict_types=1);
use app\VoucherPlanningService as V;
require dirname(__DIR__).'/src/app/VoucherPlanningService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
function conn():PDO{return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME'),getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
if(($argv[1]??'')==='worker'){
    try{V::plan(conn(),'merchant',(int)$argv[2],101,'race','dispatch',7,(int)$argv[3]);echo 'planned';}catch(DomainException $e){echo $e->getMessage();}
    exit(0);
}
$db=conn();$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('Failed: '.$label);$checks++;echo "PASS $label\n";}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function snapshot(PDO $db):array{return [$db->query('SELECT * FROM voucher_accounts ORDER BY id')->fetchAll(),$db->query('SELECT * FROM voucher_dispatch_batches ORDER BY id')->fetchAll(),$db->query('SELECT * FROM voucher_lifecycle_intents ORDER BY id')->fetchAll()];}
$db->exec("INSERT INTO voucher_accounts(user_id,merchant_id) VALUES (104,NULL),(NULL,101),(NULL,102),(103,NULL),(105,201)");
$b=V::createBatch($db,101,'batch-a',10);
check($b['state']==='draft'&&$b['planned_units']==='10','draft batch only');
check(V::createBatch($db,101,'batch-a',10)===$b,'batch idempotency');
reject(fn()=>V::createBatch($db,101,'batch-a',11),'IDEMPOTENCY_CONFLICT');
reject(fn()=>V::createBatch($db,102,'batch-a',10),'IDEMPOTENCY_CONFLICT');
reject(fn()=>V::createBatch($db,103,'disabled-batch',10),'INACTIVE_ACTOR');
reject(fn()=>V::createBatch($db,101,'zero-batch',0),'INVALID_INTENT');
$id=$b['id'];
$r=V::plan($db,'user',104,101,'draft-a','dispatch',6,$id);
check($r['state']==='draft'&&!$r['replayed'],'dispatch intent not issuance');
$before=snapshot($db);
$replay=V::plan($db,'user',104,101,'draft-a','dispatch',6,$id);
check($replay['id']===$r['id']&&$replay['replayed']&&snapshot($db)===$before,'intent replay no duplicate allocation');
reject(fn()=>V::plan($db,'user',104,101,'draft-a','dispatch',5,$id),'IDEMPOTENCY_CONFLICT');
reject(fn()=>V::plan($db,'merchant',101,101,'over-cap','dispatch',5,$id),'PLAN_CAPACITY_EXCEEDED');
reject(fn()=>V::plan($db,'merchant',101,101,'bad-batch','dispatch',1,99999),'INVALID_BATCH');
reject(fn()=>V::plan($db,'merchant',101,101,'missing-batch','dispatch',1),'INVALID_INTENT');
reject(fn()=>V::plan($db,'merchant',101,101,'wrong-kind','redeem',1,$id),'INVALID_INTENT');
reject(fn()=>V::plan($db,'merchant',101,101,'unsupported','transfer',1),'INVALID_INTENT');
reject(fn()=>V::plan($db,'user',101,101,'missing-account','release',1),'ACCOUNT_NOT_FOUND');
reject(fn()=>V::plan($db,'user',103,101,'inactive','release',1),'INACTIVE_OWNER');
reject(fn()=>V::plan($db,'user',105,101,'ambiguous','release',1),'INVALID_ACCOUNT_OWNER');
reject(fn()=>V::plan($db,'user',104,103,'disabled','release',1),'INACTIVE_ACTOR');
check(snapshot($db)===$before,'all rejected requests leave drafts and balances unchanged');
check(!V::plan($db,'merchant',101,101,'draft-a','dispatch',4,$id)['replayed'],'same key distinct owner');
foreach(['release','ownership','redeem','destroy'] as $kind){
    check(V::plan($db,'merchant',101,101,'plan-'.$kind,$kind,1)['state']==='draft',$kind.' intent only');
}
$race=V::createBatch($db,101,'batch-race',10)['id'];
$procs=[];
foreach([101,102] as $merchant){
    $p=proc_open([PHP_BINARY,__FILE__,'worker',(string)$merchant,(string)$race],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('worker start failed');
    fclose($pipes[0]);$procs[]=[$p,$pipes];
}
$res=[];
foreach($procs as [$p,$pipes]){$res[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('worker failed '.$err);}
sort($res);
check($res===['PLAN_CAPACITY_EXCEEDED','planned'],'independent sessions cannot overallocate batch');
$rows=$db->query('SELECT b.id,b.allocated_units,COALESCE(SUM(i.planned_units),0) AS actual FROM voucher_dispatch_batches b LEFT JOIN voucher_lifecycle_intents i ON i.batch_id=b.id GROUP BY b.id,b.allocated_units ORDER BY b.id')->fetchAll();
check(count($rows)===2&&(int)$rows[0]['allocated_units']===10&&(int)$rows[1]['allocated_units']===7,'batch planned allocations exact');
foreach($rows as $row)check((string)$row['allocated_units']===(string)$row['actual'],'independent batch reconciliation');
check((int)$db->query('SELECT COUNT(*) FROM voucher_accounts WHERE balance_units<>0')->fetchColumn()===0,'all real voucher balances remain zero');
check((int)$db->query("SELECT COUNT(*) FROM voucher_lifecycle_intents WHERE state<>'draft'")->fetchColumn()===0,'no executed lifecycle records');
echo "Voucher planning real MySQL: $checks checks passed (draft lifecycle, idempotency, scope, capacity, concurrency, reconciliation, no balance changes)\n";
