<?php
declare(strict_types=1);
// Synthetic read-only HTTP fixtures in the isolated GitHub Actions database.
if (PHP_SAPI!=='cli' || getenv('VALUE_DB_NAME')!=='consumer_api_ci' || getenv('RUNNER_ENVIRONMENT')!=='github-hosted') exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',
    getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->beginTransaction();
try {
    $q=$db->prepare('SELECT user_id FROM auth_credentials WHERE login_name=?');
    $q->execute(['ci-consumer-a']);$a=$q->fetchColumn();
    $q->execute(['ci-consumer-b']);$b=$q->fetchColumn();
    if (!$a || !$b) throw new RuntimeException('Missing fixture users');
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at)
        VALUES(993001,'ci-history-merchant','CI History',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(993001,993001,'CI History Store',1)");
    $order=$db->prepare("INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,request_hash,status,total_amount)
        VALUES(993001,993001,?,?,?,?,'reserved',12.34)");
    $order->execute([$a,str_repeat('a',32),'ci-history-a',str_repeat('a',64)]);$oa=$db->lastInsertId();
    $order->execute([$b,str_repeat('b',32),'ci-history-b',str_repeat('b',64)]);$ob=$db->lastInsertId();
    $refund=$db->prepare("INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,request_key,request_kind,requested_amount,currency_code,state,submitted_at)
        VALUES(993001,?,?,?,'refund',12.34,'CNY',?,?)");
    $refund->execute([$oa,$a,'ci-submitted','submitted','2020-01-01 00:00:00']);
    $refund->execute([$oa,$a,'ci-draft','draft',null]);
    $refund->execute([$ob,$b,'ci-other','submitted','2020-01-01 00:00:00']);
    $ship=$db->prepare("INSERT INTO order_shipments(merchant_id,order_id,shipment_key,delivery_method,state,shipped_at,actor_user_id)
        VALUES(993001,?,?,'courier',?,?,?)");
    $ship->execute([$oa,'ci-shipped','shipped','2020-01-01 00:00:00',$a]);
    $ship->execute([$oa,'ci-not-shipped','draft',null,$a]);
    $ship->execute([$ob,'ci-other','shipped','2020-01-01 00:00:00',$b]);
    $invoice=$db->prepare("INSERT INTO order_invoice_requests(merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code,state)
        VALUES(993001,?,?,?,'electronic','person','CI Buyer',12.34,'CNY','draft')");
    $invoice->execute([$oa,$a,'ci-invoice-a']);
    $invoice->execute([$ob,$b,'ci-invoice-b']);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    throw $e;
}
