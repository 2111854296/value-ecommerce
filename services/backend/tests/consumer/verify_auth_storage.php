<?php
declare(strict_types=1);

$token = trim((string) file_get_contents($argv[1] ?? ''));
$pdo = new PDO(
    'mysql:host=' . getenv('VALUE_DB_HOST') . ';port=' . getenv('VALUE_DB_PORT') . ';dbname=' . getenv('VALUE_DB_NAME') . ';charset=utf8mb4',
    getenv('VALUE_DB_USER'),
    getenv('VALUE_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$query = $pdo->prepare('SELECT COUNT(*) FROM auth_sessions WHERE token_hash=? AND portal="consumer" AND merchant_id IS NULL AND revoked_at IS NOT NULL');
$query->execute([hash('sha256', $token)]);
if ((int) $query->fetchColumn() !== 1) {
    throw new RuntimeException('Consumer token must be stored only as a hash and revoked after logout');
}
$plain = $pdo->prepare('SELECT COUNT(*) FROM auth_sessions WHERE token_hash=?');
$plain->execute([$token]);
if ((int) $plain->fetchColumn() !== 0) {
    throw new RuntimeException('Plain consumer token was persisted');
}
$query = $pdo->prepare('SELECT user_id,password_hash FROM auth_credentials WHERE login_name=?');
$query->execute(['ci-consumer-a']);
$credential = $query->fetch(PDO::FETCH_ASSOC);
if (!$credential || !password_verify('StrongPass!42', $credential['password_hash'])) {
    throw new RuntimeException('Self-registered consumer credential was not persisted');
}
$userId = $credential['user_id'];
$query = $pdo->prepare('SELECT COUNT(*) FROM user_roles WHERE user_id=?');
$query->execute([$userId]);
if ((int) $query->fetchColumn() !== 0) {
    throw new RuntimeException('Self-registration must not grant a role');
}
$archived = $pdo->prepare('SELECT COUNT(*) FROM user_addresses WHERE user_id=? AND archived_at IS NOT NULL');
$archived->execute([$userId]);
if ((int) $archived->fetchColumn() !== 2) {
    throw new RuntimeException('Address archive records were not retained as expected');
}
$defaults = $pdo->prepare('SELECT COUNT(*) FROM user_address_defaults WHERE user_id=?');
$defaults->execute([$userId]);
if ((int) $defaults->fetchColumn() !== 0) {
    throw new RuntimeException('Archived address remained selected as default');
}
echo "Consumer credential/session hashes, revocation, no-role and address-archive invariants passed\n";
