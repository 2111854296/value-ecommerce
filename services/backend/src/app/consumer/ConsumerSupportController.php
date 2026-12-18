<?php
declare(strict_types=1);

namespace app\consumer;

use app\SupportTicketService;
use DomainException;
use think\Request;
use think\Response;

final class ConsumerSupportController
{
    private static function reply(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::reply(['code' => $code, 'message' => $code], $status);
    }

    private static function positive(mixed $value, int $max): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $raw = (string) $value;
        return preg_match('/^[1-9][0-9]{0,6}$/D', $raw) && (int) $raw <= $max ? (int) $raw : null;
    }

    private static function gateEnabled(): bool
    {
        return getenv('CONSUMER_SUPPORT_ENABLED') === '1';
    }

    private static function authenticateCallback(Request $request, string $buyerId): callable
    {
        return static function (\PDO $pdo) use ($request, $buyerId): ?string {
            return ConsumerAuthService::recheckConsumerSession($pdo, $request, $buyerId) ? $buyerId : null;
        };
    }

    private static function mapDomain(DomainException $e): Response
    {
        $code = $e->getMessage();
        return match ($code) {
            'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
            'FORBIDDEN' => self::error('FORBIDDEN', 403),
            'NOT_FOUND', 'ORDER_NOT_FOUND' => self::error('NOT_FOUND', 404),
            'INVALID_STATE' => self::error('INVALID_REQUEST', 409),
            'IDEMPOTENCY_CONFLICT' => self::error('IDEMPOTENCY_CONFLICT', 409),
            'SUPPORT_DISABLED' => self::error('SERVICE_UNAVAILABLE', 503),
            default => self::error('SERVICE_UNAVAILABLE', 503),
        };
    }

    private static function ticketPublicPattern(string $id): bool
    {
        return preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $id) === 1;
    }

    public static function listTickets(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $params = $request->get(false);
        if (array_diff(array_keys($params), ['page', 'page_size']) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = self::positive($params['page'] ?? '1', 1000000);
        $size = self::positive($params['page_size'] ?? '20', 100);
        if ($page === null || $size === null) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $buyerId = (string) $ctx['session']['user_id'];
        try {
            $result = SupportTicketService::listForBuyer($ctx['db'], (int) $buyerId, $page, $size);
            return self::reply(['data' => $result]);
        } catch (DomainException $e) {
            return self::mapDomain($e);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function createTicket(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || strlen((string) $request->getContent()) > 4096) {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $body = json_decode((string) $request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return self::error('INVALID_REQUEST', 422);
        }
        if (!is_array($body)) {
            return self::error('INVALID_REQUEST', 422);
        }
        $allowed = ['order_public_id', 'ticket_key', 'category_code', 'subject'];
        if (array_diff(array_keys($body), $allowed) !== [] || count(array_intersect_key(array_flip($allowed), $body)) !== 4) {
            return self::error('INVALID_REQUEST', 422);
        }
        $orderPublic = strtolower((string) $body['order_public_id']);
        $ticketKey = (string) $body['ticket_key'];
        $category = (string) $body['category_code'];
        $subject = trim((string) $body['subject']);
        if ($subject === '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $buyerId = (string) $ctx['session']['user_id'];
        $db = $ctx['db'];
        try {
            $lookup = $db->prepare('SELECT CAST(merchant_id AS CHAR) AS merchant_id FROM orders WHERE public_id=? AND buyer_id=CAST(? AS UNSIGNED)');
            $lookup->execute([$orderPublic, $buyerId]);
            $merchant = $lookup->fetchColumn();
            if ($merchant === false) {
                return self::error('NOT_FOUND', 404);
            }
            $merchantId = (int) $merchant;
            $auth = self::authenticateCallback($request, $buyerId);
            $authorize = static function (array $scope) use ($buyerId, $orderPublic, $merchant): bool {
                return ($scope['action'] ?? null) === 'support_ticket_create'
                    && ($scope['buyer_id'] ?? null) === $buyerId
                    && ($scope['order_public_id'] ?? null) === $orderPublic
                    && ($scope['merchant_id'] ?? null) === (string) $merchant;
            };
            $row = SupportTicketService::create(
                $db,
                $merchantId,
                (int) $buyerId,
                $orderPublic,
                $ticketKey,
                $category,
                $subject,
                $auth,
                $authorize,
            );
            return self::reply(['data' => [
                'ticket_id' => (string) $row['ticket_id'],
                'public_id' => (string) $row['public_id'],
                'state' => (string) $row['state'],
                'replayed' => $row['replayed'] === true,
            ]]);
        } catch (DomainException $e) {
            return self::mapDomain($e);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function ticketDetail(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $publicId = $request->route('id');
        if (!is_string($publicId) || !self::ticketPublicPattern($publicId)) {
            return self::error('NOT_FOUND', 404);
        }
        $publicId = strtolower($publicId);
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $buyerId = (string) $ctx['session']['user_id'];
        try {
            $q = $ctx['db']->prepare('SELECT CAST(id AS CHAR) AS ticket_id,public_id,CAST(merchant_id AS CHAR) AS merchant_id,category_code,subject,state,created_at,updated_at FROM support_tickets WHERE buyer_id=CAST(? AS UNSIGNED) AND public_id=?');
            $q->execute([$buyerId, $publicId]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                return self::error('NOT_FOUND', 404);
            }
            return self::reply(['data' => $row]);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function ticketPosts(Request $request): Response
    {
        if (!self::gateEnabled()) {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $publicId = $request->route('id');
        if (!is_string($publicId) || !self::ticketPublicPattern($publicId)) {
            return self::error('NOT_FOUND', 404);
        }
        $publicId = strtolower($publicId);
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $buyerId = (string) $ctx['session']['user_id'];
        $db = $ctx['db'];
        try {
            $ticket = $db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(merchant_id AS CHAR) AS merchant_id FROM support_tickets WHERE buyer_id=CAST(? AS UNSIGNED) AND public_id=?');
            $ticket->execute([$buyerId, $publicId]);
            $trow = $ticket->fetch(\PDO::FETCH_ASSOC);
            if ($trow === false) {
                return self::error('NOT_FOUND', 404);
            }
            $list = $db->prepare('SELECT CAST(id AS CHAR) AS id,message_kind,body_text,created_at FROM support_ticket_posts WHERE merchant_id=CAST(? AS UNSIGNED) AND ticket_id=CAST(? AS UNSIGNED) ORDER BY id ASC');
            $list->execute([$trow['merchant_id'], $trow['id']]);
            return self::reply(['data' => ['items' => $list->fetchAll(\PDO::FETCH_ASSOC)]]);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}