<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='consumer_api_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted')exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
foreach(['ci-http-confirmed-draft','ci-http-race-draft'] as $key){
    $q=$db->prepare('SELECT id,status,total_amount FROM orders WHERE merchant_id=994001 AND idempotency_key=?');
    $q->execute([$key]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    verify(count($rows)===1,'exactly one order per key');$o=$rows[0];
    verify($o['status']==='cancelled','cancelled state');
    $q=$db->prepare('SELECT COUNT(*) FROM order_items WHERE merchant_id=994001 AND order_id=?');$q->execute([$o['id']]);verify((int)$q->fetchColumn()===1,'one item');
    $q=$db->prepare('SELECT COUNT(*) FROM order_status_events WHERE merchant_id=994001 AND order_id=?');$q->execute([$o['id']]);verify((int)$q->fetchColumn()===2,'one create and one cancel event');
    $q=$db->prepare('SELECT COUNT(*) FROM order_stock_reservations WHERE merchant_id=994001 AND order_id=?');$q->execute([$o['id']]);verify((int)$q->fetchColumn()===0,'unreserved draft no stock reservation');
    $q=$db->prepare('SELECT COUNT(*) FROM order_delivery_snapshots WHERE merchant_id=994001 AND order_id=?');$q->execute([$o['id']]);verify((int)$q->fetchColumn()===1,'one delivery snapshot');
}
echo "C-04 HTTP database invariants: 12 checks passed\n";
