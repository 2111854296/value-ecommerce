<?php
declare(strict_types=1);
use app\RiskReviewService as R;
require dirname(__DIR__).'/src/app/RiskReviewService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
function conn():PDO{return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME'),getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
if(($argv[1]??'')==='worker'){
    try{R::move(conn(),101,101,(int)$argv[2],$argv[3],0,'in_review','manual_triage');echo 'moved';}catch(DomainException $e){echo $e->getMessage();}exit(0);
}
$db=conn();$checks=0;
function check(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException('Failed: '.$name);$checks++;echo "PASS $name\n";}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function snapshot(PDO $db,array $tables):array{$r=[];foreach($tables as $t)$r[$t]=$db->query("SELECT * FROM $t ORDER BY 1,2")->fetchAll();return $r;}
$protected=['orders','order_status_events','inventory','contribution_accounts','contribution_entries','voucher_accounts','voucher_lifecycle_intents','user_roles','merchant_members'];
$before=snapshot($db,$protected);$tables=['risk_review_cases','risk_case_events'];$hash=hash('sha256','CI synthetic case');
$a=R::open($db,101,101,101,'case-a','manual_check',$hash);$id=(int)$a['id'];
check($a['state']==='pending'&&$a['revision']==='0','case pending only');
check(R::open($db,101,101,101,'case-a','manual_check',$hash)===$a,'case replay');
reject(fn()=>R::open($db,101,101,101,'case-a','reported_issue',$hash),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::open($db,102,101,101,'owner-forbidden','manual_check',$hash),'FORBIDDEN');
reject(fn()=>R::open($db,104,101,101,'wrong-scope','manual_check',$hash),'FORBIDDEN');
reject(fn()=>R::open($db,103,101,101,'disabled','manual_check',$hash),'FORBIDDEN');
reject(fn()=>R::open($db,101,101,102,'cross-order','manual_check',$hash),'ORDER_NOT_FOUND');
reject(fn()=>R::open($db,101,101,101,'bad-hash','manual_check','invalid'),'INVALID_REQUEST');
$b=R::open($db,101,102,102,'case-a','reported_issue',$hash);
check($a['id']!==$b['id'],'case key scoped to merchant');
reject(fn()=>R::move($db,101,102,$id,'cross',0,'in_review','manual_triage'),'CASE_NOT_FOUND');
reject(fn()=>R::move($db,102,101,$id,'owner',0,'in_review','manual_triage'),'FORBIDDEN');
reject(fn()=>R::move($db,101,101,$id,'skip',0,'closed','record_complete'),'INVALID_TRANSITION');
reject(fn()=>R::move($db,101,101,$id,'bad-reason',0,'in_review','record_complete'),'INVALID_TRANSITION');
$r=R::move($db,101,101,$id,'start',0,'in_review','manual_triage');
check($r['state']==='in_review'&&$r['revision']==='1'&&!$r['replayed'],'begin manual review');
check(R::move($db,101,101,$id,'start',0,'in_review','manual_triage')['replayed'],'event replay');
reject(fn()=>R::move($db,101,101,$id,'start',1,'closed','record_complete'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::move($db,101,101,$id,'stale',0,'closed','record_complete'),'STALE_REVISION');
$r=R::move($db,101,101,$id,'close',1,'closed','record_complete');
check($r['state']==='closed'&&$r['revision']==='2','administrative closure only');
$r=R::move($db,101,101,$id,'start',0,'in_review','manual_triage');
check($r['replayed']&&$r['state']==='closed'&&$r['event_state']==='in_review','old replay reports current state');
reject(fn()=>R::move($db,101,101,$id,'reopen',2,'in_review','manual_triage'),'INVALID_TRANSITION');
$events=$db->query("SELECT revision,from_state,to_state FROM risk_case_events WHERE case_id=$id ORDER BY revision")->fetchAll();
check(count($events)===2&&$events[0]['from_state']==='pending'&&$events[0]['to_state']==='in_review'&&$events[1]['from_state']==='in_review'&&$events[1]['to_state']==='closed','audit chain');
$race=(int)R::open($db,101,101,101,'race-case','manual_check',$hash)['id'];
$procs=[];
foreach(['race-a','race-b'] as $key){$p=proc_open([PHP_BINARY,__FILE__,'worker',(string)$race,$key],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('worker start failed');fclose($pipes[0]);$procs[]=[$p,$pipes];}
$res=[];
foreach($procs as [$p,$pipes]){$res[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('worker failed '.$err);}
sort($res);
check($res===['STALE_REVISION','moved'],'concurrent transition only once');
check((int)$db->query("SELECT COUNT(*) FROM risk_case_events WHERE case_id=$race")->fetchColumn()===1,'one concurrent audit event');
$broken=(int)R::open($db,101,101,101,'rollback-case','manual_check',$hash)['id'];
$db->exec("INSERT INTO risk_case_events(merchant_id,case_id,actor_user_id,event_key,revision,from_state,to_state,reason_code) VALUES (101,$broken,101,'ci-conflict',1,'pending','in_review','manual_triage')");
$after=snapshot($db,$tables);
try{R::move($db,101,101,$broken,'rollback',0,'in_review','manual_triage');throw new RuntimeException('Expected duplicate revision');}catch(PDOException $e){check((int)($e->errorInfo[1]??0)===1062,'audit insert failure');}
check(snapshot($db,$tables)===$after,'case update rolls back with audit failure');
check(snapshot($db,$protected)===$before,'no order, stock, voucher, balance or role change');
echo "Risk review real MySQL: $checks checks passed (manual triage, authorization, scope, audit, replay, concurrency, rollback, no settlement)\n";
