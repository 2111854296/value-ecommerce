<?php
declare(strict_types=1);

$pdo = new PDO(
    'mysql:host=' . getenv('VALUE_DB_HOST') . ';port=' . getenv('VALUE_DB_PORT') . ';dbname=' . getenv('VALUE_DB_NAME') . ';charset=utf8mb4',
    getenv('VALUE_DB_USER'),
    getenv('VALUE_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$fixtures = [
    ['ci-auth-admin', 'admin', str_repeat('a', 64), '+1 hour'],
    ['ci-auth-merchant', 'merchant', str_repeat('b', 64), '+1 hour'],
    ['ci-auth-provider', 'provider', str_repeat('c', 64), '+1 hour'],
    ['ci-auth-expired', 'consumer', str_repeat('d', 64), '-1 hour'],
    ['ci-auth-revoked', 'consumer', str_repeat('e', 64), '+1 hour'],
    ['ci-auth-disabled', 'consumer', str_repeat('f', 64), '+1 hour'],
];
$user = $pdo->prepare('INSERT INTO users (public_id) VALUES (?)');
$credential = $pdo->prepare('INSERT INTO auth_credentials (user_id,login_name,password_hash) VALUES (?,?,?)');
$session = $pdo->prepare('INSERT INTO auth_sessions (token_hash,user_id,portal,merchant_id,expires_at,revoked_at) VALUES (?,?,?,NULL,?,?)');
foreach ($fixtures as $i => [$publicId, $portal, $token, $expiry]) {
    if ($publicId === 'ci-auth-disabled') {
        $pdo->prepare('INSERT INTO users (public_id,status) VALUES (?,0)')->execute([$publicId]);
    } else {
        $user->execute([$publicId]);
    }
    $id = (int) $pdo->lastInsertId();
    $credential->execute([$id, $publicId, password_hash('KnownPassword!42', PASSWORD_DEFAULT)]);
    $session->execute([hash('sha256', $token), $id, $portal, gmdate('Y-m-d H:i:s', strtotime($expiry)), $i === 4 ? gmdate('Y-m-d H:i:s') : null]);
}
echo "Seeded isolated portal-token fixtures\n";
