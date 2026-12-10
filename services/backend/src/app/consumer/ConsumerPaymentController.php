<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/**
 * UI 预览支付意图。非正式支付：金额取自购物车结算样例；attempt 永不确认成功。
 */
final class ConsumerPaymentController
{
    private const PREVIEW_WINDOW_SECONDS = 900;

    /** @var array<string,array<string,mixed>>|null */
    private static $intents = null;

    public static function preview(Request $request): Response
    {
        $orderId = trim((string) $request->get('order_id', ''));
        $itemIds = $request->get('item_ids');
        if (is_string($itemIds) && $itemIds !== '') {
            $itemIds = array_values(array_filter(array_map('trim', explode(',', $itemIds))));
        } elseif (!is_array($itemIds)) {
            $itemIds = null;
        }
        return self::ok(self::buildPreview($orderId, $itemIds));
    }

    public static function selectMethod(Request $request): Response
    {
        $body = $request->post();
        $orderId = trim((string) (($body['order_id'] ?? '') ?: ''));
        $methodId = trim((string) (($body['method_id'] ?? '') ?: ''));
        $preview = self::buildPreview($orderId, null);
        $intent = &self::intentRef($preview['order_id']);
        $found = null;
        foreach ($intent['methods'] as $method) {
            if (($method['id'] ?? '') === $methodId && !empty($method['available'])) {
                $found = $method;
                break;
            }
        }
        if ($found === null) {
            return json([
                'code' => 'VALIDATION_ERROR',
                'message' => '支付方式不可用',
            ], 422)->header(['Cache-Control' => 'no-store']);
        }
        $intent['selected_method'] = $methodId;
        return self::ok(self::decorate($intent));
    }

    public static function result(Request $request): Response
    {
        $orderId = trim((string) $request->get('order_id', ''));
        $statusHint = trim((string) $request->get('status', ''));
        return self::ok(self::buildResult($orderId, $statusHint));
    }

    public static function attempt(Request $request): Response
    {
        $body = $request->post();
        $orderId = trim((string) (($body['order_id'] ?? '') ?: ''));
        $methodId = trim((string) (($body['method_id'] ?? '') ?: ''));
        $action = trim((string) (($body['action'] ?? 'pay') ?: 'pay'));
        $preview = self::buildPreview($orderId, null);
        $intent = &self::intentRef($preview['order_id']);

        if ($action === 'cancel') {
            $intent['status'] = 'cancelled';
            $data = self::decorate($intent);
            $data['attempt'] = [
                'accepted' => false,
                'confirmed' => false,
                'status' => 'cancelled',
                'message' => '已取消支付，未扣款。',
            ];
            return self::ok($data);
        }

        $live = self::decorate($intent);
        if (!empty($live['timed_out'])) {
            $live['attempt'] = [
                'accepted' => false,
                'confirmed' => false,
                'status' => 'timeout',
                'message' => '支付已超时，请返回重新下单。',
            ];
            return self::ok($live);
        }

        $selected = $methodId !== '' ? $methodId : (string) ($intent['selected_method'] ?? '');
        $method = null;
        foreach ($intent['methods'] as $row) {
            if (($row['id'] ?? '') === $selected && !empty($row['available'])) {
                $method = $row;
                break;
            }
        }
        if ($method === null) {
            $live['attempt'] = [
                'accepted' => false,
                'confirmed' => false,
                'status' => 'failed',
                'message' => '所选支付方式不可用。',
            ];
            return self::ok($live);
        }

        $intent['selected_method'] = $selected;
        $intent['status'] = 'awaiting_payment';
        $data = self::decorate($intent);
        $data['attempt'] = [
            'accepted' => false,
            'confirmed' => false,
            'status' => 'blocked',
            'message' => '正式支付未开放，服务端未确认成功，未发起扣款。',
        ];
        return self::ok($data);
    }

    private static function buildResult(string $orderId, string $statusHint = ''): array
    {
        $id = $orderId !== '' ? $orderId : 'fixture-pay-order';
        $hint = strtolower(trim($statusHint));
        $resolved = self::resolveAmount($id, null);

        $status = 'pending_unconfirmed';
        $confirmed = false;
        $title = '支付结果待确认';
        $message = '服务端尚未确认支付成功，请稍后在订单中查看。';

        $forceSuccess = $id === 'fixture-pay-success' || $hint === 'succeeded' || $hint === 'success';
        $forceFailed = $id === 'fixture-pay-failed' || $hint === 'failed';
        $forceCancelled = $id === 'fixture-pay-cancelled' || $hint === 'cancelled';
        $forceTimeout = $id === 'fixture-pay-timeout' || $hint === 'timeout';

        if ($forceSuccess) {
            $status = 'succeeded';
            $confirmed = true;
            $title = '支付成功';
            $message = '';
        } elseif ($forceFailed) {
            $status = 'failed';
            $title = '支付失败';
            $message = '支付未成功，请返回订单后重试。';
        } elseif ($forceCancelled) {
            $status = 'cancelled';
            $title = '支付已取消';
            $message = '未完成支付，订单未扣款。';
        } elseif ($forceTimeout) {
            $status = 'timeout';
            $title = '支付已超时';
            $message = '支付超时，请重新下单。';
        }

        $showSuccessIcon = $confirmed === true && $status === 'succeeded';
        $stamp = date('Ymd');
        $hash = sprintf('%u', crc32($id));
        $serial = str_pad(substr($hash, -8), 8, '0', STR_PAD_LEFT);
        $orderNo = $stamp . ($showSuccessIcon ? '1' : '0') . $serial;

        return [
            'order_id' => $id,
            'order_no' => $orderNo,
            'public_id' => null,
            'amount' => $resolved['amount'],
            'display_amount' => $resolved['display_amount'],
            'currency' => $resolved['currency'],
            'status' => $status,
            'confirmed' => $confirmed,
            'show_success_icon' => $showSuccessIcon,
            'title' => $title,
            'message' => $message,
            'view_order_path' => '/pages/orders/index',
            'source' => 'ui_fixture',
            'preview' => true,
            'note' => $showSuccessIcon
                ? 'UI 预览成功态：仅 fixture-pay-success 由服务端样例标记 confirmed；非正式支付凭证。'
                : '支付结果待服务端确认；未确认前不展示成功绿勾。',
        ];
    }

    /** @param list<string>|null $itemIds */
    private static function buildPreview(string $orderId, ?array $itemIds): array
    {
        self::ensure();
        $resolved = self::resolveAmount($orderId, $itemIds);
        $id = $orderId !== '' ? $orderId : (string) ($resolved['order_id'] ?? 'fixture-pay-order');
        $existing = self::$intents[$id] ?? null;
        $now = time();
        $expires = is_array($existing) && (int) ($existing['expires_at'] ?? 0) > $now
            ? (int) $existing['expires_at']
            : $now + self::PREVIEW_WINDOW_SECONDS;

        $intent = [
            'order_id' => $id,
            'amount' => $resolved['amount'],
            'display_amount' => $resolved['display_amount'],
            'currency' => $resolved['currency'],
            'item_ids' => $resolved['item_ids'],
            'expires_at' => $expires,
            'methods' => self::methods(),
            'selected_method' => is_array($existing) ? (string) ($existing['selected_method'] ?? 'wechat') : 'wechat',
            'status' => 'awaiting_payment',
        ];
        self::$intents[$id] = $intent;
        return self::decorate($intent);
    }

    /** @param list<string>|null $itemIds @return array<string,mixed> */
    private static function resolveAmount(string $orderId, ?array $itemIds): array
    {
        $ids = $itemIds;
        if ($ids === null || $ids === []) {
            $ids = ['fixture-cart-fuji'];
        }

        $request = new class($ids) extends Request {
            /** @param list<string> $ids */
            public function __construct(private array $ids)
            {
                parent::__construct();
            }

            public function post($name = '', $default = null, $filter = '')
            {
                $data = ['item_ids' => $this->ids];
                if ($name === '' || $name === null) {
                    return $data;
                }
                return $data[$name] ?? $default;
            }
        };

        $response = ConsumerCartController::checkoutPreview($request);
        $payload = $response->getData();
        if (is_object($payload)) {
            $payload = json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        }
        $data = is_array($payload) ? ($payload['data'] ?? null) : null;
        if (!is_array($data) || !isset($data['summary']['payable_amount'])) {
            return [
                'amount' => 0.0,
                'display_amount' => '¥0.00',
                'currency' => 'CNY',
                'item_ids' => $ids,
                'order_id' => $orderId !== '' ? $orderId : 'fixture-pay-order',
            ];
        }
        $amount = (float) $data['summary']['payable_amount'];
        return [
            'amount' => $amount,
            'display_amount' => (string) ($data['summary']['display_total'] ?? ('¥' . number_format($amount, 2, '.', ''))),
            'currency' => 'CNY',
            'item_ids' => is_array($data['item_ids'] ?? null) ? $data['item_ids'] : $ids,
            'order_id' => $orderId !== '' ? $orderId : 'fixture-pay-order',
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function methods(): array
    {
        return [
            [
                'id' => 'wechat',
                'label' => '微信支付',
                'icon_kind' => 'neutral',
                'mark' => '微',
                'tone' => 'wechat',
                'available' => true,
                'brand_asset_missing' => true,
            ],
            [
                'id' => 'alipay',
                'label' => '支付宝支付',
                'icon_kind' => 'neutral',
                'mark' => '支',
                'tone' => 'alipay',
                'available' => true,
                'brand_asset_missing' => true,
            ],
            [
                'id' => 'bank',
                'label' => '银行卡支付',
                'icon_kind' => 'asset',
                'icon' => 'bank',
                'tone' => 'bank',
                'available' => true,
                'brand_asset_missing' => false,
            ],
        ];
    }

    /** @param array<string,mixed> $intent */
    private static function decorate(array $intent): array
    {
        $serverNow = time();
        $remaining = max(0, (int) $intent['expires_at'] - $serverNow);
        $timedOut = $remaining <= 0;
        return [
            'order_id' => $intent['order_id'],
            'amount' => $intent['amount'],
            'display_amount' => $intent['display_amount'],
            'currency' => $intent['currency'],
            'item_ids' => $intent['item_ids'],
            'server_now' => $serverNow,
            'expires_at' => $intent['expires_at'],
            'remaining_seconds' => $remaining,
            'timed_out' => $timedOut,
            'methods' => $intent['methods'],
            'selected_method' => $intent['selected_method'],
            'status' => $timedOut ? 'timeout' : $intent['status'],
            'can_pay' => false,
            'pay_blocked_reason' => $timedOut
                ? '支付已超时，请返回重新下单。'
                : '正式支付渠道未开放；当前为 UI 预览，不会扣款或确认成功。',
            'source' => 'ui_fixture',
            'preview' => true,
            'note' => '支付预览：金额经结算核验；倒计时由服务端时钟给出；微信/支付宝官方品牌标缺失，预览用中性文字标识；不发起真实支付。',
            'brand_assets_blocked' => [
                'wechat_official_logo_missing',
                'alipay_official_logo_missing',
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function &intentRef(string $id): array
    {
        self::ensure();
        if (!isset(self::$intents[$id])) {
            self::buildPreview($id, null);
        }
        return self::$intents[$id];
    }

    private static function ensure(): void
    {
        if (self::$intents === null) {
            self::$intents = [];
        }
    }

    /** @param array<string,mixed> $data */
    private static function ok(array $data): Response
    {
        return json(['data' => $data])->header(['Cache-Control' => 'no-store']);
    }
}
