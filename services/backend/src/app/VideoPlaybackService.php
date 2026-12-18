<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/**
 * Registered private playback objects for published+approved video versions.
 * Never invents signed CDN URLs or reward eligibility.
 */
final class VideoPlaybackService
{
    private static function q(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $s = $db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    public static function available(PDO $db): bool
    {
        return (int)self::q($db, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='video_playback_assets'")->fetchColumn() === 1;
    }

    private static function id(string $v): void
    {
        if (!preg_match('/\A[1-9][0-9]{0,19}\z/D', $v) || (strlen($v) === 20 && strcmp($v, '18446744073709551615') > 0)) {
            throw new DomainException('INVALID_REQUEST');
        }
    }

    private static function publishedVersion(PDO $db, string $videoId): array
    {
        self::id($videoId);
        $row = self::q(
            $db,
            "SELECT CAST(c.id AS CHAR) AS video_id,CAST(c.merchant_id AS CHAR) AS merchant_id,CAST(v.id AS CHAR) AS version_id,v.title,v.content_hash
             FROM video_content c
             JOIN merchants m ON m.id=c.merchant_id
             JOIN video_versions v ON v.merchant_id=c.merchant_id AND v.video_id=c.id
             WHERE c.id=CAST(? AS UNSIGNED)
               AND BINARY c.state='published' AND BINARY v.state='published'
               AND m.status=1 AND BINARY m.review_status='approved' AND m.approved_at IS NOT NULL
               AND m.approved_at<=UTC_TIMESTAMP() AND m.closed_at IS NULL
               AND EXISTS (SELECT 1 FROM video_review_requests r WHERE r.merchant_id=v.merchant_id AND r.version_id=v.id AND BINARY r.state='approved')
               AND NOT EXISTS (
                 SELECT 1 FROM video_versions n
                 WHERE n.merchant_id=v.merchant_id AND n.video_id=v.video_id AND n.id>v.id AND BINARY n.state='published'
                   AND EXISTS (SELECT 1 FROM video_review_requests r WHERE r.merchant_id=n.merchant_id AND r.version_id=n.id AND BINARY r.state='approved')
               )
             FOR UPDATE",
            [$videoId]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DomainException('NOT_FOUND');
        }
        return $row;
    }

    /** Register or replay a private object binding for an approved published version. */
    public static function register(PDO $db, int $actor, string $videoId, string $objectKey, string $sha256, string $mime, int $durationMs, ?callable $authenticate = null, ?callable $authorize = null): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns its transaction');
        }
        if ($authenticate === null || $authorize === null) {
            throw new DomainException('PLAYBACK_DISABLED');
        }
        if ($actor < 1 || !self::available($db)) {
            throw new DomainException('PLAYBACK_DISABLED');
        }
        if (!preg_match('/\A[a-zA-Z0-9._\/-]{8,255}\z/D', $objectKey) || str_contains($objectKey, '..') || str_starts_with($objectKey, '/')) {
            throw new DomainException('INVALID_REQUEST');
        }
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $sha256) || !preg_match('/\Avideo\/[a-z0-9.+-]{1,48}\z/D', $mime) || $durationMs < 1 || $durationMs > 86400000) {
            throw new DomainException('INVALID_REQUEST');
        }
        $db->beginTransaction();
        try {
            if ($authenticate($db) !== (string)$actor) {
                throw new DomainException('FORBIDDEN');
            }
            $version = self::publishedVersion($db, $videoId);
            $scope = [
                'action' => 'video_playback_register',
                'actor_user_id' => (string)$actor,
                'merchant_id' => $version['merchant_id'],
                'video_id' => $version['video_id'],
                'version_id' => $version['version_id'],
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            self::q(
                $db,
                'INSERT INTO video_playback_assets(merchant_id,video_id,version_id,object_key,content_sha256,mime_type,duration_ms,actor_user_id)
                 VALUES (?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE id=id',
                [$version['merchant_id'], $version['video_id'], $version['version_id'], $objectKey, $sha256, $mime, $durationMs, $actor]
            );
            $row = self::q(
                $db,
                'SELECT CAST(id AS CHAR) AS id,object_key,content_sha256,mime_type,duration_ms,CAST(actor_user_id AS CHAR) AS actor_user_id
                 FROM video_playback_assets WHERE merchant_id=? AND version_id=? FOR UPDATE',
                [$version['merchant_id'], $version['version_id']]
            )->fetch(PDO::FETCH_ASSOC);
            if (
                $row['object_key'] !== $objectKey
                || $row['content_sha256'] !== $sha256
                || $row['mime_type'] !== $mime
                || (int)$row['duration_ms'] !== $durationMs
                || $row['actor_user_id'] !== (string)$actor
            ) {
                throw new DomainException('IDEMPOTENCY_CONFLICT');
            }
            $db->commit();
            return [
                'video_id' => $version['video_id'],
                'version_id' => $version['version_id'],
                'asset_id' => $row['id'],
                'object_key' => $row['object_key'],
                'content_sha256' => $row['content_sha256'],
                'mime_type' => $row['mime_type'],
                'duration_ms' => (int)$row['duration_ms'],
                'signed_url' => null,
                'reward_eligible' => false,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Resolve playback descriptor for C. signed_url stays null without a confirmed media channel. */
    public static function resolve(PDO $db, string $videoId): array
    {
        if (!self::available($db)) {
            throw new DomainException('PLAYBACK_DISABLED');
        }
        self::id($videoId);
        $version = self::q(
            $db,
            "SELECT CAST(c.id AS CHAR) AS video_id,CAST(c.merchant_id AS CHAR) AS merchant_id,CAST(v.id AS CHAR) AS version_id,v.title
             FROM video_content c
             JOIN merchants m ON m.id=c.merchant_id
             JOIN video_versions v ON v.merchant_id=c.merchant_id AND v.video_id=c.id
             WHERE c.id=CAST(? AS UNSIGNED)
               AND BINARY c.state='published' AND BINARY v.state='published'
               AND m.status=1 AND BINARY m.review_status='approved' AND m.approved_at IS NOT NULL
               AND m.approved_at<=UTC_TIMESTAMP() AND m.closed_at IS NULL
               AND EXISTS (SELECT 1 FROM video_review_requests r WHERE r.merchant_id=v.merchant_id AND r.version_id=v.id AND BINARY r.state='approved')
               AND NOT EXISTS (
                 SELECT 1 FROM video_versions n
                 WHERE n.merchant_id=v.merchant_id AND n.video_id=v.video_id AND n.id>v.id AND BINARY n.state='published'
                   AND EXISTS (SELECT 1 FROM video_review_requests r WHERE r.merchant_id=n.merchant_id AND r.version_id=n.id AND BINARY r.state='approved')
               )",
            [$videoId]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$version) {
            throw new DomainException('NOT_FOUND');
        }
        $asset = self::q(
            $db,
            'SELECT CAST(id AS CHAR) AS id,object_key,content_sha256,mime_type,duration_ms
             FROM video_playback_assets WHERE merchant_id=? AND version_id=?',
            [$version['merchant_id'], $version['version_id']]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$asset) {
            throw new DomainException('PLAYBACK_UNAVAILABLE');
        }
        return [
            'video_id' => $version['video_id'],
            'version_id' => $version['version_id'],
            'title' => $version['title'],
            'available' => true,
            'playback_kind' => 'registered_object',
            'object_key' => $asset['object_key'],
            'content_sha256' => $asset['content_sha256'],
            'mime_type' => $asset['mime_type'],
            'duration_ms' => (int)$asset['duration_ms'],
            'signed_url' => null,
            'expires_at' => null,
            'media_channel_verified' => false,
            'reward_eligible' => false,
            'reward_verified' => false,
        ];
    }
}
