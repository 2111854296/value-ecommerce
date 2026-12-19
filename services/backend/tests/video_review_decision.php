<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/app/VideoReviewDecision.php';
require_once __DIR__ . '/../src/app/VideoReviewSubmission.php';
require_once __DIR__ . '/../src/app/VideoDraftAssetService.php';
require_once __DIR__ . '/../src/app/VideoDraftService.php';
use app\VideoReviewDecision as Decision;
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
$admin = (string)$db->query(
    "SELECT u.id FROM users u
     JOIN user_roles ur ON ur.user_id=u.id
     JOIN roles r ON r.id=ur.role_id
     WHERE u.status=1
       AND r.scope='platform'
       AND r.code='platform-admin'
     ORDER BY u.id LIMIT 1"
)->fetchColumn();
check($admin !== '', 'Admin fixture exists');
$auth = static fn(PDO $d): string => $admin;
$wrongAuth = static fn(PDO $d): string => '997402';
$deny = static fn(array $scope): bool => false;
$merchant = '997401';
$owner = '997402';
$ownerAuth = static fn(PDO $d): string => '997402';
$fixture = getenv('VALUE_CI_VIDEO_FIXTURE');
$sha = hash_file('sha256', $fixture);
putenv(
    'VALUE_VIDEO_MAX_UPLOAD_BYTES='
    . (filesize($fixture) + 1024)
);
function prepareReview(string $key): array
{
    global $db, $fixture, $sha, $ownerAuth;
    $content = Draft::content(
        $db, 997402, 997401, 997402,
        'merchant', 'decision-content-' . $key
    );
    $version = Draft::version(
        $db, 997402, 997401, (int)$content['id'],
        'decision-v1', 'CI review decision', $sha, []
    )['id'];
    $source = fopen($fixture, 'rb');
    try {
        Assets::ingest(
            $db, '997402', '997401',
            $version, $source, $sha, $ownerAuth
        );
    } finally {
        fclose($source);
    }
    return Review::submit(
        $db, '997402', '997401', $version,
        'decision-review-' . $key, $ownerAuth
    );
}
$first = prepareReview('approve');
$second = prepareReview('reject');
function policy(
    array $review,
    string $decision
): callable {
    global $admin, $sha;
    return static fn(array $scope): bool =>
        ($scope['action'] ?? null) === 'video_review_decision'
        && ($scope['reviewer_user_id'] ?? null) === $admin
        && ($scope['review_id'] ?? null) === $review['review_id']
        && ($scope['merchant_id'] ?? null) === '997401'
        && ($scope['version_id'] ?? null) === $review['version_id']
        && ($scope['video_id'] ?? null) === $review['video_id']
        && ($scope['content_sha256'] ?? null) === $sha
        && ($scope['decision'] ?? null) === $decision;
}
$allow = policy($first, 'approved');
$approve = static fn() => Decision::decide(
    $db, $admin, $first['review_id'],
    'approved', 'CI approval', $auth, $allow
);
reject(
    fn() => Decision::decide(
        $db, $admin, $first['review_id'],
        'approved', 'CI approval', $wrongAuth, $allow
    ),
    'FORBIDDEN'
);
reject(
    fn() => Decision::decide(
        $db, '997402', $first['review_id'],
        'approved', 'CI approval', $wrongAuth, $allow
    ),
    'FORBIDDEN'
);
reject(
    fn() => Decision::decide(
        $db, $admin, $first['review_id'],
        'approved', 'CI approval', $auth, $deny
    ),
    'FORBIDDEN'
);
reject(
    fn() => Decision::decide(
        $db, $admin, $second['review_id'],
        'approved', 'CI approval', $auth, $allow
    ),
    'FORBIDDEN'
);
reject(
    fn() => Decision::decide(
        $db, $admin, '999999',
        'approved', 'CI approval', $auth, $allow
    ),
    'REVIEW_NOT_FOUND'
);
reject(
    fn() => Decision::decide(
        $db, $admin, $first['review_id'],
        'published', 'CI approval', $auth, $allow
    ),
    'INVALID_REQUEST'
);
reject(
    fn() => Decision::decide(
        $db, $admin, $first['review_id'],
        'approved', '', $auth, $allow
    ),
    'INVALID_REQUEST'
);
$statement = $db->prepare(
    'SELECT object_key FROM video_draft_assets
     WHERE merchant_id=? AND version_id=?'
);
$statement->execute([
    $merchant, $first['version_id']
]);
$key = $statement->fetchColumn();
$target = getenv('VALUE_VIDEO_STORAGE_ROOT')
    . '/' . $key;
$original = file_get_contents($target);
if ($original === false) {
    throw new RuntimeException('Fixture read failed');
}
try {
    file_put_contents($target, $original . 'tampered');
    reject($approve, 'MEDIA_INTEGRITY_FAILED');
} finally {
    file_put_contents($target, $original);
}
$statement = $db->prepare(
    'SELECT state FROM video_review_requests WHERE id=?'
);
$statement->execute([$first['review_id']]);
check(
    $statement->fetchColumn() === 'pending_review',
    'Failed approval preserves pending state'
);
$statement = $db->prepare(
    'SELECT COUNT(*) FROM video_review_decisions
     WHERE review_id=?'
);
$statement->execute([$first['review_id']]);
check(
    (int)$statement->fetchColumn() === 0,
    'Failed approval creates no audit decision'
);
$before = (int)$db->query(
    'SELECT COUNT(*) FROM video_playback_assets'
)->fetchColumn();
$result = $approve();
check($result['state'] === 'approved', 'Approved');
check($result['publication_executed'] === false, 'No publish');
check($result['reward_executed'] === false, 'No reward');
check($approve() === $result, 'Idempotent approval');
reject(
    fn() => Decision::decide(
        $db, $admin, $first['review_id'],
        'approved', 'Changed reason', $auth, $allow
    ),
    'IDEMPOTENCY_CONFLICT'
);
reject(
    fn() => Decision::decide(
        $db, $admin, $first['review_id'],
        'rejected', 'Changed decision', $auth,
        policy($first, 'rejected')
    ),
    'IDEMPOTENCY_CONFLICT'
);
reject(
    fn() => Decision::decide(
        $db, $admin, $first['review_id'],
        'approved', 'CI approval', $auth, $deny
    ),
    'FORBIDDEN'
);
$rejected = Decision::decide(
    $db, $admin, $second['review_id'],
    'rejected', 'CI rejection', $auth,
    policy($second, 'rejected')
);
check($rejected['state'] === 'rejected', 'Rejected');
check($rejected['publication_executed'] === false, 'No publish');
$statement = $db->prepare(
    'SELECT decision,reason,content_sha256,
            CAST(reviewer_user_id AS CHAR) AS reviewer
     FROM video_review_decisions WHERE review_id=?'
);
$statement->execute([$first['review_id']]);
$audit = $statement->fetch(PDO::FETCH_ASSOC);
check($audit['decision'] === 'approved', 'Audit decision');
check($audit['reason'] === 'CI approval', 'Audit reason');
check($audit['reviewer'] === $admin, 'Audit reviewer');
check($audit['content_sha256'] === $sha, 'Audit SHA');
foreach ([$first, $second] as $review) {
    $statement = $db->prepare(
        'SELECT v.state AS version_state,
                c.state AS video_state
         FROM video_versions v
         JOIN video_content c
           ON c.merchant_id=v.merchant_id
          AND c.id=v.video_id
         WHERE v.merchant_id=? AND v.id=?'
    );
    $statement->execute([
        $merchant, $review['version_id']
    ]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    check(
        $row['version_state'] === 'draft',
        'Version not published'
    );
    check(
        $row['video_state'] === 'draft',
        'Video not published'
    );
}
check(
    (int)$db->query(
        'SELECT COUNT(*) FROM video_playback_assets'
    )->fetchColumn() === $before,
    'No playback asset created'
);
check(!$db->inTransaction(), 'No leaked transaction');
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES');
echo "Video review decision real MySQL: $n checks passed\n";
