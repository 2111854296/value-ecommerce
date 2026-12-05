<?php
declare(strict_types=1);
use app\ReconciliationDraftService as R;
require dirname(__DIR__).'/src/app/ReconciliationDraftService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
function conn():PDO{return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
if(($argv[1]??'')==='worker'){
    $r=R::record(conn(),101,101,101,'race','25.00',hash('sha256','race'));
    echo $r['replayed']?'replayed':'created';exit(0);
}
$db=conn();$checks=0;
function check(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException('Failed: '.$name);$checks++;echo "PASS $name\n";}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function snap(PDO $db,array $tables):array{$r=[];foreach($tables as $t)$r[$t]=$db->query("SELECT * FROM $t ORDER BY 1,2")->fetchAll();return $r;}
$protected=['orders','order_items','order_status_events','inventory','order_stock_reservations','contribution_accounts','contribution_entries','voucher_accounts','voucher_lifecycle_intents','merchant_members','user_roles','risk_review_cases','supply_sync_drafts'];
$before=snap($db,$protected);$hash=hash('sha256','synthetic reconciliation evidence');
$a=R::record($db,101,101,101,'draft-a','25.00',$hash);
check($a['state']==='draft'&&!$a['replayed']&&$a['order_amount_snapshot']==='25.00'&&$a['reported_amount']==='25.00','matching amounts still draft');
$b=R::record($db,101,101,101,'draft-a','25.00',$hash);
check($b['id']===$a['id']&&$b['replayed'],'replay same id');
reject(fn()=>R::record($db,101,101,101,'draft-a','24.99',$hash),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::record($db,101,101,101,'draft-a','25.00',str_repeat('a',64)),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::record($db,101,101,999999,'draft-a','25.00',$hash),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::record($db,102,101,101,'owner','25.00',$hash),'FORBIDDEN');
reject(fn()=>R::record($db,103,102,102,'disabled','25.00',$hash),'FORBIDDEN');
reject(fn()=>R::record($db,104,101,101,'wrong-role','25.00',$hash),'FORBIDDEN');
reject(fn()=>R::record($db,101,999999,101,'bad-shop','25.00',$hash),'INVALID_MERCHANT');
reject(fn()=>R::record($db,101,101,102,'cross','25.00',$hash),'ORDER_NOT_FOUND');
reject(fn()=>R::record($db,101,101,999999,'unknown','25.00',$hash),'ORDER_NOT_FOUND');
foreach(['-1.00','1e2','1','1.001','01.00','1000000000000.00',' 1.00'] as $amount)reject(fn()=>R::record($db,101,101,101,'invalid',$amount,$hash),'INVALID_REQUEST');
reject(fn()=>R::record($db,101,101,101,'bad key','25.00',$hash),'INVALID_REQUEST');
reject(fn()=>R::record($db,101,101,101,'bad-hash','25.00','invalid'),'INVALID_REQUEST');
$c=R::record($db,101,102,102,'draft-a','31.49',$hash);
check($c['id']!==$a['id']&&$c['state']==='draft'&&$c['order_amount_snapshot']==='31.50'&&$c['reported_amount']==='31.49','merchant scoped key and discrepancy still draft');
$max=R::record($db,101,101,101,'max','999999999999.99',$hash);
check($max['reported_amount']==='999999999999.99','exact decimal boundary');
$zero=R::record($db,101,101,101,'zero','0.00',$hash);
check($zero['reported_amount']==='0.00','zero report not payment');
$procs=[];
foreach([1,2] as $_){$p=proc_open([PHP_BINARY,__FILE__,'worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('worker start failed');fclose($pipes[0]);$procs[]=[$p,$pipes];}
$res=[];foreach($procs as [$p,$pipes]){$res[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('worker failed '.$err);}
sort($res);check($res===['created','replayed'],'concurrent replay');
check((int)$db->query("SELECT COUNT(*) FROM reconciliation_drafts WHERE merchant_id=101 AND request_key='race'")->fetchColumn()===1,'one concurrent observation');
check((int)$db->query('SELECT COUNT(*) FROM reconciliation_drafts')->fetchColumn()===5,'rejections create no records');
check(snap($db,$protected)===$before,'orders inventory balances roles and other drafts unchanged');
echo "Reconciliation drafts real MySQL: $checks checks passed (authorization, tenant scope, decimal exactness, replay, concurrency, no payment or settlement)\n";
