<?php
declare(strict_types=1);
use app\OrderInvoiceService as Inv;
require_once __DIR__.'/../src/app/OrderInvoiceService.php';
[$script, $mode, $actor, $invoiceId, $ready, $host, $port, $name, $user, $pass] = array_pad($argv ?? [], 10, null);
if (!is_string($ready) || $ready === '') {
    fwrite(STDERR, "missing ready path\n");
    exit(2);
}
@file_put_contents($ready, '1');
if (PHP_SAPI !== 'cli' || !in_array($mode, ['issue', 'cancel'], true) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', (string)$actor) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', (string)$invoiceId)) {
    fwrite(STDERR, "bad args\n");
    exit(2);
}
if (!is_string($host) || !is_string($port) || !is_string($name) || !is_string($user) || !is_string($pass)) {
    fwrite(STDERR, "missing db args\n");
    exit(2);
}
try {
    $db = new PDO('mysql:host='.$host.';port='.$port.';dbname='.$name.';charset=utf8mb4', $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
    $auth = static fn(PDO $d) use ($actor): string => (string)$actor;
    $allow = static fn(array $s): bool => true;
    if ($mode === 'issue') {
        echo json_encode(Inv::issue($db, (int)$actor, (string)$invoiceId, 'race_issue', $auth, $allow), JSON_THROW_ON_ERROR);
    } else {
        echo json_encode(Inv::cancel($db, (int)$actor, (string)$invoiceId, $auth, $allow), JSON_THROW_ON_ERROR);
    }
} catch (DomainException $e) {
    echo json_encode(['error' => $e->getMessage()], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(3);
}
