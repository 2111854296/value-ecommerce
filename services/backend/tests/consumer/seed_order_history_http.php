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
    $db->exec("INSERT INTO product_categories(id,merchant_id,name) VALUES(993001,993001,'CI History Category')");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name) VALUES(993001,993001,993001,'CI History Product')");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price) VALUES(993001,993001,993001,'CI-HIST-SKU',12.34)");
    $order=$db->prepare("INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,request_hash,status,total_amount,currency_code)
        VALUES(993001,993001,?,?,?,?,'reserved',12.34,?)");
    $order->execute([$a,str_repeat('a',32),'ci-history-a',str_repeat('a',64),'CNY']);$oa=$db->lastInsertId();
    $order->execute([$b,str_repeat('b',32),'ci-history-b',str_repeat('b',64),'CNY']);$ob=$db->lastInsertId();
    // Apply-eligible: shipped, currency known, merchandise lines present, no prior refund items.
    $order->execute([$a,str_repeat('c',32),'ci-history-apply',str_repeat('c',64),'CNY']);$oc=$db->lastInsertId();
    // Shipped missing — apply must stay closed.
    $order->execute([$a,str_repeat('d',32),'ci-history-noship',str_repeat('d',64),'CNY']);$od=$db->lastInsertId();
    // Currency unknown — refuse rather than invent CNY.
    $orderNoCurrency=$db->prepare("INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,request_hash,status,total_amount)
        VALUES(993001,993001,?,?,?,?,'reserved',12.34)");
    $orderNoCurrency->execute([$a,str_repeat('e',32),'ci-history-nocurrency',str_repeat('e',64)]);$oe=$db->lastInsertId();
    // Reviewed mutex fixture — separate order so /after-sales on order a stays total=1.
    $order->execute([$a,str_repeat('f',32),'ci-history-reviewed',str_repeat('f',64),'CNY']);$of=$db->lastInsertId();

    $item=$db->prepare("INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,line_amount,currency_code)
        VALUES(993001,?,993001,'CI History Item',1,12.34,12.34,'CNY')");
    $item->execute([$oc]);$applyItem=(string)$db->lastInsertId();
    $item->execute([$od]);$noShipItem=(string)$db->lastInsertId();
    $item->execute([$oe]);$noCurrencyItem=(string)$db->lastInsertId();

    $refund=$db->prepare("INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,request_key,request_kind,requested_amount,currency_code,state,submitted_at)
        VALUES(993001,?,?,?,'refund',12.34,'CNY',?,?)");
    $refund->execute([$oa,$a,'ci-submitted','submitted','2020-01-01 00:00:00']);
    $refund->execute([$oa,$a,'ci-draft','draft',null]);
    $refund->execute([$ob,$b,'ci-other','submitted','2020-01-01 00:00:00']);
    // Merchant/platform already reviewed — buyer withdraw must stay closed (mutex with review).
    $reviewed=$db->prepare("INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,request_key,request_kind,requested_amount,currency_code,state,submitted_at,reviewed_at)
        VALUES(993001,?,?,?,'refund',12.34,'CNY','submitted','2020-01-01 00:00:00','2020-01-02 00:00:00')");
    $reviewed->execute([$of,$a,'ci-reviewed']);
    $reviewedRefundId=(string)$db->lastInsertId();
    $ship=$db->prepare("INSERT INTO order_shipments(merchant_id,order_id,shipment_key,delivery_method,state,shipped_at,actor_user_id)
        VALUES(993001,?,?,'courier',?,?,?)");
    $ship->execute([$oa,'ci-shipped','shipped','2020-01-01 00:00:00',$a]);
    $ship->execute([$oa,'ci-not-shipped','draft',null,$a]);
    $ship->execute([$ob,'ci-other','shipped','2020-01-01 00:00:00',$b]);
    $ship->execute([$oc,'ci-apply-shipped','shipped','2020-01-01 00:00:00',$a]);
    $ship->execute([$oe,'ci-nocurrency-shipped','shipped','2020-01-01 00:00:00',$a]);
    $invoice=$db->prepare("INSERT INTO order_invoice_requests(merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code,state)
        VALUES(993001,?,?,?,'electronic','person','CI Buyer',12.34,'CNY','draft')");
    $invoice->execute([$oa,$a,'ci-invoice-a']);
    $invoice->execute([$ob,$b,'ci-invoice-b']);
    $db->commit();
    echo json_encode([
        'apply_order'=>str_repeat('c',32),
        'apply_item_id'=>$applyItem,
        'no_ship_order'=>str_repeat('d',32),
        'no_ship_item_id'=>$noShipItem,
        'no_currency_order'=>str_repeat('e',32),
        'no_currency_item_id'=>$noCurrencyItem,
        'reviewed_order'=>str_repeat('f',32),
        'reviewed_refund_id'=>$reviewedRefundId,
    ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), "\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    throw $e;
}
