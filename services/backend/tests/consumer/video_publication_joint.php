<?php
declare(strict_types=1);

/**
 * Isolated joint: merchant upload → review submit → admin decision → publish
 * → consumer list/detail/playback. Consumer HTTP must hide unpublished states.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../../src/app/VideoDraftService.php';
require_once __DIR__ . '/../../src/app/VideoDraftAssetService.php';
require_once __DIR__ . '/../../src/app/VideoReviewSubmission.php';
require_once __DIR__ . '/../../src/app/VideoReviewDecision.php';
require_once __DIR__ . '/../../src/app/VideoPublication.php';

use app\VideoDraftAssetService as Assets;
use app\VideoDraftService as Draft;
use app\VideoPublication as Publication;
use app\VideoReviewDecision as Decision;
use app\VideoReviewSubmission as Submission;

$base = getenv('CONSUMER_API_BASE_URL') ?: 'http://127.0.0.1:18763';
$http = 0;

function db(): PDO
{
    return new PDO(
        'mysql:host=' . getenv('VALUE_DB_HOST') . ';port=' . (getenv('VALUE_DB_PORT') ?: '3306') . ';dbname=' . getenv('VALUE_DB_NAME') . ';charset=utf8mb4',
        getenv('VALUE_DB_USER'),
        getenv('VALUE_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
}

function httpGet(string $path): array
{
    global $http, $base;
    $http++;
    $ctx = stream_context_create(['http' => [
        'method' => 'GET',
        'header' => "Accept: application/json\r\n",
        'ignore_errors' => true,
        'timeout' => 10,
    ]]);
    $raw = file_get_contents($base . $path, false, $ctx);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    $json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    return [$status, $json];
}

function expectHttp(string $path, int $status, ?string $code = null): array
{
    [$actual, $json] = httpGet($path);
    if ($actual !== $status) {
        throw new RuntimeException($path . ' expected ' . $status . ' got ' . $actual . ' ' . json_encode($json));
    }
    if ($code !== null && ($json['code'] ?? null) !== $code) {
        throw new RuntimeException($path . ' expected code ' . $code . ' got ' . json_encode($json));
    }
    return is_array($json) ? $json : [];
}

function listedIds(): array
{
    $data = expectHttp('/api/app/v1/videos?page=1&page_size=50', 200)['data'] ?? [];
    $ids = [];
    foreach ($data['items'] ?? [] as $item) {
        $ids[] = (string) $item['id'];
    }
    return $ids;
}

function assertHidden(string $videoId, string $label): void
{
    if (in_array($videoId, listedIds(), true)) {
        throw new RuntimeException($label . ' video leaked into consumer list: ' . $videoId);
    }
    expectHttp('/api/app/v1/videos/' . $videoId, 404, 'NOT_FOUND');
}

$pdo = db();
$pdo->exec("INSERT INTO roles(code,scope) SELECT 'platform-admin','platform' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='platform-admin')");
$pdo->exec("INSERT INTO roles(code,scope) SELECT 'merchant-owner','merchant' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='merchant-owner')");
$adminRole = (string) $pdo->query("SELECT id FROM roles WHERE code='platform-admin' AND scope='platform'")->fetchColumn();
$ownerRole = (string) $pdo->query("SELECT id FROM roles WHERE code='merchant-owner' AND scope='merchant'")->fetchColumn();

$pdo->exec("INSERT INTO users(public_id) VALUES ('ci-video-merchant') ON DUPLICATE KEY UPDATE public_id=public_id");
$pdo->exec("INSERT INTO users(public_id) VALUES ('ci-video-admin') ON DUPLICATE KEY UPDATE public_id=public_id");
$merchantUser = (string) $pdo->query("SELECT id FROM users WHERE public_id='ci-video-merchant'")->fetchColumn();
$adminUser = (string) $pdo->query("SELECT id FROM users WHERE public_id='ci-video-admin'")->fetchColumn();
$pdo->prepare('INSERT INTO user_roles(user_id,role_id) VALUES (?,?) ON DUPLICATE KEY UPDATE role_id=VALUES(role_id)')->execute([$adminUser, $adminRole]);
$pdo->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES (995501,'ci-video-merchant','CI Video Merchant',1,'approved','2020-01-01 00:00:00') ON DUPLICATE KEY UPDATE status=1,review_status='approved',approved_at='2020-01-01 00:00:00',closed_at=NULL");
$pdo->prepare('INSERT INTO merchant_members(merchant_id,user_id,role_id) VALUES (995501,?,?) ON DUPLICATE KEY UPDATE role_id=VALUES(role_id)')->execute([$merchantUser, $ownerRole]);
$pdo->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES (995501,995501,'CI Video Store',1) ON DUPLICATE KEY UPDATE status=1");
$pdo->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES (995501,995501,'CI Video Category',1) ON DUPLICATE KEY UPDATE visibility=1");
$pdo->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES (995501,995501,995501,'CI Video Product',1,'approved','2020-01-01 00:00:00') ON DUPLICATE KEY UPDATE status=1,review_status='approved',published_at='2020-01-01 00:00:00'");
$pdo->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES (995501,995501,995501,'CI-VIDEO-SKU',12.50,1) ON DUPLICATE KEY UPDATE sale_status=1");
$pdo->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) VALUES (995501,995501,995501,5,0) ON DUPLICATE KEY UPDATE quantity=5,reserved_quantity=0");

$root = getenv('VALUE_VIDEO_STORAGE_ROOT');
if (!is_string($root) || $root === '' || !is_dir($root)) {
    throw new RuntimeException('VALUE_VIDEO_STORAGE_ROOT required');
}
$merchantAuth = static fn (PDO $d): string => $merchantUser;
$adminAuth = static fn (PDO $d): string => $adminUser;
$allow = static fn (array $scope): bool => true;
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES=4096');

$fixtureFor = static function (string $key) use ($root): array {
    $bytes = hex2bin('000000186674797069736f6d0000000169736f6d617663310000000866726565');
    $payload = $key;
    $mdat = pack('N', 8 + strlen($payload)) . 'mdat' . $payload;
    $bytes .= $mdat;
    $path = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . 'ci-' . preg_replace('/[^a-z0-9_-]/', '', $key) . '.mp4';
    if (file_put_contents($path, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Unable to write joint video fixture');
    }
    return [$path, hash('sha256', $bytes)];
};

$makeDraft = static function (string $key, string $title) use ($pdo, $merchantUser, $fixtureFor): array {
    [$path, $sha] = $fixtureFor($key);
    $content = Draft::content($pdo, (int) $merchantUser, 995501, (int) $merchantUser, 'merchant', $key);
    $version = Draft::version($pdo, (int) $merchantUser, 995501, (int) $content['id'], $key . '-v1', $title, $sha, [995501]);
    return ['video_id' => (string) $content['id'], 'version_id' => (string) $version['id'], 'path' => $path, 'sha' => $sha];
};

$ingest = static function (array $draft) use ($pdo, $merchantUser, $merchantAuth): void {
    $source = fopen($draft['path'], 'rb');
    try {
        Assets::ingest($pdo, $merchantUser, '995501', $draft['version_id'], $source, $draft['sha'], $merchantAuth);
    } finally {
        fclose($source);
    }
};

expectHttp('/api/app/v1/videos?page=1&page_size=20&channel=goods', 422, 'INVALID_REQUEST');

$suffix = getenv('CI_JOINT_SUFFIX') ?: gmdate('His');
$draft = $makeDraft('joint-draft-' . $suffix, 'CI Draft Hidden');
$ingest($draft);
assertHidden($draft['video_id'], 'draft');

$pending = $makeDraft('joint-pending-' . $suffix, 'CI Pending Hidden');
$ingest($pending);
$pendingReview = Submission::submit($pdo, $merchantUser, '995501', $pending['version_id'], 'joint-pending-review-' . $suffix, $merchantAuth);
if (($pendingReview['state'] ?? '') !== 'pending_review') {
    throw new RuntimeException('pending submission state');
}
assertHidden($pending['video_id'], 'pending_review');

$rejected = $makeDraft('joint-rejected-' . $suffix, 'CI Rejected Hidden');
$ingest($rejected);
$rejectedReview = Submission::submit($pdo, $merchantUser, '995501', $rejected['version_id'], 'joint-rejected-review-' . $suffix, $merchantAuth);
Decision::decide($pdo, $adminUser, (string) $rejectedReview['review_id'], 'rejected', 'ci-reject', $adminAuth, $allow);
assertHidden($rejected['video_id'], 'rejected');

$published = $makeDraft('joint-published-' . $suffix, 'CI Joint Published');
$ingest($published);
$publishedReview = Submission::submit($pdo, $merchantUser, '995501', $published['version_id'], 'joint-published-review-' . $suffix, $merchantAuth);
Decision::decide($pdo, $adminUser, (string) $publishedReview['review_id'], 'approved', 'ci-approve', $adminAuth, $allow);
assertHidden($published['video_id'], 'approved-unpublished');
$pub = Publication::execute($pdo, $adminUser, (string) $publishedReview['review_id'], 'publish', 1000, $adminAuth, $allow);
if (($pub['published'] ?? false) !== true || ($pub['reward_executed'] ?? true) !== false) {
    throw new RuntimeException('publication flags');
}

if (!in_array($published['video_id'], listedIds(), true)) {
    throw new RuntimeException('published video missing from consumer list');
}
$detail = expectHttp('/api/app/v1/videos/' . $published['video_id'], 200)['data'] ?? [];
if (($detail['title'] ?? '') !== 'CI Joint Published' || (int) ($detail['duration_ms'] ?? 0) !== 1000) {
    throw new RuntimeException('published detail mismatch: ' . json_encode($detail));
}
$products = expectHttp('/api/app/v1/videos/' . $published['video_id'] . '/products', 200)['data'] ?? [];
if (($products['items'][0]['id'] ?? '') !== '995501') {
    throw new RuntimeException('published products mismatch: ' . json_encode($products));
}
$play = expectHttp('/api/app/v1/videos/' . $published['video_id'] . '/playback', 200)['data'] ?? [];
if (($play['available'] ?? false) !== true || !array_key_exists('signed_url', $play) || $play['signed_url'] !== null || ($play['media_channel_verified'] ?? true) !== false || ($play['reward_eligible'] ?? true) !== false) {
    throw new RuntimeException('playback gate mismatch: ' . json_encode($play));
}

Publication::execute($pdo, $adminUser, (string) $publishedReview['review_id'], 'unpublish', 1000, $adminAuth, $allow);
assertHidden($published['video_id'], 'unpublished');

echo 'C video publication joint assertions passed (' . $http . " HTTP requests)\n";
