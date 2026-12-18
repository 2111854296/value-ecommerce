<?php
declare(strict_types=1);
use app\OrderInvoiceService as Inv;
require_once __DIR__.'/../src/app/OrderInvoiceService.php';
if (PHP_SAPI !== 'cli' || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci' || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted' || getenv('VALUE_CI_USE_V2') !== '1') {
    exit(1);
}
function connect(): PDO
{
    return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4', getenv('VALUE_DB_USER'), getenv('VALUE_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
}
$db = connect();
$n = 0;
function check(bool $ok, string $message): void
{
    global $n;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $n++;
}
function reject(callable $fn, string $code): void
{
    try {
        $fn();
        throw new RuntimeException('expected '.$code);
    } catch (DomainException $e) {
        check($e->getMessage() === $code, 'reject '.$code);
    }
}
$db->beginTransaction();
try {
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(997101,'ci-invoice-admin',1),(997102,'ci-invoice-buyer',1),(997103,'ci-invoice-other',1)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(997101,'ci-invoice-m','CI Invoice M',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 997101,997101,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(997101,997101,'CI Invoice Store',1)");
    $db->exec("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES(997101,997101,997101,997102,'aaaaaaaaaaaaaaaaaaaaaaaaaaaaa101','ci-invoice-o1','paid',88.00),(997102,997101,997101,997102,'aaaaaaaaaaaaaaaaaaaaaaaaaaaaa102','ci-invoice-o2','paid',66.00)");
    $db->exec("INSERT INTO order_invoice_requests(id,merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code,state) VALUES(997101,997101,997101,997102,'inv-key-1','electronic','personal','CI Buyer',88.00,'CNY','draft'),(997102,997101,997102,997102,'inv-key-2','electronic','personal','CI Buyer',66.00,'CNY','draft')");
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}
$authAdmin = static fn(PDO $d): string => '997101';
$authBuyer = static fn(PDO $d): string => '997102';
$allow = static fn(array $s): bool => true;
reject(static fn() => Inv::issue($db, 997101, '997101', 'issue', null, $allow), 'INVOICE_DISABLED');
reject(static fn() => Inv::issue($db, 997101, '997101', 'issue', $authAdmin, static fn(array $s): bool => false), 'FORBIDDEN');
$accepted = Inv::accept($db, 997101, '997101', 'accept_ok', $authAdmin, $allow);
check($accepted['state'] === 'accepted' && $accepted['tax_channel_verified'] === false, 'accept draft');
$approved = Inv::review($db, 997101, '997101', 'approved', 'review_ok', $authAdmin, $allow);
check($approved['state'] === 'approved', 'review approve');
$issued = Inv::issue($db, 997101, '997101', 'issue_ok', $authAdmin, $allow);
check($issued['state'] === 'issued' && $issued['issued_at'] !== null && $issued['tax_channel_verified'] === false, 'issue sets issued_at');
check(Inv::issue($db, 997101, '997101', 'issue_ok', $authAdmin, $allow)['replayed'] === true, 'issue replay');
reject(static fn() => Inv::cancel($db, 997102, '997101', $authBuyer, $allow), 'INVALID_STATE');
reject(static fn() => Inv::cancel($db, 997103, '997102', static fn(PDO $d): string => '997103', $allow), 'NOT_FOUND');
$cancelled = Inv::cancel($db, 997102, '997102', $authBuyer, $allow);
check($cancelled['state'] === 'cancelled' && $cancelled['issued_at'] === null, 'cancel draft');
echo "Order invoice service: $n checks passed\n";
