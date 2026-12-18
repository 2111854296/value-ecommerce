<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/**
 * Formal support tickets for C sync. No fake agent replies; no external channel send.
 * States: submitted -> accepted -> replied -> closed | resolved.
 */
final class SupportTicketService
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    private static function hex32(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function available(PDO $db): bool
    {
        return (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='support_tickets'")->fetchColumn() === 1;
    }

    public static function create(PDO $db, int $merchant, int $buyer, string $orderPublic, string $ticketKey, string $category, string $subject, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        if (min($merchant, $buyer) < 1
            || !preg_match('/\A(?:[a-f0-9]{32}|[A-Za-z0-9_-]{1,36})\z/D', $orderPublic)
            || !preg_match('/\A[a-z0-9_-]{1,80}\z/D', $ticketKey)
            || !preg_match('/\A[a-z0-9_-]{1,64}\z/D', $category)
            || !is_string($subject) || $subject === '' || mb_strlen($subject, 'UTF-8') > 200) {
            throw new DomainException('INVALID_REQUEST');
        }
        if (!self::available($db)) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$buyer])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$buyer) {
                throw new DomainException('FORBIDDEN');
            }
            $orderKey = preg_match('/\A[a-f0-9]{32}\z/Di', $orderPublic) ? strtolower($orderPublic) : $orderPublic;
            $order = self::q($db, 'SELECT id,buyer_id,status FROM orders WHERE merchant_id=? AND public_id=? FOR UPDATE', [$merchant, $orderKey])->fetch(PDO::FETCH_ASSOC);
            if (!$order || (int)$order['buyer_id'] !== $buyer) {
                throw new DomainException('ORDER_NOT_FOUND');
            }
            $scope = ['action' => 'support_ticket_create', 'merchant_id' => (string)$merchant, 'buyer_id' => (string)$buyer, 'order_public_id' => $orderKey, 'ticket_key' => $ticketKey];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $prior = self::q($db, 'SELECT CAST(id AS CHAR) AS id,public_id,state,subject,category_code,created_at FROM support_tickets WHERE merchant_id=? AND ticket_key=? FOR UPDATE', [$merchant, $ticketKey])->fetch(PDO::FETCH_ASSOC);
            if ($prior) {
                if ($prior['subject'] !== $subject || $prior['category_code'] !== $category || (string)$prior['state'] !== 'submitted') {
                    throw new DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return ['ticket_id' => $prior['id'], 'public_id' => $prior['public_id'], 'state' => $prior['state'], 'replayed' => true];
            }
            $public = self::hex32();
            self::q($db, "INSERT INTO support_tickets(merchant_id,order_id,buyer_id,public_id,ticket_key,category_code,subject,state,created_at,updated_at) VALUES(?,?,?,?,?,?,?,'submitted',UTC_TIMESTAMP(),UTC_TIMESTAMP())", [$merchant, $order['id'], $buyer, $public, $ticketKey, $category, $subject]);
            $id = (string)$db->lastInsertId();
            self::q($db, "INSERT INTO support_ticket_transitions(merchant_id,ticket_id,actor_user_id,event_key,event_kind,from_state,to_state) VALUES(?,?,?,?,'create',NULL,'submitted')", [$merchant, $id, $buyer, 'create-'.$ticketKey]);
            $db->commit();
            return ['ticket_id' => $id, 'public_id' => $public, 'state' => 'submitted', 'replayed' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function accept(PDO $db, int $merchant, int $actor, string $ticketId, string $reasonCode, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        return self::transition($db, $merchant, $actor, $ticketId, 'accepted', ['submitted'], $reasonCode, 'support_ticket_accept', $authenticate, $authorize);
    }

    public static function close(PDO $db, int $merchant, int $actor, string $ticketId, string $reasonCode, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        return self::transition($db, $merchant, $actor, $ticketId, 'closed', ['accepted', 'replied', 'resolved'], $reasonCode, 'support_ticket_close', $authenticate, $authorize);
    }

    private static function transition(PDO $db, int $merchant, int $actor, string $ticketId, string $to, array $from, string $reasonCode, string $action, ?callable $authenticate, ?callable $authorize): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        if (min($merchant, $actor) < 1 || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $ticketId) || !preg_match('/\A[a-z0-9_-]{1,64}\z/D', $reasonCode)) {
            throw new DomainException('INVALID_REQUEST');
        }
        if (!self::available($db)) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$actor])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q($db, 'SELECT CAST(id AS CHAR) AS id,public_id,state,buyer_id FROM support_tickets WHERE merchant_id=? AND id=CAST(? AS UNSIGNED) FOR UPDATE', [$merchant, $ticketId])->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('NOT_FOUND');
            }
            $scope = ['action' => $action, 'merchant_id' => (string)$merchant, 'actor_user_id' => (string)$actor, 'ticket_id' => $ticketId, 'reason_code' => $reasonCode, 'to_state' => $to];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            if ($row['state'] === $to) {
                $db->commit();
                return ['ticket_id' => $row['id'], 'public_id' => $row['public_id'], 'state' => $row['state'], 'replayed' => true];
            }
            if (!in_array($row['state'], $from, true)) {
                throw new DomainException('INVALID_STATE');
            }
            $extra = $to === 'accepted' ? ',accepted_at=UTC_TIMESTAMP()' : ($to === 'closed' ? ',closed_at=UTC_TIMESTAMP()' : '');
            $placeholders = implode(',', array_fill(0, count($from), '?'));
            $args = array_merge([$to, $merchant, $ticketId], $from);
            $upd = self::q($db, "UPDATE support_tickets SET state=?,updated_at=UTC_TIMESTAMP()$extra WHERE merchant_id=? AND id=CAST(? AS UNSIGNED) AND state IN ($placeholders)", $args);
            if ($upd->rowCount() !== 1) {
                throw new DomainException('INVALID_STATE');
            }
            self::q($db, 'INSERT INTO support_ticket_transitions(merchant_id,ticket_id,actor_user_id,event_key,event_kind,from_state,to_state,reason_code) VALUES(?,?,?,?,?,?,?,?)', [$merchant, $ticketId, $actor, $action.'-'.$reasonCode, $action, $row['state'], $to, $reasonCode]);
            $db->commit();
            return ['ticket_id' => $row['id'], 'public_id' => $row['public_id'], 'state' => $to, 'replayed' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function reply(PDO $db, int $merchant, int $actor, string $ticketId, string $messageKey, string $body, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        if (min($merchant, $actor) < 1
            || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $ticketId)
            || !preg_match('/\A[a-z0-9_-]{1,80}\z/D', $messageKey)
            || !is_string($body) || $body === '' || mb_strlen($body, 'UTF-8') > 4000) {
            throw new DomainException('INVALID_REQUEST');
        }
        if (!self::available($db)) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$actor])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q($db, 'SELECT CAST(id AS CHAR) AS id,public_id,state FROM support_tickets WHERE merchant_id=? AND id=CAST(? AS UNSIGNED) FOR UPDATE', [$merchant, $ticketId])->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('NOT_FOUND');
            }
            if (!in_array($row['state'], ['accepted', 'replied'], true)) {
                throw new DomainException('INVALID_STATE');
            }
            $scope = ['action' => 'support_ticket_reply', 'merchant_id' => (string)$merchant, 'actor_user_id' => (string)$actor, 'ticket_id' => $ticketId, 'message_key' => $messageKey];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $prior = self::q($db, 'SELECT CAST(id AS CHAR) AS id,body_text FROM support_ticket_posts WHERE merchant_id=? AND ticket_id=? AND message_key=? FOR UPDATE', [$merchant, $ticketId, $messageKey])->fetch(PDO::FETCH_ASSOC);
            if ($prior) {
                if ($prior['body_text'] !== $body) {
                    throw new DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return ['ticket_id' => $row['id'], 'message_id' => $prior['id'], 'state' => $row['state'], 'replayed' => true];
            }
            self::q($db, "INSERT INTO support_ticket_posts(merchant_id,ticket_id,sender_user_id,message_key,message_kind,body_text) VALUES(?,?,?,?,'agent_reply',?)", [$merchant, $ticketId, $actor, $messageKey, $body]);
            $mid = (string)$db->lastInsertId();
            if ($row['state'] !== 'replied') {
                self::q($db, "UPDATE support_tickets SET state='replied',updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND id=CAST(? AS UNSIGNED)", [$merchant, $ticketId]);
                self::q($db, "INSERT INTO support_ticket_transitions(merchant_id,ticket_id,actor_user_id,event_key,event_kind,from_state,to_state) VALUES(?,?,?,?,'reply',?,'replied')", [$merchant, $ticketId, $actor, 'reply-'.$messageKey, $row['state']]);
            }
            $db->commit();
            return ['ticket_id' => $row['id'], 'message_id' => $mid, 'state' => 'replied', 'replayed' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public static function listForBuyer(PDO $db, int $buyer, int $page, int $size): array
    {
        if (!self::available($db)) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        if ($buyer < 1 || $page < 1 || $size < 1 || $size > 100) {
            throw new DomainException('INVALID_REQUEST');
        }
        $total = (int)self::q($db, 'SELECT COUNT(*) FROM support_tickets WHERE buyer_id=?', [$buyer])->fetchColumn();
        $offset = ($page - 1) * $size;
        $items = self::q($db, 'SELECT CAST(id AS CHAR) AS id,public_id,CAST(merchant_id AS CHAR) AS merchant_id,category_code,subject,state,created_at,updated_at FROM support_tickets WHERE buyer_id=? ORDER BY id DESC LIMIT '.$size.' OFFSET '.$offset, [$buyer])->fetchAll(PDO::FETCH_ASSOC);
        return ['items' => $items, 'page' => $page, 'page_size' => $size, 'total' => $total];
    }

    public static function setNotificationPreference(PDO $db, int $user, string $channel, string $topic, bool $enabled, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        if ($user < 1 || !preg_match('/\A[a-z0-9_-]{1,24}\z/D', $channel) || !preg_match('/\A[a-z0-9_-]{1,64}\z/D', $topic)) {
            throw new DomainException('INVALID_REQUEST');
        }
        if ((int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='consumer_notification_preferences'")->fetchColumn() !== 1) {
            throw new DomainException('SUPPORT_DISABLED');
        }
        $db->beginTransaction();
        try {
            if ($authenticate($db) !== (string)$user) {
                throw new DomainException('FORBIDDEN');
            }
            $scope = ['action' => 'notification_preference_set', 'user_id' => (string)$user, 'channel_kind' => $channel, 'topic_code' => $topic, 'enabled' => $enabled];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            self::q($db, 'INSERT INTO consumer_notification_preferences(user_id,channel_kind,topic_code,enabled_preference) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE enabled_preference=VALUES(enabled_preference),updated_at=UTC_TIMESTAMP()', [$user, $channel, $topic, $enabled ? 1 : 0]);
            $row = self::q($db, 'SELECT channel_kind,topic_code,enabled_preference,updated_at FROM consumer_notification_preferences WHERE user_id=? AND channel_kind=? AND topic_code=?', [$user, $channel, $topic])->fetch(PDO::FETCH_ASSOC);
            $db->commit();
            return ['channel_kind' => $row['channel_kind'], 'topic_code' => $row['topic_code'], 'enabled' => (int)$row['enabled_preference'] === 1, 'updated_at' => $row['updated_at']];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
