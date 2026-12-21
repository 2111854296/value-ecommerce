<?php
declare(strict_types=1);
// Isolated CI read fixtures for refund request lists/detail. V2 tables only.
// Cleanup is performed as MySQL root in auth_http.sh / browser_auth.sh before this seed.
if (PHP_SAPI !== 'cli' || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci') {
    exit(1);
}
$db = new PDO(
    'mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',
    getenv('VALUE_DB_USER'),
    getenv('VALUE_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$has = (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='order_refund_requests'")->fetchColumn();
if ($has !== 1) {
    fwrite(STDERR, "refund tables unavailable; skip refund read fixtures\n");
    exit(0);
}
if ((int)$db->query("SELECT COUNT(*) FROM order_refund_requests WHERE request_key IN ('ci-refund-read-a','ci-refund-read-b','ci-refund-review-a','ci-refund-line-a')")->fetchColumn() > 0) {
    echo "refund read fixtures already present\n";
    exit(0);
}

$itemA = (string)$db->query('SELECT id FROM order_items WHERE merchant_id=101 AND order_id=101 ORDER BY id LIMIT 1')->fetchColumn();
$itemB = (string)$db->query('SELECT id FROM order_items WHERE merchant_id=102 AND order_id=102 ORDER BY id LIMIT 1')->fetchColumn();
if ($itemA === '' || $itemB === '') {
    throw new RuntimeException('missing order items for refund fixtures');
}

$ins = $db->prepare("INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,payment_intent_id,request_key,request_kind,reason_code,requested_amount,currency_code,state,submitted_at) VALUES (?,?,?,?,?,'full_order',?,?,?,'submitted',UTC_TIMESTAMP())");
$ins->execute([101, 101, 104, null, 'ci-refund-read-a', 'buyer_cancel', '25.00', 'CNY']);
$a = (string)$db->lastInsertId();
$db->prepare('INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) VALUES (?,?,?,?,?,?)')->execute([101, 101, $a, $itemA, 2, '25.00']);
$db->prepare("INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES (?,?,?,?,'submit','submit',NULL,'submitted',?)")->execute([101, 101, $a, 104, 'buyer_cancel']);

$insB = $db->prepare("INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,payment_intent_id,request_key,request_kind,reason_code,requested_amount,currency_code,state,reviewer_user_id,reviewed_at,submitted_at) VALUES (?,?,?,?,?,'full_order',?,?,?,'approved',?,UTC_TIMESTAMP(),UTC_TIMESTAMP())");
$insB->execute([102, 102, 104, null, 'ci-refund-read-b', 'quality_issue', '31.50', 'CNY', 103]);
$b = (string)$db->lastInsertId();
$db->prepare('INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) VALUES (?,?,?,?,?,?)')->execute([102, 102, $b, $itemB, 3, '31.50']);
$db->prepare("INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES (?,?,?,?,'submit','submit',NULL,'submitted',?),(?,?,?,?,'review','review','submitted','approved',?)")->execute([102, 102, $b, 104, 'quality_issue', 102, 102, $b, 103, 'merchant_approve']);

if ((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='return_shipment_drafts'")->fetchColumn() === 1) {
    $db->prepare("INSERT INTO return_shipment_drafts(merchant_id,order_id,refund_request_id,actor_user_id,return_key,carrier_code,tracking_number,state) VALUES (?,?,?,?,?,'SF','SFCI0001','draft')")->execute([101, 101, $a, 102, 'ci-return-a']);
}

$reviewPublic = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa1';
$db->prepare("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES (201,101,101,104,?, 'fixture-refund-review','paid',10.00)")->execute([$reviewPublic]);
$db->exec("INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,line_amount) VALUES (101,201,201,'Review Snapshot',1,10.00,10.00)");
$db->exec("INSERT INTO order_payment_intents(merchant_id,order_id,payer_user_id,intent_key,payment_channel,requested_amount,currency_code,state,provider_reference,verified_at,actor_user_id) VALUES (101,201,104,'ci-refund-pay','wechat',10.00,'CNY','verified_paid','wx-ci-refund-pay',UTC_TIMESTAMP(),102)");
$payId = (string)$db->lastInsertId();
$insR = $db->prepare("INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,payment_intent_id,request_key,request_kind,reason_code,requested_amount,currency_code,state,submitted_at) VALUES (101,201,104,?, 'ci-refund-review-a','full_order','buyer_cancel',10.00,'CNY','submitted',UTC_TIMESTAMP())");
$insR->execute([$payId]);
$reviewId = (string)$db->lastInsertId();
$reviewItem = (string)$db->query('SELECT id FROM order_items WHERE merchant_id=101 AND order_id=201 ORDER BY id LIMIT 1')->fetchColumn();
$db->prepare('INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) VALUES (101,201,?,?,1,10.00)')->execute([$reviewId, $reviewItem]);
$db->prepare("INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES (101,201,?,104,'submit','submit',NULL,'submitted','buyer_cancel')")->execute([$reviewId]);

$linePublic = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb2';
$db->prepare("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES (202,101,101,104,?, 'fixture-refund-line','shipped',15.34)")->execute([$linePublic]);
$db->exec("INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,line_amount) VALUES (101,202,201,'Line Snapshot A',1,12.34,12.34),(101,202,201,'Line Snapshot B',1,3.00,3.00)");
$lineItems = $db->query('SELECT id,line_amount FROM order_items WHERE merchant_id=101 AND order_id=202 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
if (count($lineItems) !== 2) {
    throw new RuntimeException('missing line refund order items');
}
$insL = $db->prepare("INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,payment_intent_id,request_key,request_kind,reason_code,requested_amount,currency_code,state,submitted_at) VALUES (101,202,104,NULL,'ci-refund-line-a','refund','quality_issue',?,'CNY','submitted',UTC_TIMESTAMP())");
$insL->execute([$lineItems[0]['line_amount']]);
$lineId = (string)$db->lastInsertId();
$db->prepare('INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) VALUES (101,202,?,?,1,?)')->execute([$lineId, $lineItems[0]['id'], $lineItems[0]['line_amount']]);
$db->prepare("INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES (101,202,?,104,'submit','submit',NULL,'submitted','quality_issue')")->execute([$lineId]);

echo "refund read fixtures seeded: $a,$b review=$reviewId line=$lineId\n";
