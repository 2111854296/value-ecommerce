<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='consumer_api_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted')exit(1);
foreach(['ConsumerCatalogRead','OrderStockService','ConsumerOrderCheckout'] as $class)require dirname(__DIR__,2).'/src/app/'.$class.'.php';
$f=json_decode((string)fgets(STDIN),true,512,JSON_THROW_ON_ERROR);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET SESSION innodb_lock_wait_timeout=10');
echo "READY\n";
fflush(STDOUT);
if (trim((string)fgets(STDIN))!=='GO') exit(2);
try {
    \app\ConsumerOrderCheckout::transition($db,995301,995301,$f['public'],'cancel','ci-racing-cancel',null,
        static fn(PDO $db):string=>'995301',
        static fn(array $s):bool=>$s['action']==='cancel' && $s['order_public_id']===$f['public']);
    exit(3);
} catch (DomainException $e) {
    if ($db->inTransaction() || $e->getMessage()!=='PAYMENT_REQUIRES_RECONCILIATION') throw $e;
    echo "BLOCKED\n";
}
