<?php
declare(strict_types=1);
use app\InventoryAdjustment as Adjustment;
require_once __DIR__.'/../src/app/InventoryMaintenance.php';
require_once __DIR__.'/../src/app/InventoryAdjustment.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1'||$argc!==6)exit(1);
[, $session,$before,$after,$key,$ready]=$argv;
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET SESSION innodb_lock_wait_timeout=15');
file_put_contents($ready,'ready');
$db->beginTransaction();
try {
    $result=Adjustment::apply($db,$session,'996301','996301','996301',(int)$before,(int)$after,$key,'ci_concurrency',static fn(array $v):bool=>$v['actor_user_id']==='996301'&&$v['merchant_id']==='996301'&&$v['store_id']==='996301'&&$v['sku_id']==='996301'&&$v['reason_code']==='ci_concurrency');
    $db->commit();
} catch(DomainException $e){
    $db->rollBack();$result=['error'=>$e->getMessage()];
} finally {if($db->inTransaction())$db->rollBack();}
echo json_encode($result,JSON_THROW_ON_ERROR);
