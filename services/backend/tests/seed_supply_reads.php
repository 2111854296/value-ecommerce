<?php
declare(strict_types=1);
use app\SupplyDraftService as S;
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
require dirname(__DIR__).'/src/app/SupplyDraftService.php';
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
foreach([[102,101,201,'a'],[103,102,202,'b']] as [$actor,$merchant,$sku,$suffix]){
    $id=(int)S::create($db,$actor,$merchant,'ci-supply-read-'.$suffix,'CI Supply '.strtoupper($suffix))['id'];
    S::map($db,$actor,$merchant,$id,$sku,'ci-external-'.$suffix);
    S::sync($db,$actor,$merchant,$id,'ci-sync-read',hash('sha256','CI synthetic supply '.$suffix));
    if($suffix==='b')S::disable($db,$actor,$merchant,$id,'ci-disable-read');
}
