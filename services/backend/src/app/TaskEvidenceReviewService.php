<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/**
 * Platform review of task evidence hashes.
 * accepted/rejected never grants rewards or marks task completion for payout.
 */
final class TaskEvidenceReviewService
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    public static function available(PDO $db): bool
    {
        return (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='task_evidence_reviews'")->fetchColumn() === 1;
    }

    public static function review(PDO $db, int $actor, string $submissionId, string $eventKey, string $decision, string $reasonCode, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null || !self::available($db)) {
            throw new DomainException('TASK_EVIDENCE_DISABLED');
        }
        if ($actor < 1 || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $submissionId) || !preg_match('/\A[a-z0-9_-]{1,80}\z/D', $eventKey) || !preg_match('/\A[a-z0-9_-]{1,64}\z/D', $reasonCode)) {
            throw new DomainException('INVALID_REQUEST');
        }
        if ($decision !== 'accepted' && $decision !== 'rejected') {
            throw new DomainException('INVALID_REQUEST');
        }
        $targetState = $decision === 'accepted' ? 'evidence_accepted' : 'evidence_rejected';
        $db->beginTransaction();
        try {
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q(
                $db,
                "SELECT CAST(id AS CHAR) AS id,CAST(task_id AS CHAR) AS task_id,CAST(user_id AS CHAR) AS user_id,evidence_hash,state
                 FROM task_submissions WHERE id=CAST(? AS UNSIGNED) FOR UPDATE",
                [$submissionId]
            )->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('NOT_FOUND');
            }
            $scope = [
                'action' => 'task_evidence_review',
                'actor_user_id' => (string)$actor,
                'submission_id' => $row['id'],
                'task_id' => $row['task_id'],
                'decision' => $decision,
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            self::q(
                $db,
                'INSERT INTO task_evidence_reviews(task_id,submission_id,actor_user_id,event_key,decision,reason_code)
                 VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',
                [$row['task_id'], $row['id'], $actor, $eventKey, $decision, $reasonCode]
            );
            $event = self::q(
                $db,
                'SELECT CAST(id AS CHAR) AS id,decision,reason_code,CAST(actor_user_id AS CHAR) AS actor_user_id
                 FROM task_evidence_reviews WHERE task_id=? AND submission_id=? AND event_key=? FOR UPDATE',
                [$row['task_id'], $row['id'], $eventKey]
            )->fetch(PDO::FETCH_ASSOC);
            if ($event['decision'] !== $decision || $event['reason_code'] !== $reasonCode || $event['actor_user_id'] !== (string)$actor) {
                throw new DomainException('IDEMPOTENCY_CONFLICT');
            }
            if ($row['state'] === 'unverified') {
                self::q($db, 'UPDATE task_submissions SET state=? WHERE id=?', [$targetState, $row['id']]);
                $row['state'] = $targetState;
            } elseif ($row['state'] !== $targetState) {
                throw new DomainException('INVALID_STATE');
            }
            $db->commit();
            return [
                'submission_id' => $row['id'],
                'task_id' => $row['task_id'],
                'user_id' => $row['user_id'],
                'evidence_hash' => $row['evidence_hash'],
                'state' => $row['state'],
                'decision' => $decision,
                'reward_granted' => false,
                'completion_paid' => false,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
