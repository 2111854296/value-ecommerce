<?php
declare(strict_types=1);
use app\ContributionLedger as C;
use app\VoucherPlanningService as V;
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
require dirname(__DIR__).'/src/app/ContributionLedger.php';
require dirname(__DIR__).'/src/app/VoucherPlanningService.php';
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME'),getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("INSERT INTO contribution_accounts(id,user_id,merchant_id) VALUES (301,NULL,101),(302,NULL,102),(303,104,NULL),(304,NULL,NULL)");
C::post($db,'merchant',101,101,'read-fixture-a',41);
C::post($db,'merchant',102,101,'read-fixture-b',52);
C::post($db,'user',104,101,'read-fixture-user',63);
$db->exec("INSERT INTO voucher_accounts(id,user_id,merchant_id) VALUES (301,NULL,101),(302,NULL,102),(303,104,NULL),(304,NULL,NULL)");
$id=V::createBatch($db,101,'ci-read-batch',30)['id'];
V::plan($db,'merchant',101,101,'read-voucher-a','dispatch',11,$id);
V::plan($db,'merchant',102,101,'read-voucher-b','dispatch',12,$id);
V::plan($db,'user',104,101,'read-voucher-user','dispatch',7,$id);
