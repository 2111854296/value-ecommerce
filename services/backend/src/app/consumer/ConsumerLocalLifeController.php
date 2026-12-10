<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/**
 * 本地生活 UI 预览。不伪造定位坐标/距离，不读草稿商家，不开放真实交易。
 * C-08 正式公开服务投影到位后替换。
 */
final class ConsumerLocalLifeController
{
    public static function categories(Request $request): Response
    {
        return json([
            'data' => [
                'items' => self::categoryItems(),
                'source' => 'ui_fixture',
                'preview' => true,
                'note' => '分类为 UI 预览样例；正式类目以已批准公开服务接口为准。',
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    public static function services(Request $request): Response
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

        $category = isset($query['category']) ? trim((string) $query['category']) : '';
        $keyword = isset($query['q']) ? trim((string) $query['q']) : '';
        $items = self::filterServices(self::serviceFixtures(), $category, $keyword);
        $total = count($items);
        $offset = ($page - 1) * $pageSize;
        $slice = array_slice($items, $offset, $pageSize);

        return json([
            'data' => [
                'items' => $slice,
                'categories' => self::categoryItems(),
                'category' => $category,
                'keyword' => $keyword,
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'truncated' => $total > ($offset + $pageSize),
                'location' => [
                    'authorized' => false,
                    'title' => '定位服务未开启',
                    'note' => '开启定位后，可为您展示附近的服务与商家',
                    'action_label' => '开启定位',
                    'capability' => false,
                    'blocked_reason' => '定位服务尚未接入，未请求系统权限。',
                ],
                'source' => 'ui_fixture',
                'preview' => true,
                'policy_confirmed' => false,
                'note' => '本地生活为 UI 预览；示意服务非正式公开商家，不伪造坐标/距离，家政清洁高清图待补，未使用 reference 裁片。',
                'media_pending' => [
                    'cleaning_photo' => true,
                    'reference_forbidden' => true,
                    'reason' => '家政清洁场景尚无独立高清运营图；餐饮/到店/休闲暂复用首页运营图。B5-02 reference 裁片禁止上线。',
                ],
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    /** @return list<array<string,mixed>> */
    private static function categoryItems(): array
    {
        return [
            ['id' => 'food', 'label' => '美食', 'icon' => 'cutlery'],
            ['id' => 'store', 'label' => '到店服务', 'icon' => 'store'],
            ['id' => 'entertainment', 'label' => '休闲娱乐', 'icon' => 'entertainment'],
            ['id' => 'life', 'label' => '生活服务', 'icon' => 'life'],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function serviceFixtures(): array
    {
        $blocked = '本地服务尚未接入，未发起真实交易。';
        return [
            [
                'public_id' => 'fixture-local-food',
                'category_id' => 'food',
                'title' => '餐饮美食',
                'description' => '中西简餐 · 特色美食',
                'note' => '服务范围与价格以页面展示为准',
                'cover_url' => '/static/home/local_food-full.png',
                'cover_pending' => false,
                'cover_source' => 'home_ops',
                'action' => [
                    'available' => false,
                    'label' => '查看服务',
                    'blocked_reason' => $blocked,
                    'path' => '',
                ],
                'preview' => true,
            ],
            [
                'public_id' => 'fixture-local-beauty',
                'category_id' => 'store',
                'title' => '美业护理',
                'description' => '美发美甲 · 护肤护理',
                'note' => '服务范围与价格以页面展示为准',
                'cover_url' => '/static/home/local_hotel-full.png',
                'cover_pending' => false,
                'cover_source' => 'home_ops',
                'action' => [
                    'available' => false,
                    'label' => '查看服务',
                    'blocked_reason' => $blocked,
                    'path' => '',
                ],
                'preview' => true,
            ],
            [
                'public_id' => 'fixture-local-entertainment',
                'category_id' => 'entertainment',
                'title' => '休闲娱乐',
                'description' => '观影娱乐 · 运动休闲',
                'note' => '服务范围与价格以页面展示为准',
                'cover_url' => '/static/home/local_leisure-full.png',
                'cover_pending' => false,
                'cover_source' => 'home_ops',
                'action' => [
                    'available' => false,
                    'label' => '查看服务',
                    'blocked_reason' => $blocked,
                    'path' => '',
                ],
                'preview' => true,
            ],
            [
                'public_id' => 'fixture-local-life',
                'category_id' => 'life',
                'title' => '生活服务',
                'description' => '家政保洁 · 家电清洁',
                'note' => '服务范围与价格以页面展示为准',
                'cover_url' => '',
                'cover_pending' => true,
                'cover_source' => '',
                'action' => [
                    'available' => false,
                    'label' => '查看服务',
                    'blocked_reason' => $blocked,
                    'path' => '',
                ],
                'preview' => true,
            ],
        ];
    }

    /**
     * @param list<array<string,mixed>> $items
     * @return list<array<string,mixed>>
     */
    private static function filterServices(array $items, string $category, string $keyword): array
    {
        $cat = trim($category);
        $q = mb_strtolower(trim($keyword));
        $filtered = [];
        foreach ($items as $row) {
            if ($cat !== '' && ($row['category_id'] ?? '') !== $cat) {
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
