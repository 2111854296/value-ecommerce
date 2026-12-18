<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/**
 * Platform moderation of product_reviews.
 * approve sets published_at; reject keeps unpublished. Never invents public ranking scores.
 */
final class ProductReviewModerationService
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    public static function available(PDO $db): bool
    {
        $reviews = (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='product_reviews'")->fetchColumn();
        $events = (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='product_review_moderation_events'")->fetchColumn();
        return $reviews === 1 && $events === 1;
    }

    public static function moderate(PDO $db, int $actor, string $merchantId, string $reviewId, string $eventKey, string $decision, string $reasonCode, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null || !self::available($db)) {
            throw new DomainException('REVIEW_MODERATION_DISABLED');
        }
        if (
            $actor < 1
            || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $merchantId)
            || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $reviewId)
            || !preg_match('/\A[a-z0-9_-]{1,80}\z/D', $eventKey)
            || !preg_match('/\A[a-z0-9_-]{1,64}\z/D', $reasonCode)
            || ($decision !== 'approved' && $decision !== 'rejected')
        ) {
            throw new DomainException('INVALID_REQUEST');
        }
        $status = $decision === 'approved' ? 'approved' : 'rejected';
        $db->beginTransaction();
        try {
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q(
                $db,
                "SELECT CAST(id AS CHAR) AS id,CAST(merchant_id AS CHAR) AS merchant_id,CAST(buyer_id AS CHAR) AS buyer_id,
                        CAST(product_id AS CHAR) AS product_id,moderation_status,published_at,archived_at
                 FROM product_reviews WHERE merchant_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED) FOR UPDATE",
                [$merchantId, $reviewId]
            )->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('NOT_FOUND');
            }
            if ($row['archived_at'] !== null) {
                throw new DomainException('INVALID_STATE');
            }
            $scope = [
                'action' => 'product_review_moderate',
                'actor_user_id' => (string)$actor,
                'merchant_id' => $row['merchant_id'],
                'review_id' => $row['id'],
                'decision' => $decision,
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            self::q(
                $db,
                'INSERT INTO product_review_moderation_events(merchant_id,review_id,actor_user_id,event_key,decision,reason_code)
                 VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',
                [$row['merchant_id'], $row['id'], $actor, $eventKey, $decision, $reasonCode]
            );
            $event = self::q(
                $db,
                'SELECT decision,reason_code,CAST(actor_user_id AS CHAR) AS actor_user_id
                 FROM product_review_moderation_events WHERE merchant_id=? AND review_id=? AND event_key=? FOR UPDATE',
                [$row['merchant_id'], $row['id'], $eventKey]
            )->fetch(PDO::FETCH_ASSOC);
            if ($event['decision'] !== $decision || $event['reason_code'] !== $reasonCode || $event['actor_user_id'] !== (string)$actor) {
                throw new DomainException('IDEMPOTENCY_CONFLICT');
            }
            if ($row['moderation_status'] === 'pending') {
                if ($decision === 'approved') {
                    self::q(
                        $db,
                        "UPDATE product_reviews SET moderation_status='approved',published_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP()
                         WHERE merchant_id=? AND id=? AND moderation_status='pending' AND published_at IS NULL",
                        [$row['merchant_id'], $row['id']]
                    );
                } else {
                    self::q(
                        $db,
                        "UPDATE product_reviews SET moderation_status='rejected',published_at=NULL,updated_at=UTC_TIMESTAMP()
                         WHERE merchant_id=? AND id=? AND moderation_status='pending'",
                        [$row['merchant_id'], $row['id']]
                    );
                }
            } elseif ($row['moderation_status'] !== $status) {
                throw new DomainException('INVALID_STATE');
            }
            $fresh = self::q(
                $db,
                'SELECT moderation_status,published_at FROM product_reviews WHERE merchant_id=? AND id=?',
                [$row['merchant_id'], $row['id']]
            )->fetch(PDO::FETCH_ASSOC);
            $db->commit();
            return [
                'review_id' => $row['id'],
                'merchant_id' => $row['merchant_id'],
                'buyer_id' => $row['buyer_id'],
                'product_id' => $row['product_id'],
                'moderation_status' => $fresh['moderation_status'],
                'published_at' => $fresh['published_at'],
                'public_ranking_ready' => false,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
