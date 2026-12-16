<?php
declare(strict_types=1);
use app\InventoryAdjustment as Adjustment;
require_once __DIR__.'/../src/app/InventoryMaintenance.php';
require_once __DIR__.'/../src/app/InventoryAdjustment.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1')exit(1);
function connect(): PDO {
    return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
$db=connect();$observer=connect();$n=0;
function check(bool $ok,string $message):void{global $n;if(!$ok)throw new RuntimeException($message);$n++;}
$db->beginTransaction();
try {
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(996301,'ci-race-stock-owner',1),(996302,'ci-race-stock-other',1),(996303,'ci-race-stock-staff',1),(996304,'ci-race-stock-disabled',0)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(996301,'ci-race-stock-m1','CI Stock 1',1,'approved','2020-01-01'),(996302,'ci-race-stock-m2','CI Stock 2',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 996301,996301,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 996302,996302,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 996301,996303,id FROM roles WHERE code='merchant-staff' AND scope='merchant'");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 996301,996304,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(996301,996301,'CI Store 1',1),(996302,996302,'CI Store 2',1),(996303,996301,'CI Closed',0)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(996301,996301,'CI Category 1',1),(996302,996302,'CI Category 2',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(996301,996301,996301,'CI Stock 1',1,'approved','2020-01-01'),(996302,996302,996302,'CI Stock 2',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES(996301,996301,996301,'CI-RACE-STOCK-1',12.34,1),(996302,996302,996302,'CI-RACE-STOCK-2',12.34,1)");
    $db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) VALUES(996301,996301,996301,8,2),(996302,996302,996302,9,0),(996301,996303,996301,8,0)");

    $session=hash('sha256',random_bytes(32));
    $db->prepare("INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,996301,'merchant',996301,UTC_TIMESTAMP()+INTERVAL 1 HOUR)")->execute([$session]);
    $db->commit();
} finally {if($db->inTransaction())$db->rollBack();}
function quantity(PDO $db):array {
    $r=$db->query('SELECT quantity,reserved_quantity FROM inventory WHERE merchant_id=996301 AND store_id=996301 AND sku_id=996301')->fetch(PDO::FETCH_NUM);
    return array_map('intval',$r);
}
function movements(PDO $db):int{return (int)$db->query('SELECT COUNT(*) FROM inventory_movement_records WHERE merchant_id=996301')->fetchColumn();}
function race(PDO $db,PDO $observer,string $session,array $requests):array {
    $dir=sys_get_temp_dir().'/stock-race-'.bin2hex(random_bytes(8));
    if(!mkdir($dir,0700))throw new RuntimeException('Race directory unavailable');
    $workers=[];$outputs=[];
    try {
        $db->beginTransaction();
        $db->query('SELECT id FROM merchants WHERE id=996301 FOR UPDATE')->fetchColumn();
        $before=quantity($observer);$count=movements($observer);
        foreach($requests as $i=>$request){
            $cmd=[PHP_BINARY,__DIR__.'/inventory_adjustment_worker.php',$session,(string)$request[0],(string)$request[1],$request[2],$dir.'/ready'.$i];
            $proc=proc_open($cmd,[0=>['pipe','r'],1=>['file',$dir.'/out'.$i,'w'],2=>['file',$dir.'/err'.$i,'w']],$pipes);
            if(!is_resource($proc))throw new RuntimeException('Worker unavailable');
            fclose($pipes[0]);$workers[$i]=$proc;
        }
        $deadline=microtime(true)+8;
        while((!is_file($dir.'/ready0')||!is_file($dir.'/ready1'))&&microtime(true)<$deadline)usleep(10000);
        check(is_file($dir.'/ready0')&&is_file($dir.'/ready1'),'both independent workers ready');
        check(quantity($observer)===$before&&movements($observer)===$count,'no writes before lock release');
        $db->commit();
        foreach($workers as $i=>$proc){
            $status=proc_close($proc);unset($workers[$i]);
            if($status!==0)throw new RuntimeException('Inventory worker failed: '.$status);
            $outputs[]=json_decode(file_get_contents($dir.'/out'.$i),true,16,JSON_THROW_ON_ERROR);
        }
        return $outputs;
    }finally{
        if($db->inTransaction())$db->rollBack();
        foreach($workers as $proc){proc_terminate($proc);proc_close($proc);}
        foreach(glob($dir.'/*') as $file)unlink($file);
        rmdir($dir);
    }
}
try {
    $key=str_repeat('1',32);
    $same=race($db,$observer,$session,[[8,10,$key],[8,10,$key]]);
    check(isset($same[0]['movement_id'],$same[1]['movement_id'])&&$same[0]['movement_id']===$same[1]['movement_id']&&$same[0]['replayed']!==$same[1]['replayed'],'same key commits once and replays once');
    check(quantity($observer)===[10,2]&&movements($observer)===1,'one movement and reservation intact');
    $different=race($db,$observer,$session,[[10,6,str_repeat('2',32)],[10,7,str_repeat('3',32)]]);
    $success=array_values(array_filter($different,static fn($r)=>isset($r['movement_id'])));
    $fail=array_values(array_filter($different,static fn($r)=>($r['error']??null)==='STOCK_CONFLICT'));
    check(count($success)===1&&count($fail)===1,'different keys one winner one stock conflict');
    check(quantity($observer)===[$success[0]['after_quantity'],2]&&movements($observer)===2,'losing request leaves no movement');
    check((int)$observer->query('SELECT quantity FROM inventory WHERE merchant_id=996302 AND store_id=996302')->fetchColumn()===9,'other tenant unchanged');
    $current=quantity($observer)[0];
    $floor=race($db,$observer,$session,[[$current,1,str_repeat('4',32)],[$current,2,str_repeat('5',32)]]);
    check(count(array_filter($floor,static fn($r)=>isset($r['movement_id'])))===1,'only valid adjustment succeeds');
    check(in_array(($floor[0]['error']??''),['','STOCK_RESERVED','STOCK_CONFLICT'],true)&&in_array(($floor[1]['error']??''),['','STOCK_RESERVED','STOCK_CONFLICT'],true),'reservation floor enforced');
    check(quantity($observer)===[2,2]&&movements($observer)===3,'no oversell or extra audit');
} finally {
    $db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=?')->execute([$session]);
}
echo "R1-02F6B-7 real MySQL independent inventory concurrency: $n checks passed\n";
