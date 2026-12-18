<?php
declare(strict_types=1);

/** Insert a separate issued invoice for cancel mutex without disturbing the owner draft fixture. */
$pdo = new PDO(
    'mysql:host=' . getenv('VALUE_DB_HOST') . ';port=' . getenv('VALUE_DB_PORT') . ';dbname=' . getenv('VALUE_DB_NAME') . ';charset=utf8mb4',
    getenv('VALUE_DB_USER'),
    getenv('VALUE_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->exec(
    "INSERT INTO order_invoice_requests (merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code,state,issued_at)
     SELECT merchant_id,id,buyer_id,'ci-invoice-issued-mutex','electronic','personal','CI Issued Mutex',12.50,'CNY','issued',UTC_TIMESTAMP()
     FROM orders WHERE id=903
     ON DUPLICATE KEY UPDATE state='issued', issued_at=UTC_TIMESTAMP()"
);
$count = (int) $pdo->query(
    "SELECT COUNT(*) FROM order_invoice_requests r
     JOIN users u ON u.id=r.buyer_id
     WHERE u.public_id='ci-order-owner' AND r.request_key='ci-invoice-issued-mutex' AND r.state='issued'"
)->fetchColumn();
if ($count < 1) {
    fwrite(STDERR, "seed_batch2_issued_invoice: missing issued mutex row\n");
    exit(1);
}
echo "seed_batch2_issued_invoice ok\n";
