<?php
declare(strict_types=1);
use app\VideoPlaybackService as Playback;
use app\LocalLifePublicRead as LocalLife;
use app\TaskEvidenceReviewService as TaskEvidence;
use app\ProductReviewModerationService as ReviewMod;
require_once __DIR__.'/../src/app/VideoPlaybackService.php';
require_once __DIR__.'/../src/app/LocalLifePublicRead.php';
require_once __DIR__.'/../src/app/TaskEvidenceReviewService.php';
require_once __DIR__.'/../src/app/ProductReviewModerationService.php';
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
$hash = str_repeat('a', 64);
$sha = str_repeat('b', 64);
$videoFixture = getenv('VALUE_CI_VIDEO_FIXTURE');
$videoSha = $sha;
if (is_string($videoFixture) && $videoFixture !== '') {
    if (!is_file($videoFixture)) {
        throw new RuntimeException('Video fixture missing');
    }
    $videoSha = hash_file('sha256', $videoFixture);
}
$db->beginTransaction();
try {
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(997401,'ci-cdep2-buyer',1),(997402,'ci-cdep2-agent',1),(997403,'ci-cdep2-other',1)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(997401,'ci-cdep2-m','CI CDEP2',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 997401,997402,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status,latitude,longitude) VALUES(997401,997401,'CI CDEP2 Store',1,31.2300000,121.4700000)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(997401,997401,'CI CDEP2 Cat',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(997401,997401,997401,'CI CDEP2 Product',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES(997401,997401,997401,'CI-CDEP2-SKU',9.90,1)");
    $db->exec("INSERT INTO orders(id,merchant_id,store_id,buyer_id,public_id,idempotency_key,status,total_amount) VALUES(997401,997401,997401,997401,'cdep2000000000000000000000000001','ci-cdep2-order','paid',9.90)");
    $db->exec("INSERT INTO order_items(id,merchant_id,order_id,sku_id,sku_name_snapshot,quantity,unit_price,line_amount) VALUES(997401,997401,997401,997401,'CI CDEP2 SKU',1,9.90,9.90)");
    $db->exec("INSERT INTO video_content(id,merchant_id,creator_user_id,actor_user_id,content_key,creator_kind,state) VALUES(997401,997401,997402,997402,'ci-cdep2-video','merchant','published')");
    $db->exec("INSERT INTO video_versions(id,merchant_id,video_id,actor_user_id,version_key,title,content_hash,state) VALUES(997401,997401,997401,997402,'v1','CI CDEP2 Video','$hash','published')");
    $db->exec("INSERT INTO video_review_requests(merchant_id,version_id,actor_user_id,request_key,state) VALUES(997401,997401,997402,'ci-cdep2-vrev','approved')");
    $db->exec("INSERT INTO local_life_categories(id,category_code,label,icon_code,sort_order,visibility) VALUES(997401,'food','美食','cutlery',1,1),(997402,'life','生活服务','life',2,1)");
    $db->exec("INSERT INTO local_life_services(public_id,category_id,merchant_id,store_id,title,description,cover_object_key,state,published_at) VALUES('cideplife00000000000000000000001',997401,997401,997401,'餐饮美食','中西简餐','local/food.jpg','published','2020-01-01'),('cideplife00000000000000000000002',997402,NULL,NULL,'家政保洁','上门清洁',NULL,'published','2020-01-02')");
    $db->exec("INSERT INTO task_definitions(id,task_key,actor_user_id,kind,title,state) VALUES(997401,'ci-cdep2-task',997402,'browse','CI CDEP2 Task','published')");
    $db->exec("INSERT INTO task_submissions(id,task_id,user_id,actor_user_id,event_key,evidence_hash,state) VALUES(997401,997401,997401,997401,'ci-cdep2-sub','$sha','unverified')");
    $db->exec("INSERT INTO product_reviews(id,merchant_id,order_id,order_item_id,buyer_id,product_id,sku_id,product_rating,review_text,moderation_status) VALUES(997401,997401,997401,997401,997401,997401,997401,5,'good','pending')");
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}
$authAgent = static fn(PDO $d): string => '997402';
$authOther = static fn(PDO $d): string => '997403';
$allow = static fn(array $s): bool => true;
$deny = static fn(array $s): bool => false;

check(Playback::available($db) && LocalLife::available($db) && TaskEvidence::available($db) && ReviewMod::available($db), '033 tables available');

reject(static fn() => Playback::resolve($db, '997401'), 'PLAYBACK_UNAVAILABLE');
$reg = Playback::register($db, 997402, '997401', 'videos/ci-cdep2.mp4', $videoSha, 'video/mp4', 15000, $authAgent, $allow);
check($reg['signed_url'] === null && $reg['reward_eligible'] === false, 'register no signed url or reward');
check(Playback::register($db, 997402, '997401', 'videos/ci-cdep2.mp4', $videoSha, 'video/mp4', 15000, $authAgent, $allow)['asset_id'] === $reg['asset_id'], 'register replay');
reject(static fn() => Playback::register($db, 997402, '997401', 'videos/other.mp4', $sha, 'video/mp4', 15000, $authAgent, $allow), 'IDEMPOTENCY_CONFLICT');
$play = Playback::resolve($db, '997401');
check($play['available'] === true && $play['object_key'] === 'videos/ci-cdep2.mp4' && $play['reward_eligible'] === false && $play['signed_url'] === null && $play['media_channel_verified'] === false, 'playback resolve');
reject(static fn() => Playback::resolve($db, '999999'), 'NOT_FOUND');
reject(static fn() => Playback::register($db, 997402, '997401', 'videos/x.mp4', $sha, 'video/mp4', 1000, $authOther, $allow), 'FORBIDDEN');

$cats = LocalLife::categories($db);
check(count($cats['items']) >= 2 && $cats['distance_policy_confirmed'] === false, 'local categories');
$list = LocalLife::list($db, 1, 10, 'food', '');
check($list['total'] === 1 && $list['items'][0]['distance_m'] === null && $list['distance_policy_confirmed'] === false, 'local list no distance');
$detail = LocalLife::detail($db, 'cideplife00000000000000000000001');
check($detail['title'] === '餐饮美食' && $detail['distance_m'] === null && $detail['has_coordinates'] === true, 'local detail coords without distance');
reject(static fn() => LocalLife::detail($db, 'missing00000000000000000000001'), 'NOT_FOUND');

$accepted = TaskEvidence::review($db, 997402, '997401', 'ev-1', 'accepted', 'hash_ok', $authAgent, $allow);
check($accepted['state'] === 'evidence_accepted' && $accepted['reward_granted'] === false && $accepted['completion_paid'] === false, 'task evidence accepted');
check(TaskEvidence::review($db, 997402, '997401', 'ev-1', 'accepted', 'hash_ok', $authAgent, $allow)['state'] === 'evidence_accepted', 'task evidence replay');
reject(static fn() => TaskEvidence::review($db, 997402, '997401', 'ev-x', 'rejected', 'nope', $authOther, $allow), 'FORBIDDEN');

$approved = ReviewMod::moderate($db, 997402, '997401', '997401', 'mod-1', 'approved', 'ok', $authAgent, $allow);
check($approved['moderation_status'] === 'approved' && $approved['published_at'] !== null && $approved['public_ranking_ready'] === false, 'review approved');
check(ReviewMod::moderate($db, 997402, '997401', '997401', 'mod-1', 'approved', 'ok', $authAgent, $allow)['moderation_status'] === 'approved', 'review replay');
reject(static fn() => ReviewMod::moderate($db, 997402, '997401', '997401', 'mod-2', 'rejected', 'late', $authAgent, $allow), 'INVALID_STATE');
reject(static fn() => ReviewMod::moderate($db, 997403, '997401', '997401', 'mod-y', 'approved', 'x', $authOther, $deny), 'FORBIDDEN');

echo "C-dep video/local/review: $n checks passed\n";
