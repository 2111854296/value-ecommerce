<?php
declare(strict_types=1);
use app\InventoryMaintenance as Stock;
require_once __DIR__.'/../src/app/InventoryMaintenance.php';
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
    $sessions=[];
    $insert=$db->prepare("INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,?,'merchant',?,UTC_TIMESTAMP()+INTERVAL 1 HOUR)");
    foreach (['996101'=>'996101','996102'=>'996102','996103'=>'996101','996104'=>'996101'] as $user=>$tenant) {
        $sessions[$user]=hash('sha256','ci-stock-'.bin2hex(random_bytes(16)));
        $insert->execute([$sessions[$user],$user,$tenant]);
    }
    $allow=static fn(array $scope):bool=>true;
    reject(fn()=>Stock::setQuantity($db,$a,$m,$s,$k,8,10),'ADJUSTMENT_DISABLED');
    reject(fn()=>Stock::setQuantity($db,$a,$m,$s,$k,8,10,null,$allow),'FORBIDDEN');
    reject(fn()=>Stock::setQuantity($db,$a,$m,$s,$k,8,10,$sessions[$a],static fn(array $scope):bool=>false),'FORBIDDEN');
    reject(fn()=>Stock::setQuantity($db,$a,$m,$s,$k,8,10,$sessions['996102'],$allow),'FORBIDDEN');
    $db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=?')->execute([$sessions[$a]]);
    reject(fn()=>Stock::setQuantity($db,$a,$m,$s,$k,8,10,$sessions[$a],$allow),'FORBIDDEN');
    $db->prepare('UPDATE auth_sessions SET revoked_at=NULL WHERE token_hash=?')->execute([$sessions[$a]]);
    check((int)$db->query('SELECT quantity FROM inventory WHERE merchant_id=996101 AND store_id=996101')->fetchColumn()===8,'denied requests leave stock unchanged');
    $set=fn(int $e,int $d)=>Stock::setQuantity($db,$a,$m,$s,$k,$e,$d,$sessions[$a],$allow);
    check($set(8,10)===['store_id'=>$s,'sku_id'=>$k,'quantity'=>10,'reserved_quantity'=>2,'available_quantity'=>8,'changed'=>true],'increase');
    check($set(10,10)['changed']===false,'no-op');
    reject(fn()=>$set(8,11),'STOCK_CONFLICT');
    reject(fn()=>$set(10,1),'STOCK_RESERVED');
    reject(fn()=>$set(10,-1),'INVALID_REQUEST');
    reject(fn()=>$set(10,4294967296),'INVALID_REQUEST');
    reject(fn()=>Stock::setQuantity($db,'996102',$m,$s,$k,10,11,$sessions['996102'],$allow),'FORBIDDEN');
    reject(fn()=>Stock::setQuantity($db,'996103',$m,$s,$k,10,11,$sessions['996103'],$allow),'FORBIDDEN');
    reject(fn()=>Stock::setQuantity($db,'996104',$m,$s,$k,10,11,$sessions['996104'],$allow),'FORBIDDEN');
    reject(fn()=>Stock::setQuantity($db,$a,'996102','996102','996102',9,10,$sessions[$a],$allow),'FORBIDDEN');
    reject(fn()=>Stock::setQuantity($db,$a,$m,'996102',$k,10,11,$sessions[$a],$allow),'NOT_FOUND');
    reject(fn()=>Stock::setQuantity($db,$a,$m,$s,'996102',10,11,$sessions[$a],$allow),'NOT_FOUND');
    reject(fn()=>Stock::setQuantity($db,$a,$m,'996103',$k,8,9,$sessions[$a],$allow),'NOT_FOUND');
    check($set(10,2)['available_quantity']===0,'reserved floor');
    $db->exec("UPDATE inventory SET reserved_quantity=1 WHERE merchant_id=996101 AND store_id=996101");
    check($set(2,1)['reserved_quantity']===1,'current reservation rechecked');
    check((string)$db->query('SELECT quantity FROM inventory WHERE merchant_id=996102')->fetchColumn()==='9','other tenant unchanged');
    $db->exec("UPDATE product_skus SET archived_at=UTC_TIMESTAMP() WHERE id=996101");
    reject(fn()=>$set(1,3),'NOT_FOUND');
    $db->rollBack();
}finally{if($db->inTransaction())$db->rollBack();}
check((string)$db->query('SELECT COUNT(*) FROM inventory WHERE merchant_id IN (996101,996102)')->fetchColumn()==='0','rollback');
echo "R1-02A real MySQL inventory maintenance: $n checks passed\n";
