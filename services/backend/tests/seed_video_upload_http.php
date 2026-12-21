<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/app/VideoDraftService.php';
use app\VideoDraftService as Draft;
if (PHP_SAPI !== 'cli'
    || getenv('RUNNER_ENVIRONMENT') !== 'github-hosted'
    || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci'
    || getenv('VALUE_CI_USE_V2') !== '1') {
    exit(1);
}
$db = new PDO(
    'mysql:host=' . getenv('VALUE_DB_HOST')
    . ';port=' . getenv('VALUE_DB_PORT')
    . ';dbname=' . getenv('VALUE_DB_NAME')
    . ';charset=utf8mb4',
    getenv('VALUE_DB_USER'),
    getenv('VALUE_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$row = $db->query(
    "SELECT m.id AS merchant_id,mm.user_id AS actor_id
     FROM merchants m
     JOIN merchant_members mm ON mm.merchant_id=m.id
     JOIN roles r ON r.id=mm.role_id
     JOIN users u ON u.id=mm.user_id
     WHERE m.public_id='ci-shop-b'
       AND r.scope='merchant'
       AND r.code='merchant-owner'
       AND u.status=1
     ORDER BY mm.user_id LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    throw new RuntimeException('Merchant owner fixture missing');
}
$merchant = (int)$row['merchant_id'];
$actor = (int)$row['actor_id'];
$db->prepare(
    "UPDATE merchants
     SET status=1,review_status='approved',
         approved_at=UTC_TIMESTAMP(),closed_at=NULL
     WHERE id=?"
)->execute([$merchant]);
$sha = hash_file(
    'sha256',
    getenv('VALUE_CI_VIDEO_FIXTURE')
);
$content = Draft::content(
    $db, $actor, $merchant, $actor,
    'merchant', 'ci-upload-http-content'
);
$version = Draft::version(
    $db, $actor, $merchant, (int)$content['id'],
    'http-upload-v1', 'CI HTTP video upload', $sha, []
);
$rejectContent = Draft::content(
    $db, $actor, $merchant, $actor,
    'merchant', 'ci-reject-http-content'
);
$rejectVersion = Draft::version(
    $db, $actor, $merchant, (int)$rejectContent['id'],
    'http-reject-v1', 'CI HTTP video reject', $sha, []
);
$resubmitVersion = Draft::version(
    $db, $actor, $merchant, (int)$rejectContent['id'],
    'http-reject-v2', 'CI HTTP video resubmit', $sha, []
);
echo $version['id'] . ' ' . $rejectVersion['id']
    . ' ' . $resubmitVersion['id'], "\n";
