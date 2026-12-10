<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/**
 * UI 预览样例购物车。
 * 合计仅按「单价×数量」核验返回，不含未确认优惠/运费；非正式结算。
 * A 线正式购物车契约到位后应替换为真实投影并移除此 fixture。
 */
final class ConsumerCartController
{
    /** @var array<string,mixed>|null */
    private static $state = null;

    public static function show(Request $request): Response
    {
        self::reset();
        return self::ok(self::snapshot());
    }

    public static function patchItem(Request $request): Response
    {
        self::ensure();
        $id = trim((string) $request->param('id', ''));
        $body = $request->post();
        if (!is_array($body)) {
            $body = [];
        }
        try {
            self::updateItem($id, $body);
        } catch (\RuntimeException $error) {
            return self::fail($error);
        }
        return self::ok(self::snapshot());
    }

    public static function deleteItem(Request $request): Response
    {
        self::ensure();
        $id = trim((string) $request->param('id', ''));
        try {
            self::removeItem($id);
        } catch (\RuntimeException $error) {
            return self::fail($error);
        }
        return self::ok(self::snapshot());
    }

    public static function selectStore(Request $request): Response
    {
        self::ensure();
        $storeId = trim((string) $request->param('store_id', ''));
        $body = $request->post();
        $selected = is_array($body) ? !empty($body['selected']) : false;
        $found = false;
        foreach (self::$state['groups'] as &$group) {
            if (($group['store_id'] ?? '') !== $storeId) {
                continue;
            }
            $found = true;
            foreach ($group['items'] as &$item) {
                if ((int) ($item['stock'] ?? 0) > 0) {
                    $item['selected'] = $selected;
                }
            }
            unset($item);
        }
        unset($group);
        if (!$found) {
            return self::fail(new \RuntimeException('NOT_FOUND', 404));
        }
        return self::ok(self::snapshot());
    }

    public static function selectAll(Request $request): Response
    {
        self::ensure();
        $body = $request->post();
        $selected = is_array($body) ? !empty($body['selected']) : false;
        foreach (self::$state['groups'] as &$group) {
            foreach ($group['items'] as &$item) {
                if ((int) ($item['stock'] ?? 0) > 0) {
                    $item['selected'] = $selected;
                }
            }
            unset($item);
        }
        unset($group);
        return self::ok(self::snapshot());
    }

    public static function deleteSelected(Request $request): Response
    {
        self::ensure();
        foreach (self::$state['groups'] as &$group) {
            $group['items'] = array_values(array_filter(
                $group['items'],
                static fn (array $item): bool => empty($item['selected'])
            ));
        }
        unset($group);
        self::$state['groups'] = array_values(array_filter(
            self::$state['groups'],
            static fn (array $group): bool => !empty($group['items'])
        ));
        return self::ok(self::snapshot());
    }

    public static function checkoutPreview(Request $request): Response
    {
        self::ensure();
        $body = $request->post();
        $ids = is_array($body) && isset($body['item_ids']) && is_array($body['item_ids'])
            ? array_map('strval', $body['item_ids'])
            : null;
        $clone = self::$state;
        if ($ids !== null) {
            foreach ($clone['groups'] as &$group) {
                foreach ($group['items'] as &$item) {
                    $item['selected'] = in_array((string) $item['id'], $ids, true);
                }
                unset($item);
            }
            unset($group);
        }
        $summary = self::summaryFrom($clone);
        if (($summary['selected_count'] ?? 0) < 1) {
            return json([
                'code' => 'VALIDATION_ERROR',
                'message' => '未选择可结算商品',
            ], 422)->header(['Cache-Control' => 'no-store']);
        }
        $items = [];
        $itemIds = [];
        foreach ($clone['groups'] as $group) {
            foreach ($group['items'] as $item) {
                if (empty($item['selected'])) {
                    continue;
                }
                $qty = max(0, (int) ($item['quantity'] ?? 0));
                $stock = max(0, (int) ($item['stock'] ?? 0));
                $capped = min($qty, $stock);
                if ($capped < 1) {
                    continue;
                }
                $items[] = [
                    'id' => $item['id'],
                    'product_id' => $item['product_id'] ?? '',
                    'store_id' => $group['store_id'] ?? '',
                    'store_name' => $group['store_name'] ?? '',
                    'name' => $item['name'] ?? '',
                    'spec_label' => $item['spec_label'] ?? '',
                    'cover_url' => $item['cover_url'] ?? '',
                    'display_price' => $item['display_price'] ?? '',
                    'unit_price' => $item['unit_price'] ?? null,
                    'quantity' => $capped,
                    'stock' => $stock,
                    'preview' => true,
                ];
                $itemIds[] = $item['id'];
            }
        }

        $goodsAmount = (float) ($summary['payable_amount'] ?? 0);
        $shippingAmount = 0.0;
        $voucherAmount = 0.0;
        $payableAmount = round($goodsAmount + $shippingAmount - $voucherAmount, 2);
        $displayMoney = static fn (float $value): string => '¥' . number_format($value, 2, '.', '');

        $summary['goods_amount'] = $goodsAmount;
        $summary['display_goods'] = $displayMoney($goodsAmount);
        $summary['shipping_amount'] = $shippingAmount;
        $summary['display_shipping'] = $displayMoney($shippingAmount);
        $summary['voucher_amount'] = $voucherAmount;
        $summary['display_voucher'] = $voucherAmount > 0 ? ('-' . $displayMoney($voucherAmount)) : '暂无可用';
        $summary['payable_amount'] = $payableAmount;
        $summary['display_total'] = $displayMoney($payableAmount);

        return self::ok([
            'summary' => $summary,
            'items' => $items,
            'item_ids' => $itemIds,
            'delivery' => [
                'method' => 'express',
                'label' => '快递配送',
                'selectable' => true,
                'preview' => true,
                'note' => '配送方式选项待正式规则接入。',
            ],
            'address' => [
                'id' => 'fixture-address-default',
                'recipient_name' => '张三',
                'recipient_phone_masked' => '138****8888',
                'province_name' => '广东省',
                'city_name' => '广州市',
                'district_name' => '天河区',
                'street_address' => '**路88号价值大厦12楼',
                'full_address' => '广东省广州市天河区**路88号价值大厦12楼',
                'preview' => true,
                'source' => 'ui_fixture',
            ],
            'remark_max_length' => 100,
            'can_submit' => false,
            'submit_blocked_reason' => '正式下单/支付接口未开放；当前为 UI 预览结算核验。',
            'source' => 'ui_fixture',
            'preview' => true,
            'note' => '结算预览仅核验单价×数量与库存上限；正式优惠/运费/券规则未接入。',
        ]);
    }

    private static function reset(): void
    {
        self::$state = self::initial();
    }

    private static function ensure(): void
    {
        if (self::$state === null) {
            self::reset();
        }
    }

    /** @return array<string,mixed> */
    private static function initial(): array
    {
        return [
            'groups' => [
                [
                    'store_id' => 'fixture-store-preferred',
                    'store_name' => '价值优选旗舰店',
                    'items' => [[
                        'id' => 'fixture-cart-fuji',
                        'product_id' => 'fixture-search-fuji',
                        'name' => '新鲜红富士苹果 约2.5kg/箱',
                        'spec_label' => '规格：2.5kg',
                        'cover_url' => '/static/demo/apple.jpg',
                        'display_price' => '¥29.90',
                        'unit_price' => 29.9,
                        'quantity' => 1,
                        'stock' => 128,
                        'selected' => true,
                        'preview' => true,
                    ]],
                ],
                [
                    'store_id' => 'fixture-store-fresh',
                    'store_name' => '价值生鲜专营店',
                    'items' => [[
                        'id' => 'fixture-cart-detergent',
                        'product_id' => 'fixture-detergent',
                        'name' => '深层洁净洗衣液 2kg',
                        'spec_label' => '规格：2kg',
                        'cover_url' => '/static/mall/product-detergent.png',
                        'display_price' => '¥37.90',
                        'unit_price' => 37.9,
                        'quantity' => 1,
                        'stock' => 56,
                        'selected' => true,
                        'preview' => true,
                    ]],
                ],
                [
                    'store_id' => 'fixture-store-daily',
                    'store_name' => '价值日用旗舰店',
                    'items' => [[
                        'id' => 'fixture-cart-tissue',
                        'product_id' => 'fixture-tissue',
                        'name' => '柔韧抽纸家庭装 24包',
                        'spec_label' => '规格：24包',
                        'cover_url' => '/static/mall/product-tissue.png',
                        'display_price' => '¥19.90',
                        'unit_price' => 19.9,
                        'quantity' => 1,
                        'stock' => 200,
                        'selected' => false,
                        'preview' => true,
                    ]],
                ],
            ],
            'note' => '本地 UI 预览样例购物车；合计仅为单价×数量服务端核验样例，非正式结算价。',
        ];
    }

    /** @param array<string,mixed> $body */
    private static function updateItem(string $id, array $body): void
    {
        $item = &self::refItem($id);
        if (array_key_exists('selected', $body)) {
            $item['selected'] = (bool) $body['selected'];
        }
        if (array_key_exists('quantity', $body)) {
            $stock = max(0, (int) ($item['stock'] ?? 0));
            $quantity = (int) $body['quantity'];
            if ($quantity < 1) {
                $quantity = 1;
            }
            if ($stock > 0 && $quantity > $stock) {
                $quantity = $stock;
            }
            if ($stock < 1) {
                $quantity = 0;
            }
            $item['quantity'] = $quantity;
        }
    }

    private static function removeItem(string $id): void
    {
        $found = false;
        foreach (self::$state['groups'] as &$group) {
            $before = count($group['items']);
            $group['items'] = array_values(array_filter(
                $group['items'],
                static fn (array $item): bool => ($item['id'] ?? '') !== $id
            ));
            if (count($group['items']) !== $before) {
                $found = true;
            }
        }
        unset($group);
        self::$state['groups'] = array_values(array_filter(
            self::$state['groups'],
            static fn (array $group): bool => !empty($group['items'])
        ));
        if (!$found) {
            throw new \RuntimeException('NOT_FOUND', 404);
        }
    }

    /** @return array<string,mixed> */
    private static function &refItem(string $id): array
    {
        foreach (self::$state['groups'] as &$group) {
            foreach ($group['items'] as &$item) {
                if (($item['id'] ?? '') === $id) {
                    return $item;
                }
            }
        }
        throw new \RuntimeException('NOT_FOUND', 404);
    }

    /** @return array<string,mixed> */
    private static function snapshot(): array
    {
        $state = self::$state;
        $groups = [];
        foreach ($state['groups'] as $group) {
            $items = $group['items'];
            $active = array_values(array_filter(
                $items,
                static fn (array $item): bool => ((int) ($item['stock'] ?? 0)) > 0
            ));
            $storeSelected = count($active) > 0 && count(array_filter(
                $active,
                static fn (array $item): bool => !empty($item['selected'])
            )) === count($active);
            $groups[] = [
                'store_id' => $group['store_id'],
                'store_name' => $group['store_name'],
                'store_selected' => $storeSelected,
                'items' => $items,
            ];
        }
        return [
            'groups' => $groups,
            'summary' => self::summaryFrom($state),
            'source' => 'ui_fixture',
            'preview' => true,
            'note' => $state['note'],
        ];
    }

    /** @param array<string,mixed> $state */
    private static function summaryFrom(array $state): array
    {
        $selectedCount = 0;
        $payable = 0.0;
        $itemCount = 0;
        $selectable = 0;
        $selectedActive = 0;
        foreach ($state['groups'] as $group) {
            foreach ($group['items'] as $item) {
                $itemCount++;
                $stock = max(0, (int) ($item['stock'] ?? 0));
                $qty = max(0, (int) ($item['quantity'] ?? 0));
                $unit = isset($item['unit_price']) ? (float) $item['unit_price'] : null;
                if ($stock > 0) {
                    $selectable++;
                    if (!empty($item['selected'])) {
                        $selectedActive++;
                    }
                }
                if (empty($item['selected']) || $qty < 1 || $stock < 1 || $unit === null) {
                    continue;
                }
                $capped = min($qty, $stock);
                $selectedCount++;
                $payable = round($payable + ($unit * $capped), 2);
            }
        }
        return [
            'item_count' => $itemCount,
            'selected_count' => $selectedCount,
            'all_selected' => $selectable > 0 && $selectedActive === $selectable,
            'payable_amount' => $payable,
            'display_total' => '¥' . number_format($payable, 2, '.', ''),
            'currency' => 'CNY',
            'pricing_rule' => 'unit_price_times_quantity',
            'preview' => true,
            'note' => '合计由服务端按单价×数量核验返回；优惠/运费等未确认规则未计入。',
        ];
    }

    /** @param array<string,mixed> $data */
    private static function ok(array $data): Response
    {
        return json(['data' => $data])->header(['Cache-Control' => 'no-store']);
    }

    private static function fail(\RuntimeException $error): Response
    {
        $code = $error->getCode() === 404 ? 404 : 422;
        return json([
            'code' => $error->getMessage() === 'NOT_FOUND' ? 'NOT_FOUND' : 'VALIDATION_ERROR',
            'message' => $error->getMessage(),
        ], $code)->header(['Cache-Control' => 'no-store']);
    }
}
