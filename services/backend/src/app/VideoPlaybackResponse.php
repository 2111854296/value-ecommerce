<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
use think\Response;
require_once __DIR__ . '/VideoPlaybackService.php';
require_once __DIR__ . '/VideoPrivateStorage.php';
/**
 * Shared authenticated media response adapter.
 * The caller must provide trusted session and access checks.
 */
final class VideoPlaybackResponse
{

    public static function content(
        PDO $db,
        string $videoId,
        ?string $rangeHeader,
        callable $authenticate,
        callable $authorize
    ): Response {
        if ($db->inTransaction()) {
            throw new \LogicException(
                'Playback owns its authorization transaction'
            );
        }
        $handle = null;
        try {
            $db->beginTransaction();
            $actor = $authenticate($db);
            if (!is_string($actor)
                || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $actor)) {
                throw new DomainException('UNAUTHENTICATED');
            }
            $asset = VideoPlaybackService::resolve($db, $videoId);
            $scope = [
                'action' => 'video_playback_content',
                'actor_user_id' => $actor,
                'video_id' => $asset['video_id'],
                'version_id' => $asset['version_id'],
            ];
            if ($authorize($scope) !== true) {
                throw new DomainException('FORBIDDEN');
            }
            $db->commit();
            $opened = VideoPrivateStorage::open($asset);
            $handle = $opened['handle'];
            $size = $opened['size'];
            try {
                $range = VideoPrivateStorage::range(
                    $size,
                    $rangeHeader
                );
            } catch (DomainException $e) {
                if ($e->getMessage() !== 'RANGE_NOT_SATISFIABLE') {
                    throw $e;
                }
                return Response::create('', 'html', 416)->header([
                    'Content-Range' => 'bytes */' . $size,
                    'Accept-Ranges' => 'bytes',
                    'Cache-Control' => 'no-store',
                    'Content-Length' => '0',
                ]);
            }
            $headers = [
                'Content-Type' => $opened['mime_type'],
                'Content-Length' => (string)$range['length'],
                'Accept-Ranges' => 'bytes',
                'Cache-Control' => 'private, no-store, no-transform',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'inline',
                'Cross-Origin-Resource-Policy' => 'same-origin',
                'X-Accel-Buffering' => 'no',
            ];
            if ($range['status'] === 206) {
                $headers['Content-Range'] =
                    'bytes ' . $range['start']
                    . '-' . $range['end']
                    . '/' . $size;
            }
            require_once __DIR__ . '/VideoStreamResponse.php';
            $response = new VideoStreamResponse(
                $handle,
                $range['status'],
                $range['start'],
                $range['length'],
                $headers
            );
            // Ownership transferred to the response object.
            $handle = null;
            return $response;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }
}
