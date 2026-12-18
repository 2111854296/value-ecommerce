<?php
declare(strict_types=1);
use app\SupportTicketService as Support;
use app\BrowsingHistoryService as Browse;
use app\StoreFavoriteService as StoreFav;
require_once __DIR__.'/../src/app/SupportTicketService.php';
require_once __DIR__.'/../src/app/BrowsingHistoryService.php';
require_once __DIR__.'/../src/app/StoreFavoriteService.php';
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
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(997301,'ci-cdep-buyer',1),(997302,'ci-cdep-agent',1),(997303,'ci-cdep-other',1)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(997301,'ci-cdep-m','CI CDEP',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 997301,997302,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(997301,997301,'CI CDEP Store',1),(997302,997301,'CI CDEP Store B',1)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(997301,997301,'CI CDEP Cat',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(997301,997301,997301,'CI CDEP Product',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES(997301,997301,997301,997301,'cccccccccccccccccccccccccccccccc','ci-cdep-order','paid',9.90)");
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}
$authBuyer = static fn(PDO $d): string => '997301';
$authAgent = static fn(PDO $d): string => '997302';
$authOther = static fn(PDO $d): string => '997303';
$allow = static fn(array $s): bool => true;
check(Support::available($db) && Browse::available($db) && StoreFav::available($db), '032 tables available');

$ticket = Support::create($db, 997301, 997301, 'cccccccccccccccccccccccccccccccc', 'ticket-1', 'order_issue', 'Need help', $authBuyer, $allow);
check($ticket['state'] === 'submitted' && $ticket['replayed'] === false, 'ticket created');
check(Support::create($db, 997301, 997301, 'cccccccccccccccccccccccccccccccc', 'ticket-1', 'order_issue', 'Need help', $authBuyer, $allow)['replayed'] === true, 'ticket replay');
reject(static fn() => Support::create($db, 997301, 997303, 'cccccccccccccccccccccccccccccccc', 'ticket-x', 'order_issue', 'Nope', $authOther, $allow), 'ORDER_NOT_FOUND');
$accepted = Support::accept($db, 997301, 997302, $ticket['ticket_id'], 'accept', $authAgent, $allow);
check($accepted['state'] === 'accepted', 'ticket accepted');
$replied = Support::reply($db, 997301, 997302, $ticket['ticket_id'], 'msg-1', 'We received your request.', $authAgent, $allow);
check($replied['state'] === 'replied', 'ticket replied');
$closed = Support::close($db, 997301, 997302, $ticket['ticket_id'], 'done', $authAgent, $allow);
check($closed['state'] === 'closed', 'ticket closed');
$list = Support::listForBuyer($db, 997301, 1, 10);
check($list['total'] === 1 && $list['items'][0]['id'] === $ticket['ticket_id'], 'buyer list isolated');
check(Support::listForBuyer($db, 997303, 1, 10)['total'] === 0, 'other buyer empty');
$pref = Support::setNotificationPreference($db, 997301, 'in_app', 'support_reply', true, $authBuyer, $allow);
check($pref['enabled'] === true, 'notification preference');

$view = Browse::record($db, 997301, '997301', '997301', $authBuyer, $allow);
check(isset($view['id']), 'browse recorded');
$browseList = Browse::list($db, 997301, 1, 10);
check($browseList['total'] === 1, 'browse list');
$productsBefore = (int)$db->query('SELECT COUNT(*) FROM products WHERE id=997301')->fetchColumn();
$removed = Browse::remove($db, 997301, $view['id'], $authBuyer, $allow);
check($removed['product_preserved'] === true, 'browse delete preserves product');
check((int)$db->query('SELECT COUNT(*) FROM products WHERE id=997301')->fetchColumn() === $productsBefore, 'product count unchanged');
check(Browse::list($db, 997301, 1, 10)['total'] === 0, 'browse emptied');
reject(static fn() => Browse::remove($db, 997303, $view['id'], $authOther, $allow), 'NOT_FOUND');

$on = StoreFav::toggle($db, 997301, '997301', '997301', $authBuyer, $allow);
check($on['favorited'] === true, 'store favorited');
check(StoreFav::toggle($db, 997301, '997301', '997301', $authBuyer, $allow)['favorited'] === false, 'store unfavorited');
StoreFav::toggle($db, 997301, '997301', '997301', $authBuyer, $allow);
StoreFav::toggle($db, 997301, '997301', '997302', $authBuyer, $allow);
$favList = StoreFav::list($db, 997301, 1, 10);
check($favList['total'] === 2, 'store favorite list');
check(StoreFav::list($db, 997303, 1, 10)['total'] === 0, 'store favorite isolation');
$rm = StoreFav::remove($db, 997301, '997301', '997301', $authBuyer, $allow);
check($rm['favorited'] === false, 'store favorite remove');
check(StoreFav::list($db, 997301, 1, 10)['total'] === 1, 'one store favorite remains');
$productFav = (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='product_favorites'")->fetchColumn();
check($productFav === 1, 'product_favorites table still separate');
echo "C-dep support/browse/store: $n checks passed\n";
