<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/**
 * 大牌点餐 UI 预览。不下发伪造距离/报价，不读草稿商家表，不开放真实下单。
 * C-08 合作渠道与正式门店投影到位后替换。
 */
final class ConsumerFoodController
{
    public static function categories(Request $request): Response
    {
        return json([
            'data' => [
                'items' => self::categoryItems(),
                'source' => 'ui_fixture',
                'preview' => true,
                'note' => '分类为 UI 预览样例；正式类目以合作渠道接口为准。',
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    public static function stores(Request $request): Response
    {
        $query = $request->get(false);
        $page = isset($query['page']) ? (int) $query['page'] : 1;
        $pageSize = isset($query['page_size']) ? (int) $query['page_size'] : 20;
        if ($page < 1 || $pageSize < 1 || $pageSize > 50) {
            return json([
                'code' => 'VALIDATION_ERROR',
                'message' => 'VALIDATION_ERROR',
            ], 422)->header(['Cache-Control' => 'no-store']);
        }

        $allowed = ['page', 'page_size', 'category', 'q'];
        foreach (array_keys($query) as $key) {
            if (!in_array($key, $allowed, true)) {
                return json([
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'VALIDATION_ERROR',
                ], 422)->header(['Cache-Control' => 'no-store']);
            }
        }

        $category = isset($query['category']) ? trim((string) $query['category']) : 'all';
        $keyword = isset($query['q']) ? trim((string) $query['q']) : '';
        $items = self::filterStores(self::storeFixtures(), $category, $keyword);
        $total = count($items);
        $offset = ($page - 1) * $pageSize;
        $slice = array_slice($items, $offset, $pageSize);

        return json([
            'data' => [
                'items' => $slice,
                'categories' => self::categoryItems(),
                'banner' => [
                    'title' => '精选餐厅美食',
                    'subtitle' => '多样选择 · 轻松点餐',
                    'image_url' => '',
                    'image_pending' => true,
                    'source' => 'ui_fixture',
                    'preview' => true,
                ],
                'category' => $category === '' ? 'all' : $category,
                'keyword' => $keyword,
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'truncated' => $total > ($offset + $pageSize),
                'location' => [
                    'authorized' => false,
                    'label' => '定位未授权',
                    'note' => '未请求系统定位；距离待授权，不伪造公里数。',
                ],
                'source' => 'ui_fixture',
                'preview' => true,
                'policy_confirmed' => false,
                'channel_blocked' => true,
                'note' => '大牌点餐为 UI 预览；示意分类条目非正式合作商家，无距离/报价/可下单菜单，餐厅照片与横幅食物图待高清运营素材。',
                'media_pending' => [
                    'restaurant_photos' => true,
                    'banner_food' => true,
                    'reason' => 'B5-01 包仅有 reference 裁片，禁止上线；正式图待运营接入。',
                ],
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    public static function menu(Request $request): Response
    {
        $id = trim((string) $request->param('id', ''));
        $store = null;
        foreach (self::storeFixtures() as $row) {
            if (($row['public_id'] ?? '') === $id) {
                $store = $row;
                break;
            }
        }
        if ($store === null) {
            return json([
                'code' => 'NOT_FOUND',
                'message' => 'NOT_FOUND',
            ], 404)->header(['Cache-Control' => 'no-store']);
        }

        return json([
            'data' => [
                'store_id' => $store['public_id'],
                'available' => false,
                'items' => [],
                'blocked_reason' => '点餐及菜单服务尚未接入，未发起真实交易。',
                'source' => 'ui_fixture',
                'preview' => true,
                'policy_confirmed' => false,
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    /** @return list<array<string,mixed>> */
    private static function categoryItems(): array
    {
        return [
            ['id' => 'all', 'label' => '全部', 'icon' => 'cutlery'],
            ['id' => 'burger', 'label' => '汉堡', 'icon' => 'burger'],
            ['id' => 'coffee', 'label' => '咖啡', 'icon' => 'coffee'],
            ['id' => 'salad', 'label' => '轻食', 'icon' => 'salad'],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function storeFixtures(): array
    {
        $blocked = '点餐及菜单服务尚未接入，未发起真实交易。';
        return [
            self::store('fixture-food-burger', 'burger', '汉堡简餐', '汉堡 · 小食 · 饮品', $blocked),
            self::store('fixture-food-coffee', 'coffee', '咖啡饮品', '咖啡 · 茶饮 · 轻食', $blocked),
            self::store('fixture-food-salad', 'salad', '轻食沙拉', '沙拉 · 三明治 · 简餐', $blocked),
            self::store('fixture-food-noodles', 'noodles', '面食小吃', '面食 · 小吃 · 简餐', $blocked),
        ];
    }

    /** @return array<string,mixed> */
    private static function store(string $id, string $category, string $title, string $description, string $blocked): array
    {
        return [
            'public_id' => $id,
            'category_id' => $category,
            'title' => $title,
            'description' => $description,
            'distance_label' => '距离待授权',
            'distance_authorized' => false,
            'price_note' => '价格以页面为准',
            'cover_url' => '',
            'cover_pending' => true,
            'menu' => [
                'available' => false,
                'blocked_reason' => $blocked,
                'path' => '',
            ],
            'preview' => true,
        ];
    }

    /**
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    private static function filterStores(array $items, string $category, string $keyword): array
    {
        $cat = trim($category);
        $q = mb_strtolower(trim($keyword));
        $filtered = [];
        foreach ($items as $row) {
            if ($cat !== '' && $cat !== 'all' && ($row['category_id'] ?? '') !== $cat) {
                continue;
            }
            if ($q !== '') {
                $hay = mb_strtolower(($row['title'] ?? '') . ' ' . ($row['description'] ?? ''));
                if (mb_strpos($hay, $q) === false) {
                    continue;
                }
            }
            $filtered[] = $row;
        }
        return $filtered;
    }
}
