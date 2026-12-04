<?php
declare(strict_types=1);
use app\OrderDraftService;
use app\OrderStockService;
require dirname(__DIR__).'/src/app/OrderDraftService.php';
require dirname(__DIR__).'/src/app/OrderStockService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
function conn(): PDO { return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME'),getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); }
if(($argv[1]??'')==='worker'){
    $db=conn();
    try { $r=OrderStockService::transition($db,101,102,$argv[2],'reserve','concurrent-reserve');echo $r['status']; }
    catch(DomainException $e){echo $e->getMessage();}
    exit(0);
}
$db=conn();$checks=0;
function check(bool $ok,string $name):void {global $checks;if(!$ok)throw new RuntimeException('Failed: '.$name);$checks++;echo "PASS $name\n";}
function reject(callable $fn,string $code):void {try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function draft(PDO $db,string $key,array $items):string {return OrderDraftService::create($db,101,104,102,101,$key,$items)['public_id'];}
function move(PDO $db,string $id,string $action,string $key,int $merchant=101,int $actor=102):array {return OrderStockService::transition($db,$merchant,$actor,$id,$action,$key);}
function quantities(PDO $db):array {return $db->query("SELECT sku_id,quantity,reserved_quantity FROM inventory WHERE merchant_id=101 ORDER BY sku_id")->fetchAll();}
function state(PDO $db,string $id):string {$s=$db->prepare('SELECT status FROM orders WHERE public_id=?');$s->execute([$id]);return $s->fetchColumn();}
$a=draft($db,'stock-a',[['sku_id'=>101,'quantity'=>2],['sku_id'=>102,'quantity'=>3]]);
$b=draft($db,'stock-b',[['sku_id'=>101,'quantity'=>1],['sku_id'=>102,'quantity'=>1]]);
$base=quantities($db);
reject(fn()=>move($db,$a,'cancel','early-cancel'),'INVALID_STATE');
reject(fn()=>move($db,$a,'reserve','wrong-tenant',102),'ORDER_NOT_FOUND');
check(move($db,$a,'reserve','reserve-a')['status']==='reserved','reserve transition');
$after=quantities($db);
check((int)$after[0]['reserved_quantity']===2&&(int)$after[1]['reserved_quantity']===3&&$after[0]['quantity']===$base[0]['quantity'],'reservation counters physical stock unchanged');
check(move($db,$a,'reserve','reserve-a')['replayed']&&quantities($db)===$after,'reserve replay no duplicate');
reject(fn()=>move($db,$a,'reserve','reserve-a',101,101),'IDEMPOTENCY_CONFLICT');
reject(fn()=>move($db,$a,'reserve','reserve-again'),'INVALID_STATE');
reject(fn()=>move($db,$b,'reserve','reserve-b'),'INSUFFICIENT_STOCK');
check(quantities($db)===$after&&state($db,$b)==='draft','multi-line rollback leaves no partial reservation');
check((int)$db->query("SELECT COUNT(*) FROM order_stock_reservations WHERE order_id<>101")->fetchColumn()===2,'rollback reservation rows');
reject(fn()=>draft($db,'blocked-draft',[['sku_id'=>102,'quantity'=>1]]),'INSUFFICIENT_STOCK');
check(move($db,$a,'cancel','cancel-a')['status']==='cancelled'&&quantities($db)===$base,'cancel releases counters');
check(move($db,$a,'cancel','cancel-a')['replayed']&&quantities($db)===$base,'cancel replay no double release');
reject(fn()=>move($db,$a,'reserve','reserve-new'),'INVALID_STATE');
check(move($db,$a,'reserve','reserve-a')['status']==='cancelled','old replay returns current state');
check((int)$db->query("SELECT COUNT(*) FROM order_stock_reservations WHERE released_at IS NOT NULL")->fetchColumn()===2,'release audit preserved');
check(move($db,$b,'reserve','reserve-b')['status']==='reserved','retry after stock becomes available');
move($db,$b,'cancel','cancel-b');
$c=draft($db,'race-a',[['sku_id'=>101,'quantity'=>7]]);
$d=draft($db,'race-b',[['sku_id'=>101,'quantity'=>7]]);
$procs=[];
foreach([$c,$d] as $id){
    $proc=proc_open([PHP_BINARY,__FILE__,'worker',$id],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($proc))throw new RuntimeException('worker start failed');
    fclose($pipes[0]);$procs[]=[$proc,$pipes];
}
$results=[];
foreach($procs as [$proc,$pipes]){
    $results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($proc)!==0)throw new RuntimeException('worker failed '.$err);
}
sort($results);
check($results===['INSUFFICIENT_STOCK','reserved'],'two independent DB sessions contend for limited stock');
$rows=quantities($db);check((int)$rows[0]['reserved_quantity']===7&&(int)$rows[0]['quantity']===10,'concurrent reserve cannot oversell');
$winner=state($db,$c)==='reserved'?$c:$d;
move($db,$winner,'cancel','race-cancel');
check(quantities($db)===$base,'race winner releases exactly once');

$e=draft($db,'expiry-a',[['sku_id'=>101,'quantity'=>2]]);
$deadline=time()+600;
reject(fn()=>OrderStockService::transition($db,101,102,$e,'reserve','bad-deadline',time()-1),'INVALID_DEADLINE');
check(OrderStockService::transition($db,101,102,$e,'reserve','expiry-reserve',$deadline)['status']==='reserved','explicit future deadline');
reject(fn()=>OrderStockService::transition($db,101,102,$e,'reserve','expiry-reserve',$deadline+1),'IDEMPOTENCY_CONFLICT');
reject(fn()=>move($db,$e,'expire','system-expire'),'NOT_EXPIRED');
$st=$db->prepare("UPDATE orders SET reservation_expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE public_id=?");$st->execute([$e]);
check(move($db,$e,'expire','system-expire')['status']==='expired','expired reservation released');
check(quantities($db)===$base,'expiry releases stock without decrement');
check(move($db,$e,'expire','system-expire')['replayed']&&quantities($db)===$base,'expiry replay no double release');
reject(fn()=>move($db,$e,'cancel','cancel-expired'),'INVALID_STATE');
$f=draft($db,'no-expiry-a',[['sku_id'=>101,'quantity'=>1]]);
move($db,$f,'reserve','no-expiry-reserve');
reject(fn()=>move($db,$f,'expire','system-expire'),'NOT_EXPIRED');
move($db,$f,'cancel','no-expiry-cancel');
check(quantities($db)===$base,'null deadline not automatically expired');
echo "Order stock real MySQL: $checks checks passed (state, reservation, rollback, replay, concurrent sessions)\n";
