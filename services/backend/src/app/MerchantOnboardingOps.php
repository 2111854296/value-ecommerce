<?php
declare(strict_types=1);

namespace app;

use PDO;
use DomainException;

/**
 * Platform merchant onboarding review. Enables/rejects application status only;
 * does not open settlement, funds, catalog publication, or private document bytes.
 */
final class MerchantOnboardingOps
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    public static function available(PDO $db): bool
    {
        $onboard = (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='merchant_onboarding_requests'")->fetchColumn() === 1;
        $audit = (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='platform_audit_event_records'")->fetchColumn() === 1;
        return $onboard && $audit;
    }

    /** @return array{0:string,1:list<mixed>} */
    public static function listSql(?int $merchant, ?string $reviewStatus): array
    {
        $sql = "SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,r.legal_name,r.merchant_kind,r.review_status,r.submitted_at,r.reviewed_at,r.created_at,CAST((SELECT COUNT(*) FROM merchant_onboarding_documents d WHERE d.merchant_id=r.merchant_id AND d.request_id=r.id) AS CHAR) AS document_count FROM merchant_onboarding_requests r JOIN merchants m ON m.id=r.merchant_id WHERE 1=1";
        $args = [];
        if ($merchant !== null) {
            $sql .= ' AND r.merchant_id=?';
            $args[] = $merchant;
        }
        if ($reviewStatus !== null) {
            $sql .= ' AND r.review_status=?';
            $args[] = $reviewStatus;
        }
        $sql .= ' ORDER BY r.id';
        return [$sql, $args];
    }

    public static function detail(PDO $db, string $requestId, ?int $merchant = null): ?array
    {
        $sql = "SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,m.status AS merchant_status,m.review_status AS merchant_review_status,r.legal_name,r.merchant_kind,r.contact_name,r.contact_phone,r.business_address,CAST(r.region_id AS CHAR) AS region_id,r.review_status,r.review_reason,r.submitted_at,r.reviewed_at,r.created_at,u.public_id AS applicant_public_id,rv.public_id AS reviewer_public_id FROM merchant_onboarding_requests r JOIN merchants m ON m.id=r.merchant_id JOIN users u ON u.id=r.applicant_user_id LEFT JOIN users rv ON rv.id=r.reviewer_user_id WHERE r.id=CAST(? AS UNSIGNED)";
        $args = [$requestId];
        if ($merchant !== null) {
            $sql .= ' AND r.merchant_id=?';
            $args[] = $merchant;
        }
        $row = self::q($db, $sql, $args)->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['contact_phone_masked'] = self::maskPhone($row['contact_phone'] ?? null);
        unset($row['contact_phone']);
        $docs = self::q($db, "SELECT CAST(d.id AS CHAR) AS id,d.document_kind,d.review_status,d.valid_until,d.created_at,CASE WHEN d.private_object_key IS NULL OR d.private_object_key='' THEN 0 ELSE 1 END AS has_object,CASE WHEN d.content_sha256 IS NULL OR d.content_sha256='' THEN 0 ELSE 1 END AS has_content_hash FROM merchant_onboarding_documents d WHERE d.request_id=CAST(? AS UNSIGNED) ORDER BY d.id LIMIT 101", [$requestId])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($docs as &$doc) {
            $doc['has_object'] = ((int)$doc['has_object']) === 1;
            $doc['has_content_hash'] = ((int)$doc['has_content_hash']) === 1;
        }
        unset($doc);
        return [
            'request' => $row,
            'documents' => array_slice($docs, 0, 100),
            'truncated' => count($docs) > 100,
            'settlement_ready' => false,
            'funds_moved' => false,
            'private_documents_readable' => false,
        ];
    }

    private static function maskPhone(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') {
            return '****';
        }
        if (strlen($digits) <= 4) {
            return str_repeat('*', strlen($digits));
        }
        return str_repeat('*', max(0, strlen($digits) - 4)).substr($digits, -4);
    }

    /** Platform review of a submitted onboarding request. */
    public static function review(PDO $db, int $actor, string $requestId, string $decision, string $reasonCode, ?string $reasonText, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('ONBOARDING_DISABLED');
        }
        if ($actor < 1 || !preg_match('/^[1-9][0-9]{0,19}$/D', $requestId) || (strlen($requestId) === 20 && strcmp($requestId, '18446744073709551615') > 0)
            || !in_array($decision, ['approved', 'rejected'], true) || !preg_match('/^[a-z0-9_-]{1,64}$/D', $reasonCode)) {
            throw new DomainException('INVALID_REVIEW');
        }
        if ($reasonText !== null && (strlen($reasonText) < 1 || strlen($reasonText) > 500)) {
            throw new DomainException('INVALID_REVIEW');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$actor])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q($db, 'SELECT r.id,r.merchant_id,r.review_status,r.reviewer_user_id,r.reviewed_at,r.review_reason,r.legal_name,m.status AS merchant_status FROM merchant_onboarding_requests r JOIN merchants m ON m.id=r.merchant_id WHERE r.id=CAST(? AS UNSIGNED) FOR UPDATE', [$requestId])->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('NOT_FOUND');
            }
            $merchantId = (string)$row['merchant_id'];
            $scope = [
                'action' => 'merchant_onboarding_review',
                'actor_user_id' => (string)$actor,
                'request_id' => $requestId,
                'merchant_id' => $merchantId,
                'decision' => $decision,
                'reason_code' => $reasonCode,
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $eventKey = hash('sha256', 'merchant-onboarding-review-v1:'.$requestId);
            $prior = self::q($db, 'SELECT CAST(id AS CHAR) AS id,detail_hash,action_code FROM platform_audit_event_records WHERE event_key=? FOR UPDATE', [$eventKey])->fetch(PDO::FETCH_ASSOC);
            if ($row['review_status'] !== 'submitted') {
                if ($row['review_status'] !== $decision || $row['reviewed_at'] === null || (string)$row['reviewer_user_id'] !== (string)$actor || !$prior || $prior['action_code'] !== $decision) {
                    throw new DomainException('REVIEW_CONFLICT');
                }
                $evidence = ['actor_user_id' => (string)$actor, 'request_id' => $requestId, 'merchant_id' => $merchantId, 'decision' => $decision, 'reason_code' => $reasonCode, 'review_reason' => $reasonText ?? $row['review_reason']];
                if (!hash_equals($prior['detail_hash'], hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR)))) {
                    throw new DomainException('REVIEW_CONFLICT');
                }
                $db->commit();
                return ['request_id' => $requestId, 'review_status' => $decision, 'merchant_id' => $merchantId, 'replayed' => true, 'settlement_ready' => false, 'funds_moved' => false];
            }
            if ($prior || $row['reviewer_user_id'] !== null || $row['reviewed_at'] !== null) {
                throw new DomainException('REVIEW_CONFLICT');
            }
            $reasonStore = $reasonText ?? $reasonCode;
            self::q($db, 'UPDATE merchant_onboarding_requests SET review_status=?,reviewer_user_id=?,review_reason=?,reviewed_at=UTC_TIMESTAMP() WHERE id=CAST(? AS UNSIGNED)', [$decision, $actor, $reasonStore, $requestId]);
            if ($decision === 'approved') {
                self::q($db, "UPDATE merchants SET review_status='approved',approved_at=UTC_TIMESTAMP(),status=1,legal_name=COALESCE(?,legal_name),updated_at=UTC_TIMESTAMP() WHERE id=?", [$row['legal_name'], $merchantId]);
            } else {
                self::q($db, "UPDATE merchants SET review_status='rejected',updated_at=UTC_TIMESTAMP() WHERE id=?", [$merchantId]);
            }
            $evidence = ['actor_user_id' => (string)$actor, 'request_id' => $requestId, 'merchant_id' => $merchantId, 'decision' => $decision, 'reason_code' => $reasonCode, 'review_reason' => $reasonStore];
            $hash = hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR));
            self::q($db, "INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES(?,?,'merchant_onboarding_review',?,?,'recorded',?,?)", [$actor, $eventKey, $requestId, $decision, $hash, $reasonCode]);
            $db->commit();
            return ['request_id' => $requestId, 'review_status' => $decision, 'merchant_id' => $merchantId, 'replayed' => false, 'settlement_ready' => false, 'funds_moved' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Merchant-owner submits a draft onboarding request for platform review. */
    public static function submit(PDO $db, int $merchant, int $actor, string $requestId, string $idempotencyKey, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('ONBOARDING_DISABLED');
        }
        if (min($merchant, $actor) < 1 || !preg_match('/^[1-9][0-9]{0,19}$/D', $requestId) || (strlen($requestId) === 20 && strcmp($requestId, '18446744073709551615') > 0)
            || !preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $idempotencyKey)) {
            throw new DomainException('INVALID_SUBMIT');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM merchants WHERE id=? FOR UPDATE', [$merchant])->fetchColumn()) {
                throw new DomainException('INVALID_MERCHANT');
            }
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$actor])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            $member = self::q($db, "SELECT m.role_id FROM merchant_members m JOIN roles r ON r.id=m.role_id WHERE m.merchant_id=? AND m.user_id=? AND r.scope='merchant' AND r.code='merchant-owner' FOR UPDATE", [$merchant, $actor])->fetchColumn();
            if (!$member || $authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q($db, 'SELECT id,merchant_id,review_status,submitted_at FROM merchant_onboarding_requests WHERE merchant_id=? AND id=CAST(? AS UNSIGNED) FOR UPDATE', [$merchant, $requestId])->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('NOT_FOUND');
            }
            $scope = [
                'action' => 'merchant_onboarding_submit',
                'actor_user_id' => (string)$actor,
                'request_id' => $requestId,
                'merchant_id' => (string)$merchant,
                'idempotency_key' => $idempotencyKey,
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $eventKey = hash('sha256', 'merchant-onboarding-submit-v1:'.$merchant.':'.$idempotencyKey);
            $prior = self::q($db, 'SELECT CAST(id AS CHAR) AS id,detail_hash,resource_reference FROM platform_audit_event_records WHERE event_key=? FOR UPDATE', [$eventKey])->fetch(PDO::FETCH_ASSOC);
            if ($prior) {
                $evidence = ['actor_user_id' => (string)$actor, 'request_id' => $requestId, 'merchant_id' => (string)$merchant, 'idempotency_key' => $idempotencyKey];
                if ($prior['resource_reference'] !== $requestId || !hash_equals($prior['detail_hash'], hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR)))) {
                    throw new DomainException('IDEMPOTENCY_CONFLICT');
                }
                if ($row['review_status'] !== 'submitted' || $row['submitted_at'] === null) {
                    throw new DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return ['request_id' => $requestId, 'review_status' => 'submitted', 'replayed' => true];
            }
            if ($row['review_status'] === 'submitted' && $row['submitted_at'] !== null) {
                throw new DomainException('ALREADY_SUBMITTED');
            }
            if ($row['review_status'] !== 'draft') {
                throw new DomainException('INVALID_STATE');
            }
            self::q($db, "UPDATE merchant_onboarding_requests SET review_status='submitted',submitted_at=UTC_TIMESTAMP() WHERE merchant_id=? AND id=CAST(? AS UNSIGNED)", [$merchant, $requestId]);
            self::q($db, "UPDATE merchants SET review_status='submitted',updated_at=UTC_TIMESTAMP() WHERE id=?", [$merchant]);
            $evidence = ['actor_user_id' => (string)$actor, 'request_id' => $requestId, 'merchant_id' => (string)$merchant, 'idempotency_key' => $idempotencyKey];
            $hash = hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR));
            self::q($db, "INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES(?,?,'merchant_onboarding_submit',?,'submit','recorded',?,?)", [$actor, $eventKey, $requestId, $hash, $idempotencyKey]);
            $db->commit();
            return ['request_id' => $requestId, 'review_status' => 'submitted', 'replayed' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
