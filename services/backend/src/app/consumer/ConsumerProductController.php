<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/**
 * UI 预览样例商品列表/详情。
 * 非正式可售目录：不读取草稿表、不宣称上线库存/售价为正式结算价。
 * A 线正式消费者可售契约到位后，应替换为真实投影并移除此 fixture。
 */
final class ConsumerProductController
{
    public static function listing(Request $request): Response
    {
        $query = $request->get(false);
        $page = isset($query['page']) ? (int) $query['page'] : 1;
        $pageSize = isset($query['page_size']) ? (int) $query['page_size'] : 12;
        if ($page < 1 || $pageSize < 1 || $pageSize > 50) {
            return json([
                'code' => 'VALIDATION_ERROR',
                'message' => 'VALIDATION_ERROR',
            ], 422)->header(['Cache-Control' => 'no-store']);
        }

        $allowed = ['page', 'page_size', 'category', 'keyword', 'sort', 'order'];
        foreach (array_keys($query) as $key) {
            if (!in_array($key, $allowed, true)) {
                return json([
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'VALIDATION_ERROR',
                ], 422)->header(['Cache-Control' => 'no-store']);
            }
        }

        $category = isset($query['category']) ? trim((string) $query['category']) : '';
        $keyword = isset($query['keyword']) ? trim((string) $query['keyword']) : '';
        $sort = isset($query['sort']) ? trim((string) $query['sort']) : '';
        $order = isset($query['order']) ? trim((string) $query['order']) : '';

        $items = self::listFixtures($keyword, $category, $sort, $order);
        $total = count($items);
        $offset = ($page - 1) * $pageSize;
        $slice = array_slice($items, $offset, $pageSize);

        return json([
            'data' => [
                'items' => $slice,
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'source' => 'ui_fixture',
                'note' => '本地 UI 预览样例，非正式可售目录；正式价格与库存待 A 线消费者目录契约。',
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    public static function detail(Request $request): Response
    {
        $id = trim((string) $request->param('id', ''));
        $record = self::detailRecord($id);
        if ($record === null) {
            return json([
                'code' => 'NOT_FOUND',
                'message' => 'NOT_FOUND',
            ], 404)->header(['Cache-Control' => 'no-store']);
        }

        return json([
            'data' => [
                'record' => $record,
                'source' => 'ui_fixture',
                'note' => '本地 UI 预览样例，非正式可售目录。',
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    /** @return list<array<string,mixed>> */
    private static function catalogFixtures(): array
    {
        return [
            [
                'id' => 'fixture-apple',
                'name' => '新鲜红富士苹果',
                'summary' => '果香清脆 · 口感爽甜',
                'display_price' => '¥29.90',
                'price_value' => 29.9,
                'category_name' => '食品生鲜',
                'cover_url' => '/static/demo/apple.jpg',
                'preview' => true,
            ],
            [
                'id' => 'fixture-detergent',
                'name' => '深层洁净洗衣液',
                'summary' => '去污洁净 · 家庭装',
                'display_price' => '¥37.90',
                'price_value' => 37.9,
                'category_name' => '日用百货',
                'cover_url' => '/static/mall/product-detergent.png',
                'preview' => true,
            ],
            [
                'id' => 'fixture-tissue',
                'name' => '柔韧抽纸家庭装',
                'summary' => '亲肤柔韧 · 多包组合',
                'display_price' => '¥19.90',
                'price_value' => 19.9,
                'category_name' => '日用百货',
                'cover_url' => '/static/mall/product-tissue.png',
                'preview' => true,
            ],
            [
                'id' => 'fixture-oil',
                'name' => '压榨一级花生油',
                'summary' => '非转基因 · 物理压榨',
                'display_price' => '¥129.00',
                'price_value' => 129.0,
                'category_name' => '食品生鲜',
                'cover_url' => '/static/home/preview/p1-oil.jpg',
                'preview' => true,
            ],
            [
                'id' => 'fixture-rice',
                'name' => '优选东北大米',
                'summary' => '粒粒饱满 · 香软可口',
                'display_price' => '¥89.00',
                'price_value' => 89.0,
                'category_name' => '食品生鲜',
                'cover_url' => '/static/home/preview/p3-nuts.jpg',
                'preview' => true,
            ],
            [
                'id' => 'fixture-towel',
                'name' => '纯棉柔软毛巾',
                'summary' => '吸水快干 · 亲肤舒适',
                'display_price' => '¥39.90',
                'price_value' => 39.9,
                'category_name' => '日用百货',
                'cover_url' => '/static/home/preview/p2-bed.jpg',
                'preview' => true,
            ],
            [
                'id' => 'fixture-sku-demo',
                'name' => '示例商品',
                'summary' => 'SKU 规格弹层 UI 预览样例',
                'display_price' => '价格待确认',
                'price_value' => null,
                'category_name' => '日用百货',
                'cover_url' => '',
                'preview' => true,
            ],
        ];
    }

    /**
     * UI 预览规格样例：仅显式 variants，禁止前端 invent；非正式可售契约。
     *
     * @param list<array<string,mixed>> $groups
     * @param list<array<string,mixed>> $variants
     * @return array<string,mixed>
     */
    private static function skuSelectorPreview(
        string $productName,
        string $coverUrl,
        array $groups,
        array $variants,
        array $quantityRules = ['min' => 1, 'step' => 1, 'max' => null],
    ): array {
        return [
            'contract_ready' => true,
            'contract_status' => 'ui_preview',
            'purchasable' => false,
            'product_name' => $productName,
            'cover_url' => $coverUrl,
            'groups' => $groups,
            'variants' => $variants,
            'quantity_rules' => $quantityRules,
            'note' => '本地 UI 预览规格样例，非正式可售 SKU/库存/报价契约。',
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function searchFixtures(): array
    {
        return [
            [
                'id' => 'fixture-search-fuji',
                'name' => '新鲜红富士苹果 约2.5kg/箱',
                'summary' => '产地直发 脆甜多汁',
                'display_price' => '¥29.90',
                'price_value' => 29.9,
                'sales_count' => 23000,
                'category_name' => '食品生鲜',
                'cover_url' => '/static/search/product-1.png',
                'preview' => true,
            ],
            [
                'id' => 'fixture-search-green',
                'name' => '青苹果 约2kg/箱',
                'summary' => '清脆爽口 酸甜适中',
                'display_price' => '¥26.90',
                'price_value' => 26.9,
                'sales_count' => 8600,
                'category_name' => '食品生鲜',
                'cover_url' => '/static/search/product-2.png',
                'preview' => true,
            ],
            [
                'id' => 'fixture-search-aksu',
                'name' => '阿克苏冰糖心苹果 约3kg/箱',
                'summary' => '冰糖心 香甜多汁',
                'display_price' => '¥49.90',
                'price_value' => 49.9,
                'sales_count' => 15200,
                'category_name' => '食品生鲜',
                'cover_url' => '/static/search/product-3.png',
                'preview' => true,
            ],
            [
                'id' => 'fixture-search-huaniu',
                'name' => '花牛苹果 约2.5kg/箱',
                'summary' => '皮薄肉厚 香气浓郁',
                'display_price' => '¥32.90',
                'price_value' => 32.9,
                'sales_count' => 5400,
                'category_name' => '食品生鲜',
                'cover_url' => '/static/search/product-4.png',
                'preview' => true,
            ],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function listFixtures(string $keyword, string $category, string $sort, string $order): array
    {
        $items = self::catalogFixtures();
        if ($keyword !== '') {
            $fromMain = array_values(array_filter(
                $items,
                static fn (array $item): bool => self::matchesKeyword($item, $keyword)
            ));
            $fromSearch = array_values(array_filter(
                self::searchFixtures(),
                static fn (array $item): bool => self::matchesKeyword($item, $keyword)
            ));
            $items = count($fromSearch) > 0 ? $fromSearch : $fromMain;
        }

        if ($category !== '' && $category !== '全部分类') {
            $items = array_values(array_filter(
                $items,
                static fn (array $item): bool => ($item['category_name'] ?? '') === $category
            ));
        }

        return self::sortItems($items, $sort, $order);
    }

    /** @param array<string,mixed> $item */
    private static function matchesKeyword(array $item, string $keyword): bool
    {
        $hay = mb_strtolower(
            trim((string) ($item['name'] ?? '') . ' ' . (string) ($item['summary'] ?? '') . ' ' . (string) ($item['category_name'] ?? '')),
            'UTF-8'
        );
        return mb_strpos($hay, mb_strtolower($keyword, 'UTF-8'), 0, 'UTF-8') !== false;
    }

    /**
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    private static function sortItems(array $items, string $sort, string $order): array
    {
        if ($sort === 'sales') {
            usort($items, static function (array $a, array $b): int {
                return ((int) ($b['sales_count'] ?? 0)) <=> ((int) ($a['sales_count'] ?? 0));
            });
            return array_values($items);
        }
        if ($sort === 'price') {
            $dir = $order === 'asc' ? 1 : -1;
            usort($items, static function (array $a, array $b) use ($dir): int {
                $av = isset($a['price_value']) ? (float) $a['price_value'] : null;
                $bv = isset($b['price_value']) ? (float) $b['price_value'] : null;
                if ($av === null && $bv === null) {
                    return 0;
                }
                if ($av === null) {
                    return 1;
                }
                if ($bv === null) {
                    return -1;
                }
                return ($av <=> $bv) * $dir;
            });
            return array_values($items);
        }
        return array_values($items);
    }

    /** @return array<string,mixed>|null */
    private static function detailRecord(string $id): ?array
    {
        $base = null;
        foreach (array_merge(self::catalogFixtures(), self::searchFixtures()) as $item) {
            if (($item['id'] ?? '') === $id) {
                $base = $item;
                break;
            }
        }
        if ($base === null) {
            return null;
        }

        $extras = [
            'fixture-apple' => [
                'name' => '新鲜红富士苹果 约2.5kg/箱',
                'display_price' => '¥29.90',
                'original_price' => '¥39.90',
                'sales_text' => '已售 2.3万+',
                'badge' => '价值优选',
                'subtitle' => '产地直发 | 脆甜多汁 | 营养丰富',
                'gallery_images' => array_fill(0, 6, '/static/demo/apple.jpg'),
                'services' => [
                    ['label' => '正品保障'],
                    ['label' => '坏果包赔'],
                    ['label' => '极速发货'],
                ],
                'sku_label' => '规格：2.5kg/箱',
                'delivery_region' => '广东广州',
                'delivery_eta' => '预计1-2天送达',
                'stock' => 128,
                'sku_selector' => self::skuSelectorPreview(
                    '新鲜红富士苹果',
                    '/static/demo/apple.jpg',
                    [
                        [
                            'key' => 'spec',
                            'name' => '规格',
                            'options' => [
                                ['value' => '2_5kg', 'label' => '2.5kg/箱'],
                                ['value' => '5kg', 'label' => '5kg/箱'],
                            ],
                        ],
                    ],
                    [
                        [
                            'id' => 'fixture-apple-2_5kg',
                            'attrs' => ['spec' => '2_5kg'],
                            'display_price' => '¥29.90',
                            'stock' => 128,
                            'stock_text' => '库存: 128 件',
                            'cover_url' => '/static/demo/apple.jpg',
                            'sellable' => true,
                        ],
                        [
                            'id' => 'fixture-apple-5kg',
                            'attrs' => ['spec' => '5kg'],
                            'display_price' => '¥55.90',
                            'stock' => 36,
                            'stock_text' => '库存: 36 件',
                            'cover_url' => '/static/demo/apple.jpg',
                            'sellable' => true,
                        ],
                    ],
                ),
            ],
            'fixture-search-fuji' => [
                'name' => '新鲜红富士苹果 约2.5kg/箱',
                'display_price' => '¥29.90',
                'original_price' => '¥39.90',
                'sales_text' => '已售 2.3万+',
                'badge' => '价值优选',
                'subtitle' => '产地直发 | 脆甜多汁 | 营养丰富',
                'gallery_images' => array_fill(0, 6, '/static/search/product-1.png'),
                'services' => [
                    ['label' => '正品保障'],
                    ['label' => '坏果包赔'],
                    ['label' => '极速发货'],
                ],
                'sku_label' => '规格：2.5kg/箱',
                'delivery_region' => '广东广州',
                'delivery_eta' => '预计1-2天送达',
                'stock' => 128,
                'sku_selector' => self::skuSelectorPreview(
                    '新鲜红富士苹果',
                    '/static/search/product-1.png',
                    [
                        [
                            'key' => 'spec',
                            'name' => '规格',
                            'options' => [
                                ['value' => '2_5kg', 'label' => '2.5kg/箱'],
                            ],
                        ],
                    ],
                    [
                        [
                            'id' => 'fixture-search-fuji-2_5kg',
                            'attrs' => ['spec' => '2_5kg'],
                            'display_price' => '¥29.90',
                            'stock' => 128,
                            'stock_text' => '库存: 128 件',
                            'cover_url' => '/static/search/product-1.png',
                            'sellable' => true,
                        ],
                    ],
                ),
            ],
            'fixture-sku-demo' => [
                'name' => '示例商品',
                'display_price' => '价格待确认',
                'original_price' => '',
                'sales_text' => '',
                'badge' => '',
                'subtitle' => 'SKU 规格弹层 UI 预览（非正式可售）',
                'gallery_images' => [],
                'services' => [],
                'sku_label' => '请选择规格',
                'delivery_region' => '配送信息待接口提供',
                'delivery_eta' => '',
                'stock' => 0,
                'sku_selector' => self::skuSelectorPreview(
                    '示例商品',
                    '',
                    [
                        [
                            'key' => 'color',
                            'name' => '颜色',
                            'options' => [
                                ['value' => 'offwhite', 'label' => '米白色'],
                                ['value' => 'darkgray', 'label' => '深灰色'],
                            ],
                        ],
                        [
                            'key' => 'spec',
                            'name' => '规格',
                            'options' => [
                                ['value' => 'standard', 'label' => '标准款'],
                                ['value' => 'upgrade', 'label' => '升级款'],
                            ],
                        ],
                    ],
                    [
                        [
                            'id' => 'fixture-sku-ow-std',
                            'attrs' => ['color' => 'offwhite', 'spec' => 'standard'],
                            'display_price' => '¥99.00',
                            'stock' => 12,
                            'stock_text' => '库存: 示例 12 件',
                            'cover_url' => '',
                            'sellable' => true,
                        ],
                        [
                            'id' => 'fixture-sku-ow-up',
                            'attrs' => ['color' => 'offwhite', 'spec' => 'upgrade'],
                            'display_price' => null,
                            'stock' => 0,
                            'stock_text' => '该组合缺货',
                            'cover_url' => '',
                            'sellable' => false,
                            'unavailable_reason' => '缺货',
                        ],
                        [
                            'id' => 'fixture-sku-dg-std',
                            'attrs' => ['color' => 'darkgray', 'spec' => 'standard'],
                            'display_price' => '¥109.00',
                            'stock' => 5,
                            'stock_text' => '库存: 示例 5 件',
                            'cover_url' => '',
                            'sellable' => true,
                        ],
                        [
                            'id' => 'fixture-sku-dg-up',
                            'attrs' => ['color' => 'darkgray', 'spec' => 'upgrade'],
                            'display_price' => '¥129.00',
                            'stock' => 3,
                            'stock_text' => '库存: 示例 3 件',
                            'cover_url' => '',
                            'sellable' => true,
                        ],
                    ],
                ),
            ],
        ];

        $extra = $extras[$id] ?? [];
        $cover = $extra['cover_url'] ?? $base['cover_url'];
        $gallery = $extra['gallery_images'] ?? [$cover];

        return array_merge($base, $extra, [
            'cover_url' => $cover,
            'gallery_images' => $gallery,
            'preview' => true,
        ]);
    }
}
