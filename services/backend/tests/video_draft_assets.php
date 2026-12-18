<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/app/VideoDraftAssetService.php';
require_once __DIR__ . '/../src/app/VideoDraftService.php';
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
        check($e->getMessage() === $expected, $expected);
    }
}
function ingest(
    PDO $db,
    string $actor,
    string $merchant,
    string $version,
    string $file,
    string $sha,
    callable $auth
): array {
    $source = fopen($file, 'rb');
    if ($source === false) {
        throw new RuntimeException('Fixture open failed');
    }
    try {
        return Assets::ingest(
            $db, $actor, $merchant, $version,
            $source, $sha, $auth
        );
    } finally {
        fclose($source);
    }
}
$fixture = getenv('VALUE_CI_VIDEO_FIXTURE');
$sha = hash_file('sha256', $fixture);
putenv(
    'VALUE_VIDEO_MAX_UPLOAD_BYTES='
    . (filesize($fixture) + 1024)
);
// Reuse the approved merchant and owner from C-dep fixtures.
$merchant = '997401';
$actor = '997402';
$auth = static fn(PDO $d): string => '997402';
$wrongAuth = static fn(PDO $d): string => '997403';
$content = Draft::content(
    $db, 997402, 997401, 997402,
    'merchant', 'ci-draft-asset-content'
);
$version = Draft::version(
    $db, 997402, 997401, (int)$content['id'],
    'asset-v1', 'CI uploaded draft', $sha, []
)['id'];
$before = (int)$db->query(
    'SELECT COUNT(*) FROM video_playback_assets'
)->fetchColumn();
reject(
    fn() => ingest(
        $db, $actor, $merchant, $version,
        $fixture, $sha, $wrongAuth
    ),
    'FORBIDDEN'
);
reject(
    fn() => ingest(
        $db, '997403', $merchant, $version,
        $fixture, $sha, $wrongAuth
    ),
    'FORBIDDEN'
);
reject(
    fn() => ingest(
        $db, $actor, '101', $version,
        $fixture, $sha, $auth
    ),
    'FORBIDDEN'
);
reject(
    fn() => ingest(
        $db, $actor, $merchant, '999999',
        $fixture, $sha, $auth
    ),
    'VERSION_NOT_FOUND'
);
reject(
    fn() => ingest(
        $db, $actor, $merchant, $version,
        $fixture, str_repeat('0', 64), $auth
    ),
    'CONTENT_HASH_MISMATCH'
);
$result = ingest(
    $db, $actor, $merchant, $version,
    $fixture, $sha, $auth
);
check($result['merchant_id'] === $merchant, 'Merchant scope');
check($result['version_id'] === $version, 'Version scope');
check($result['content_sha256'] === $sha, 'Hash binding');
check($result['size_bytes'] === filesize($fixture), 'Size binding');
check($result['published'] === false, 'No publication');
check($result['playback_available'] === false, 'No playback');
check($result['reward_eligible'] === false, 'No reward');
check(!isset($result['object_key']), 'Private path not returned');
check(
    ingest(
        $db, $actor, $merchant, $version,
        $fixture, $sha, $auth
    ) === $result,
    'Idempotent replay'
);
$second = Draft::version(
    $db, 997402, 997401, (int)$content['id'],
    'asset-v2', 'CI second draft', $sha, []
)['id'];
$attempt = 0;
$revoked = static function (PDO $d) use (&$attempt): string {
    $attempt++;
    return $attempt === 1 ? '997402' : '';
};
reject(
    fn() => ingest(
        $db, $actor, $merchant, $second,
        $fixture, $sha, $revoked
    ),
    'FORBIDDEN'
);
check($attempt === 2, 'Authorization checked twice');
$statement = $db->prepare(
    'SELECT COUNT(*) FROM video_draft_assets
     WHERE merchant_id=? AND version_id=?'
);
$statement->execute([$merchant, $second]);
check(
    (int)$statement->fetchColumn() === 0,
    'Revoked upload not bound'
);
Draft::review(
    $db, 997402, 997401, (int)$version,
    'ci-draft-asset-review'
);
reject(
    fn() => ingest(
        $db, $actor, $merchant, $version,
        $fixture, $sha, $auth
    ),
    'VERSION_NOT_FOUND'
);
$statement->execute([$merchant, $version]);
check(
    (int)$statement->fetchColumn() === 1,
    'Exactly one asset binding'
);
check(
    (int)$db->query(
        'SELECT COUNT(*) FROM video_playback_assets'
    )->fetchColumn() === $before,
    'No playback asset created'
);
check(!$db->inTransaction(), 'No leaked transaction');
putenv('VALUE_VIDEO_MAX_UPLOAD_BYTES');
echo "Video draft assets real MySQL: $n checks passed\n";
