<?php
declare(strict_types=1);
// Isolated CI fixtures for shipment list/detail and merchant ship write. V2 tables only.
if (PHP_SAPI !== 'cli' || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci') {
    exit(1);
}
$db = new PDO(
    'mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',
    getenv('VALUE_DB_USER'),
    getenv('VALUE_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$has = (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='order_shipments'")->fetchColumn();
if ($has !== 1) {
    fwrite(STDERR, "shipment tables unavailable; skip fulfillment read fixtures\n");
    exit(0);
}
if ((int)$db->query("SELECT COUNT(*) FROM orders WHERE id IN (301,302,303)")->fetchColumn() > 0) {
    echo "fulfillment fixtures already present\n";
    exit(0);
}

$readA = 'cccccccccccccccccccccccccccccccc';
$readB = 'dddddddddddddddddddddddddddddddd';
$shipWrite = 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee';

$db->prepare("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES (301,101,101,104,?,'fixture-ship-a','shipped',12.50)")->execute([$readA]);
$db->exec("INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,line_amount) VALUES (101,301,201,'Ship Snapshot A',1,12.50,12.50)");
$db->exec("INSERT INTO order_payment_intents(merchant_id,order_id,payer_user_id,intent_key,payment_channel,requested_amount,currency_code,state,provider_reference,verified_at,actor_user_id) VALUES (101,301,104,'ci-ship-pay-a','wechat',12.50,'CNY','verified_paid','wx-ci-ship-a',UTC_TIMESTAMP(),102)");
$db->exec("INSERT INTO order_delivery_snapshots(merchant_id,order_id,recipient_name,recipient_phone,street_address) VALUES (101,301,'CI Ship A','00000000001','CI Ship Street A')");
$db->exec("INSERT INTO order_shipments(merchant_id,order_id,shipment_key,delivery_method,carrier_code,tracking_number,state,shipped_at,actor_user_id) VALUES (101,301,'ci-ship-read-a','express','SF','SFSHIP0001','shipped',UTC_TIMESTAMP(),102)");
$shipA = (string)$db->lastInsertId();
$itemA = (string)$db->query('SELECT id FROM order_items WHERE merchant_id=101 AND order_id=301 ORDER BY id LIMIT 1')->fetchColumn();
$db->prepare('INSERT INTO order_shipment_items(merchant_id,order_id,shipment_id,order_item_id,quantity) VALUES (101,301,?,?,1)')->execute([$shipA, $itemA]);
$db->prepare("INSERT INTO shipment_tracking_events(merchant_id,order_id,shipment_id,event_key,event_kind,event_source,occurred_at) VALUES (101,301,?,'merchant-dispatch','shipped','merchant',UTC_TIMESTAMP())")->execute([$shipA]);

$db->prepare("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES (302,102,102,104,?,'fixture-ship-b','shipped',10.50)")->execute([$readB]);
$db->exec("INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,line_amount) VALUES (102,302,202,'Ship Snapshot B',1,10.50,10.50)");
$db->exec("INSERT INTO order_payment_intents(merchant_id,order_id,payer_user_id,intent_key,payment_channel,requested_amount,currency_code,state,provider_reference,verified_at,actor_user_id) VALUES (102,302,104,'ci-ship-pay-b','wechat',10.50,'CNY','verified_paid','wx-ci-ship-b',UTC_TIMESTAMP(),103)");
$db->exec("INSERT INTO order_delivery_snapshots(merchant_id,order_id,recipient_name,recipient_phone,street_address) VALUES (102,302,'CI Ship B','00000000002','CI Ship Street B')");
$db->exec("INSERT INTO order_shipments(merchant_id,order_id,shipment_key,delivery_method,carrier_code,tracking_number,state,shipped_at,actor_user_id) VALUES (102,302,'ci-ship-read-b','express','YT','YTSHIP0002','shipped',UTC_TIMESTAMP(),103)");
$shipB = (string)$db->lastInsertId();
$itemB = (string)$db->query('SELECT id FROM order_items WHERE merchant_id=102 AND order_id=302 ORDER BY id LIMIT 1')->fetchColumn();
$db->prepare('INSERT INTO order_shipment_items(merchant_id,order_id,shipment_id,order_item_id,quantity) VALUES (102,302,?,?,1)')->execute([$shipB, $itemB]);
$db->prepare("INSERT INTO shipment_tracking_events(merchant_id,order_id,shipment_id,event_key,event_kind,event_source,occurred_at) VALUES (102,302,?,'merchant-dispatch','shipped','merchant',UTC_TIMESTAMP())")->execute([$shipB]);

$db->prepare("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES (303,101,101,104,?,'fixture-ship-write','paid',12.50)")->execute([$shipWrite]);
$db->exec("INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,line_amount) VALUES (101,303,201,'Ship Write Snapshot',1,12.50,12.50)");
$db->exec("INSERT INTO order_payment_intents(merchant_id,order_id,payer_user_id,intent_key,payment_channel,requested_amount,currency_code,state,provider_reference,verified_at,actor_user_id) VALUES (101,303,104,'ci-ship-write-pay','wechat',12.50,'CNY','verified_paid','wx-ci-ship-write',UTC_TIMESTAMP(),102)");
$db->exec("INSERT INTO order_delivery_snapshots(merchant_id,order_id,recipient_name,recipient_phone,street_address) VALUES (101,303,'CI Ship Write','00000000003','CI Ship Write Street')");

echo "fulfillment fixtures seeded: shipA=$shipA shipB=$shipB write=$shipWrite\n";
