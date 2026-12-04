<?php
declare(strict_types=1);
use app\SupplyDraftService as S;
require dirname(__DIR__).'/src/app/SupplyDraftService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
function conn():PDO{return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
if(($argv[1]??'')==='worker'){
    $r=S::sync(conn(),102,101,(int)$argv[2],'race',hash('sha256','race'));
    echo $r['replayed']?'replayed':'created';exit(0);
}
$db=conn();$checks=0;
function check(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException('Failed: '.$name);$checks++;echo "PASS $name\n";}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function snap(PDO $db,array $tables):array{$r=[];foreach($tables as $t)$r[$t]=$db->query("SELECT * FROM $t ORDER BY 1,2")->fetchAll();return $r;}
$protected=['orders','order_items','order_status_events','inventory','product_skus','products','contribution_accounts','contribution_entries','voucher_accounts','voucher_lifecycle_intents','user_roles','merchant_members'];
$before=snap($db,$protected);$hash=hash('sha256','synthetic input');$tables=['supply_suppliers','supply_sku_mappings','supply_sync_drafts','supply_audit_events'];
$a=S::create($db,102,101,'supplier-a','Synthetic A');$id=(int)$a['id'];
check($a['state']==='draft'&&!$a['replayed'],'supplier draft');
$r=S::create($db,102,101,'supplier-a','Synthetic A');check($r['id']===$a['id']&&$r['replayed'],'supplier replay');
reject(fn()=>S::create($db,102,101,'supplier-a','Changed'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>S::create($db,101,101,'platform','CI'),'FORBIDDEN');
reject(fn()=>S::create($db,105,101,'staff','CI'),'FORBIDDEN');
reject(fn()=>S::create($db,102,102,'cross','CI'),'FORBIDDEN');
reject(fn()=>S::create($db,103,102,'disabled','CI'),'FORBIDDEN');
reject(fn()=>S::create($db,102,999999,'bad','CI'),'INVALID_MERCHANT');
reject(fn()=>S::create($db,102,101,'bad key','CI'),'INVALID_KEY');
reject(fn()=>S::create($db,102,101,'bad-name',' '),'INVALID_NAME');
$b=S::create($db,102,101,'supplier-b','Synthetic B');$other=(int)$b['id'];
$m=S::map($db,102,101,$id,201,'external-1');check(!$m['replayed'],'mapping created');
$r=S::map($db,102,101,$id,201,'external-1');check($r['id']===$m['id']&&$r['replayed'],'mapping replay');
check(S::map($db,102,101,$other,201,'external-1')['id']!==$m['id'],'supplier scoped external key');
reject(fn()=>S::map($db,102,101,$id,202,'cross-sku'),'SKU_NOT_FOUND');
reject(fn()=>S::map($db,102,101,999999,201,'unknown'),'SUPPLIER_NOT_FOUND');
reject(fn()=>S::map($db,105,101,$id,201,'staff'),'FORBIDDEN');
$r=S::sync($db,102,101,$id,'sync-a',$hash);check($r['state']==='draft'&&!$r['replayed'],'sync only draft');$sync=$r['id'];
$r=S::sync($db,102,101,$id,'sync-a',$hash);check($r['id']===$sync&&$r['replayed'],'sync replay');
reject(fn()=>S::sync($db,102,101,$id,'sync-a',str_repeat('b',64)),'IDEMPOTENCY_CONFLICT');
reject(fn()=>S::sync($db,102,101,$id,'bad-hash','invalid'),'INVALID_HASH');
check(S::sync($db,102,101,$other,'sync-a',$hash)['id']!==$sync,'supplier scoped request');
$procs=[];
foreach([1,2] as $_){$p=proc_open([PHP_BINARY,__FILE__,'worker',(string)$id],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('worker start failed');fclose($pipes[0]);$procs[]=[$p,$pipes];}
$res=[];foreach($procs as [$p,$pipes]){$res[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('worker failed '.$err);}
sort($res);check($res===['created','replayed'],'concurrent sync replay');
check((int)$db->query("SELECT COUNT(*) FROM supply_audit_events WHERE supplier_id=$id AND operation='sync_draft' AND event_key='race'")->fetchColumn()===1,'one concurrent audit event');
$db->exec("INSERT INTO supply_audit_events(merchant_id,supplier_id,actor_user_id,operation,event_key) VALUES (101,$id,102,'sync_draft','rollback')");
$baseline=snap($db,$tables);
try{S::sync($db,102,101,$id,'rollback',$hash);throw new RuntimeException('Expected duplicate audit');}catch(PDOException $e){check((int)($e->errorInfo[1]??0)===1062,'audit write failed');}
check(snap($db,$tables)===$baseline,'sync rolled back with audit');
$r=S::disable($db,102,101,$id,'disable-a');check($r['state']==='disabled'&&!$r['replayed'],'disable supplier');
check(S::disable($db,102,101,$id,'disable-a')['replayed'],'disable replay');
check(S::create($db,102,101,'supplier-a','Synthetic A')['state']==='disabled','create replay does not reopen');
reject(fn()=>S::disable($db,102,101,$id,'disable-b'),'INVALID_STATE');
reject(fn()=>S::map($db,102,101,$id,201,'new'),'INVALID_STATE');
reject(fn()=>S::sync($db,102,101,$id,'new',$hash),'INVALID_STATE');
check((int)$db->query("SELECT COUNT(*) FROM supply_audit_events WHERE supplier_id=$id AND operation='supplier_disable'")->fetchColumn()===1,'one disable audit');
check(snap($db,$protected)===$before,'no order catalog inventory financial or role changes');
echo "Supply drafts real MySQL: $checks checks passed (authorization, scope, replay, concurrency, audit, rollback, no execution)\n";
