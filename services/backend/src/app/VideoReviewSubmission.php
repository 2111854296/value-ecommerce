<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
require_once __DIR__ . '/VideoPrivateStorage.php';
/**
 * Authenticated submission of an uploaded video draft.
 * Submission never approves or publishes the video.
 */
final class VideoReviewSubmission
{
    private static function q(
        PDO $db,
        string $sql,
        array $args = []
    ): \PDOStatement {
        $statement = $db->prepare($sql);
        $statement->execute($args);
        return $statement;
    }
    public static function submit(
        PDO $db,
        string $actor,
        string $merchant,
        string $version,
        string $requestKey,
        callable $authenticate
    ): array {
        foreach ([$actor, $merchant, $version] as $id) {
            if (!preg_match('/\A[1-9][0-9]{0,19}\z/D', $id)
                || (strlen($id) === 20
                    && strcmp($id, '18446744073709551615') > 0)) {
                throw new DomainException('INVALID_REQUEST');
            }
        }
        if (!preg_match('/\A[a-z0-9_-]{1,80}\z/D', $requestKey)) {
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
            $owner = self::q(
                $db,
                "SELECT mm.user_id
                 FROM merchant_members mm
                 JOIN users u ON u.id=mm.user_id
                 JOIN merchants m ON m.id=mm.merchant_id
                 JOIN roles r ON r.id=mm.role_id
                 WHERE mm.user_id=?
                   AND mm.merchant_id=?
                   AND u.status=1
                   AND m.status=1
                   AND BINARY m.review_status='approved'
                   AND m.approved_at IS NOT NULL
                   AND m.approved_at<=UTC_TIMESTAMP()
                   AND m.closed_at IS NULL
                   AND r.scope='merchant'
                   AND r.code='merchant-owner'
                 FOR UPDATE",
                [$actor, $merchant]
            )->fetchColumn();
            if ($owner === false) {
                throw new DomainException('FORBIDDEN');
            }
            $draft = self::q(
                $db,
                "SELECT v.content_hash,
                        CAST(v.video_id AS CHAR) AS video_id
                 FROM video_versions v
                 JOIN video_content c
                   ON c.merchant_id=v.merchant_id
                  AND c.id=v.video_id
                 WHERE v.merchant_id=?
                   AND v.id=?
                   AND BINARY v.state='draft'
                   AND BINARY c.state='draft'
                 FOR UPDATE",
                [$merchant, $version]
            )->fetch(PDO::FETCH_ASSOC);
            if (!$draft) {
                throw new DomainException('VERSION_NOT_FOUND');
            }
            $asset = self::q(
                $db,
                'SELECT object_key,content_sha256,
                        mime_type,size_bytes
                 FROM video_draft_assets
                 WHERE merchant_id=? AND version_id=?
                 FOR UPDATE',
                [$merchant, $version]
            )->fetch(PDO::FETCH_ASSOC);
            if (!$asset) {
                throw new DomainException('MEDIA_REQUIRED');
            }
            if (!hash_equals(
                $draft['content_hash'],
                $asset['content_sha256']
            )) {
                throw new DomainException('CONTENT_HASH_MISMATCH');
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
            $existing = self::q(
                $db,
                'SELECT CAST(id AS CHAR) AS id,
                        CAST(version_id AS CHAR) AS version_id,
                        CAST(actor_user_id AS CHAR) AS actor_user_id,
                        state
                 FROM video_review_requests
                 WHERE merchant_id=? AND request_key=?
                 FOR UPDATE',
                [$merchant, $requestKey]
            )->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($existing['version_id'] !== $version
                    || $existing['actor_user_id'] !== $actor) {
                    throw new DomainException(
                        'IDEMPOTENCY_CONFLICT'
                    );
                }
                if ($existing['state'] !== 'pending_review') {
                    throw new DomainException('INVALID_STATE');
                }
                $id = $existing['id'];
            } else {
                $prior = self::q(
                    $db,
                    'SELECT id FROM video_review_requests
                     WHERE merchant_id=? AND version_id=?
                     FOR UPDATE',
                    [$merchant, $version]
                )->fetchColumn();
                if ($prior !== false) {
                    throw new DomainException(
                        'REVIEW_ALREADY_REQUESTED'
                    );
                }
                self::q(
                    $db,
                    'INSERT INTO video_review_requests
                     (merchant_id,version_id,actor_user_id,
                      request_key,state)
                     VALUES (?,?,?,?,?)',
                    [
                        $merchant,
                        $version,
                        $actor,
                        $requestKey,
                        'pending_review',
                    ]
                );
                $id = $db->lastInsertId();
            }
            $db->commit();
            return [
                'review_id' => (string)$id,
                'video_id' => $draft['video_id'],
                'version_id' => $version,
                'state' => 'pending_review',
                'published' => false,
                'playback_available' => false,
                'reward_eligible' => false,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
