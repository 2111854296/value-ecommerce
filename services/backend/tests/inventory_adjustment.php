<?php
declare(strict_types=1);
use app\InventoryAdjustment as Adjustment;
require_once __DIR__.'/../src/app/InventoryMaintenance.php';
require_once __DIR__.'/../src/app/InventoryAdjustment.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$n=0;
function check(bool $ok,string $m):void{global $n;if(!$ok)throw new RuntimeException($m);$n++;}
function reject(callable $f,string $m):void{try{$f();}catch(DomainException|InvalidArgumentException $e){check($e->getMessage()===$m,$m);return;}throw new RuntimeException('Expected '.$m);}
$db->beginTransaction();
try{
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(996101,'ci-stock-owner',1),(996102,'ci-stock-other',1),(996103,'ci-stock-staff',1),(996104,'ci-stock-disabled',0)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(996101,'ci-stock-m1','CI Stock 1',1,'approved','2020-01-01'),(996102,'ci-stock-m2','CI Stock 2',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 996101,996101,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 996102,996102,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 996101,996103,id FROM roles WHERE code='merchant-staff' AND scope='merchant'");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 996101,996104,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(996101,996101,'CI Store 1',1),(996102,996102,'CI Store 2',1),(996103,996101,'CI Closed',0)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(996101,996101,'CI Category 1',1),(996102,996102,'CI Category 2',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(996101,996101,996101,'CI Stock 1',1,'approved','2020-01-01'),(996102,996102,996102,'CI Stock 2',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES(996101,996101,996101,'CI-STOCK-1',12.34,1),(996102,996102,996102,'CI-STOCK-2',12.34,1)");
    $db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) VALUES(996101,996101,996101,8,2),(996102,996102,996102,9,0),(996101,996103,996101,8,0)");
    $a='996101';$m='996101';$s='996101';$k='996101';
    $owner=str_repeat('a',64);$other=str_repeat('b',64);$staff=str_repeat('c',64);$revoked=str_repeat('d',64);$expired=str_repeat('e',64);$admin=str_repeat('f',64);
    $insert=$db->prepare('INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at,revoked_at) VALUES(?,?,?,?,?,?)');
    foreach([[$owner,996101,'merchant',996101,'2090-01-01',null],[$other,996102,'merchant',996102,'2090-01-01',null],[$staff,996103,'merchant',996101,'2090-01-01',null],[$revoked,996101,'merchant',996101,'2090-01-01','2020-01-01'],[$expired,996101,'merchant',996101,'2020-01-01',null],[$admin,996101,'admin',null,'2090-01-01',null]] as $row)$insert->execute($row);
    $key1=str_repeat('1',32);$key2=str_repeat('2',32);$key3=str_repeat('3',32);
    // Synthetic test authorization only, not a production role grant.
    $policy=static fn(array $v):bool=>$v['actor_user_id']==='996101'&&$v['merchant_id']==='996101'&&$v['store_id']==='996101'&&$v['sku_id']==='996101'&&$v['reason_code']==='ci_adjustment';
    $apply=fn(string $hash,int $before,int $after,string $key,?callable $p=null,string $reason='ci_adjustment')=>Adjustment::apply($db,$hash,$m,$s,$k,$before,$after,$key,$reason,$p);
    $qty=fn()=>(string)$db->query('SELECT quantity FROM inventory WHERE merchant_id=996101 AND store_id=996101')->fetchColumn();
    $count=fn()=>(string)$db->query('SELECT COUNT(*) FROM inventory_movement_records WHERE merchant_id=996101')->fetchColumn();
    reject(fn()=>$apply($owner,8,10,$key1),'ADJUSTMENT_DISABLED');
    reject(fn()=>$apply($owner,8,10,$key1,static fn(array $v):bool=>false),'FORBIDDEN');
    foreach([$other,$staff,$revoked,$expired,$admin,str_repeat('0',64)] as $invalid)reject(fn()=>$apply($invalid,8,10,$key1,$policy),'FORBIDDEN');
    reject(fn()=>$apply($owner,8,10,'bad',$policy),'INVALID_REQUEST');
    reject(fn()=>$apply($owner,8,10,$key1,$policy,'other_reason'),'FORBIDDEN');
    reject(fn()=>$apply($owner,7,10,$key1,$policy),'STOCK_CONFLICT');
    reject(fn()=>$apply($owner,8,1,$key1,$policy),'STOCK_RESERVED');
    check($qty()==='8'&&$count()==='0','all denials unchanged');
    $first=$apply($owner,8,10,$key1,$policy);
    check(!$first['replayed']&&$first['before_quantity']===8&&$first['after_quantity']===10&&$first['delta_quantity']===2&&$qty()==='10'&&$count()==='1','atomic stock and audit');
    $again=$apply($owner,8,10,$key1,$policy);
    check($again['replayed']&&$again['movement_id']===$first['movement_id']&&$qty()==='10'&&$count()==='1','same key replay');
    reject(fn()=>$apply($owner,8,11,$key1,$policy),'IDEMPOTENCY_CONFLICT');
    $row=$db->query("SELECT actor_user_id,event_key,movement_kind,delta_quantity,before_quantity,after_quantity,state,reason_code,recorded_at FROM inventory_movement_records WHERE merchant_id=996101")->fetch(PDO::FETCH_ASSOC);
    check((string)$row['actor_user_id']===$a&&$row['event_key']==='maint-'.$key1&&$row['movement_kind']==='manual_quantity_candidate'&&(int)$row['delta_quantity']===2&&(int)$row['before_quantity']===8&&(int)$row['after_quantity']===10&&$row['state']==='recorded'&&$row['reason_code']==='ci_adjustment'&&$row['recorded_at']!==null,'exact persisted audit');
    $second=$apply($owner,10,2,$key2,$policy);
    check(!$second['replayed']&&$second['delta_quantity']===-8&&$qty()==='2'&&$count()==='2','decrease to reservation floor');
    check($apply($owner,8,10,$key1,$policy)['replayed']&&$qty()==='2','old replay never rewrites current quantity');
    check($apply($owner,2,2,$key3,$policy)['delta_quantity']===0&&$count()==='3','no-op separately recorded');
    $db->exec("UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash='".$owner."'");
    reject(fn()=>$apply($owner,8,10,$key1,$policy),'FORBIDDEN');
    check($qty()==='2'&&$count()==='3','revoked replay denied');
    check((string)$db->query('SELECT reserved_quantity FROM inventory WHERE merchant_id=996101 AND store_id=996101')->fetchColumn()==='2','reservation untouched');
    check((string)$db->query('SELECT quantity FROM inventory WHERE merchant_id=996102')->fetchColumn()==='9','other tenant unchanged');
    $db->rollBack();
}finally{if($db->inTransaction())$db->rollBack();}
check((string)$db->query('SELECT COUNT(*) FROM inventory_movement_records WHERE merchant_id IN (996101,996102)')->fetchColumn()==='0','audit rollback');
check((string)$db->query('SELECT COUNT(*) FROM inventory WHERE merchant_id IN (996101,996102)')->fetchColumn()==='0','inventory rollback');
echo "R1-02B real MySQL inventory adjustment: $n checks passed; session, policy, idempotency, audit and rollback\n";
