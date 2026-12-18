<?php
declare(strict_types=1);

namespace app\consumer;

use app\SupportTicketService;
use DomainException;
use think\Request;
use think\Response;

final class ConsumerNotificationPreferencesController
{
    private static function reply(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::reply(['code' => $code, 'message' => $code], $status);
    }

    private static function gateEnabled(): bool
    {
        return getenv('CONSUMER_NOTIFICATION_PREFERENCES_ENABLED') === '1';
    }

    private static function authenticateCallback(Request $request, string $userId): callable
    {
        return static function (\PDO $pdo) use ($request, $userId): ?string {
            return ConsumerAuthService::recheckConsumerSession($pdo, $request, $userId) ? $userId : null;
        };
    }

    private static function mapDomain(DomainException $e): Response
    {
        $code = $e->getMessage();
        return match ($code) {
            'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
            'FORBIDDEN' => self::error('FORBIDDEN', 403),
            'SUPPORT_DISABLED' => self::error('SERVICE_UNAVAILABLE', 503),
            default => self::error('SERVICE_UNAVAILABLE', 503),
        };
    }

    public static function show(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $userId = (string) $ctx['session']['user_id'];
        $db = $ctx['db'];
        try {
            $check = $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='consumer_notification_preferences'");
            if ((int) $check->fetchColumn() !== 1) {
                return self::error('SERVICE_UNAVAILABLE', 503);
            }
            $q = $db->prepare('SELECT channel_kind,topic_code,enabled_preference,updated_at FROM consumer_notification_preferences WHERE user_id=CAST(? AS UNSIGNED) ORDER BY channel_kind,topic_code');
            $q->execute([$userId]);
            $items = [];
            while ($row = $q->fetch(\PDO::FETCH_ASSOC)) {
                $items[] = [
                    'channel_kind' => (string) $row['channel_kind'],
                    'topic_code' => (string) $row['topic_code'],
                    'enabled' => (int) $row['enabled_preference'] === 1,
                    'updated_at' => (string) $row['updated_at'],
                ];
            }
            return self::reply(['data' => ['items' => $items]]);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function update(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || strlen((string) $request->getContent()) > 2048) {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $body = json_decode((string) $request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return self::error('INVALID_REQUEST', 422);
        }
        if (!is_array($body) || array_diff(array_keys($body), ['channel_kind', 'topic_code', 'enabled']) !== []
            || !isset($body['channel_kind'], $body['topic_code']) || !array_key_exists('enabled', $body)
            || !is_bool($body['enabled'])) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $userId = (string) $ctx['session']['user_id'];
        $channel = (string) $body['channel_kind'];
        $topic = (string) $body['topic_code'];
        $enabled = $body['enabled'];
        try {
            $row = SupportTicketService::setNotificationPreference(
                $ctx['db'],
                (int) $userId,
                $channel,
                $topic,
                $enabled,
                self::authenticateCallback($request, $userId),
                static function (array $scope) use ($userId, $channel, $topic, $enabled): bool {
                    return ($scope['action'] ?? null) === 'notification_preference_set'
                        && ($scope['user_id'] ?? null) === $userId
                        && ($scope['channel_kind'] ?? null) === $channel
                        && ($scope['topic_code'] ?? null) === $topic
                        && ($scope['enabled'] ?? null) === $enabled;
                },
            );
            return self::reply(['data' => $row]);
        } catch (DomainException $e) {
            return self::mapDomain($e);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}