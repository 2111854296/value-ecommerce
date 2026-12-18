<?php
declare(strict_types=1);

namespace app;

use PDO;
use DomainException;

/**
 * Platform provider ops: detail projection and enable/disable.
 * Does not configure commission, ranks, settlement, or region tree writes.
 */
final class ProviderOps
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    public static function auditAvailable(PDO $db): bool
    {
        return (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='platform_audit_event_records'")->fetchColumn() === 1;
    }

    public static function detail(PDO $db, string $providerId): ?array
    {
        $row = self::q($db, "SELECT CAST(p.id AS CHAR) AS id,u.public_id AS user_public_id,p.status,CAST((SELECT COUNT(*) FROM provider_regions pr WHERE pr.provider_id=p.id) AS CHAR) AS region_count,CAST((SELECT COUNT(*) FROM teams t WHERE t.provider_id=p.id) AS CHAR) AS team_count,CAST((SELECT COUNT(*) FROM team_members tm WHERE tm.provider_id=p.id) AS CHAR) AS membership_count FROM service_providers p JOIN users u ON u.id=p.user_id WHERE p.id=CAST(? AS UNSIGNED)", [$providerId])->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $regions = self::q($db, "SELECT CAST(r.id AS CHAR) AS id,r.code,r.name,r.level FROM provider_regions pr JOIN regions r ON r.id=pr.region_id WHERE pr.provider_id=CAST(? AS UNSIGNED) ORDER BY r.id LIMIT 101", [$providerId])->fetchAll(PDO::FETCH_ASSOC);
        $teams = self::q($db, "SELECT CAST(t.id AS CHAR) AS id,t.name,p.name AS parent_name,CAST((SELECT COUNT(*) FROM team_members tm WHERE tm.provider_id=t.provider_id AND tm.team_id=t.id) AS CHAR) AS membership_count FROM teams t LEFT JOIN teams p ON p.provider_id=t.provider_id AND p.id=t.parent_id WHERE t.provider_id=CAST(? AS UNSIGNED) ORDER BY t.id LIMIT 101", [$providerId])->fetchAll(PDO::FETCH_ASSOC);
        return [
            'provider' => $row,
            'regions' => array_slice($regions, 0, 100),
            'teams' => array_slice($teams, 0, 100),
            'truncated' => count($regions) > 100 || count($teams) > 100,
            'commission_executable' => false,
            'settlement_ready' => false,
            'funds_moved' => false,
        ];
    }

    /** @return array{0:string,1:list<mixed>} */
    public static function listSql(?int $status): array
    {
        $sql = "SELECT CAST(p.id AS CHAR) AS id,u.public_id AS user_public_id,p.status,(SELECT COUNT(*) FROM provider_regions pr WHERE pr.provider_id=p.id) AS region_count,(SELECT COUNT(*) FROM teams t WHERE t.provider_id=p.id) AS team_count FROM service_providers p JOIN users u ON u.id=p.user_id";
        $args = [];
        if ($status !== null) {
            $sql .= ' WHERE p.status=?';
            $args[] = $status;
        }
        $sql .= ' ORDER BY p.id';
        return [$sql, $args];
    }

    public static function setStatus(PDO $db, int $actor, string $providerId, int $status, string $reasonCode, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('PROVIDER_OPS_DISABLED');
        }
        if ($actor < 1 || !preg_match('/^[1-9][0-9]{0,19}$/D', $providerId) || (strlen($providerId) === 20 && strcmp($providerId, '18446744073709551615') > 0)
            || !in_array($status, [0, 1], true) || !preg_match('/^[a-z0-9_-]{1,64}$/D', $reasonCode)) {
            throw new DomainException('INVALID_STATUS');
        }
        if (!self::auditAvailable($db)) {
            throw new DomainException('PROVIDER_OPS_DISABLED');
        }
        $db->beginTransaction();
        try {
            if (!self::q($db, 'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE', [$actor])->fetchColumn()) {
                throw new DomainException('INVALID_ACCOUNT');
            }
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            $row = self::q($db, 'SELECT id,status FROM service_providers WHERE id=CAST(? AS UNSIGNED) FOR UPDATE', [$providerId])->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new DomainException('NOT_FOUND');
            }
            $scope = [
                'action' => 'provider_status_set',
                'actor_user_id' => (string)$actor,
                'provider_id' => $providerId,
                'status' => $status,
                'reason_code' => $reasonCode,
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $from = (int)$row['status'];
            if ($from === $status) {
                $db->commit();
                return ['provider_id' => $providerId, 'status' => $status, 'replayed' => true, 'commission_executable' => false, 'settlement_ready' => false, 'funds_moved' => false];
            }
            $eventKey = hash('sha256', 'provider-status-v1:'.$providerId.':'.$from.':'.$status.':'.$reasonCode);
            $prior = self::q($db, 'SELECT CAST(id AS CHAR) AS id,detail_hash FROM platform_audit_event_records WHERE event_key=? FOR UPDATE', [$eventKey])->fetch(PDO::FETCH_ASSOC);
            $evidence = ['actor_user_id' => (string)$actor, 'provider_id' => $providerId, 'from_status' => $from, 'to_status' => $status, 'reason_code' => $reasonCode];
            $hash = hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR));
            if ($prior) {
                if (!hash_equals($prior['detail_hash'], $hash)) {
                    throw new DomainException('STATUS_CONFLICT');
                }
                self::q($db, 'UPDATE service_providers SET status=? WHERE id=CAST(? AS UNSIGNED)', [$status, $providerId]);
                $db->commit();
                return ['provider_id' => $providerId, 'status' => $status, 'replayed' => true, 'commission_executable' => false, 'settlement_ready' => false, 'funds_moved' => false];
            }
            self::q($db, 'UPDATE service_providers SET status=? WHERE id=CAST(? AS UNSIGNED)', [$status, $providerId]);
            self::q($db, "INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES(?,?,'provider_status',?,?,'recorded',?,?)", [$actor, $eventKey, $providerId, $status === 1 ? 'enable' : 'disable', $hash, $reasonCode]);
            $db->commit();
            return ['provider_id' => $providerId, 'status' => $status, 'replayed' => false, 'commission_executable' => false, 'settlement_ready' => false, 'funds_moved' => false];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
