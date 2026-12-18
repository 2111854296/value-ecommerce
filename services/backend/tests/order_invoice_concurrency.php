<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci' || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted' || getenv('VALUE_CI_USE_V2') !== '1') {
    exit(1);
}
function connect(): PDO
{
    return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4', getenv('VALUE_DB_USER'), getenv('VALUE_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
}
$db = connect();
$observer = connect();
$n = 0;
function check(bool $ok, string $message): void
{
    global $n;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $n++;
}
$db->beginTransaction();
try {
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(997201,'ci-inv-race-admin',1),(997202,'ci-inv-race-buyer',1)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(997201,'ci-inv-race-m','CI Inv Race',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(997201,997201,'CI Inv Race Store',1)");
    $db->exec("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES(997201,997201,997201,997202,'bbbbbbbbbbbbbbbbbbbbbbbbbbbbb201','ci-inv-race','paid',12.00)");
    $db->exec("INSERT INTO order_invoice_requests(id,merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code,state) VALUES(997201,997201,997201,997202,'inv-race-1','electronic','personal','Race',12.00,'CNY','draft')");
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}
$dir = sys_get_temp_dir().'/invoice-race-'.bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) {
    throw new RuntimeException('race dir');
}
$host = getenv('VALUE_DB_HOST');
$port = getenv('VALUE_DB_PORT');
$name = getenv('VALUE_DB_NAME');
$user = getenv('VALUE_DB_USER');
$pass = getenv('VALUE_DB_PASSWORD');
try {
    $db->beginTransaction();
    $db->query('SELECT id FROM order_invoice_requests WHERE id=997201 FOR UPDATE')->fetchColumn();
    $before = $observer->query("SELECT state,issued_at IS NULL AS open_slot FROM order_invoice_requests WHERE id=997201")->fetch(PDO::FETCH_ASSOC);
    check($before['state'] === 'draft' && (int)$before['open_slot'] === 1, 'starts draft');
    $workers = [];
    foreach ([['issue', '997201'], ['cancel', '997202']] as $i => [$mode, $actor]) {
        $cmd = [PHP_BINARY, __DIR__.'/order_invoice_concurrency_worker.php', $mode, $actor, '997201', $dir.'/ready'.$i, $host, $port, $name, $user, $pass];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $dir.'/out'.$i, 'w'], 2 => ['file', $dir.'/err'.$i, 'w']], $pipes, null, null);
        if (!is_resource($proc)) {
            throw new RuntimeException('worker');
        }
        fclose($pipes[0]);
        $workers[$i] = $proc;
    }
    $deadline = microtime(true) + 10;
    while ((!is_file($dir.'/ready0') || !is_file($dir.'/ready1')) && microtime(true) < $deadline) {
        usleep(10000);
    }
    if (!is_file($dir.'/ready0') || !is_file($dir.'/ready1')) {
        $err = '';
        foreach ([0, 1] as $i) {
            $err .= 'err'.$i.':'.@file_get_contents($dir.'/err'.$i)."\n";
        }
        throw new RuntimeException('workers ready: '.$err);
    }
    check(true, 'workers ready');
    $mid = $observer->query("SELECT state,issued_at FROM order_invoice_requests WHERE id=997201")->fetch(PDO::FETCH_ASSOC);
    check($mid['state'] === 'draft' && $mid['issued_at'] === null, 'no write before lock release');
    $db->commit();
    $outputs = [];
    foreach ($workers as $i => $proc) {
        $status = proc_close($proc);
        if ($status !== 0) {
            throw new RuntimeException('worker status '.$status.' '.@file_get_contents($dir.'/err'.$i).' '.@file_get_contents($dir.'/out'.$i));
        }
        $outputs[] = json_decode(file_get_contents($dir.'/out'.$i), true, 16, JSON_THROW_ON_ERROR);
    }
    $ok = array_values(array_filter($outputs, static fn($r) => isset($r['state']) && !isset($r['error'])));
    $fail = array_values(array_filter($outputs, static fn($r) => ($r['error'] ?? null) === 'INVALID_STATE'));
    check(count($ok) === 1 && count($fail) === 1, 'exactly one winner');
    $final = $observer->query("SELECT state,issued_at IS NOT NULL AS issued FROM order_invoice_requests WHERE id=997201")->fetch(PDO::FETCH_ASSOC);
    if ($ok[0]['state'] === 'issued') {
        check((int)$final['issued'] === 1 && $final['state'] === 'issued', 'issue won');
    } else {
        check($ok[0]['state'] === 'cancelled' && $final['state'] === 'cancelled' && (int)$final['issued'] === 0, 'cancel won');
    }
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    foreach (glob($dir.'/*') ?: [] as $file) {
        unlink($file);
    }
    @rmdir($dir);
}
echo "Order invoice concurrency: $n checks passed\n";
