<?php
declare(strict_types=1);

/**
 * Isolated joint: consumer item-level after-sales apply → A OrderRefundIntake::review
 * → consumer query. Fund dispatch stays closed.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../../src/app/OrderRefundIntake.php';

use app\OrderRefundIntake;

$base = getenv('CONSUMER_API_BASE_URL') ?: 'http://127.0.0.1:18763';
$http = 0;
$work = $argv[1] ?? sys_get_temp_dir();

function db(): PDO
{
    return new PDO(
        'mysql:host=' . getenv('VALUE_DB_HOST') . ';port=' . (getenv('VALUE_DB_PORT') ?: '3306') . ';dbname=' . getenv('VALUE_DB_NAME') . ';charset=utf8mb4',
        getenv('VALUE_DB_USER'),
        getenv('VALUE_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
}

function httpJson(string $path, string $method = 'GET', ?array $body = null, ?string $token = null): array
{
    global $http, $base;
    $http++;
    $headers = "Accept: application/json\r\n";
    if ($token !== null) {
        $headers .= 'Authorization: Bearer ' . $token . "\r\n";
    }
    $content = '';
    if ($body !== null) {
        $headers .= "Content-Type: application/json\r\n";
        $content = json_encode($body, JSON_THROW_ON_ERROR);
    }
    $ctx = stream_context_create(['http' => [
        'method' => $method,
        'header' => $headers,
        'content' => $content,
        'ignore_errors' => true,
        'timeout' => 10,
    ]]);
    $raw = file_get_contents($base . $path, false, $ctx);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    $json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    return [$status, $json];
}

$pdo = db();
$pdo->exec("INSERT INTO roles(code,scope) SELECT 'merchant-owner','merchant' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='merchant-owner')");
$ownerRole = (string) $pdo->query("SELECT id FROM roles WHERE code='merchant-owner' AND scope='merchant'")->fetchColumn();
$pdo->exec("INSERT INTO users(public_id) VALUES ('ci-refund-owner') ON DUPLICATE KEY UPDATE public_id=public_id");
$pdo->exec("INSERT INTO users(public_id) VALUES ('ci-refund-merchant') ON DUPLICATE KEY UPDATE public_id=public_id");
$buyer = (string) $pdo->query("SELECT id FROM users WHERE public_id='ci-refund-owner'")->fetchColumn();
$merchantUser = (string) $pdo->query("SELECT id FROM users WHERE public_id='ci-refund-merchant'")->fetchColumn();
$hash = password_hash('KnownPassword!42', PASSWORD_DEFAULT);
$cred = $pdo->prepare('INSERT INTO auth_credentials(user_id,login_name,password_hash) VALUES (?,?,?) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)');
$cred->execute([$buyer, 'ci-refund-owner', $hash]);
$pdo->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES (995601,'ci-refund-merchant','CI Refund Merchant',1,'approved','2020-01-01 00:00:00') ON DUPLICATE KEY UPDATE status=1,review_status='approved'");
$pdo->prepare('INSERT INTO merchant_members(merchant_id,user_id,role_id) VALUES (995601,?,?) ON DUPLICATE KEY UPDATE role_id=VALUES(role_id)')->execute([$merchantUser, $ownerRole]);
$pdo->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES (995601,995601,'CI Refund Store',1) ON DUPLICATE KEY UPDATE status=1");
$pdo->exec("INSERT INTO product_categories(id,merchant_id,name) VALUES (995601,995601,'CI Refund Category') ON DUPLICATE KEY UPDATE name=VALUES(name)");
$pdo->exec("INSERT INTO products(id,merchant_id,category_id,name) VALUES (995601,995601,995601,'CI Refund Product') ON DUPLICATE KEY UPDATE name=VALUES(name)");
$pdo->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price) VALUES (995601,995601,995601,'CI-REFUND-SKU',12.34) ON DUPLICATE KEY UPDATE price=VALUES(price)");

$public = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
$existingOrder = $pdo->prepare('SELECT id FROM orders WHERE public_id=?');
$existingOrder->execute([$public]);
$orderId = $existingOrder->fetchColumn();
if ($orderId === false) {
    $pdo->prepare("INSERT INTO orders(merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount,currency_code) VALUES (995601,995601,?,?,?,'shipped',12.34,'CNY')")
        ->execute([$buyer, $public, 'ci-refund-joint']);
    $orderId = $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO order_items(merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,line_amount,currency_code) VALUES (995601,?,995601,'CI Refund Item',1,12.34,12.34,'CNY')")
        ->execute([$orderId]);
    $pdo->prepare("INSERT INTO order_shipments(merchant_id,order_id,shipment_key,delivery_method,state,shipped_at,actor_user_id) VALUES (995601,?,'ci-refund-ship','courier','shipped','2020-01-01 00:00:00',?)")
        ->execute([$orderId, $buyer]);
}
$itemId = (string) $pdo->query('SELECT id FROM order_items WHERE merchant_id=995601 AND order_id=' . (int) $orderId . ' LIMIT 1')->fetchColumn();

[$loginStatus, $login] = httpJson('/api/app/v1/auth/login', 'POST', ['login' => 'ci-refund-owner', 'password' => 'KnownPassword!42']);
if ($loginStatus !== 200) {
    throw new RuntimeException('login failed ' . json_encode($login));
}
$token = $login['data']['access_token'];

[$applyStatus, $apply] = httpJson(
    '/api/app/v1/orders/' . $public . '/refund-requests',
    'POST',
    [
        'idempotency_key' => 'ci-refund-joint-' . (getenv('CI_JOINT_SUFFIX') ?: '1'),
        'reason_code' => 'quality',
        'buyer_explanation' => 'CI joint after-sales',
        'items' => [['order_item_id' => $itemId]],
    ],
    $token
);
if ($applyStatus === 409) {
    [$listStatus, $listed] = httpJson('/api/app/v1/orders/' . $public . '/after-sales?page=1&page_size=20', 'GET', null, $token);
    if ($listStatus !== 200) {
        throw new RuntimeException('apply conflict and list failed ' . json_encode($apply));
    }
    $record = null;
    foreach ($listed['data']['items'] ?? [] as $item) {
        if (($item['state'] ?? '') === 'submitted') {
            $record = $item;
            break;
        }
    }
    if ($record === null) {
        throw new RuntimeException('apply failed ' . json_encode($apply));
    }
} elseif ($applyStatus !== 200) {
    throw new RuntimeException('apply failed ' . json_encode($apply));
} else {
    $record = $apply['data']['record'];
}
if (($record['request_kind'] ?? '') !== 'refund' || ($record['state'] ?? '') !== 'submitted' || ($record['requested_amount'] ?? '') !== '12.34') {
    throw new RuntimeException('C apply snapshot mismatch ' . json_encode($record));
}

$row = $pdo->prepare('SELECT request_kind,requested_amount,currency_code,state,payment_intent_id,reviewed_at FROM order_refund_requests WHERE id=?');
$row->execute([$record['id']]);
$stored = $row->fetch();
$order = $pdo->prepare('SELECT status,total_amount FROM orders WHERE id=?');
$order->execute([$orderId]);
$orderRow = $order->fetch();
$items = $pdo->prepare('SELECT order_item_id,requested_quantity,requested_amount FROM order_refund_items WHERE refund_request_id=?');
$items->execute([$record['id']]);
$itemRows = $items->fetchAll();

$reviewError = null;
try {
    OrderRefundIntake::review(
        $pdo,
        995601,
        (int) $merchantUser,
        $public,
        (string) $record['id'],
        'approved',
        'ci-review',
        static fn (PDO $d): string => $merchantUser,
        static fn (array $scope): bool => true
    );
} catch (DomainException $e) {
    $reviewError = $e->getMessage();
}

[$detailStatus, $detail] = httpJson('/api/app/v1/orders/' . $public . '/after-sales/' . $record['id'], 'GET', null, $token);
if ($detailStatus !== 200) {
    throw new RuntimeException('consumer query failed ' . json_encode($detail));
}
$after = $detail['data']['record'];

$report = [
    'c_apply' => [
        'request_kind' => $stored['request_kind'],
        'requested_amount' => $stored['requested_amount'],
        'currency_code' => $stored['currency_code'],
        'state' => $stored['state'],
        'payment_intent_id' => $stored['payment_intent_id'],
        'reviewed_at' => $stored['reviewed_at'],
        'items' => $itemRows,
        'order_status' => $orderRow['status'],
        'order_total_amount' => $orderRow['total_amount'],
    ],
    'a_review_error' => $reviewError,
    'consumer_after_review' => [
        'state' => $after['state'] ?? null,
        'request_kind' => $after['request_kind'] ?? null,
    ],
];
file_put_contents(rtrim($work, '/\\') . DIRECTORY_SEPARATOR . 'refund-review-joint.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

if ($reviewError !== 'INVALID_STATE') {
    throw new RuntimeException('expected A review INVALID_STATE, got ' . json_encode($reviewError));
}
if (($after['state'] ?? '') !== 'submitted') {
    throw new RuntimeException('consumer query mutated after failed review');
}

echo 'C refund review joint recorded A INVALID_STATE (' . $http . " HTTP requests)\n";
