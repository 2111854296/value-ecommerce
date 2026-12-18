<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/**
 * Platform/merchant invoice accept, review, issue and cancel-compatible lock.
 * Issue writes issued_at under FOR UPDATE and races with cancel(draft AND issued_at IS NULL).
 * tax_channel_verified is always false; never claims a real tax invoice was filed.
 */
final class OrderInvoiceService
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    private static function id(string $v): void
    {
        if (!preg_match('/\A[1-9][0-9]{0,19}\z/D', $v) || (strlen($v) === 20 && strcmp($v, '18446744073709551615') > 0)) {
            throw new DomainException('INVALID_REQUEST');
        }
    }

    /** @return array{0:array,1:array} */
    private static function lockInvoice(PDO $db, string $invoiceId, int $buyerHint = 0): array
    {
        self::id($invoiceId);
        $sql = 'SELECT CAST(r.id AS CHAR) AS id,CAST(r.merchant_id AS CHAR) AS merchant_id,CAST(r.order_id AS CHAR) AS order_id,CAST(r.buyer_id AS CHAR) AS buyer_id,r.request_key,r.invoice_kind,r.header_kind,r.header_name,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.invoice_number,r.issued_at,r.created_at,r.updated_at,o.public_id AS order_public_id FROM order_invoice_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE r.id=CAST(? AS UNSIGNED)';
        $args = [$invoiceId];
        if ($buyerHint > 0) {
            $sql .= ' AND r.buyer_id=?';
            $args[] = $buyerHint;
        }
        $sql .= ' FOR UPDATE';
        $row = self::q($db, $sql, $args)->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DomainException('NOT_FOUND');
        }
        $order = self::q($db, 'SELECT id,status,buyer_id,total_amount FROM orders WHERE merchant_id=? AND id=? FOR UPDATE', [$row['merchant_id'], $row['order_id']])->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            throw new DomainException('ORDER_NOT_FOUND');
        }
        return [$row, $order];
    }

    private static function project(array $row): array
    {
        return [
            'invoice_id' => $row['id'],
            'merchant_id' => $row['merchant_id'],
            'order_id' => $row['order_public_id'] ?? null,
            'order_internal_id' => $row['order_id'],
            'buyer_id' => $row['buyer_id'],
            'state' => $row['state'],
            'issued_at' => $row['issued_at'],
            'requested_amount' => $row['requested_amount'],
            'currency_code' => $row['currency_code'],
            'invoice_kind' => $row['invoice_kind'],
            'header_kind' => $row['header_kind'],
            'tax_channel_verified' => false,
            'tax_document_ready' => false,
        ];
    }

    /** Platform accepts a draft application into review queue without issuing. */
    public static function accept(PDO $db, int $actor, string $invoiceId, string $reasonCode, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('INVOICE_DISABLED');
        }
        if ($actor < 1 || !preg_match('/\A[a-z0-9_-]{1,64}\z/D', $reasonCode)) {
            throw new DomainException('INVALID_REQUEST');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$actor])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            [$row] = self::lockInvoice($db, $invoiceId);
            $scope = ['action' => 'invoice_accept', 'actor_user_id' => (string)$actor, 'invoice_id' => $invoiceId, 'merchant_id' => $row['merchant_id'], 'reason_code' => $reasonCode];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            if ($row['state'] === 'accepted' && $row['issued_at'] === null) {
                $db->commit();
                return self::project($row) + ['replayed' => true];
            }
            if ($row['state'] !== 'draft' || $row['issued_at'] !== null) {
                throw new DomainException('INVALID_STATE');
            }
            $upd = self::q($db, 'UPDATE order_invoice_requests SET state=?,updated_at=UTC_TIMESTAMP() WHERE id=CAST(? AS UNSIGNED) AND state=? AND issued_at IS NULL', ['accepted', $invoiceId, 'draft']);
            if ($upd->rowCount() !== 1) {
                throw new DomainException('INVALID_STATE');
            }
            [$after] = self::lockInvoice($db, $invoiceId);
            $db->commit();
            return self::project($after) + ['replayed' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Approve or reject an accepted (or draft) application. Reject does not issue. */
    public static function review(PDO $db, int $actor, string $invoiceId, string $decision, string $reasonCode, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('INVOICE_DISABLED');
        }
        if ($actor < 1 || !in_array($decision, ['approved', 'rejected'], true) || !preg_match('/\A[a-z0-9_-]{1,64}\z/D', $reasonCode)) {
            throw new DomainException('INVALID_REQUEST');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$actor])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            [$row] = self::lockInvoice($db, $invoiceId);
            $scope = ['action' => 'invoice_review', 'actor_user_id' => (string)$actor, 'invoice_id' => $invoiceId, 'merchant_id' => $row['merchant_id'], 'decision' => $decision, 'reason_code' => $reasonCode];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            if ($row['issued_at'] !== null || $row['state'] === 'issued' || $row['state'] === 'cancelled') {
                throw new DomainException('INVALID_STATE');
            }
            $target = $decision === 'approved' ? 'approved' : 'rejected';
            if ($row['state'] === $target) {
                $db->commit();
                return self::project($row) + ['replayed' => true];
            }
            if (!in_array($row['state'], ['draft', 'accepted'], true)) {
                throw new DomainException('INVALID_STATE');
            }
            $upd = self::q($db, 'UPDATE order_invoice_requests SET state=?,updated_at=UTC_TIMESTAMP() WHERE id=CAST(? AS UNSIGNED) AND issued_at IS NULL AND state IN (?,?)', [$target, $invoiceId, 'draft', 'accepted']);
            if ($upd->rowCount() !== 1) {
                throw new DomainException('INVALID_STATE');
            }
            [$after] = self::lockInvoice($db, $invoiceId);
            $db->commit();
            return self::project($after) + ['replayed' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Issue under row lock. Compatible with C cancel predicate (draft AND issued_at IS NULL).
     * Also allows issuing from approved. Never sets tax_channel_verified.
     */
    public static function issue(PDO $db, int $actor, string $invoiceId, string $reasonCode, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('INVOICE_DISABLED');
        }
        if ($actor < 1 || !preg_match('/\A[a-z0-9_-]{1,64}\z/D', $reasonCode)) {
            throw new DomainException('INVALID_REQUEST');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$actor])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            [$row] = self::lockInvoice($db, $invoiceId);
            $scope = ['action' => 'invoice_issue', 'actor_user_id' => (string)$actor, 'invoice_id' => $invoiceId, 'merchant_id' => $row['merchant_id'], 'reason_code' => $reasonCode];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            if ($row['state'] === 'issued' && $row['issued_at'] !== null) {
                $db->commit();
                return self::project($row) + ['replayed' => true, 'tax_channel_verified' => false];
            }
            if ($row['issued_at'] !== null || !in_array($row['state'], ['draft', 'accepted', 'approved'], true)) {
                throw new DomainException('INVALID_STATE');
            }
            // Same mutual exclusion surface as C cancel: issued_at must still be null.
            $upd = self::q($db, 'UPDATE order_invoice_requests SET state=?,issued_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE id=CAST(? AS UNSIGNED) AND issued_at IS NULL AND state IN (?,?,?)', ['issued', $invoiceId, 'draft', 'accepted', 'approved']);
            if ($upd->rowCount() !== 1) {
                throw new DomainException('INVALID_STATE');
            }
            [$after] = self::lockInvoice($db, $invoiceId);
            if ($after['issued_at'] === null || $after['state'] !== 'issued') {
                throw new DomainException('INVALID_STATE');
            }
            $db->commit();
            return self::project($after) + ['replayed' => false, 'tax_channel_verified' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Buyer/platform cancel matching C: draft AND issued_at IS NULL. */
    public static function cancel(PDO $db, int $buyer, string $invoiceId, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('INVOICE_DISABLED');
        }
        if ($buyer < 1) {
            throw new DomainException('INVALID_REQUEST');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$buyer])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$buyer) {
                throw new DomainException('FORBIDDEN');
            }
            [$row] = self::lockInvoice($db, $invoiceId, $buyer);
            $scope = ['action' => 'invoice_cancel', 'buyer_id' => (string)$buyer, 'invoice_id' => $invoiceId, 'merchant_id' => $row['merchant_id']];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            if ($row['state'] === 'cancelled') {
                $db->commit();
                return self::project($row) + ['replayed' => true];
            }
            if ($row['state'] !== 'draft' || $row['issued_at'] !== null) {
                throw new DomainException('INVALID_STATE');
            }
            $upd = self::q($db, 'UPDATE order_invoice_requests SET state=?,updated_at=UTC_TIMESTAMP() WHERE id=CAST(? AS UNSIGNED) AND state=? AND issued_at IS NULL', ['cancelled', $invoiceId, 'draft']);
            if ($upd->rowCount() !== 1) {
                throw new DomainException('INVALID_STATE');
            }
            [$after] = self::lockInvoice($db, $invoiceId, $buyer);
            $db->commit();
            return self::project($after) + ['replayed' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
