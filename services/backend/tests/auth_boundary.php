<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci') exit(1);
$pdo=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME'),getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$action=$argv[1]??'';
if ($action==='revoke-staff') {
    $changed=$pdo->exec("UPDATE merchant_members SET role_id=101 WHERE merchant_id=101 AND user_id=105 AND role_id=103");
} elseif ($action==='disable-b') {
    $changed=$pdo->exec("UPDATE users SET status=0 WHERE id=103");
} else exit(1);
if ($changed!==1) exit(1);
