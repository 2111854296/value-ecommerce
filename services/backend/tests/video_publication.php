<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/app/VideoPublication.php';
require_once __DIR__ . '/../src/app/VideoPlaybackService.php';
use app\VideoPublication as Publication;
use app\VideoPlaybackService as Playback;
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
function fixture(PDO $db, string $key): array
{
    $s = $db->prepare(
        'SELECT CAST(r.id AS CHAR) AS review_id,
                CAST(v.id AS CHAR) AS version_id,
                CAST(c.id AS CHAR) AS video_id,
                CAST(c.merchant_id AS CHAR) AS merchant_id,
                v.content_hash,
                CAST(d.reviewer_user_id AS CHAR) AS reviewer
         FROM video_review_requests r
         JOIN video_review_decisions d ON d.review_id=r.id
         JOIN video_versions v
           ON v.merchant_id=r.merchant_id
          AND v.id=r.version_id
         JOIN video_content c
           ON c.merchant_id=v.merchant_id
          AND c.id=v.video_id
         WHERE r.merchant_id=997401
           AND r.request_key=?'
    );
    $s->execute([$key]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException('Missing review fixture');
    }
    return $row;
}
$approved = fixture($db, 'decision-review-approve');
$rejected = fixture($db, 'decision-review-reject');
$admin = $approved['reviewer'];
$auth = static fn(PDO $d): string => $admin;
$wrongAuth = static fn(PDO $d): string => '997402';
$deny = static fn(array $scope): bool => false;
// Duration belongs to the generated 30-second CI fixture.
// Production duration must come from trusted media inspection.
$duration = 30000;
function policy(array $row, string $action): callable
{
    global $admin, $duration;
    return static fn(array $scope): bool =>
        ($scope['action'] ?? null) === 'video_' . $action
        && ($scope['actor_user_id'] ?? null) === $admin
        && ($scope['review_id'] ?? null) === $row['review_id']
        && ($scope['merchant_id'] ?? null) === $row['merchant_id']
        && ($scope['video_id'] ?? null) === $row['video_id']
        && ($scope['version_id'] ?? null) === $row['version_id']
        && ($scope['content_sha256'] ?? null) === $row['content_hash']
        && ($scope['duration_ms'] ?? null) === $duration;
}
$publish = static fn() => Publication::execute(
    $db, $admin, $approved['review_id'],
    'publish', $duration, $auth,
    policy($approved, 'publish')
);
$unpublish = static fn() => Publication::execute(
    $db, $admin, $approved['review_id'],
    'unpublish', $duration, $auth,
    policy($approved, 'unpublish')
);
reject(
    fn() => Playback::resolve($db, $approved['video_id']),
    'NOT_FOUND'
);
reject(
    fn() => Publication::execute(
        $db, $admin, $approved['review_id'],
        'publish', $duration, $wrongAuth,
        policy($approved, 'publish')
    ),
    'FORBIDDEN'
);
reject(
    fn() => Publication::execute(
        $db, '997402', $approved['review_id'],
        'publish', $duration, $wrongAuth,
        policy($approved, 'publish')
    ),
    'FORBIDDEN'
);
reject(
    fn() => Publication::execute(
        $db, $admin, $approved['review_id'],
        'publish', $duration, $auth, $deny
    ),
    'FORBIDDEN'
);
reject(
    fn() => Publication::execute(
        $db, $admin, $rejected['review_id'],
        'publish', $duration, $auth,
        policy($rejected, 'publish')
    ),
    'REVIEW_REQUIRED'
);
reject($unpublish, 'INVALID_STATE');
$s = $db->prepare(
    'SELECT object_key FROM video_draft_assets
     WHERE merchant_id=? AND version_id=?'
);
$s->execute([
    $approved['merchant_id'],
    $approved['version_id'],
]);
$target = getenv('VALUE_VIDEO_STORAGE_ROOT')
    . '/' . $s->fetchColumn();
$original = file_get_contents($target);
if ($original === false) {
    throw new RuntimeException('Fixture read failed');
}
try {
    file_put_contents($target, $original . 'tampered');
    reject($publish, 'MEDIA_INTEGRITY_FAILED');
} finally {
    file_put_contents($target, $original);
}
reject(
    fn() => Playback::resolve($db, $approved['video_id']),
    'NOT_FOUND'
);
reject(
    fn() => Publication::execute(
        $db, $admin, $approved['review_id'],
        'publish', $duration + 1000, $auth,
        static function (array $scope) use ($approved, $duration): bool {
            if (($scope['duration_ms'] ?? null) !== $duration + 1000) {
                return false;
            }
            $scope['duration_ms'] = $duration;
            return policy($approved, 'publish')($scope);
        }
    ),
    'MEDIA_METADATA_MISMATCH'
);
reject(
    fn() => Playback::resolve($db, $approved['video_id']),
    'NOT_FOUND'
);
$s = $db->prepare(
    'SELECT COUNT(*) FROM video_playback_assets
     WHERE merchant_id=? AND version_id=?'
);
$s->execute([
    $approved['merchant_id'],
    $approved['version_id'],
]);
check(
    (int)$s->fetchColumn() === 0,
    'Duration mismatch creates no playback asset'
);
$result = $publish();
check($result['published'] === true, 'Published');
check($result['state'] === 'published', 'Published state');
check($result['reward_executed'] === false, 'No reward');
$descriptor = Playback::resolve(
    $db, $approved['video_id']
);
check($descriptor['available'] === true, 'Playback available');
check(
    $descriptor['version_id'] === $approved['version_id'],
    'Playback version'
);
check(
    $descriptor['content_sha256'] === $approved['content_hash'],
    'Playback SHA'
);
check(
    $descriptor['duration_ms'] === $duration,
    'Fixture duration'
);
check($descriptor['signed_url'] === null, 'No invented URL');
check($descriptor['reward_eligible'] === false, 'No reward');
check($publish() === $result, 'Idempotent publication');
$hidden = $unpublish();
check($hidden['published'] === false, 'Unpublished');
check($hidden['state'] === 'unpublished', 'Hidden state');
reject(
    fn() => Playback::resolve($db, $approved['video_id']),
    'NOT_FOUND'
);
check($unpublish() === $hidden, 'Idempotent unpublish');
check($publish() === $result, 'Republish');
check(
    Playback::resolve(
        $db, $approved['video_id']
    ) === $descriptor,
    'Same playback descriptor after republish'
);
$s = $db->prepare(
    'SELECT action,previous_state,new_state,
            content_sha256,
            CAST(actor_user_id AS CHAR) AS actor
     FROM video_publication_events
     WHERE review_id=? ORDER BY id'
);
$s->execute([$approved['review_id']]);
$events = $s->fetchAll(PDO::FETCH_ASSOC);
check(count($events) === 3, 'Three lifecycle events');
check(
    array_column($events, 'action')
        === ['publish', 'unpublish', 'publish'],
    'Audit action sequence'
);
check(
    array_column($events, 'previous_state')
        === ['draft', 'published', 'unpublished'],
    'Audit previous states'
);
check(
    array_column($events, 'new_state')
        === ['published', 'unpublished', 'published'],
    'Audit new states'
);
foreach ($events as $event) {
    check(
        $event['content_sha256'] === $approved['content_hash'],
        'Audit SHA'
    );
    check($event['actor'] === $admin, 'Audit actor');
}
$s = $db->prepare(
    'SELECT COUNT(*) FROM video_playback_assets
     WHERE merchant_id=? AND version_id=?'
);
$s->execute([
    $approved['merchant_id'],
    $approved['version_id'],
]);
check(
    (int)$s->fetchColumn() === 1,
    'Single playback asset'
);
reject(
    fn() => Playback::resolve($db, $rejected['video_id']),
    'NOT_FOUND'
);
check(!$db->inTransaction(), 'No leaked transaction');
echo "Video publication real MySQL: $n checks passed\n";
