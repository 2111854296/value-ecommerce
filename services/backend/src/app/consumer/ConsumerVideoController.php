<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/**
 * 视频列表/详情 UI 预览样例。
 * 非正式已发布短视频：不读取 video_* 草稿表、不返回播放地址、不宣称审核通过。
 * C-07 正式发布投影到位后应替换为仅公开已批准内容。
 */
final class ConsumerVideoController
{
    public static function listing(Request $request): Response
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

        $allowed = ['page', 'page_size', 'channel'];
        foreach (array_keys($query) as $key) {
            if (!in_array($key, $allowed, true)) {
                return json([
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'VALIDATION_ERROR',
                ], 422)->header(['Cache-Control' => 'no-store']);
            }
        }

        $channel = isset($query['channel']) ? trim((string) $query['channel']) : '';
        $items = self::filterByChannel(self::fixtures(), $channel);
        $total = count($items);
        $offset = ($page - 1) * $pageSize;
        $slice = array_slice($items, $offset, $pageSize);

        return json([
            'data' => [
                'items' => $slice,
                'page' => $page,
                'page_size' => $pageSize,
                'total' => $total,
                'truncated' => $total > ($offset + $pageSize),
                'channel' => $channel === '' ? 'recommend' : $channel,
                'source' => 'ui_fixture',
                'preview' => true,
                'policy_confirmed' => false,
                'note' => '视频为 UI 预览样例；非正式已发布媒资，无正式播放地址，待 C-07 发布接口替换。',
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    public static function detail(Request $request): Response
    {
        $id = trim((string) $request->param('id', ''));
        $record = self::findFixture($id);
        if ($record === null) {
            return json([
                'code' => 'NOT_FOUND',
                'message' => 'NOT_FOUND',
            ], 404)->header(['Cache-Control' => 'no-store']);
        }

        return json([
            'data' => array_merge($record, [
                'source' => 'ui_fixture',
                'preview' => true,
                'policy_confirmed' => false,
                'note' => '视频详情为 UI 预览样例；非正式已发布媒资。',
            ]),
        ])->header(['Cache-Control' => 'no-store']);
    }

    public static function products(Request $request): Response
    {
        $id = trim((string) $request->param('id', ''));
        $record = self::findFixture($id);
        if ($record === null) {
            return json([
                'code' => 'NOT_FOUND',
                'message' => 'NOT_FOUND',
            ], 404)->header(['Cache-Control' => 'no-store']);
        }

        $product = isset($record['product']) && is_array($record['product'])
            ? [$record['product']]
            : [];

        return json([
            'data' => [
                'items' => $product,
                'video_id' => $record['id'],
                'source' => 'ui_fixture',
                'preview' => true,
                'note' => '关联商品为 UI 预览样例，非正式可售目录。',
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }

    /** @return list<array<string,mixed>> */
    private static function fixtures(): array
    {
        return [
            [
                'id' => 'fixture-video-apple',
                'title' => '新鲜红富士苹果开箱',
                'source' => '来自生鲜优选店',
                'channel' => 'goods',
                'duration' => 72,
                'duration_text' => '01:12',
                'cover_url' => '/static/demo/apple.jpg',
                'play_url' => '',
                'product' => [
                    'id' => 'fixture-apple',
                    'name' => '新鲜红富士苹果',
                    'cover_url' => '/static/demo/apple.jpg',
                    'shop_name' => '生鲜优选店',
                ],
                'preview' => true,
            ],
            [
                'id' => 'fixture-video-detergent',
                'title' => '洗衣液使用小技巧',
                'source' => '来自日用百货馆',
                'channel' => 'life',
                'duration' => 95,
                'duration_text' => '01:35',
                'cover_url' => '/static/mall/product-detergent.png',
                'play_url' => '',
                'product' => [
                    'id' => 'fixture-detergent',
                    'name' => '深层洁净洗衣液',
                    'cover_url' => '/static/mall/product-detergent.png',
                    'shop_name' => '日用百货馆',
                ],
                'preview' => true,
            ],
            [
                'id' => 'fixture-video-towel',
                'title' => '纯棉毛巾亲肤测评',
                'source' => '来自居家生活馆',
                'channel' => 'life',
                'duration' => 58,
                'duration_text' => '00:58',
                'cover_url' => '/static/home/preview/p2-bed.jpg',
                'play_url' => '',
                'product' => [
                    'id' => 'fixture-towel',
                    'name' => '纯棉柔软毛巾',
                    'cover_url' => '/static/home/preview/p2-bed.jpg',
                    'shop_name' => '居家生活馆',
                ],
                'preview' => true,
            ],
            [
                'id' => 'fixture-video-oil',
                'title' => '花生油厨房探店',
                'source' => '来自美食厨房',
                'channel' => 'food',
                'duration' => 128,
                'duration_text' => '02:08',
                'cover_url' => '/static/home/preview/p1-oil.jpg',
                'play_url' => '',
                'product' => [
                    'id' => 'fixture-oil',
                    'name' => '压榨一级花生油',
                    'cover_url' => '/static/home/preview/p1-oil.jpg',
                    'shop_name' => '美食厨房',
                ],
                'preview' => true,
            ],
        ];
    }

    /** @param list<array<string,mixed>> $items */
    private static function filterByChannel(array $items, string $channel): array
    {
        $key = trim($channel);
        if ($key === '' || $key === 'recommend') {
            return $items;
        }
        return array_values(array_filter(
            $items,
            static fn (array $row): bool => ($row['channel'] ?? '') === $key
        ));
    }

    /** @return array<string,mixed>|null */
    private static function findFixture(string $id): ?array
    {
        foreach (self::fixtures() as $row) {
            if (($row['id'] ?? '') === $id) {
                return $row;
            }
        }
        return null;
    }
}
