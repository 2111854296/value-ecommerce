<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
require_once __DIR__ . '/VideoPrivateWriter.php';
/**
 * Merchant-scoped private draft media ingestion.
 * Does not approve, publish, grant playback or issue rewards.
 */
final class VideoDraftAssetService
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
    private static function authorize(
        PDO $db,
        string $actor,
        string $merchant,
        string $version,
        string $sha,
        callable $authenticate
    ): void {
        if ($authenticate($db) !== $actor) {
            throw new DomainException('FORBIDDEN');
        }
        $member = self::q(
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
        if ($member === false) {
            throw new DomainException('FORBIDDEN');
        }
        $row = self::q(
            $db,
            "SELECT v.content_hash
             FROM video_versions v
             JOIN video_content c
               ON c.merchant_id=v.merchant_id
              AND c.id=v.video_id
             WHERE v.merchant_id=?
               AND v.id=?
               AND BINARY v.state='draft'
               AND BINARY c.state='draft'
               AND NOT EXISTS (
                 SELECT 1 FROM video_review_requests r
                 WHERE r.merchant_id=v.merchant_id
                   AND r.version_id=v.id
               )
             FOR UPDATE",
            [$merchant, $version]
        )->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DomainException('VERSION_NOT_FOUND');
        }
        if (!hash_equals($row['content_hash'], $sha)) {
            throw new DomainException('CONTENT_HASH_MISMATCH');
        }
    }
    public static function ingest(
        PDO $db,
        string $actor,
        string $merchant,
        string $version,
        $source,
        string $sha,
        callable $authenticate
    ): array {
        foreach ([$actor, $merchant, $version] as $id) {
            if (!preg_match('/\A[1-9][0-9]{0,19}\z/D', $id)
                || (strlen($id) === 20
                    && strcmp($id, '18446744073709551615') > 0)) {
                throw new DomainException('INVALID_REQUEST');
            }
        }
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $sha)
            || !is_resource($source)) {
            throw new DomainException('INVALID_MEDIA');
        }
        if ($db->inTransaction()) {
            throw new \LogicException('Service owns transaction');
        }
        try {
            // Authorize before consuming any upload bytes.
            $db->beginTransaction();
            self::authorize(
                $db, $actor, $merchant, $version,
                $sha, $authenticate
            );
            $db->commit();
            // File I/O does not hold database locks.
            $asset = VideoPrivateWriter::store($source, $sha);
            // Recheck permissions and draft state after upload.
            $db->beginTransaction();
            self::authorize(
                $db, $actor, $merchant, $version,
                $sha, $authenticate
            );
            self::q(
                $db,
                'INSERT INTO video_draft_assets
                 (merchant_id,version_id,actor_user_id,
                  object_key,content_sha256,mime_type,size_bytes)
                 VALUES (?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE id=id',
                [
                    $merchant, $version, $actor,
                    $asset['object_key'], $sha,
                    $asset['mime_type'], $asset['size'],
                ]
            );
            $row = self::q(
                $db,
                'SELECT CAST(id AS CHAR) AS id,
                        CAST(actor_user_id AS CHAR) AS actor_user_id,
                        object_key,content_sha256,mime_type,size_bytes
                 FROM video_draft_assets
                 WHERE merchant_id=? AND version_id=?
                 FOR UPDATE',
                [$merchant, $version]
            )->fetch(PDO::FETCH_ASSOC);
            if (!$row
                || $row['actor_user_id'] !== $actor
                || $row['object_key'] !== $asset['object_key']
                || $row['content_sha256'] !== $sha
                || $row['mime_type'] !== $asset['mime_type']
                || (string)$row['size_bytes'] !== (string)$asset['size']) {
                throw new DomainException('IDEMPOTENCY_CONFLICT');
            }
            $db->commit();
            return [
                'asset_id' => $row['id'],
                'merchant_id' => $merchant,
                'version_id' => $version,
                'content_sha256' => $sha,
                'mime_type' => $asset['mime_type'],
                'size_bytes' => $asset['size'],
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
