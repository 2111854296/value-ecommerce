<?php
declare(strict_types=1);

namespace app;

use PDO;

/**
 * Authenticated ledger / settlement draft read projections for admin and merchant consoles.
 * Internal units and draft observations only — no reward formulas, cash conversion, or settlement execution.
 */
final class LedgerOpsRead
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    private static function validId(string $id): bool
    {
        return (bool)preg_match('/^[1-9][0-9]{0,19}$/D', $id)
            && !(strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0);
    }

    public static function contributionAccountsSql(?int $merchant, ?string $ownerType = null): array
    {
        $sql = "SELECT CAST(a.id AS CHAR) AS id,CAST(a.id AS CHAR) AS account_id,CASE WHEN a.user_id IS NOT NULL THEN 'user' ELSE 'merchant' END AS owner_type,COALESCE(u.public_id,m.public_id) AS owner_public_id,CAST(a.balance_units AS CHAR) AS balance_units,CAST(a.revision AS CHAR) AS revision,a.created_at FROM contribution_accounts a LEFT JOIN users u ON u.id=a.user_id LEFT JOIN merchants m ON m.id=a.merchant_id";
        $args = [];
        $where = ['((a.user_id IS NOT NULL AND a.merchant_id IS NULL) OR (a.user_id IS NULL AND a.merchant_id IS NOT NULL))'];
        if ($merchant !== null) {
            $where[] = 'a.user_id IS NULL AND a.merchant_id=?';
            $args[] = $merchant;
        }
        if ($ownerType === 'user') {
            $where[] = 'a.user_id IS NOT NULL AND a.merchant_id IS NULL';
        } elseif ($ownerType === 'merchant') {
            $where[] = 'a.user_id IS NULL AND a.merchant_id IS NOT NULL';
        }
        $sql .= ' WHERE '.implode(' AND ', $where).' ORDER BY a.id';
        return [$sql, $args];
    }

    public static function contributionEntriesSql(?int $merchant, ?string $accountId = null): array
    {
        $sql = "SELECT CAST(e.id AS CHAR) AS id,CAST(a.id AS CHAR) AS account_id,CASE WHEN a.user_id IS NOT NULL THEN 'user' ELSE 'merchant' END AS owner_type,COALESCE(u.public_id,m.public_id) AS owner_public_id,CAST(e.revision AS CHAR) AS revision,CAST(e.delta_units AS CHAR) AS delta_units,CAST(e.before_units AS CHAR) AS before_units,CAST(e.after_units AS CHAR) AS after_units,e.created_at FROM contribution_entries e JOIN contribution_accounts a ON a.id=e.account_id LEFT JOIN users u ON u.id=a.user_id LEFT JOIN merchants m ON m.id=a.merchant_id";
        $args = [];
        $where = ['((a.user_id IS NOT NULL AND a.merchant_id IS NULL) OR (a.user_id IS NULL AND a.merchant_id IS NOT NULL))'];
        if ($merchant !== null) {
            $where[] = 'a.user_id IS NULL AND a.merchant_id=?';
            $args[] = $merchant;
        }
        if ($accountId !== null) {
            $where[] = 'a.id=CAST(? AS UNSIGNED)';
            $args[] = $accountId;
        }
        $sql .= ' WHERE '.implode(' AND ', $where).' ORDER BY e.id';
        return [$sql, $args];
    }

    public static function voucherAccountsSql(?int $merchant, ?string $ownerType = null): array
    {
        $sql = "SELECT CAST(a.id AS CHAR) AS id,CAST(a.id AS CHAR) AS account_id,CASE WHEN a.user_id IS NOT NULL THEN 'user' ELSE 'merchant' END AS owner_type,COALESCE(u.public_id,m.public_id) AS owner_public_id,CAST(a.balance_units AS CHAR) AS balance_units,a.created_at FROM voucher_accounts a LEFT JOIN users u ON u.id=a.user_id LEFT JOIN merchants m ON m.id=a.merchant_id";
        $args = [];
        $where = ['((a.user_id IS NOT NULL AND a.merchant_id IS NULL) OR (a.user_id IS NULL AND a.merchant_id IS NOT NULL))'];
        if ($merchant !== null) {
            $where[] = 'a.user_id IS NULL AND a.merchant_id=?';
            $args[] = $merchant;
        }
        if ($ownerType === 'user') {
            $where[] = 'a.user_id IS NOT NULL AND a.merchant_id IS NULL';
        } elseif ($ownerType === 'merchant') {
            $where[] = 'a.user_id IS NULL AND a.merchant_id IS NOT NULL';
        }
        $sql .= ' WHERE '.implode(' AND ', $where).' ORDER BY a.id';
        return [$sql, $args];
    }

    public static function reconciliationDraftsSql(?int $merchant, ?string $state = null): array
    {
        $sql = "SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,CAST(r.order_amount_snapshot AS CHAR) AS order_amount_snapshot,CAST(r.reported_amount AS CHAR) AS reported_amount,r.state,r.created_at FROM reconciliation_drafts r JOIN merchants m ON m.id=r.merchant_id JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id";
        $args = [];
        $where = [];
        if ($merchant !== null) {
            $where[] = 'r.merchant_id=?';
            $args[] = $merchant;
        }
        if ($state !== null) {
            $where[] = 'r.state=?';
            $args[] = $state;
        }
        if ($where) {
            $sql .= ' WHERE '.implode(' AND ', $where);
        }
        $sql .= ' ORDER BY r.id';
        return [$sql, $args];
    }

    /** @return array<string,mixed>|null */
    public static function contributionAccountDetail(PDO $db, string $accountId, ?int $merchant): ?array
    {
        if (!self::validId($accountId)) {
            return null;
        }
        $sql = "SELECT CAST(a.id AS CHAR) AS id,CAST(a.id AS CHAR) AS account_id,CASE WHEN a.user_id IS NOT NULL THEN 'user' ELSE 'merchant' END AS owner_type,COALESCE(u.public_id,m.public_id) AS owner_public_id,CAST(a.balance_units AS CHAR) AS balance_units,CAST(a.revision AS CHAR) AS revision,a.created_at FROM contribution_accounts a LEFT JOIN users u ON u.id=a.user_id LEFT JOIN merchants m ON m.id=a.merchant_id WHERE a.id=CAST(? AS UNSIGNED) AND ((a.user_id IS NOT NULL AND a.merchant_id IS NULL) OR (a.user_id IS NULL AND a.merchant_id IS NOT NULL))";
        $args = [$accountId];
        if ($merchant !== null) {
            $sql .= ' AND a.user_id IS NULL AND a.merchant_id=?';
            $args[] = $merchant;
        }
        $account = self::q($db, $sql, $args)->fetch();
        if (!$account) {
            return null;
        }
        $entries = self::q($db, "SELECT CAST(e.id AS CHAR) AS id,CAST(e.revision AS CHAR) AS revision,CAST(e.delta_units AS CHAR) AS delta_units,CAST(e.before_units AS CHAR) AS before_units,CAST(e.after_units AS CHAR) AS after_units,e.created_at FROM contribution_entries e WHERE e.account_id=CAST(? AS UNSIGNED) ORDER BY e.id DESC LIMIT 101", [$accountId])->fetchAll();
        return [
            'account' => $account,
            'entries' => array_slice($entries, 0, 100),
            'truncated' => count($entries) > 100,
            'funds_executable' => false,
            'cash_convertible' => false,
        ];
    }

    /** @return array<string,mixed>|null */
    public static function voucherAccountDetail(PDO $db, string $accountId, ?int $merchant): ?array
    {
        if (!self::validId($accountId)) {
            return null;
        }
        $sql = "SELECT CAST(a.id AS CHAR) AS id,CAST(a.id AS CHAR) AS account_id,CASE WHEN a.user_id IS NOT NULL THEN 'user' ELSE 'merchant' END AS owner_type,COALESCE(u.public_id,m.public_id) AS owner_public_id,CAST(a.balance_units AS CHAR) AS balance_units,a.created_at FROM voucher_accounts a LEFT JOIN users u ON u.id=a.user_id LEFT JOIN merchants m ON m.id=a.merchant_id WHERE a.id=CAST(? AS UNSIGNED) AND ((a.user_id IS NOT NULL AND a.merchant_id IS NULL) OR (a.user_id IS NULL AND a.merchant_id IS NOT NULL))";
        $args = [$accountId];
        if ($merchant !== null) {
            $sql .= ' AND a.user_id IS NULL AND a.merchant_id=?';
            $args[] = $merchant;
        }
        $account = self::q($db, $sql, $args)->fetch();
        if (!$account) {
            return null;
        }
        $intents = self::q($db, "SELECT CAST(e.id AS CHAR) AS id,e.event_kind,CAST(e.planned_units AS CHAR) AS planned_units,e.state,e.created_at FROM voucher_lifecycle_intents e WHERE e.account_id=CAST(? AS UNSIGNED) AND e.state='draft' ORDER BY e.id DESC LIMIT 101", [$accountId])->fetchAll();
        return [
            'account' => $account,
            'intents' => array_slice($intents, 0, 100),
            'truncated' => count($intents) > 100,
            'funds_executable' => false,
            'redeemable' => false,
        ];
    }

    /** @return array<string,mixed>|null */
    public static function reconciliationDraftDetail(PDO $db, string $draftId, ?int $merchant): ?array
    {
        if (!self::validId($draftId)) {
            return null;
        }
        $sql = "SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,CAST(r.order_amount_snapshot AS CHAR) AS order_amount_snapshot,CAST(r.reported_amount AS CHAR) AS reported_amount,r.state,r.created_at FROM reconciliation_drafts r JOIN merchants m ON m.id=r.merchant_id JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id WHERE r.id=CAST(? AS UNSIGNED)";
        $args = [$draftId];
        if ($merchant !== null) {
            $sql .= ' AND r.merchant_id=?';
            $args[] = $merchant;
        }
        $draft = self::q($db, $sql, $args)->fetch();
        if (!$draft) {
            return null;
        }
        $match = $draft['order_amount_snapshot'] === $draft['reported_amount'];
        return [
            'draft' => $draft,
            'amount_snapshot_matches_report' => $match,
            'funds_moved' => false,
            'settlement_ready' => false,
            'channel_verified' => false,
        ];
    }
}
