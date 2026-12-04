<?php
declare(strict_types=1);
$pdo = new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec("INSERT INTO users(id,public_id) VALUES (101,'ci-admin'),(102,'ci-merchant-user'),(103,'ci-merchant-b-user'),(104,'ci-no-role'),(105,'ci-staff')");
$pdo->exec("INSERT INTO roles(id,code,scope) VALUES (101,'platform-admin','platform'),(102,'merchant-owner','merchant'),(103,'merchant-staff','merchant')");
$pdo->exec("INSERT INTO user_roles(user_id,role_id) VALUES (101,101),(104,102)");
$pdo->exec("INSERT INTO merchants(id,public_id,name) VALUES (101,'ci-shop-a','Shop A'),(102,'ci-shop-b','Shop B')");
$pdo->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) VALUES (101,102,102),(102,103,102),(102,104,101),(101,105,103)");
$pdo->exec("INSERT INTO stores(id,merchant_id,name) VALUES (101,101,'Store A'),(102,102,'Store B')");
$pdo->exec("INSERT INTO product_categories(id,merchant_id,name) VALUES (101,101,'Category A'),(102,102,'Category B')");
$pdo->exec("INSERT INTO products(id,merchant_id,category_id,name) VALUES (101,101,101,'Product A'),(102,102,102,'Product B')");
$stmt=$pdo->prepare('INSERT INTO auth_credentials(user_id,login_name,password_hash) VALUES (?,?,?)');
foreach ([101=>'admin',102=>'merchant-a',103=>'merchant-b',104=>'no-role',105=>'staff'] as $id=>$login) {
 $stmt->execute([$id,$login,password_hash(getenv('VALUE_CI_PASSWORD'),PASSWORD_BCRYPT,['cost'=>10])]);
}

$pdo->exec("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES (101,101,101,104,'CI-ORDER-A','fixture-a','draft',25.00),(102,102,102,104,'CI-ORDER-B','fixture-b','draft',31.50)");
$stmt=$pdo->prepare("INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,101,'admin',NULL,UTC_TIMESTAMP()-INTERVAL 1 HOUR)");
$stmt->execute([hash('sha256',str_repeat('e',64))]);
