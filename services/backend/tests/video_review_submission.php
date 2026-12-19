<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/app/VideoReviewSubmission.php';
require_once __DIR__ . '/../src/app/VideoDraftAssetService.php';
require_once __DIR__ . '/../src/app/VideoDraftService.php';
use app\VideoReviewSubmission as Review;
use app\VideoDraftAssetService as Assets;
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
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);
$n = 0;
function check(bool $ok, string $label): void
{
    global $n;
    if (!$ok) {
        throw new RuntimeException($label);
    }
    $n++;
}
function reject(callable $fn, string $expected): void
{
    try {
        $fn();
        throw new RuntimeException('Expected ' . $expected);
    } catch (DomainException $e) {
        check(
            $e->getMessage() === $expected,
            'Expected ' . $expected . ', got ' . $e->getMessage()
        );
    }
}
$actor = '997402';
$merchant = '997401';
$auth = static fn(PDO $d): string => '997402';
$wrongAuth = static fn(PDO $d): string => '997403';
$fixture = getenv('VALUE_CI_VIDEO_FIXTURE');
$sha = hash_file('sha256', $fixture);
putenv(
    'VALUE_VIDEO_MAX_UPLOAD_BYTES='
    . (filesize($fixture) + 1024)
);
$content = Draft::content(
    $db, 997402, 997401, 997402,
    'merchant', 'ci-review-submission-content'
);
$version = Draft::version(
    $db, 997402, 997401, (int)$content['id'],
    'review-v1', 'CI video review', $sha, []
)['id'];
$submit = static fn(string $key) => Review::submit(
    $db, $actor, $merchant, $version, $key, $auth
);
reject(
    fn() => $submit('review-request-1'),
    'MEDIA_REQUIRED'
);
reject(
    fn() => Review::submit(
        $db, $actor, $merchant, $version,
        'review-request-1', $wrongAuth
    ),
    'FORBIDDEN'
);
reject(
    fn() => Review::submit(
        $db, '997403', $merchant, $version,
        'review-request-1', $wrongAuth
    ),
    'FORBIDDEN'
);
reject(
    fn() => Review::submit(
        $db, $actor, '101', $version,
        'review-request-1', $auth
    ),
    'FORBIDDEN'
);
reject(
    fn() => Review::submit(
        $db, $actor, $merchant, '999999',
        'review-request-1', $auth
    ),
    'VERSION_NOT_FOUND'
);
reject(
    fn() => $submit('INVALID KEY'),
    'INVALID_REQUEST'
);
$source = fopen($fixture, 'rb');
try {
    Assets::ingest(
        $db, $actor, $merchant, $version,
        $source, $sha, $auth
    );
} finally {
    fclose($source);
}
$statement = $db->prepare(
    'SELECT object_key FROM video_draft_assets
     WHERE merchant_id=? AND version_id=?'
);
$statement->execute([$merchant, $version]);
$key = $statement->fetchColumn();
$target = getenv('VALUE_VIDEO_STORAGE_ROOT') . '/' . $key;
$original = file_get_contents($target);
if ($original === false) {
    throw new RuntimeException('Fixture read failed');
}
try {
    file_put_contents($target, $original . 'tampered');
    reject(
        fn() => $submit('review-request-1'),
        'MEDIA_INTEGRITY_FAILED'
    );
} finally {
    file_put_contents($target, $original);
}
$before = (int)$db->query(
    'SELECT COUNT(*) FROM video_playback_assets'
)->fetchColumn();
$result = $submit('review-request-1');
check($result['state'] === 'pending_review', 'Pending review');
check($result['version_id'] === $version, 'Version binding');
check($result['video_id'] === $content['id'], 'Video binding');
check($result['published'] === false, 'Not published');
check($result['playback_available'] === false, 'No playback');
check($result['reward_eligible'] === false, 'No reward');
check(
    $submit('review-request-1') === $result,
    'Idempotent review'
);
reject(
    fn() => $submit('review-request-2'),
    'REVIEW_ALREADY_REQUESTED'
);
$statement = $db->prepare(
    'SELECT COUNT(*) FROM video_review_requests
     WHERE merchant_id=? AND version_id=?'
);
$statement->execute([$merchant, $version]);
check(
    (int)$statement->fetchColumn() === 1,
    'Exactly one review request'
);
$statement = $db->prepare(
    'SELECT state FROM video_versions
     WHERE merchant_id=? AND id=?'
);
$statement->execute([$merchant, $version]);
check(
    $statement->fetchColumn() === 'draft',
    'Version remains draft'
);
check(
    (int)$db->query(
        'SELECT COUNT(*) FROM video_playback_assets'
    )->fetchColumn() === $before,
    'No playback assets created'
);
check(!$db->inTransaction(), 'No leaked transaction');
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES');
echo "Video review submission real MySQL: $n checks passed\n";
