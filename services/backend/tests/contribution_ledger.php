<?php
declare(strict_types=1);
use app\ContributionLedger;
require dirname(__DIR__).'/src/app/ContributionLedger.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
function conn():PDO{return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME'),getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
if(($argv[1]??'')==='worker'){
    try{ContributionLedger::post(conn(),'user',104,101,$argv[2],-70);echo 'posted';}catch(DomainException $e){echo $e->getMessage();}
    exit(0);
}
$db=conn();$checks=0;
function check(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException('Failed: '.$name);$checks++;echo "PASS $name\n";}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function post(PDO $db,string $key,int $delta,string $type='user',int $owner=104,int $actor=101):array{return ContributionLedger::post($db,$type,$owner,$actor,$key,$delta);}
function snapshot(PDO $db):array{return [$db->query('SELECT id,balance_units,revision FROM contribution_accounts ORDER BY id')->fetchAll(),$db->query('SELECT account_id,revision,event_key,actor_user_id,delta_units,before_units,after_units FROM contribution_entries ORDER BY account_id,revision')->fetchAll()];}
$db->exec("INSERT INTO merchants(id,public_id,name) VALUES (201,'ci-ledger-malformed','CI fixture only')");
$db->exec("INSERT INTO contribution_accounts(id,user_id,merchant_id) VALUES (1,104,NULL),(2,NULL,101),(3,NULL,102),(4,103,NULL),(5,105,201),(6,102,NULL)");
$r=post($db,'fixture-a',100);
check($r===['revision'=>'1','delta_units'=>'100','before_units'=>'0','after_units'=>'100','replayed'=>false],'exact initial posting');
$after=snapshot($db);
check(post($db,'fixture-a',100)['replayed']&&snapshot($db)===$after,'same event no duplicate');
reject(fn()=>post($db,'fixture-a',101),'IDEMPOTENCY_CONFLICT');
reject(fn()=>post($db,'fixture-a',100,'user',104,102),'IDEMPOTENCY_CONFLICT');
reject(fn()=>post($db,'zero',0),'INVALID_ENTRY');
reject(fn()=>post($db,'too-large',1000000000000001),'INVALID_ENTRY');
reject(fn()=>post($db,'negative-overdraw',-101),'INSUFFICIENT_UNITS');
reject(fn()=>post($db,'missing',1,'user',101),'ACCOUNT_NOT_FOUND');
reject(fn()=>post($db,'disabled',1,'user',103),'INACTIVE_ACCOUNT_OR_ACTOR');
reject(fn()=>post($db,'disabled-actor',1,'user',104,103),'INACTIVE_ACCOUNT_OR_ACTOR');
reject(fn()=>post($db,'malformed',1,'user',105),'INVALID_ACCOUNT_OWNER');
check(snapshot($db)===$after,'rejected posts leave all balances and entries unchanged');
check(post($db,'fixture-a',25,'merchant',101)['after_units']==='25','same key scoped to distinct owner');
check(post($db,'fixture-a',10,'merchant',102)['after_units']==='10','second merchant isolated');
check(post($db,'upper-bound',1000000000000000-25,'merchant',101)['after_units']==='1000000000000000','exact maximum');
reject(fn()=>post($db,'overflow',1,'merchant',101),'BALANCE_OVERFLOW');
check(post($db,'correction',-10,'merchant',101)['after_units']==='999999999999990','signed exact correction');
check(post($db,'fixture-a',25,'merchant',101)['after_units']==='25','retry returns original after-balance');
$procs=[];
foreach(['race-a','race-b'] as $key){
    $p=proc_open([PHP_BINARY,__FILE__,'worker',$key],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('worker start failed');
    fclose($pipes[0]);$procs[]=[$p,$pipes];
}
$res=[];
foreach($procs as [$p,$pipes]){$res[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('worker failed '.$err);}
sort($res);
check($res===['INSUFFICIENT_UNITS','posted'],'independent sessions prevent overdraft');
check((string)$db->query('SELECT balance_units FROM contribution_accounts WHERE id=1')->fetchColumn()==='30','concurrent balance correct');
// Deliberately inconsistent synthetic row: force duplicate revision after account UPDATE.
$db->exec("INSERT INTO contribution_entries(account_id,revision,event_key,actor_user_id,delta_units,before_units,after_units) VALUES (6,1,'ci-conflict',101,1,0,1)");
$before=snapshot($db);
try{post($db,'rollback-test',5,'user',102);throw new RuntimeException('Expected duplicate revision');}
catch(PDOException $e){check((int)($e->errorInfo[1]??0)===1062,'duplicate revision rejected');}
check(snapshot($db)===$before,'failed entry insert rolls back account update');
$db->exec("UPDATE contribution_accounts SET balance_units=2 WHERE id=6");
reject(fn()=>post($db,'corrupt',1,'user',102),'ACCOUNT_INCONSISTENT');
// Verify complete running balance chain on valid accounts independently.
foreach([1,2,3] as $account){
    $st=$db->prepare('SELECT revision,delta_units,before_units,after_units FROM contribution_entries WHERE account_id=? ORDER BY revision');
    $st->execute([$account]);$balance=0;$rev=0;$ok=true;
    foreach($st->fetchAll() as $row){$rev++;$ok=$ok&&(int)$row['revision']===$rev&&(int)$row['before_units']===$balance;$balance+=(int)$row['delta_units'];$ok=$ok&&(int)$row['after_units']===$balance&&$balance>=0;}
    $st=$db->prepare('SELECT balance_units,revision FROM contribution_accounts WHERE id=?');$st->execute([$account]);$row=$st->fetch();
    check($ok&&(int)$row['balance_units']===$balance&&(int)$row['revision']===$rev,'independent reconciliation account '.$account);
}
echo "Contribution ledger real MySQL: $checks checks passed (exact units, idempotency, isolation, rollback, concurrency, reconciliation)\n";
