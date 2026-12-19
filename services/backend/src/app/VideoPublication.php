<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
require_once __DIR__ . '/VideoPrivateStorage.php';
final class VideoPublication
{
    private static function q(
        PDO $db,
        string $sql,
        array $args = []
    ): \PDOStatement {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }
    public static function execute(
        PDO $db,
        string $actor,
        string $reviewId,
        string $action,
        int $durationMs,
        callable $authenticate,
        callable $authorize
    ): array {
        foreach ([$actor, $reviewId] as $id) {
            if (!preg_match('/\A[1-9][0-9]{0,19}\z/D', $id)
                || (strlen($id) === 20
                    && strcmp($id, '18446744073709551615') > 0)) {
                throw new DomainException('INVALID_REQUEST');
            }
        }
        if (!in_array($action, ['publish', 'unpublish'], true)
            || $durationMs < 1
            || $durationMs > 86400000) {
            throw new DomainException('INVALID_REQUEST');
        }
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns transaction');
        }
        try {
            $db->beginTransaction();
            if ($authenticate($db) !== $actor) {
                throw new DomainException('FORBIDDEN');
            }
            $admin = self::q(
                $db,
                "SELECT u.id
                 FROM users u
                 JOIN user_roles ur ON ur.user_id=u.id
                 JOIN roles r ON r.id=ur.role_id
                 WHERE u.id=?
                   AND u.status=1
                   AND r.scope='platform'
                   AND r.code='platform-admin'
                 FOR UPDATE",
                [$actor]
            )->fetchColumn();
            if ($admin === false) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q(
                $db,
                "SELECT CAST(r.merchant_id AS CHAR) AS merchant_id,
                        CAST(v.id AS CHAR) AS version_id,
                        CAST(c.id AS CHAR) AS video_id,
                        r.state AS review_state,
                        d.decision,
                        d.content_sha256 AS reviewed_sha,
                        v.content_hash,
                        v.state AS version_state,
                        c.state AS video_state,
                        m.status AS merchant_status,
                        m.review_status AS merchant_review_status,
                        m.approved_at,
                        m.closed_at,
                        UTC_TIMESTAMP() AS checked_at_utc
                 FROM video_review_requests r
                 JOIN video_review_decisions d
                   ON d.review_id=r.id
                 JOIN video_versions v
                   ON v.merchant_id=r.merchant_id
                  AND v.id=r.version_id
                 JOIN video_content c
                   ON c.merchant_id=v.merchant_id
                  AND c.id=v.video_id
                 JOIN merchants m ON m.id=r.merchant_id
                 WHERE r.id=?
                 FOR UPDATE",
                [$reviewId]
            )->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('REVIEW_NOT_FOUND');
            }
            $scope = [
                'action' => 'video_' . $action,
                'actor_user_id' => $actor,
                'review_id' => $reviewId,
                'merchant_id' => $row['merchant_id'],
                'video_id' => $row['video_id'],
                'version_id' => $row['version_id'],
                'content_sha256' => $row['content_hash'],
                'duration_ms' => $durationMs,
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            if ($row['review_state'] !== 'approved'
                || $row['decision'] !== 'approved') {
                throw new DomainException('REVIEW_REQUIRED');
            }
            if ($action === 'publish') {
                if ((int)$row['merchant_status'] !== 1
                    || $row['merchant_review_status'] !== 'approved'
                    || $row['approved_at'] === null
                    || $row['approved_at'] > $row['checked_at_utc']
                    || $row['closed_at'] !== null) {
                    throw new DomainException('MERCHANT_UNAVAILABLE');
                }
                if (!hash_equals(
                    $row['reviewed_sha'],
                    $row['content_hash']
                )) {
                    throw new DomainException(
                        'CONTENT_HASH_MISMATCH'
                    );
                }
                if (!in_array(
                    $row['version_state'],
                    ['draft', 'published', 'unpublished'],
                    true
                ) || $row['version_state'] !== $row['video_state']) {
                    throw new DomainException('INVALID_STATE');
                }
                $other = self::q(
                    $db,
                    "SELECT id FROM video_versions
                     WHERE merchant_id=? AND video_id=?
                       AND id<>?
                       AND BINARY state='published'
                     FOR UPDATE",
                    [
                        $row['merchant_id'],
                        $row['video_id'],
                        $row['version_id'],
                    ]
                )->fetchColumn();
                if ($other !== false) {
                    throw new DomainException(
                        'OTHER_VERSION_PUBLISHED'
                    );
                }
                $asset = self::q(
                    $db,
                    'SELECT object_key,content_sha256,
                            mime_type,size_bytes
                     FROM video_draft_assets
                     WHERE merchant_id=? AND version_id=?
                     FOR UPDATE',
                    [
                        $row['merchant_id'],
                        $row['version_id'],
                    ]
                )->fetch(PDO::FETCH_ASSOC);
                if (!$asset) {
                    throw new DomainException('MEDIA_REQUIRED');
                }
                if (!hash_equals(
                    $row['reviewed_sha'],
                    $asset['content_sha256']
                )) {
                    throw new DomainException(
                        'CONTENT_HASH_MISMATCH'
                    );
                }
                require_once __DIR__ . '/VideoMediaInspection.php';
                $inspection = VideoMediaInspection::inspect($asset);
                if ($inspection['inspection_verified'] !== true
                    || $inspection['duration_ms'] !== $durationMs
                    || $inspection['content_sha256']
                        !== $row['reviewed_sha']) {
                    throw new DomainException(
                        'MEDIA_METADATA_MISMATCH'
                    );
                }
                $opened = VideoPrivateStorage::open($asset);
                try {
                    if ((string)$opened['size']
                        !== (string)$asset['size_bytes']) {
                        throw new DomainException(
                            'MEDIA_INTEGRITY_FAILED'
                        );
                    }
                } finally {
                    fclose($opened['handle']);
                }
                self::q(
                    $db,
                    'INSERT INTO video_playback_assets
                     (merchant_id,video_id,version_id,
                      object_key,content_sha256,mime_type,
                      duration_ms,actor_user_id)
                     VALUES (?,?,?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE id=id',
                    [
                        $row['merchant_id'],
                        $row['video_id'],
                        $row['version_id'],
                        $asset['object_key'],
                        $asset['content_sha256'],
                        $asset['mime_type'],
                        $durationMs,
                        $actor,
                    ]
                );
                $bound = self::q(
                    $db,
                    'SELECT CAST(id AS CHAR) AS id,
                            CAST(video_id AS CHAR) AS video_id,
                            object_key,content_sha256,
                            mime_type,duration_ms
                     FROM video_playback_assets
                     WHERE merchant_id=? AND version_id=?
                     FOR UPDATE',
                    [
                        $row['merchant_id'],
                        $row['version_id'],
                    ]
                )->fetch(PDO::FETCH_ASSOC);
                if (!$bound
                    || $bound['video_id'] !== $row['video_id']
                    || $bound['object_key'] !== $asset['object_key']
                    || $bound['content_sha256']
                        !== $asset['content_sha256']
                    || $bound['mime_type'] !== $asset['mime_type']
                    || (int)$bound['duration_ms'] !== $durationMs) {
                    throw new DomainException(
                        'PLAYBACK_ASSET_CONFLICT'
                    );
                }
                $state = 'published';
            } else {
                if (!in_array(
                    $row['version_state'],
                    ['published', 'unpublished'],
                    true
                ) || $row['version_state'] !== $row['video_state']) {
                    throw new DomainException('INVALID_STATE');
                }
                $state = 'unpublished';
            }
            self::q(
                $db,
                'UPDATE video_versions SET state=?
                 WHERE merchant_id=? AND id=?',
                [
                    $state,
                    $row['merchant_id'],
                    $row['version_id'],
                ]
            );
            self::q(
                $db,
                'UPDATE video_content SET state=?
                 WHERE merchant_id=? AND id=?',
                [
                    $state,
                    $row['merchant_id'],
                    $row['video_id'],
                ]
            );
            if ($row['video_state'] !== $state) {
                self::q(
                    $db,
                    'INSERT INTO video_publication_events
                     (review_id,actor_user_id,action,
                      previous_state,new_state,content_sha256)
                     VALUES (?,?,?,?,?,?)',
                    [
                        $reviewId,
                        $actor,
                        $action,
                        $row['video_state'],
                        $state,
                        $row['content_hash'],
                    ]
                );
            }
            $db->commit();
            return [
                'video_id' => $row['video_id'],
                'version_id' => $row['version_id'],
                'review_id' => $reviewId,
                'state' => $state,
                'published' => $state === 'published',
                'reward_executed' => false,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
