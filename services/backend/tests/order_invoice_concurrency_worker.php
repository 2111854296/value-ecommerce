<?php
declare(strict_types=1);
use app\OrderInvoiceService as Inv;
require_once __DIR__.'/../src/app/OrderInvoiceService.php';
if (PHP_SAPI !== 'cli' || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci' || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted' || getenv('VALUE_CI_USE_V2') !== '1') {
    exit(1);
}
[$script, $mode, $actor, $invoiceId, $ready] = $argv + [null, null, null, null, null];
if (!in_array($mode, ['issue', 'cancel'], true) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', (string)$actor) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', (string)$invoiceId) || !is_string($ready)) {
    fwrite(STDERR, "bad args\n");
    exit(2);
}
$db = new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4', getenv('VALUE_DB_USER'), getenv('VALUE_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
$auth = static fn(PDO $d) use ($actor): string => (string)$actor;
$allow = static fn(array $s): bool => true;
file_put_contents($ready, '1');
try {
    if ($mode === 'issue') {
        echo json_encode(Inv::issue($db, (int)$actor, (string)$invoiceId, 'race_issue', $auth, $allow), JSON_THROW_ON_ERROR);
    } else {
        echo json_encode(Inv::cancel($db, (int)$actor, (string)$invoiceId, $auth, $allow), JSON_THROW_ON_ERROR);
    }
} catch (DomainException $e) {
    echo json_encode(['error' => $e->getMessage()], JSON_THROW_ON_ERROR);
}
