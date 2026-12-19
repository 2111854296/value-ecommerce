<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
require_once __DIR__ . '/VideoPrivateStorage.php';
final class VideoReviewDecision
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
    public static function decide(
        PDO $db,
        string $reviewer,
        string $reviewId,
        string $decision,
        string $reason,
        callable $authenticate,
        callable $authorize
    ): array {
        foreach ([$reviewer, $reviewId] as $id) {
            if (!preg_match('/\A[1-9][0-9]{0,19}\z/D', $id)
                || (strlen($id) === 20
                    && strcmp($id, '18446744073709551615') > 0)) {
                throw new DomainException('INVALID_REQUEST');
            }
        }
        $reason = trim($reason);
        if (!in_array($decision, ['approved', 'rejected'], true)
            || $reason === ''
            || !mb_check_encoding($reason, 'UTF-8')
            || mb_strlen($reason, 'UTF-8') > 500) {
            throw new DomainException('INVALID_REQUEST');
        }
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns transaction');
        }
        try {
            $db->beginTransaction();
            if ($authenticate($db) !== $reviewer) {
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
                [$reviewer]
            )->fetchColumn();
            if ($admin === false) {
                throw new DomainException('FORBIDDEN');
            }
            $review = self::q(
                $db,
                "SELECT r.state AS review_state,
                        CAST(r.merchant_id AS CHAR) AS merchant_id,
                        CAST(r.version_id AS CHAR) AS version_id,
                        CAST(v.video_id AS CHAR) AS video_id,
                        v.content_hash,
                        v.state AS version_state,
                        c.state AS video_state
                 FROM video_review_requests r
                 JOIN video_versions v
                   ON v.merchant_id=r.merchant_id
                  AND v.id=r.version_id
                 JOIN video_content c
                   ON c.merchant_id=v.merchant_id
                  AND c.id=v.video_id
                 JOIN merchants m ON m.id=r.merchant_id
                 WHERE r.id=?
                   AND m.status=1
                   AND BINARY m.review_status='approved'
                   AND m.approved_at IS NOT NULL
                   AND m.approved_at<=UTC_TIMESTAMP()
                   AND m.closed_at IS NULL
                 FOR UPDATE",
                [$reviewId]
            )->fetch(PDO::FETCH_ASSOC);
            if (!$review) {
                throw new DomainException('REVIEW_NOT_FOUND');
            }
            $scope = [
                'action' => 'video_review_decision',
                'reviewer_user_id' => $reviewer,
                'review_id' => $reviewId,
                'merchant_id' => $review['merchant_id'],
                'version_id' => $review['version_id'],
                'video_id' => $review['video_id'],
                'content_sha256' => $review['content_hash'],
                'decision' => $decision,
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $existing = self::q(
                $db,
                'SELECT CAST(id AS CHAR) AS id,
                        CAST(reviewer_user_id AS CHAR) AS reviewer,
                        decision,reason,content_sha256
                 FROM video_review_decisions
                 WHERE review_id=? FOR UPDATE',
                [$reviewId]
            )->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                if ($existing['reviewer'] !== $reviewer
                    || $existing['decision'] !== $decision
                    || $existing['reason'] !== $reason
                    || $existing['content_sha256']
                        !== $review['content_hash']
                    || $review['review_state'] !== $decision) {
                    throw new DomainException(
                        'IDEMPOTENCY_CONFLICT'
                    );
                }
                $decisionId = $existing['id'];
            } else {
                if ($review['review_state'] !== 'pending_review'
                    || $review['version_state'] !== 'draft'
                    || $review['video_state'] !== 'draft') {
                    throw new DomainException('INVALID_STATE');
                }
                $asset = self::q(
                    $db,
                    'SELECT object_key,content_sha256,
                            mime_type,size_bytes
                     FROM video_draft_assets
                     WHERE merchant_id=? AND version_id=?
                     FOR UPDATE',
                    [
                        $review['merchant_id'],
                        $review['version_id'],
                    ]
                )->fetch(PDO::FETCH_ASSOC);
                if (!$asset) {
                    throw new DomainException('MEDIA_REQUIRED');
                }
                if (!hash_equals(
                    $review['content_hash'],
                    $asset['content_sha256']
                )) {
                    throw new DomainException(
                        'CONTENT_HASH_MISMATCH'
                    );
                }
                if ($decision === 'approved') {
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
                }
                self::q(
                    $db,
                    'INSERT INTO video_review_decisions
                     (review_id,reviewer_user_id,decision,
                      reason,content_sha256)
                     VALUES (?,?,?,?,?)',
                    [
                        $reviewId,
                        $reviewer,
                        $decision,
                        $reason,
                        $asset['content_sha256'],
                    ]
                );
                $decisionId = $db->lastInsertId();
                $updated = self::q(
                    $db,
                    "UPDATE video_review_requests
                     SET state=?
                     WHERE id=? AND state='pending_review'",
                    [$decision, $reviewId]
                )->rowCount();
                if ($updated !== 1) {
                    throw new DomainException('INVALID_STATE');
                }
            }
            $db->commit();
            return [
                'decision_id' => (string)$decisionId,
                'review_id' => $reviewId,
                'version_id' => $review['version_id'],
                'state' => $decision,
                'publication_executed' => false,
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
