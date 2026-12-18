<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/** Read-only projections of the buyer's recorded fulfillment and refund requests. */
final class ConsumerOrderHistoryController
{
    private static function error(string $code, int $status): Response
    {
        return json(['code' => $code, 'message' => $code], $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function positive(mixed $value, int $max): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $raw = (string) $value;
        return preg_match('/^[1-9][0-9]{0,6}$/D', $raw) && (int) $raw <= $max ? (int) $raw : null;
    }

    private static function date(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $value, $p)
            && checkdate((int) $p[2], (int) $p[3], (int) $p[1]);
    }

    private static function read(Request $request, string $kind): Response
    {
        $params = $request->get(false);
        $allowed = ['page', 'page_size', 'sort', 'date_from', 'date_to'];
        if (in_array($kind, ['refunds','order_refunds','shipments'], true)) {
            $allowed[] = 'state';
        }
        if (array_diff(array_keys($params), $allowed) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = self::positive($params['page'] ?? '1', 1000000);
        $size = self::positive($params['page_size'] ?? '20', 100);
        $sort = $params['sort'] ?? 'newest';
        $from = $params['date_from'] ?? null;
        $to = $params['date_to'] ?? null;
        $state = $params['state'] ?? null;
        if ($page === null || $size === null || !in_array($sort, ['newest', 'oldest'], true)
            || ($from !== null && !self::date($from)) || ($to !== null && !self::date($to))
            || ($from !== null && $to !== null && $from > $to)
            || ($state !== null && (!is_string($state) || !preg_match('/^[a-z][a-z0-9_]{0,23}$/D', $state)))) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $db = $ctx['db'];
        $buyer = $ctx['session']['user_id'];
        try {
            $bindings = [$buyer];
            $order = null;
            if (!in_array($kind, ['refunds','invoices','payment_observations'], true)) {
                $id = $request->route('id');
                if (!is_string($id) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $id)) {
                    return self::error('NOT_FOUND', 404);
                }
                $q = $db->prepare('SELECT id,merchant_id FROM orders WHERE buyer_id=CAST(? AS UNSIGNED) AND public_id=?');
                $q->execute([$buyer, strtolower($id)]);
                $order = $q->fetch();
                if (!$order) {
                    return self::error('NOT_FOUND', 404);
                }
            }
            switch ($kind) {
                case 'shipments':
                    $fields = 'CAST(r.id AS CHAR) AS id,r.delivery_method,r.carrier_code,r.carrier_name,r.tracking_number,r.state,r.shipped_at,r.delivered_at,r.created_at';
                    $scope = ' FROM order_shipments r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.id=? AND o.merchant_id=? AND r.shipped_at IS NOT NULL';
                    $bindings = [$buyer, $order['id'], $order['merchant_id']];
                    break;
                case 'tracking':
                    $fields = 'CAST(r.id AS CHAR) AS id,r.event_kind,r.location_summary,r.message,r.occurred_at,r.created_at';
                    $scope = ' FROM shipment_tracking_events r JOIN order_shipments s ON s.merchant_id=r.merchant_id AND s.order_id=r.order_id AND s.id=r.shipment_id JOIN orders o ON o.merchant_id=s.merchant_id AND o.id=s.order_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.id=? AND o.merchant_id=? AND s.id=CAST(? AS UNSIGNED) AND s.shipped_at IS NOT NULL AND r.verified_at IS NOT NULL';
                    $child = $request->route('shipment_id');
                    if (!self::validId($child)) { return self::error('NOT_FOUND', 404); }
                    $bindings = [$buyer, $order['id'], $order['merchant_id'], $child];
                    $q = $db->prepare('SELECT 1 FROM order_shipments WHERE merchant_id=? AND order_id=? AND id=CAST(? AS UNSIGNED) AND shipped_at IS NOT NULL');
                    $q->execute([$order['merchant_id'], $order['id'], $child]);
                    if (!$q->fetchColumn()) { return self::error('NOT_FOUND', 404); }
                    break;
                case 'shipment_items':
                case 'refund_items':
                    $shipment = $kind === 'shipment_items';
                    $child = $request->route($shipment ? 'shipment_id' : 'refund_id');
                    if (!self::validId($child)) { return self::error('NOT_FOUND',404); }
                    $parent = $shipment ? 'order_shipments' : 'order_refund_requests';
                    $parentCheck = $shipment ? 'shipped_at IS NOT NULL' : 'submitted_at IS NOT NULL AND buyer_id=CAST(? AS UNSIGNED)';
                    $args = [$order['merchant_id'],$order['id'],$child];
                    if (!$shipment) { $args[]=$buyer; }
                    $q=$db->prepare('SELECT 1 FROM '.$parent.' WHERE merchant_id=? AND order_id=? AND id=CAST(? AS UNSIGNED) AND '.$parentCheck);
                    $q->execute($args);
                    if (!$q->fetchColumn()) { return self::error('NOT_FOUND',404); }
                    $table=$shipment?'order_shipment_items':'order_refund_items';
                    $fk=$shipment?'shipment_id':'refund_request_id';
                    $fields='CAST(r.order_item_id AS CHAR) AS order_item_id,i.sku_name_snapshot,r.created_at,'.($shipment?'CAST(r.quantity AS CHAR) AS quantity':'CAST(r.requested_quantity AS CHAR) AS requested_quantity,CAST(r.requested_amount AS CHAR) AS requested_amount');
                    $scope=' FROM '.$table.' r JOIN '.$parent.' p ON p.merchant_id=r.merchant_id AND p.order_id=r.order_id AND p.id=r.'.$fk.' JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id JOIN order_items i ON i.merchant_id=r.merchant_id AND i.order_id=r.order_id AND i.id=r.order_item_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.id=? AND o.merchant_id=? AND p.id=CAST(? AS UNSIGNED) AND '.($shipment?'p.shipped_at IS NOT NULL':'p.submitted_at IS NOT NULL AND p.buyer_id=o.buyer_id');
                    $bindings=[$buyer,$order['id'],$order['merchant_id'],$child];
                    break;
                case 'order_events':
                    $fields = 'r.from_status,r.to_status,r.created_at';
                    $scope = ' FROM order_status_events r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.id=? AND o.merchant_id=?';
                    $bindings = [$buyer, $order['id'], $order['merchant_id']];
                    break;
                case 'reviews':
                    $fields = 'CAST(r.id AS CHAR) AS id,CAST(r.order_item_id AS CHAR) AS order_item_id,CAST(r.product_id AS CHAR) AS product_id,CAST(r.sku_id AS CHAR) AS sku_id,CAST(r.product_rating AS CHAR) AS product_rating,CAST(r.service_rating AS CHAR) AS service_rating,r.review_text,CAST(r.anonymous_flag AS CHAR) AS anonymous_flag,r.moderation_status,r.created_at,r.updated_at,r.published_at';
                    $scope = ' FROM product_reviews r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.id=? AND o.merchant_id=? AND r.archived_at IS NULL';
                    $bindings = [$buyer, $order['id'], $order['merchant_id']];
                    break;
                case 'payment_observations':
                    $fields = 'CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.reported_state,CAST(r.reported_amount AS CHAR) AS reported_amount,r.currency_code,r.observed_at,r.verified_at,r.created_at';
                    $scope = ' FROM payment_observation_events r JOIN order_payment_intents p ON p.merchant_id=r.merchant_id AND p.order_id=r.order_id AND p.id=r.payment_intent_id JOIN orders o ON o.merchant_id=p.merchant_id AND o.id=p.order_id AND o.buyer_id=p.payer_user_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND r.verified_at IS NOT NULL AND p.verified_at IS NOT NULL';
                    break;
                case 'invoices':
                    $fields = 'CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.invoice_kind,r.header_kind,r.header_name,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.created_at,r.updated_at';
                    $scope = ' FROM order_invoice_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED)';
                    break;
                case 'order_refunds':
                    $fields = 'CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.request_kind,r.reason_code,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.submitted_at,r.created_at';
                    $scope = ' FROM order_refund_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.id=? AND o.merchant_id=? AND r.submitted_at IS NOT NULL';
                    $bindings = [$buyer,$order['id'],$order['merchant_id']];
                    break;
                case 'refunds':
                    $fields = 'CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.request_kind,r.reason_code,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.submitted_at,r.created_at';
                    $scope = ' FROM order_refund_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND r.submitted_at IS NOT NULL';
                    break;
                default:
                    $fields = 'CAST(r.id AS CHAR) AS id,r.event_kind,r.from_state,r.to_state,r.created_at';
                    $scope = ' FROM refund_request_events r JOIN order_refund_requests f ON f.merchant_id=r.merchant_id AND f.order_id=r.order_id AND f.id=r.refund_request_id JOIN orders o ON o.merchant_id=f.merchant_id AND o.id=f.order_id AND o.buyer_id=f.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.id=? AND o.merchant_id=? AND f.id=CAST(? AS UNSIGNED) AND f.submitted_at IS NOT NULL AND r.created_at>=f.submitted_at';
                    $child = $request->route('refund_id');
                    if (!self::validId($child)) { return self::error('NOT_FOUND', 404); }
                    $bindings = [$buyer, $order['id'], $order['merchant_id'], $child];
                    $q = $db->prepare('SELECT 1 FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND buyer_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED) AND submitted_at IS NOT NULL');
                    $q->execute([$order['merchant_id'], $order['id'], $buyer, $child]);
                    if (!$q->fetchColumn()) { return self::error('NOT_FOUND', 404); }
                    break;
            }
            if ($state !== null) { $scope .= ' AND r.state=?'; $bindings[] = $state; }
            if ($from !== null) { $scope .= ' AND r.created_at>=?'; $bindings[] = $from . ' 00:00:00'; }
            if ($to !== null) { $scope .= ' AND r.created_at<=?'; $bindings[] = $to . ' 23:59:59'; }
            $q = $db->prepare('SELECT COUNT(*)' . $scope);
            $q->execute($bindings);
            $total = (int) $q->fetchColumn();
            $dir = $sort === 'oldest' ? 'ASC' : 'DESC';
            $q = $db->prepare('SELECT ' . $fields . $scope . ' ORDER BY r.created_at ' . $dir . ',r.' . (in_array($kind,['shipment_items','refund_items'],true)?'order_item_id':'id') . ' ' . $dir . ' LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size));
            $q->execute($bindings);
            return json(['data' => ['items' => $q->fetchAll(), 'page' => $page, 'page_size' => $size, 'total' => $total]])->header(['Cache-Control' => 'no-store']);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function shipmentItems(Request $request): Response { return self::read($request, 'shipment_items'); }
    public static function refundItems(Request $request): Response { return self::read($request, 'refund_items'); }

    public static function orderEvents(Request $request): Response { return self::read($request, 'order_events'); }

    public static function reviewRecords(Request $request): Response { return self::read($request, 'reviews'); }

    public static function invoiceDetail(Request $request): Response
    {
        if ($request->get(false)!==[] || trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        $id=$request->route('id');
        if (!self::validId($id)) return self::error('NOT_FOUND',404);
        try {
            // Match the list projection. Tax identifiers, delivery email and document keys stay private.
            $q=$ctx['db']->prepare('SELECT CAST(r.id AS CHAR) AS id,o.public_id AS order_id,
                r.invoice_kind,r.header_kind,r.header_name,CAST(r.requested_amount AS CHAR) AS requested_amount,
                r.currency_code,r.state,r.created_at,r.updated_at
                FROM order_invoice_requests r JOIN orders o ON o.merchant_id=r.merchant_id
                AND o.id=r.order_id AND o.buyer_id=r.buyer_id
                WHERE o.buyer_id=CAST(? AS UNSIGNED) AND r.id=CAST(? AS UNSIGNED)');
            $q->execute([$ctx['session']['user_id'],$id]);
            $row=$q->fetch();
            return $row?json(['data'=>['record'=>$row]])->header(['Cache-Control'=>'no-store']):self::error('NOT_FOUND',404);
        } catch (\Throwable) {return self::error('SERVICE_UNAVAILABLE',503);}
    }

    public static function refundDetail(Request $request): Response
    {
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) { return $ctx; }
        $id = $request->route('id');
        $refund = $request->route('refund_id');
        if (!is_string($id) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $id) || !self::validId($refund)) {
            return self::error('NOT_FOUND', 404);
        }
        try {
            $q = $ctx['db']->prepare('SELECT CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.request_kind,r.reason_code,r.buyer_explanation,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.submitted_at,r.created_at,r.updated_at FROM order_refund_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.public_id=? AND r.id=CAST(? AS UNSIGNED) AND r.submitted_at IS NOT NULL');
            $q->execute([$ctx['session']['user_id'], strtolower($id), $refund]);
            $row = $q->fetch();
            return $row ? json(['data'=>['record'=>$row]])->header(['Cache-Control'=>'no-store']) : self::error('NOT_FOUND',404);
        } catch (\Throwable) { return self::error('SERVICE_UNAVAILABLE',503); }
    }

    private static function validId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[1-9][0-9]{0,19}$/D', $value)
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
    }

    /** Historical delivery region only; never fall back to current address or expose contact PII. */
    public static function deliverySnapshot(Request $request): Response
    {
        if ($request->get(false)!==[] || trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        $id=$request->route('id');
        if (!is_string($id) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di',$id)) return self::error('NOT_FOUND',404);
        try {
            $q=$ctx['db']->prepare('SELECT o.public_id AS order_id,d.country_code,d.province_name,d.city_name,d.district_name,d.created_at FROM order_delivery_snapshots d JOIN orders o ON o.merchant_id=d.merchant_id AND o.id=d.order_id WHERE o.public_id=? AND o.buyer_id=CAST(? AS UNSIGNED)');
            $q->execute([strtolower($id),$ctx['session']['user_id']]);
            $row=$q->fetch(\PDO::FETCH_ASSOC);
            return $row ? json(['data'=>['record'=>$row]])->header(['Cache-Control'=>'no-store']) : self::error('NOT_FOUND',404);
        } catch (\Throwable) { return self::error('SERVICE_UNAVAILABLE',503); }
    }

    /** Compare a persisted application with the current request after normalizing DB/driver quirks. */
    private static function sameRefundApplication(array $prior, mixed $reason, mixed $explanation, string $currency, array $itemIds, \PDO $db, string $merchant, string $orderId, ?string $requestedAmount = null): bool
    {
        $text = static fn(mixed $value): string => trim((string) ($value ?? ''));
        if ($text($prior['request_kind']) !== 'refund' || $text($prior['state']) !== 'submitted' || $prior['submitted_at'] === null) {
            return false;
        }
        if ($text($prior['currency_code']) !== $text($currency)) {
            return false;
        }
        if ($text($prior['reason_code']) !== $text($reason) || $text($prior['buyer_explanation']) !== $text($explanation)) {
            return false;
        }
        if ($requestedAmount !== null) {
            $amount = number_format((float) $prior['requested_amount'], 2, '.', '');
            if ($amount !== $requestedAmount) {
                return false;
            }
        }
        $count = $db->prepare('SELECT COUNT(*) FROM order_refund_items WHERE merchant_id=CAST(? AS UNSIGNED) AND order_id=CAST(? AS UNSIGNED) AND refund_request_id=CAST(? AS UNSIGNED)');
        $count->execute([$merchant, $orderId, (string) $prior['id']]);
        if ((int) $count->fetchColumn() !== count($itemIds)) {
            return false;
        }
        $find = $db->prepare('SELECT 1 FROM order_refund_items WHERE merchant_id=CAST(? AS UNSIGNED) AND order_id=CAST(? AS UNSIGNED) AND refund_request_id=CAST(? AS UNSIGNED) AND order_item_id=CAST(? AS UNSIGNED)');
        foreach ($itemIds as $id) {
            $find->execute([$merchant, $orderId, (string) $prior['id'], (string) $id]);
            if ($find->fetchColumn() === false) {
                return false;
            }
        }
        return true;
    }

    public static function paymentObservations(Request $request): Response { return self::read($request, 'payment_observations'); }
    public static function invoices(Request $request): Response { return self::read($request, 'invoices'); }

    /**
     * Buyer invoice application only. Stores draft request; never marks issued or returns tax/email/document keys.
     */
    public static function applyInvoice(Request $request): Response
    {
        if (getenv('CONSUMER_INVOICE_APPLY_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $public = $request->route('id');
        if (!is_string($public) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $public)) {
            return self::error('NOT_FOUND', 404);
        }
        $public = strtolower($public);
        try {
            $type = strtolower(trim(explode(';', (string) $request->header('content-type', ''))[0]));
            $raw = $request->getContent();
            if ($request->get(false) !== [] || $type !== 'application/json' || strlen($raw) > 8192) {
                throw new \InvalidArgumentException();
            }
            $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            $fields = ['idempotency_key', 'invoice_kind', 'header_kind', 'header_name'];
            if (!is_array($body) || array_is_list($body) || array_diff(array_keys($body), $fields) || array_diff($fields, array_keys($body))) {
                throw new \InvalidArgumentException();
            }
            if (!is_string($body['idempotency_key']) || !preg_match('/^[a-z0-9_-]{1,80}$/D', $body['idempotency_key'])) {
                throw new \InvalidArgumentException();
            }
            // Conservative personal electronic application only; company/tax fields stay closed.
            if ($body['invoice_kind'] !== 'electronic' || $body['header_kind'] !== 'personal') {
                throw new \InvalidArgumentException();
            }
            if (!is_string($body['header_name']) || !mb_check_encoding($body['header_name'], 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}]/u', $body['header_name'])) {
                throw new \InvalidArgumentException();
            }
            $headerName = trim($body['header_name']);
            if ($headerName === '' || mb_strlen($headerName, 'UTF-8') > 200) {
                throw new \InvalidArgumentException();
            }

            $db = $ctx['db'];
            $buyer = (string) $ctx['session']['user_id'];
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db, $request, $buyer)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $lock = $db->prepare('SELECT id,merchant_id,status,total_amount,currency_code FROM orders WHERE public_id=? AND buyer_id=CAST(? AS UNSIGNED) FOR UPDATE');
            $lock->execute([$public, $buyer]);
            $order = $lock->fetch(\PDO::FETCH_ASSOC);
            if ($order === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            $merchant = (string) $order['merchant_id'];
            $orderId = (string) $order['id'];
            if (in_array((string) $order['status'], ['cancelled', 'expired'], true)) {
                throw new \DomainException('INVALID_STATE');
            }
            $currency = $order['currency_code'];
            if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency)) {
                throw new \DomainException('INVALID_REQUEST');
            }
            $amount = (string) $order['total_amount'];
            if (!preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D', $amount)) {
                throw new \DomainException('INVALID_REQUEST');
            }

            $existing = $db->prepare('SELECT CAST(id AS CHAR) AS id,invoice_kind,header_kind,header_name,CAST(requested_amount AS CHAR) AS requested_amount,currency_code,state,created_at,updated_at,request_key FROM order_invoice_requests WHERE merchant_id=? AND order_id=? AND request_key=? FOR UPDATE');
            $existing->execute([$merchant, $orderId, $body['idempotency_key']]);
            $prior = $existing->fetch(\PDO::FETCH_ASSOC);
            if ($prior !== false) {
                $text = static fn(mixed $value): string => trim((string) ($value ?? ''));
                $priorAmount = number_format((float) $prior['requested_amount'], 2, '.', '');
                if ($text($prior['invoice_kind']) !== 'electronic' || $text($prior['header_kind']) !== 'personal'
                    || $text($prior['header_name']) !== $headerName || $priorAmount !== $amount
                    || $text($prior['currency_code']) !== $text($currency) || $text($prior['state']) !== 'draft') {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return json(['data' => ['record' => [
                    'id' => (string) $prior['id'],
                    'order_id' => $public,
                    'invoice_kind' => $prior['invoice_kind'],
                    'header_kind' => $prior['header_kind'],
                    'header_name' => $prior['header_name'],
                    'requested_amount' => (string) $prior['requested_amount'],
                    'currency_code' => $prior['currency_code'],
                    'state' => $prior['state'],
                    'created_at' => $prior['created_at'],
                    'updated_at' => $prior['updated_at'],
                ]]])->header(['Cache-Control' => 'no-store']);
            }

            $other = $db->prepare('SELECT 1 FROM order_invoice_requests WHERE merchant_id=? AND order_id=? AND state<>"cancelled" LIMIT 1');
            $other->execute([$merchant, $orderId]);
            if ($other->fetchColumn() !== false) {
                throw new \DomainException('INVALID_STATE');
            }

            $insert = $db->prepare('INSERT INTO order_invoice_requests(merchant_id,order_id,buyer_id,request_key,invoice_kind,header_kind,header_name,requested_amount,currency_code,state,created_at,updated_at) VALUES(?,?,?,?,"electronic","personal",?,?,?,"draft",UTC_TIMESTAMP(),UTC_TIMESTAMP())');
            try {
                $insert->execute([$merchant, $orderId, $buyer, $body['idempotency_key'], $headerName, $amount, $currency]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                throw $e;
            }
            $invoiceId = (string) $db->lastInsertId();
            $q = $db->prepare('SELECT CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.invoice_kind,r.header_kind,r.header_name,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.created_at,r.updated_at FROM order_invoice_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND r.id=CAST(? AS UNSIGNED)');
            $q->execute([$buyer, $invoiceId]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new \RuntimeException('Missing invoice projection');
            }
            $db->commit();
            return json(['data' => ['record' => $row]])->header(['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException|\JsonException) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return match ($e->getMessage()) {
                'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
                'INVALID_STATE', 'IDEMPOTENCY_CONFLICT' => self::error($e->getMessage(), 409),
                default => self::error('SERVICE_UNAVAILABLE', 503),
            };
        } catch (\Throwable) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function shipments(Request $request): Response { return self::read($request, 'shipments'); }
    public static function tracking(Request $request): Response { return self::read($request, 'tracking'); }
    public static function orderRefunds(Request $request): Response { return self::read($request, 'order_refunds'); }
    public static function refunds(Request $request): Response { return self::read($request, 'refunds'); }
    public static function refundEvents(Request $request): Response { return self::read($request, 'refund_events'); }

    /**
     * Buyer after-sales application only. Amount is the merchandise line snapshot sum.
     * Does not move funds, change order status, or confirm refund arrival.
     */
    public static function applyRefund(Request $request): Response
    {
        if (getenv('CONSUMER_AFTER_SALES_APPLY_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $public = $request->route('id');
        if (!is_string($public) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $public)) {
            return self::error('NOT_FOUND', 404);
        }
        $public = strtolower($public);
        try {
            $type = strtolower(trim(explode(';', (string) $request->header('content-type', ''))[0]));
            $raw = $request->getContent();
            if ($request->get(false) !== [] || $type !== 'application/json' || strlen($raw) > 8192) {
                throw new \InvalidArgumentException();
            }
            $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            $fields = ['idempotency_key', 'reason_code', 'buyer_explanation', 'items'];
            if (!is_array($body) || array_is_list($body) || array_diff(array_keys($body), $fields) || array_diff($fields, array_keys($body))) {
                throw new \InvalidArgumentException();
            }
            if (!is_string($body['idempotency_key']) || !preg_match('/^[a-z0-9_-]{1,80}$/D', $body['idempotency_key'])) {
                throw new \InvalidArgumentException();
            }
            $reason = $body['reason_code'];
            if ($reason !== null && (!is_string($reason) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $reason))) {
                throw new \InvalidArgumentException();
            }
            $explanation = $body['buyer_explanation'];
            if ($explanation !== null) {
                if (!is_string($explanation) || !mb_check_encoding($explanation, 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}]/u', $explanation)) {
                    throw new \InvalidArgumentException();
                }
                $explanation = trim($explanation);
                if ($explanation === '' || mb_strlen($explanation, 'UTF-8') > 500) {
                    throw new \InvalidArgumentException();
                }
            }
            if (!is_array($body['items']) || !array_is_list($body['items']) || count($body['items']) < 1 || count($body['items']) > 50) {
                throw new \InvalidArgumentException();
            }
            $itemIds = [];
            foreach ($body['items'] as $line) {
                if (!is_array($line) || array_keys($line) !== ['order_item_id'] || !self::validId($line['order_item_id'])) {
                    throw new \InvalidArgumentException();
                }
                $id = (string) $line['order_item_id'];
                if (isset($itemIds[$id])) {
                    throw new \InvalidArgumentException();
                }
                $itemIds[$id] = true;
            }
            $itemIds = array_keys($itemIds);
            sort($itemIds, SORT_STRING);

            $db = $ctx['db'];
            $buyer = (string) $ctx['session']['user_id'];
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db, $request, $buyer)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $lock = $db->prepare('SELECT id,merchant_id,currency_code FROM orders WHERE public_id=? AND buyer_id=CAST(? AS UNSIGNED) FOR UPDATE');
            $lock->execute([$public, $buyer]);
            $order = $lock->fetch(\PDO::FETCH_ASSOC);
            if ($order === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            $merchant = (string) $order['merchant_id'];
            $orderId = (string) $order['id'];
            $currency = $order['currency_code'];
            if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency)) {
                throw new \DomainException('INVALID_REQUEST');
            }
            $ship = $db->prepare('SELECT 1 FROM order_shipments WHERE merchant_id=? AND order_id=? AND shipped_at IS NOT NULL LIMIT 1');
            $ship->execute([$merchant, $orderId]);
            if ($ship->fetchColumn() === false) {
                throw new \DomainException('INVALID_STATE');
            }

            $existing = $db->prepare('SELECT id,request_kind,reason_code,buyer_explanation,requested_amount,currency_code,state,submitted_at,created_at,updated_at FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND request_key=? FOR UPDATE');
            $existing->execute([$merchant, $orderId, $body['idempotency_key']]);
            $prior = $existing->fetch(\PDO::FETCH_ASSOC);
            if ($prior !== false) {
                if (!self::sameRefundApplication($prior, $reason, $explanation, $currency, $itemIds, $db, $merchant, $orderId)) {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return json(['data' => ['record' => [
                    'id' => (string) $prior['id'],
                    'order_id' => $public,
                    'request_kind' => $prior['request_kind'],
                    'reason_code' => $prior['reason_code'],
                    'buyer_explanation' => $prior['buyer_explanation'],
                    'requested_amount' => (string) $prior['requested_amount'],
                    'currency_code' => $prior['currency_code'],
                    'state' => $prior['state'],
                    'submitted_at' => $prior['submitted_at'],
                    'created_at' => $prior['created_at'],
                    'updated_at' => $prior['updated_at'],
                ]]])->header(['Cache-Control' => 'no-store']);
            }

            $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
            $lines = $db->prepare('SELECT CAST(id AS CHAR) AS id,quantity,unit_price,line_amount FROM order_items WHERE merchant_id=? AND order_id=? AND id IN ('.$placeholders.') FOR UPDATE');
            $lines->execute(array_merge([$merchant, $orderId], $itemIds));
            $rows = $lines->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== count($itemIds)) {
                throw new \DomainException('INVALID_REQUEST');
            }
            $totalCents = 0;
            $prepared = [];
            foreach ($rows as $row) {
                $qty = (int) $row['quantity'];
                $price = (string) $row['unit_price'];
                if ($qty < 1 || $qty > 1000 || !preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D', $price, $m)) {
                    throw new \DomainException('INVALID_REQUEST');
                }
                $cents = ((int) $m[1] * 100 + (int) $m[2]) * $qty;
                $totalCents += $cents;
                if ($totalCents > 99999999999999) {
                    throw new \DomainException('INVALID_REQUEST');
                }
                $lineAmount = intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
                if ($row['line_amount'] !== null && (string) $row['line_amount'] !== $lineAmount) {
                    throw new \DomainException('INVALID_REQUEST');
                }
                // Withdrawn applications do not keep the line reserved for a new submit.
                $overlap = $db->prepare('SELECT 1 FROM order_refund_items i JOIN order_refund_requests r ON r.merchant_id=i.merchant_id AND r.order_id=i.order_id AND r.id=i.refund_request_id WHERE i.merchant_id=? AND i.order_id=? AND i.order_item_id=? AND r.state<>"withdrawn" LIMIT 1');
                $overlap->execute([$merchant, $orderId, $row['id']]);
                if ($overlap->fetchColumn() !== false) {
                    throw new \DomainException('INVALID_STATE');
                }
                $prepared[] = ['order_item_id' => $row['id'], 'quantity' => $qty, 'requested_amount' => $lineAmount];
            }
            $requestedAmount = intdiv($totalCents, 100) . '.' . str_pad((string) ($totalCents % 100), 2, '0', STR_PAD_LEFT);

            $insert = $db->prepare('INSERT INTO order_refund_requests(merchant_id,order_id,buyer_id,request_key,request_kind,reason_code,buyer_explanation,requested_amount,currency_code,state,submitted_at,created_at,updated_at) VALUES(?,?,?,?,"refund",?,?,?,?,"submitted",UTC_TIMESTAMP(),UTC_TIMESTAMP(),UTC_TIMESTAMP())');
            try {
                $insert->execute([$merchant, $orderId, $buyer, $body['idempotency_key'], $reason, $explanation, $requestedAmount, $currency]);
            } catch (\PDOException $e) {
                // Lost the unique-key race; re-check for an exact replay under the order lock.
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                $existing->execute([$merchant, $orderId, $body['idempotency_key']]);
                $prior = $existing->fetch(\PDO::FETCH_ASSOC);
                if ($prior === false) {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                if (!self::sameRefundApplication($prior, $reason, $explanation, $currency, $itemIds, $db, $merchant, $orderId, $requestedAmount)) {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return json(['data' => ['record' => [
                    'id' => (string) $prior['id'],
                    'order_id' => $public,
                    'request_kind' => $prior['request_kind'],
                    'reason_code' => $prior['reason_code'],
                    'buyer_explanation' => $prior['buyer_explanation'],
                    'requested_amount' => (string) $prior['requested_amount'],
                    'currency_code' => $prior['currency_code'],
                    'state' => $prior['state'],
                    'submitted_at' => $prior['submitted_at'],
                    'created_at' => $prior['created_at'],
                    'updated_at' => $prior['updated_at'],
                ]]])->header(['Cache-Control' => 'no-store']);
            }
            $refundId = (string) $db->lastInsertId();
            $itemInsert = $db->prepare('INSERT INTO order_refund_items(merchant_id,order_id,refund_request_id,order_item_id,requested_quantity,requested_amount) VALUES(?,?,?,?,?,?)');
            foreach ($prepared as $line) {
                $itemInsert->execute([$merchant, $orderId, $refundId, $line['order_item_id'], $line['quantity'], $line['requested_amount']]);
            }
            $event = $db->prepare('INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state) VALUES(?,?,?,?,?,"submit",NULL,"submitted")');
            $event->execute([$merchant, $orderId, $refundId, $buyer, 'submit']);

            $q = $db->prepare('SELECT CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.request_kind,r.reason_code,r.buyer_explanation,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.submitted_at,r.created_at,r.updated_at FROM order_refund_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.public_id=? AND r.id=CAST(? AS UNSIGNED) AND r.submitted_at IS NOT NULL');
            $q->execute([$buyer, $public, $refundId]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new \RuntimeException('Missing refund projection');
            }
            $db->commit();
            return json(['data' => ['record' => $row]])->header(['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException|\JsonException) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return match ($e->getMessage()) {
                'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
                'INVALID_STATE', 'IDEMPOTENCY_CONFLICT' => self::error($e->getMessage(), 409),
                default => self::error('SERVICE_UNAVAILABLE', 503),
            };
        } catch (\Throwable) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    /**
     * Buyer confirm-receipt via A OrderFulfillmentService::receive.
     * Default off CONSUMER_CONFIRM_RECEIPT_ENABLED. Marks order received only; not carrier delivery, settlement, or rewards.
     */
    public static function confirmReceipt(Request $request): Response
    {
        if (getenv('CONSUMER_CONFIRM_RECEIPT_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $public = $request->route('id');
        if (!is_string($public) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $public)) {
            return self::error('NOT_FOUND', 404);
        }
        $public = strtolower($public);
        try {
            if ($request->get(false) !== [] || strlen((string) $request->getContent()) > 0) {
                throw new \InvalidArgumentException('INVALID_REQUEST');
            }
            $db = $ctx['db'];
            $buyer = (string) $ctx['session']['user_id'];
            // OrderFulfillmentService::receive owns its transaction; do not open one here.
            // Session recheck runs inside receive via $authenticate (requires in-transaction).
            $lookup = $db->prepare('SELECT CAST(merchant_id AS CHAR) AS merchant_id FROM orders WHERE public_id=? AND buyer_id=CAST(? AS UNSIGNED)');
            $lookup->execute([$public, $buyer]);
            $merchant = $lookup->fetchColumn();
            if ($merchant === false) {
                return self::error('NOT_FOUND', 404);
            }
            $authenticate = static function (\PDO $pdo) use ($request, $buyer): ?string {
                return ConsumerAuthService::recheckConsumerSession($pdo, $request, $buyer) ? $buyer : null;
            };
            $authorize = static function (array $scope) use ($buyer, $public, $merchant): bool {
                return ($scope['action'] ?? null) === 'receive'
                    && ($scope['buyer_id'] ?? null) === $buyer
                    && ($scope['order_public_id'] ?? null) === $public
                    && ($scope['merchant_id'] ?? null) === (string) $merchant;
            };
            $row = \app\OrderFulfillmentService::receive($db, (int) $merchant, (int) $buyer, $public, $authenticate, $authorize);
            return json(['data' => [
                'order_id' => $public,
                'order_status' => $row['order_status'],
                'replayed' => $row['replayed'] === true,
            ]])->header(['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException) {
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            $code = $e->getMessage();
            $status = match ($code) {
                'INVALID_REQUEST', 'INVALID_ORDER', 'INVALID_STATE', 'INVALID_SHIPMENT_STATE', 'SHIPMENT_INCOMPLETE', 'EMPTY_ORDER', 'RECEIPT_INCONSISTENT' => 422,
                'FORBIDDEN' => 403,
                'ORDER_NOT_FOUND' => 404,
                'FULFILLMENT_DISABLED', 'CAPABILITY_DISABLED' => 503,
                default => 503,
            };
            if ($status === 404) {
                $code = 'NOT_FOUND';
            } elseif ($status === 422 && !in_array($code, ['INVALID_REQUEST'], true)) {
                $code = 'INVALID_REQUEST';
            } elseif ($status === 503 && $code !== 'CAPABILITY_DISABLED') {
                $code = 'SERVICE_UNAVAILABLE';
            }
            return self::error($code, $status);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    /**
     * Cancel own draft invoice application. Does not issue or void a tax invoice.
     */
    public static function cancelInvoice(Request $request): Response
    {
        if (getenv('CONSUMER_INVOICE_CANCEL_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $invoiceId = $request->route('id');
        if (!self::validId($invoiceId)) {
            return self::error('NOT_FOUND', 404);
        }
        try {
            if ($request->get(false) !== [] || strlen((string) $request->getContent()) > 0) {
                throw new \InvalidArgumentException();
            }
            $db = $ctx['db'];
            $buyer = (string) $ctx['session']['user_id'];
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db, $request, $buyer)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $existing = $db->prepare('SELECT CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.invoice_kind,r.header_kind,r.header_name,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.created_at,r.updated_at,r.issued_at FROM order_invoice_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND r.id=CAST(? AS UNSIGNED) FOR UPDATE');
            $existing->execute([$buyer, $invoiceId]);
            $prior = $existing->fetch(\PDO::FETCH_ASSOC);
            if ($prior === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            if ((string) $prior['state'] === 'cancelled') {
                unset($prior['issued_at']);
                $db->commit();
                return json(['data' => ['record' => $prior]])->header(['Cache-Control' => 'no-store']);
            }
            if ((string) $prior['state'] !== 'draft' || $prior['issued_at'] !== null) {
                throw new \DomainException('INVALID_STATE');
            }
            $update = $db->prepare('UPDATE order_invoice_requests SET state="cancelled",updated_at=UTC_TIMESTAMP() WHERE id=CAST(? AS UNSIGNED) AND state="draft" AND issued_at IS NULL');
            $update->execute([$invoiceId]);
            if ($update->rowCount() !== 1) {
                throw new \DomainException('INVALID_STATE');
            }
            $q = $db->prepare('SELECT CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.invoice_kind,r.header_kind,r.header_name,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.created_at,r.updated_at FROM order_invoice_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND r.id=CAST(? AS UNSIGNED)');
            $q->execute([$buyer, $invoiceId]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if ($row === false || (string) $row['state'] !== 'cancelled') {
                throw new \RuntimeException('Missing cancelled invoice projection');
            }
            $db->commit();
            return json(['data' => ['record' => $row]])->header(['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return $e->getMessage() === 'INVALID_STATE'
                ? self::error('INVALID_STATE', 409)
                : self::error('SERVICE_UNAVAILABLE', 503);
        } catch (\Throwable) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    /**
     * Buyer withdraw of own submitted after-sales application before review.
     * Marks withdrawn only; does not move funds, delete lines, or claim refund success.
     * Mutex with merchant/platform review: reviewed_at or non-submitted state blocks withdraw.
     */
    public static function withdrawRefund(Request $request): Response
    {
        if (getenv('CONSUMER_AFTER_SALES_WITHDRAW_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $public = $request->route('id');
        $refundId = $request->route('refund_id');
        if (!is_string($public) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $public)
            || !self::validId($refundId)) {
            return self::error('NOT_FOUND', 404);
        }
        $public = strtolower($public);
        try {
            $type = strtolower(trim(explode(';', (string) $request->header('content-type', ''))[0]));
            $raw = $request->getContent();
            if ($request->get(false) !== [] || $type !== 'application/json' || strlen($raw) > 8192) {
                throw new \InvalidArgumentException();
            }
            $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($body) || array_is_list($body) || array_keys($body) !== ['idempotency_key']
                || !is_string($body['idempotency_key']) || !preg_match('/^[a-z0-9_-]{1,80}$/D', $body['idempotency_key'])) {
                throw new \InvalidArgumentException();
            }

            $db = $ctx['db'];
            $buyer = (string) $ctx['session']['user_id'];
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db, $request, $buyer)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $lock = $db->prepare('SELECT id,merchant_id FROM orders WHERE public_id=? AND buyer_id=CAST(? AS UNSIGNED) FOR UPDATE');
            $lock->execute([$public, $buyer]);
            $order = $lock->fetch(\PDO::FETCH_ASSOC);
            if ($order === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            $merchant = (string) $order['merchant_id'];
            $orderId = (string) $order['id'];

            $existing = $db->prepare('SELECT CAST(id AS CHAR) AS id,request_kind,reason_code,buyer_explanation,CAST(requested_amount AS CHAR) AS requested_amount,currency_code,state,submitted_at,reviewed_at,created_at,updated_at FROM order_refund_requests WHERE merchant_id=? AND order_id=? AND buyer_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED) AND submitted_at IS NOT NULL FOR UPDATE');
            $existing->execute([$merchant, $orderId, $buyer, $refundId]);
            $prior = $existing->fetch(\PDO::FETCH_ASSOC);
            if ($prior === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }

            $eventLookup = $db->prepare('SELECT event_kind,from_state,to_state FROM refund_request_events WHERE merchant_id=? AND order_id=? AND refund_request_id=CAST(? AS UNSIGNED) AND event_key=? FOR UPDATE');
            $eventLookup->execute([$merchant, $orderId, $refundId, $body['idempotency_key']]);
            $priorEvent = $eventLookup->fetch(\PDO::FETCH_ASSOC);
            if ($priorEvent !== false) {
                if ($priorEvent['event_kind'] !== 'withdraw' || $priorEvent['from_state'] !== 'submitted' || $priorEvent['to_state'] !== 'withdrawn'
                    || (string) $prior['state'] !== 'withdrawn') {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return json(['data' => ['record' => [
                    'id' => (string) $prior['id'],
                    'order_id' => $public,
                    'request_kind' => $prior['request_kind'],
                    'reason_code' => $prior['reason_code'],
                    'buyer_explanation' => $prior['buyer_explanation'],
                    'requested_amount' => (string) $prior['requested_amount'],
                    'currency_code' => $prior['currency_code'],
                    'state' => $prior['state'],
                    'submitted_at' => $prior['submitted_at'],
                    'created_at' => $prior['created_at'],
                    'updated_at' => $prior['updated_at'],
                ]]])->header(['Cache-Control' => 'no-store']);
            }

            if ((string) $prior['state'] === 'withdrawn') {
                throw new \DomainException('INVALID_STATE');
            }
            if ((string) $prior['state'] !== 'submitted' || $prior['reviewed_at'] !== null) {
                throw new \DomainException('INVALID_STATE');
            }

            $update = $db->prepare('UPDATE order_refund_requests SET state="withdrawn",updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND order_id=? AND id=CAST(? AS UNSIGNED) AND state="submitted" AND reviewed_at IS NULL');
            $update->execute([$merchant, $orderId, $refundId]);
            if ($update->rowCount() !== 1) {
                throw new \DomainException('INVALID_STATE');
            }
            try {
                $event = $db->prepare('INSERT INTO refund_request_events(merchant_id,order_id,refund_request_id,actor_user_id,event_key,event_kind,from_state,to_state) VALUES(?,?,?,?,?,"withdraw","submitted","withdrawn")');
                $event->execute([$merchant, $orderId, $refundId, $buyer, $body['idempotency_key']]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                throw $e;
            }

            $q = $db->prepare('SELECT CAST(r.id AS CHAR) AS id,o.public_id AS order_id,r.request_kind,r.reason_code,r.buyer_explanation,CAST(r.requested_amount AS CHAR) AS requested_amount,r.currency_code,r.state,r.submitted_at,r.created_at,r.updated_at FROM order_refund_requests r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id AND o.buyer_id=r.buyer_id WHERE o.buyer_id=CAST(? AS UNSIGNED) AND o.public_id=? AND r.id=CAST(? AS UNSIGNED) AND r.submitted_at IS NOT NULL');
            $q->execute([$buyer, $public, $refundId]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if ($row === false || (string) $row['state'] !== 'withdrawn') {
                throw new \RuntimeException('Missing withdrawn projection');
            }
            $db->commit();
            return json(['data' => ['record' => $row]])->header(['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException|\JsonException) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return match ($e->getMessage()) {
                'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
                'INVALID_STATE', 'IDEMPOTENCY_CONFLICT' => self::error($e->getMessage(), 409),
                default => self::error('SERVICE_UNAVAILABLE', 503),
            };
        } catch (\Throwable) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    /**
     * Buyer product review for an owned shipped order line. Pending only; not public publication.
     */
    public static function submitReview(Request $request): Response
    {
        if (getenv('CONSUMER_REVIEW_SUBMIT_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $public = $request->route('id');
        if (!is_string($public) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $public)) {
            return self::error('NOT_FOUND', 404);
        }
        $public = strtolower($public);
        try {
            $type = strtolower(trim(explode(';', (string) $request->header('content-type', ''))[0]));
            $raw = $request->getContent();
            if ($request->get(false) !== [] || $type !== 'application/json' || strlen($raw) > 8192) {
                throw new \InvalidArgumentException();
            }
            $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            $fields = ['order_item_id', 'product_rating', 'service_rating', 'review_text', 'anonymous_flag'];
            if (!is_array($body) || array_is_list($body) || array_diff(array_keys($body), $fields) || array_diff($fields, array_keys($body))) {
                throw new \InvalidArgumentException();
            }
            if (!self::validId($body['order_item_id'])) {
                throw new \InvalidArgumentException();
            }
            $itemId = (string) $body['order_item_id'];
            if (!is_int($body['product_rating']) || $body['product_rating'] < 1 || $body['product_rating'] > 5) {
                throw new \InvalidArgumentException();
            }
            $service = $body['service_rating'];
            if ($service !== null && (!is_int($service) || $service < 1 || $service > 5)) {
                throw new \InvalidArgumentException();
            }
            $text = $body['review_text'];
            if ($text !== null) {
                if (!is_string($text) || !mb_check_encoding($text, 'UTF-8') || preg_match('/[\p{Cc}\p{Cf}]/u', $text)) {
                    throw new \InvalidArgumentException();
                }
                $text = trim($text);
                if ($text === '' || mb_strlen($text, 'UTF-8') > 2000) {
                    throw new \InvalidArgumentException();
                }
            }
            if (!is_bool($body['anonymous_flag'])) {
                throw new \InvalidArgumentException();
            }
            $anonymous = $body['anonymous_flag'] ? 1 : 0;

            $db = $ctx['db'];
            $buyer = (string) $ctx['session']['user_id'];
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db, $request, $buyer)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $lock = $db->prepare('SELECT id,merchant_id FROM orders WHERE public_id=? AND buyer_id=CAST(? AS UNSIGNED) FOR UPDATE');
            $lock->execute([$public, $buyer]);
            $order = $lock->fetch(\PDO::FETCH_ASSOC);
            if ($order === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            $merchant = (string) $order['merchant_id'];
            $orderId = (string) $order['id'];
            $ship = $db->prepare('SELECT 1 FROM order_shipments WHERE merchant_id=? AND order_id=? AND shipped_at IS NOT NULL LIMIT 1');
            $ship->execute([$merchant, $orderId]);
            if ($ship->fetchColumn() === false) {
                throw new \DomainException('INVALID_STATE');
            }
            $line = $db->prepare('SELECT CAST(i.id AS CHAR) AS id,CAST(i.sku_id AS CHAR) AS sku_id,CAST(s.product_id AS CHAR) AS product_id FROM order_items i JOIN product_skus s ON s.merchant_id=i.merchant_id AND s.id=i.sku_id WHERE i.merchant_id=? AND i.order_id=? AND i.id=CAST(? AS UNSIGNED) FOR UPDATE');
            $line->execute([$merchant, $orderId, $itemId]);
            $item = $line->fetch(\PDO::FETCH_ASSOC);
            if ($item === false) {
                throw new \DomainException('INVALID_REQUEST');
            }

            $existing = $db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(order_item_id AS CHAR) AS order_item_id,CAST(product_id AS CHAR) AS product_id,CAST(sku_id AS CHAR) AS sku_id,CAST(product_rating AS CHAR) AS product_rating,CAST(service_rating AS CHAR) AS service_rating,review_text,CAST(anonymous_flag AS CHAR) AS anonymous_flag,moderation_status,created_at,updated_at,published_at FROM product_reviews WHERE merchant_id=? AND order_id=? AND order_item_id=CAST(? AS UNSIGNED) AND archived_at IS NULL FOR UPDATE');
            $existing->execute([$merchant, $orderId, $itemId]);
            $prior = $existing->fetch(\PDO::FETCH_ASSOC);
            if ($prior !== false) {
                $sameService = ($prior['service_rating'] === null && $service === null) || ((string) $prior['service_rating'] === (string) $service);
                $sameText = ($prior['review_text'] === null && $text === null) || ((string) $prior['review_text'] === (string) $text);
                if ((int) $prior['product_rating'] !== $body['product_rating'] || !$sameService || !$sameText || (int) $prior['anonymous_flag'] !== $anonymous) {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return json(['data' => ['record' => $prior]])->header(['Cache-Control' => 'no-store']);
            }

            $insert = $db->prepare('INSERT INTO product_reviews(merchant_id,order_id,order_item_id,buyer_id,product_id,sku_id,product_rating,service_rating,review_text,anonymous_flag,moderation_status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,"pending",UTC_TIMESTAMP(),UTC_TIMESTAMP())');
            try {
                $insert->execute([$merchant, $orderId, $itemId, $buyer, $item['product_id'], $item['sku_id'], $body['product_rating'], $service, $text, $anonymous]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                throw $e;
            }
            $reviewId = (string) $db->lastInsertId();
            $event = $db->prepare('INSERT INTO product_review_events(merchant_id,product_id,actor_user_id,event_key,event_kind,from_status,to_status) VALUES(?,?,?,?,"submit",NULL,"pending")');
            $event->execute([$merchant, $item['product_id'], $buyer, 'review-submit-'.$reviewId]);

            $q = $db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(order_item_id AS CHAR) AS order_item_id,CAST(product_id AS CHAR) AS product_id,CAST(sku_id AS CHAR) AS sku_id,CAST(product_rating AS CHAR) AS product_rating,CAST(service_rating AS CHAR) AS service_rating,review_text,CAST(anonymous_flag AS CHAR) AS anonymous_flag,moderation_status,created_at,updated_at,published_at FROM product_reviews WHERE merchant_id=? AND id=CAST(? AS UNSIGNED) AND archived_at IS NULL');
            $q->execute([$merchant, $reviewId]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new \RuntimeException('Missing review projection');
            }
            $db->commit();
            return json(['data' => ['record' => $row]])->header(['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException|\JsonException) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return match ($e->getMessage()) {
                'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
                'INVALID_STATE', 'IDEMPOTENCY_CONFLICT' => self::error($e->getMessage(), 409),
                default => self::error('SERVICE_UNAVAILABLE', 503),
            };
        } catch (\Throwable) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    /**
     * Buyer archive of own pending unpublished review. Soft-hide only; unique line key still blocks a second insert.
     */
    public static function archiveReview(Request $request): Response
    {
        if (getenv('CONSUMER_REVIEW_ARCHIVE_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $public = $request->route('id');
        $reviewId = $request->route('review_id');
        if (!is_string($public) || !preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/Di', $public)
            || !self::validId($reviewId)) {
            return self::error('NOT_FOUND', 404);
        }
        $public = strtolower($public);
        try {
            if ($request->get(false) !== [] || strlen((string) $request->getContent()) > 0) {
                throw new \InvalidArgumentException();
            }

            $db = $ctx['db'];
            $buyer = (string) $ctx['session']['user_id'];
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db, $request, $buyer)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $lock = $db->prepare('SELECT id,merchant_id FROM orders WHERE public_id=? AND buyer_id=CAST(? AS UNSIGNED) FOR UPDATE');
            $lock->execute([$public, $buyer]);
            $order = $lock->fetch(\PDO::FETCH_ASSOC);
            if ($order === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            $merchant = (string) $order['merchant_id'];
            $orderId = (string) $order['id'];

            $existing = $db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(order_item_id AS CHAR) AS order_item_id,CAST(product_id AS CHAR) AS product_id,CAST(sku_id AS CHAR) AS sku_id,CAST(product_rating AS CHAR) AS product_rating,CAST(service_rating AS CHAR) AS service_rating,review_text,CAST(anonymous_flag AS CHAR) AS anonymous_flag,moderation_status,created_at,updated_at,published_at,archived_at FROM product_reviews WHERE merchant_id=? AND order_id=? AND buyer_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED) FOR UPDATE');
            $existing->execute([$merchant, $orderId, $buyer, $reviewId]);
            $prior = $existing->fetch(\PDO::FETCH_ASSOC);
            if ($prior === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            if ($prior['archived_at'] !== null) {
                unset($prior['archived_at']);
                $db->commit();
                return json(['data' => ['record' => $prior, 'archived' => true]])->header(['Cache-Control' => 'no-store']);
            }
            if ((string) $prior['moderation_status'] !== 'pending' || $prior['published_at'] !== null) {
                throw new \DomainException('INVALID_STATE');
            }

            $update = $db->prepare('UPDATE product_reviews SET archived_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE merchant_id=? AND id=CAST(? AS UNSIGNED) AND archived_at IS NULL AND moderation_status="pending" AND published_at IS NULL');
            $update->execute([$merchant, $reviewId]);
            if ($update->rowCount() !== 1) {
                throw new \DomainException('INVALID_STATE');
            }
            try {
                $event = $db->prepare('INSERT INTO product_review_events(merchant_id,product_id,actor_user_id,event_key,event_kind,from_status,to_status) VALUES(?,?,?,?,"archive","pending","archived")');
                $event->execute([$merchant, $prior['product_id'], $buyer, 'review-archive-'.$reviewId]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
            }

            $q = $db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(order_item_id AS CHAR) AS order_item_id,CAST(product_id AS CHAR) AS product_id,CAST(sku_id AS CHAR) AS sku_id,CAST(product_rating AS CHAR) AS product_rating,CAST(service_rating AS CHAR) AS service_rating,review_text,CAST(anonymous_flag AS CHAR) AS anonymous_flag,moderation_status,created_at,updated_at,published_at FROM product_reviews WHERE merchant_id=? AND id=CAST(? AS UNSIGNED)');
            $q->execute([$merchant, $reviewId]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new \RuntimeException('Missing archived review projection');
            }
            $db->commit();
            return json(['data' => ['record' => $row, 'archived' => true]])->header(['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return match ($e->getMessage()) {
                'INVALID_STATE' => self::error('INVALID_STATE', 409),
                default => self::error('SERVICE_UNAVAILABLE', 503),
            };
        } catch (\Throwable) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}
